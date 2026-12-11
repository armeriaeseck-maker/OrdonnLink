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