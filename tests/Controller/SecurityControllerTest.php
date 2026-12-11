<?php

namespace App\Tests\Controller;

use App\Entity\Utilisateur;
use App\Tests\Support\DatabaseTestHelper;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class SecurityControllerTest extends WebTestCase
{
    private const MOT_DE_PASSE_CLAIR =
    'MotDePasse-Test-123!';

    private KernelBrowser $client;

    private EntityManagerInterface $entityManager;

    private UserPasswordHasherInterface $passwordHasher;

    protected function setUp(): void
    {
        $this->client = static::createClient();

        /*
         * Le même conteneur est conservé après les requêtes
         * afin de vérifier les données et l’authentification.
         */
        $this->client->disableReboot();

        $container = static::getContainer();

        $this->entityManager = $container->get(
            EntityManagerInterface::class
        );

        $this->passwordHasher = $container->get(
            UserPasswordHasherInterface::class
        );

        DatabaseTestHelper::reconstruireSchema(
            $this->entityManager
        );
    }

    protected function tearDown(): void
    {
        if ($this->entityManager->isOpen()) {
            $this->entityManager->clear();
            $this->entityManager->close();
        }

        parent::tearDown();
    }

    public function testFormulaireConnexionAfficheJetonCsrf(): void
    {
        $crawler = $this->client->request(
            'GET',
            '/login'
        );

        self::assertResponseIsSuccessful();

        self::assertSelectorTextContains(
            'h1',
            'Please sign in'
        );

        self::assertCount(
            1,
            $crawler->filter(
                'input[name="_username"]'
            )
        );

        self::assertCount(
            1,
            $crawler->filter(
                'input[name="_password"]'
            )
        );

        $champCsrf = $crawler->filter(
            'input[name="_csrf_token"]'
        );

        self::assertCount(
            1,
            $champCsrf
        );

        self::assertNotSame(
            '',
            (string) $champCsrf->attr('value')
        );

        self::assertSelectorTextContains(
            'button[type="submit"]',
            'Sign in'
        );

        self::assertSame(
            'ordonnlink_test',
            (string) $this->entityManager
                ->getConnection()
                ->fetchOne(
                    'SELECT DATABASE()'
                )
        );
    }

    public function testUtilisateurActifPeutSeConnecter(): void
    {
        $utilisateur = $this->creerUtilisateur(
            actif: true,
            role: 'ROLE_PATIENT'
        );

        $email = $utilisateur->getEmail();

        if ($email === null) {
            self::fail(
                'L’utilisateur doit posséder une adresse email.'
            );
        }

        /*
         * Le mot de passe enregistré doit être haché.
         */
        self::assertNotSame(
            self::MOT_DE_PASSE_CLAIR,
            $utilisateur->getPassword()
        );

        self::assertTrue(
            $this->passwordHasher->isPasswordValid(
                $utilisateur,
                self::MOT_DE_PASSE_CLAIR
            )
        );

        $crawler = $this->client->request(
            'GET',
            '/login'
        );

        self::assertResponseIsSuccessful();

        $formulaire = $crawler
            ->selectButton('Sign in')
            ->form([
                '_username' => $email,
                '_password' => self::MOT_DE_PASSE_CLAIR,
            ]);

        self::assertNotSame(
            '',
            (string) $formulaire['_csrf_token']
                ->getValue()
        );

        $this->client->submit(
            $formulaire
        );

        /*
         * Une authentification réussie doit utiliser
         * la destination configurée dans security.yaml.
         */
        self::assertResponseRedirects(
            '/apres-connexion'
        );

        $this->client->followRedirect();

        /*
         * Le compte patient doit ensuite être envoyé
         * vers son tableau de bord métier.
         */
        self::assertResponseRedirects(
            '/patient/dashboard'
        );

        $token = static::getContainer()
            ->get('security.token_storage')
            ->getToken();

        self::assertNotNull(
            $token
        );

        self::assertSame(
            $email,
            $token->getUserIdentifier()
        );

        self::assertTrue(
            $utilisateur->isActif()
        );

        self::assertSame(
            'ordonnlink_test',
            (string) $this->entityManager
                ->getConnection()
                ->fetchOne(
                    'SELECT DATABASE()'
                )
        );
    }

    public function testUtilisateurDesactiveNePeutPasSeConnecter(): void
    {
        $utilisateur = $this->creerUtilisateur(
            actif: false,
            role: 'ROLE_PATIENT'
        );

        $email = $utilisateur->getEmail();

        if ($email === null) {
            self::fail(
                'L’utilisateur doit posséder une adresse email.'
            );
        }

        self::assertFalse(
            $utilisateur->isActif()
        );

        /*
         * Le mot de passe est volontairement valide.
         * Le refus doit donc provenir du UserChecker.
         */
        self::assertTrue(
            $this->passwordHasher->isPasswordValid(
                $utilisateur,
                self::MOT_DE_PASSE_CLAIR
            )
        );

        $crawler = $this->client->request(
            'GET',
            '/login'
        );

        self::assertResponseIsSuccessful();

        $formulaire = $crawler
            ->selectButton('Sign in')
            ->form([
                '_username' => $email,
                '_password' => self::MOT_DE_PASSE_CLAIR,
            ]);

        self::assertNotSame(
            '',
            (string) $formulaire['_csrf_token']
                ->getValue()
        );

        $this->client->submit(
            $formulaire
        );

        /*
         * En cas d’échec, Symfony renvoie vers la page
         * de connexion et conserve l’erreur en session.
         */
        self::assertResponseRedirects(
            '/login'
        );

        $this->client->followRedirect();

        self::assertResponseIsSuccessful();

        self::assertSelectorTextContains(
            '.alert.alert-danger',
            'Votre compte est désactivé. Contactez un administrateur.'
        );

        /*
         * Le champ email doit conserver le dernier
         * identifiant saisi.
         */
        self::assertSelectorExists(
            sprintf(
                'input[name="_username"][value="%s"]',
                $email
            )
        );

        $token = static::getContainer()
            ->get('security.token_storage')
            ->getToken();

        self::assertNull(
            $token
        );

        /*
         * L’échec d’authentification ne doit pas modifier
         * l’état enregistré du compte.
         */
        $actifApres = (int) $this->entityManager
            ->getConnection()
            ->fetchOne(
                <<<'SQL'
                    SELECT actif
                    FROM utilisateur
                    WHERE idUtilisateur = :utilisateur
                SQL,
                [
                    'utilisateur' =>
                    $utilisateur->getIdUtilisateur(),
                ]
            );

        self::assertSame(
            0,
            $actifApres
        );

        self::assertSame(
            'ordonnlink_test',
            (string) $this->entityManager
                ->getConnection()
                ->fetchOne(
                    'SELECT DATABASE()'
                )
        );
    }

    public function testConnexionEstRefuseeAvecJetonCsrfInvalide(): void
    {
        $utilisateur = $this->creerUtilisateur(
            actif: true,
            role: 'ROLE_PATIENT'
        );

        $idUtilisateur =
            $utilisateur->getIdUtilisateur();

        $email = $utilisateur->getEmail();

        if (
            $idUtilisateur === null
            || $email === null
        ) {
            self::fail(
                'L’utilisateur de test doit être enregistré.'
            );
        }

        /*
         * Le compte et le mot de passe sont valides.
         * Le refus doit donc provenir uniquement du jeton CSRF.
         */
        self::assertTrue(
            $utilisateur->isActif()
        );

        self::assertTrue(
            $this->passwordHasher->isPasswordValid(
                $utilisateur,
                self::MOT_DE_PASSE_CLAIR
            )
        );

        $connection = $this->entityManager
            ->getConnection();

        $motDePasseAvant = (string) $connection->fetchOne(
            <<<'SQL'
                SELECT motDePasse
                FROM utilisateur
                WHERE idUtilisateur = :utilisateur
            SQL,
            [
                'utilisateur' => $idUtilisateur,
            ]
        );

        self::assertNotSame(
            '',
            $motDePasseAvant
        );

        /*
         * Ouverture réelle du formulaire de connexion.
         */
        $crawler = $this->client->request(
            'GET',
            '/login'
        );

        self::assertResponseIsSuccessful();

        $champCsrf = $crawler->filter(
            'input[name="_csrf_token"]'
        );

        self::assertCount(
            1,
            $champCsrf
        );

        self::assertNotSame(
            '',
            (string) $champCsrf->attr('value')
        );

        /*
         * Une requête POST directe est envoyée avec :
         *
         * - un faux jeton CSRF ;
         * - une origine différente de l’application ;
         * - un contexte explicitement intersite.
         *
         * Le contrôle porte ainsi sur la protection CSRF
         * sans état configurée pour "authenticate".
         */
        $this->client->request(
            'POST',
            '/login',
            [
                '_username' => $email,
                '_password' => self::MOT_DE_PASSE_CLAIR,
                '_csrf_token' =>
                'jeton-csrf-authentification-invalide',
            ],
            [],
            [
                'HTTP_ORIGIN' =>
                'https://site-externe.example',
                'HTTP_REFERER' =>
                'https://site-externe.example/formulaire',
                'HTTP_SEC_FETCH_SITE' =>
                'cross-site',
            ]
        );

        self::assertResponseRedirects(
            '/login'
        );

        $this->client->followRedirect();

        self::assertResponseIsSuccessful();

        self::assertSelectorExists(
            '.alert.alert-danger'
        );

        self::assertSelectorExists(
            sprintf(
                'input[name="_username"][value="%s"]',
                $email
            )
        );

        $token = static::getContainer()
            ->get('security.token_storage')
            ->getToken();

        self::assertNull(
            $token
        );

        $utilisateurApres = $connection->fetchAssociative(
            <<<'SQL'
                SELECT
                    email,
                    motDePasse,
                    actif
                FROM utilisateur
                WHERE idUtilisateur = :utilisateur
                LIMIT 1
            SQL,
            [
                'utilisateur' => $idUtilisateur,
            ]
        );

        self::assertIsArray(
            $utilisateurApres
        );

        self::assertSame(
            $email,
            (string) $utilisateurApres['email']
        );

        self::assertSame(
            $motDePasseAvant,
            (string) $utilisateurApres['motDePasse']
        );

        self::assertSame(
            1,
            (int) $utilisateurApres['actif']
        );

        self::assertSame(
            'ordonnlink_test',
            (string) $connection->fetchOne(
                'SELECT DATABASE()'
            )
        );
    }

    public function testConnexionEstRefuseeAvecMotDePasseIncorrect(): void
    {
        $utilisateur = $this->creerUtilisateur(
            actif: true,
            role: 'ROLE_PATIENT'
        );

        $idUtilisateur =
            $utilisateur->getIdUtilisateur();

        $email = $utilisateur->getEmail();

        if (
            $idUtilisateur === null
            || $email === null
        ) {
            self::fail(
                'L’utilisateur de test doit être enregistré.'
            );
        }

        $connection = $this->entityManager
            ->getConnection();

        /*
         * Le compte est actif et le mot de passe de référence
         * est valide avant la tentative de connexion.
         */
        self::assertTrue(
            $utilisateur->isActif()
        );

        self::assertTrue(
            $this->passwordHasher->isPasswordValid(
                $utilisateur,
                self::MOT_DE_PASSE_CLAIR
            )
        );

        $motDePasseAvant = (string) $connection->fetchOne(
            <<<'SQL'
                SELECT motDePasse
                FROM utilisateur
                WHERE idUtilisateur = :utilisateur
            SQL,
            [
                'utilisateur' => $idUtilisateur,
            ]
        );

        self::assertNotSame(
            '',
            $motDePasseAvant
        );

        /*
         * Ouverture du véritable formulaire afin d’utiliser
         * son jeton CSRF valide.
         */
        $crawler = $this->client->request(
            'GET',
            '/login'
        );

        self::assertResponseIsSuccessful();

        $formulaire = $crawler
            ->selectButton('Sign in')
            ->form([
                '_username' => $email,
                '_password' =>
                'MotDePasse-Volontairement-Incorrect!',
            ]);

        self::assertNotSame(
            '',
            (string) $formulaire['_csrf_token']
                ->getValue()
        );

        /*
         * Seul le mot de passe est incorrect.
         */
        $this->client->submit(
            $formulaire
        );

        self::assertResponseRedirects(
            '/login'
        );

        $this->client->followRedirect();

        self::assertResponseIsSuccessful();

        self::assertSelectorExists(
            '.alert.alert-danger'
        );

        self::assertSelectorExists(
            sprintf(
                'input[name="_username"][value="%s"]',
                $email
            )
        );

        $token = static::getContainer()
            ->get('security.token_storage')
            ->getToken();

        self::assertNull(
            $token
        );

        $utilisateurApres = $connection->fetchAssociative(
            <<<'SQL'
                SELECT
                    email,
                    motDePasse,
                    actif
                FROM utilisateur
                WHERE idUtilisateur = :utilisateur
                LIMIT 1
            SQL,
            [
                'utilisateur' => $idUtilisateur,
            ]
        );

        self::assertIsArray(
            $utilisateurApres
        );

        self::assertSame(
            $email,
            (string) $utilisateurApres['email']
        );

        self::assertSame(
            $motDePasseAvant,
            (string) $utilisateurApres['motDePasse']
        );

        self::assertSame(
            1,
            (int) $utilisateurApres['actif']
        );

        self::assertTrue(
            $this->passwordHasher->isPasswordValid(
                $utilisateur,
                self::MOT_DE_PASSE_CLAIR
            )
        );

        self::assertFalse(
            $this->passwordHasher->isPasswordValid(
                $utilisateur,
                'MotDePasse-Volontairement-Incorrect!'
            )
        );

        self::assertSame(
            'ordonnlink_test',
            (string) $connection->fetchOne(
                'SELECT DATABASE()'
            )
        );
    }

    public function testConnexionEstRefuseeAvecEmailInconnu(): void
    {
        $connection = $this->entityManager
            ->getConnection();

        $emailInconnu = sprintf(
            'inconnu.%s@ordonnlink.test',
            bin2hex(
                random_bytes(6)
            )
        );

        /*
         * L’adresse utilisée pour la tentative ne doit
         * correspondre à aucun compte existant.
         */
        self::assertSame(
            0,
            (int) $connection->fetchOne(
                <<<'SQL'
                    SELECT COUNT(*)
                    FROM utilisateur
                    WHERE email = :email
                SQL,
                [
                    'email' => $emailInconnu,
                ]
            )
        );

        $nombreUtilisateursAvant = (int) $connection->fetchOne(
            'SELECT COUNT(*) FROM utilisateur'
        );

        /*
         * Ouverture du véritable formulaire afin d’utiliser
         * son jeton CSRF valide.
         */
        $crawler = $this->client->request(
            'GET',
            '/login'
        );

        self::assertResponseIsSuccessful();

        $formulaire = $crawler
            ->selectButton('Sign in')
            ->form([
                '_username' => $emailInconnu,
                '_password' =>
                'MotDePasse-Compte-Inexistant-123!',
            ]);

        self::assertNotSame(
            '',
            (string) $formulaire['_csrf_token']
                ->getValue()
        );

        $this->client->submit(
            $formulaire
        );

        self::assertResponseRedirects(
            '/login'
        );

        $this->client->followRedirect();

        self::assertResponseIsSuccessful();

        self::assertSelectorExists(
            '.alert.alert-danger'
        );

        self::assertSelectorExists(
            sprintf(
                'input[name="_username"][value="%s"]',
                $emailInconnu
            )
        );

        $token = static::getContainer()
            ->get('security.token_storage')
            ->getToken();

        self::assertNull(
            $token
        );

        /*
         * La tentative ne doit créer aucun compte.
         */
        self::assertSame(
            $nombreUtilisateursAvant,
            (int) $connection->fetchOne(
                'SELECT COUNT(*) FROM utilisateur'
            )
        );

        self::assertSame(
            0,
            (int) $connection->fetchOne(
                <<<'SQL'
                    SELECT COUNT(*)
                    FROM utilisateur
                    WHERE email = :email
                SQL,
                [
                    'email' => $emailInconnu,
                ]
            )
        );

        self::assertSame(
            'ordonnlink_test',
            (string) $connection->fetchOne(
                'SELECT DATABASE()'
            )
        );
    }

    public function testUtilisateurConnectePeutSeDeconnecter(): void
    {
        $utilisateur = $this->creerUtilisateur(
            actif: true,
            role: 'ROLE_PATIENT'
        );

        $idUtilisateur =
            $utilisateur->getIdUtilisateur();

        $email = $utilisateur->getEmail();

        if (
            $idUtilisateur === null
            || $email === null
        ) {
            self::fail(
                'L’utilisateur de test doit être enregistré.'
            );
        }

        $connection = $this->entityManager
            ->getConnection();

        $utilisateurAvant = $connection->fetchAssociative(
            <<<'SQL'
                SELECT
                    email,
                    motDePasse,
                    actif
                FROM utilisateur
                WHERE idUtilisateur = :utilisateur
                LIMIT 1
            SQL,
            [
                'utilisateur' => $idUtilisateur,
            ]
        );

        self::assertIsArray(
            $utilisateurAvant
        );

        /*
         * Connexion réelle avec le formulaire et son
         * véritable jeton CSRF.
         */
        $crawler = $this->client->request(
            'GET',
            '/login'
        );

        self::assertResponseIsSuccessful();

        $formulaire = $crawler
            ->selectButton('Sign in')
            ->form([
                '_username' => $email,
                '_password' => self::MOT_DE_PASSE_CLAIR,
            ]);

        self::assertNotSame(
            '',
            (string) $formulaire['_csrf_token']
                ->getValue()
        );

        $this->client->submit(
            $formulaire
        );

        self::assertResponseRedirects(
            '/apres-connexion'
        );

        /*
         * La première redirection exécute le contrôleur
         * chargé de choisir le dashboard métier.
         */
        $this->client->followRedirect();

        self::assertResponseRedirects(
            '/patient/dashboard'
        );

        /*
         * Ne pas suivre cette seconde redirection.
         *
         * Ce test crée seulement un compte Utilisateur avec
         * ROLE_PATIENT, sans créer de profil Patient associé.
         * L’authentification est néanmoins déjà terminée.
         */
        $tokenAvant = static::getContainer()
            ->get('security.token_storage')
            ->getToken();

        self::assertNotNull(
            $tokenAvant
        );

        self::assertSame(
            $email,
            $tokenAvant->getUserIdentifier()
        );

        /*
         * La déconnexion est interceptée par le pare-feu.
         */
        $this->client->request(
            'GET',
            '/logout'
        );

        self::assertResponseRedirects(
            '/login'
        );

        /*
         * Le jeton de sécurité doit être supprimé
         * immédiatement après la déconnexion.
         */
        $tokenApres = static::getContainer()
            ->get('security.token_storage')
            ->getToken();

        self::assertNull(
            $tokenApres
        );

        $this->client->followRedirect();

        self::assertResponseIsSuccessful();

        self::assertSelectorTextContains(
            'h1',
            'Please sign in'
        );

        /*
         * Après déconnexion, l’espace patient ne doit plus
         * être directement accessible.
         */
        $this->client->request(
            'GET',
            '/patient/dashboard'
        );

        self::assertResponseRedirects(
            '/login'
        );

        /*
         * La déconnexion ne doit modifier aucune donnée
         * du compte utilisateur.
         */
        $utilisateurApres = $connection->fetchAssociative(
            <<<'SQL'
                SELECT
                    email,
                    motDePasse,
                    actif
                FROM utilisateur
                WHERE idUtilisateur = :utilisateur
                LIMIT 1
            SQL,
            [
                'utilisateur' => $idUtilisateur,
            ]
        );

        self::assertIsArray(
            $utilisateurApres
        );

        self::assertSame(
            $utilisateurAvant,
            $utilisateurApres
        );

        self::assertSame(
            1,
            (int) $utilisateurApres['actif']
        );

        self::assertSame(
            'ordonnlink_test',
            (string) $connection->fetchOne(
                'SELECT DATABASE()'
            )
        );
    }

    private function creerUtilisateur(
        bool $actif,
        string $role
    ): Utilisateur {
        $utilisateur = (new Utilisateur())
            ->setEmail(
                sprintf(
                    'authentification.%s@ordonnlink.test',
                    bin2hex(
                        random_bytes(6)
                    )
                )
            )
            ->setRoles([
                $role,
            ])
            ->setPassword(
                'mot-de-passe-temporaire'
            )
            ->setActif(
                $actif
            );

        $motDePasseHache = $this->passwordHasher
            ->hashPassword(
                $utilisateur,
                self::MOT_DE_PASSE_CLAIR
            );

        $utilisateur->setPassword(
            $motDePasseHache
        );

        $this->entityManager->persist(
            $utilisateur
        );

        $this->entityManager->flush();

        if ($utilisateur->getIdUtilisateur() === null) {
            self::fail(
                'L’utilisateur de test doit être enregistré.'
            );
        }

        return $utilisateur;
    }
}
