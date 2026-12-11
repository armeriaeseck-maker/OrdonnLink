<?php

namespace App\Tests\Controller;

use App\Entity\Utilisateur;
use App\Tests\Support\DatabaseTestHelper;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AdminUtilisateurControllerTest extends WebTestCase
{
    private KernelBrowser $client;

    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();

        /*
         * Le noyau reste actif afin de pouvoir vérifier
         * les données en base après les requêtes HTTP.
         */
        $this->client->disableReboot();

        $container = static::getContainer();

        $this->entityManager = $container->get(
            EntityManagerInterface::class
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

    public function testAdministrateurAccedeAuxUtilisateurs(): void
    {
        $suffixe = bin2hex(
            random_bytes(6)
        );

        $administrateur = (new Utilisateur())
            ->setEmail(
                sprintf(
                    'administrateur.%s@ordonnlink.test',
                    $suffixe
                )
            )
            ->setRoles([
                'ROLE_ADMIN',
            ])
            ->setPassword(
                'hash-test-administrateur'
            )
            ->setActif(true);

        $utilisateurCible = (new Utilisateur())
            ->setEmail(
                sprintf(
                    'utilisateur.cible.%s@ordonnlink.test',
                    $suffixe
                )
            )
            ->setRoles([
                'ROLE_PATIENT',
            ])
            ->setPassword(
                'hash-test-utilisateur-cible'
            )
            ->setActif(true);

        $this->entityManager->persist(
            $administrateur
        );

        $this->entityManager->persist(
            $utilisateurCible
        );

        $this->entityManager->flush();

        $idAdministrateur =
            $administrateur->getIdUtilisateur();

        $idUtilisateurCible =
            $utilisateurCible->getIdUtilisateur();

        if (
            $idAdministrateur === null
            || $idUtilisateurCible === null
        ) {
            self::fail(
                'Les utilisateurs de test doivent être enregistrés.'
            );
        }

        $this->client->loginUser(
            $administrateur,
            'main'
        );

        /*
         * Vérification du tableau de bord administrateur.
         */
        $this->client->request(
            'GET',
            '/admin/dashboard'
        );

        self::assertResponseIsSuccessful();

        self::assertSelectorTextContains(
            'h1',
            'Tableau de bord administrateur'
        );

        self::assertSelectorTextContains(
            'body',
            (string) $administrateur->getEmail()
        );

        self::assertSelectorTextContains(
            'body',
            'Gérer les utilisateurs'
        );

        /*
         * Vérification de la liste des utilisateurs.
         */
        $crawler = $this->client->request(
            'GET',
            '/admin/utilisateurs'
        );

        self::assertResponseIsSuccessful();

        self::assertSelectorTextContains(
            'h1',
            'Gestion des utilisateurs'
        );

        self::assertSelectorTextContains(
            'body',
            (string) $administrateur->getEmail()
        );

        self::assertSelectorTextContains(
            'body',
            (string) $utilisateurCible->getEmail()
        );

        self::assertSelectorTextContains(
            'body',
            'ROLE_ADMIN'
        );

        self::assertSelectorTextContains(
            'body',
            'ROLE_PATIENT'
        );

        /*
         * Le compte cible doit posséder un formulaire
         * permettant de basculer son état.
         */
        $urlBasculeCible = sprintf(
            '/admin/utilisateurs/%d/basculer-etat',
            $idUtilisateurCible
        );

        $formulairesCible = $crawler->filter(
            sprintf(
                'form[action="%s"]',
                $urlBasculeCible
            )
        );

        self::assertCount(
            1,
            $formulairesCible
        );

        $formulaireCible =
            $formulairesCible->form();

        self::assertSame(
            'POST',
            strtoupper(
                $formulaireCible->getMethod()
            )
        );

        self::assertTrue(
            $formulaireCible->has('_token')
        );

        self::assertNotSame(
            '',
            (string) $formulaireCible['_token']
                ->getValue()
        );

        /*
         * Aucun formulaire de bascule ne doit être proposé
         * pour le compte administrateur connecté.
         */
        $urlBasculeAdministrateur = sprintf(
            '/admin/utilisateurs/%d/basculer-etat',
            $idAdministrateur
        );

        self::assertCount(
            0,
            $crawler->filter(
                sprintf(
                    'form[action="%s"]',
                    $urlBasculeAdministrateur
                )
            )
        );

        self::assertSelectorTextContains(
            'body',
            'Compte actuellement connecté'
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
    public function testAdministrateurDesactivePuisReactiveUtilisateur(): void
    {
        $suffixe = bin2hex(
            random_bytes(6)
        );

        $administrateur = (new Utilisateur())
            ->setEmail(
                sprintf(
                    'administrateur.toggle.%s@ordonnlink.test',
                    $suffixe
                )
            )
            ->setRoles([
                'ROLE_ADMIN',
            ])
            ->setPassword(
                'hash-test-administrateur'
            )
            ->setActif(true);

        $utilisateurCible = (new Utilisateur())
            ->setEmail(
                sprintf(
                    'utilisateur.toggle.%s@ordonnlink.test',
                    $suffixe
                )
            )
            ->setRoles([
                'ROLE_PATIENT',
            ])
            ->setPassword(
                'hash-test-utilisateur-cible'
            )
            ->setActif(true);

        $this->entityManager->persist(
            $administrateur
        );

        $this->entityManager->persist(
            $utilisateurCible
        );

        $this->entityManager->flush();

        $idAdministrateur =
            $administrateur->getIdUtilisateur();

        $idUtilisateurCible =
            $utilisateurCible->getIdUtilisateur();

        if (
            $idAdministrateur === null
            || $idUtilisateurCible === null
        ) {
            self::fail(
                'Les utilisateurs de test doivent être enregistrés.'
            );
        }

        $connection = $this->entityManager
            ->getConnection();

        $nombreUtilisateursAvant = (int) $connection->fetchOne(
            'SELECT COUNT(*) FROM utilisateur'
        );

        $this->client->loginUser(
            $administrateur,
            'main'
        );

        $urlBascule = sprintf(
            '/admin/utilisateurs/%d/basculer-etat',
            $idUtilisateurCible
        );

        /*
     * Ouverture de la liste et récupération du véritable
     * formulaire CSRF de désactivation.
     */
        $crawler = $this->client->request(
            'GET',
            '/admin/utilisateurs'
        );

        self::assertResponseIsSuccessful();

        $formulaires = $crawler->filter(
            sprintf(
                'form[action="%s"]',
                $urlBascule
            )
        );

        self::assertCount(
            1,
            $formulaires
        );

        $formulaireDesactivation =
            $formulaires->form();

        self::assertSame(
            'POST',
            strtoupper(
                $formulaireDesactivation->getMethod()
            )
        );

        self::assertTrue(
            $formulaireDesactivation->has('_token')
        );

        self::assertNotSame(
            '',
            (string) $formulaireDesactivation['_token']
                ->getValue()
        );

        self::assertSelectorTextContains(
            sprintf(
                'form[action="%s"] button[type="submit"]',
                $urlBascule
            ),
            'Désactiver'
        );

        /*
     * Première bascule : le compte actif devient inactif.
     */
        $this->client->submit(
            $formulaireDesactivation
        );

        self::assertResponseRedirects(
            '/admin/utilisateurs'
        );

        $this->client->followRedirect();

        self::assertResponseIsSuccessful();

        $etatApresDesactivation = (int) $connection->fetchOne(
            <<<'SQL'
            SELECT actif
            FROM utilisateur
            WHERE idUtilisateur = :utilisateur
        SQL,
            [
                'utilisateur' => $idUtilisateurCible,
            ]
        );

        self::assertSame(
            0,
            $etatApresDesactivation
        );

        /*
     * Après désactivation, le formulaire doit proposer
     * la réactivation du même compte.
     */
        self::assertSelectorTextContains(
            sprintf(
                'form[action="%s"] button[type="submit"]',
                $urlBascule
            ),
            'Activer'
        );

        $formulairesReactivation = $this->client
            ->getCrawler()
            ->filter(
                sprintf(
                    'form[action="%s"]',
                    $urlBascule
                )
            );

        self::assertCount(
            1,
            $formulairesReactivation
        );

        $formulaireReactivation =
            $formulairesReactivation->form();

        self::assertSame(
            'POST',
            strtoupper(
                $formulaireReactivation->getMethod()
            )
        );

        self::assertNotSame(
            '',
            (string) $formulaireReactivation['_token']
                ->getValue()
        );

        /*
     * Deuxième bascule : le compte redevient actif.
     */
        $this->client->submit(
            $formulaireReactivation
        );

        self::assertResponseRedirects(
            '/admin/utilisateurs'
        );

        $this->client->followRedirect();

        self::assertResponseIsSuccessful();

        $etatApresReactivation = (int) $connection->fetchOne(
            <<<'SQL'
            SELECT actif
            FROM utilisateur
            WHERE idUtilisateur = :utilisateur
        SQL,
            [
                'utilisateur' => $idUtilisateurCible,
            ]
        );

        self::assertSame(
            1,
            $etatApresReactivation
        );

        self::assertSelectorTextContains(
            sprintf(
                'form[action="%s"] button[type="submit"]',
                $urlBascule
            ),
            'Désactiver'
        );

        /*
     * La bascule ne doit créer ni supprimer de compte.
     */
        self::assertSame(
            $nombreUtilisateursAvant,
            (int) $connection->fetchOne(
                'SELECT COUNT(*) FROM utilisateur'
            )
        );

        /*
     * Le compte administrateur doit rester actif.
     */
        $etatAdministrateur = (int) $connection->fetchOne(
            <<<'SQL'
            SELECT actif
            FROM utilisateur
            WHERE idUtilisateur = :administrateur
        SQL,
            [
                'administrateur' => $idAdministrateur,
            ]
        );

        self::assertSame(
            1,
            $etatAdministrateur
        );

        self::assertSame(
            'ordonnlink_test',
            (string) $connection->fetchOne(
                'SELECT DATABASE()'
            )
        );
    }
    public function testAdministrateurNePeutPasBasculerEtatAvecJetonCsrfInvalide(): void
    {
        $suffixe = bin2hex(
            random_bytes(6)
        );

        $administrateur = (new Utilisateur())
            ->setEmail(
                sprintf(
                    'administrateur.csrf.%s@ordonnlink.test',
                    $suffixe
                )
            )
            ->setRoles([
                'ROLE_ADMIN',
            ])
            ->setPassword(
                'hash-test-administrateur'
            )
            ->setActif(true);

        $utilisateurCible = (new Utilisateur())
            ->setEmail(
                sprintf(
                    'utilisateur.csrf.%s@ordonnlink.test',
                    $suffixe
                )
            )
            ->setRoles([
                'ROLE_PATIENT',
            ])
            ->setPassword(
                'hash-test-utilisateur-cible'
            )
            ->setActif(true);

        $this->entityManager->persist(
            $administrateur
        );

        $this->entityManager->persist(
            $utilisateurCible
        );

        $this->entityManager->flush();

        $idAdministrateur =
            $administrateur->getIdUtilisateur();

        $idUtilisateurCible =
            $utilisateurCible->getIdUtilisateur();

        if (
            $idAdministrateur === null
            || $idUtilisateurCible === null
        ) {
            self::fail(
                'Les utilisateurs de test doivent être enregistrés.'
            );
        }

        $connection = $this->entityManager
            ->getConnection();

        $nombreUtilisateursAvant = (int) $connection->fetchOne(
            'SELECT COUNT(*) FROM utilisateur'
        );

        $etatCibleAvant = (int) $connection->fetchOne(
            <<<'SQL'
            SELECT actif
            FROM utilisateur
            WHERE idUtilisateur = :utilisateur
        SQL,
            [
                'utilisateur' => $idUtilisateurCible,
            ]
        );

        self::assertSame(
            1,
            $etatCibleAvant
        );

        $this->client->loginUser(
            $administrateur,
            'main'
        );

        /*
     * Initialise une véritable session HTTP
     * pour le compte administrateur.
     */
        $this->client->request(
            'GET',
            '/admin/utilisateurs'
        );

        self::assertResponseIsSuccessful();

        /*
     * La bascule est envoyée volontairement
     * avec un jeton CSRF incorrect.
     */
        $this->client->request(
            'POST',
            sprintf(
                '/admin/utilisateurs/%d/basculer-etat',
                $idUtilisateurCible
            ),
            [
                '_token' => 'jeton-csrf-invalide',
            ]
        );

        self::assertResponseStatusCodeSame(
            403
        );

        /*
     * Le compte cible doit rester actif.
     */
        $etatCibleApres = (int) $connection->fetchOne(
            <<<'SQL'
            SELECT actif
            FROM utilisateur
            WHERE idUtilisateur = :utilisateur
        SQL,
            [
                'utilisateur' => $idUtilisateurCible,
            ]
        );

        self::assertSame(
            $etatCibleAvant,
            $etatCibleApres
        );

        self::assertSame(
            1,
            $etatCibleApres
        );

        /*
     * Le compte administrateur doit également
     * rester actif.
     */
        $etatAdministrateur = (int) $connection->fetchOne(
            <<<'SQL'
            SELECT actif
            FROM utilisateur
            WHERE idUtilisateur = :administrateur
        SQL,
            [
                'administrateur' => $idAdministrateur,
            ]
        );

        self::assertSame(
            1,
            $etatAdministrateur
        );

        /*
     * La tentative refusée ne doit créer
     * ni supprimer aucun utilisateur.
     */
        $nombreUtilisateursApres = (int) $connection->fetchOne(
            'SELECT COUNT(*) FROM utilisateur'
        );

        self::assertSame(
            $nombreUtilisateursAvant,
            $nombreUtilisateursApres
        );

        /*
     * Les informations principales du compte cible
     * doivent rester inchangées.
     */
        $utilisateurCibleApres =
            $connection->fetchAssociative(
                <<<'SQL'
                SELECT
                    email,
                    roles,
                    actif
                FROM utilisateur
                WHERE idUtilisateur = :utilisateur
                LIMIT 1
            SQL,
                [
                    'utilisateur' => $idUtilisateurCible,
                ]
            );

        self::assertIsArray(
            $utilisateurCibleApres
        );

        self::assertSame(
            (string) $utilisateurCible->getEmail(),
            (string) $utilisateurCibleApres['email']
        );

        self::assertSame(
            1,
            (int) $utilisateurCibleApres['actif']
        );

        self::assertStringContainsString(
            'ROLE_PATIENT',
            (string) $utilisateurCibleApres['roles']
        );

        self::assertSame(
            'ordonnlink_test',
            (string) $connection->fetchOne(
                'SELECT DATABASE()'
            )
        );
    }
    public function testAdministrateurNePeutPasDesactiverSonPropreCompte(): void
    {
        $suffixe = bin2hex(
            random_bytes(6)
        );

        $administrateur = (new Utilisateur())
            ->setEmail(
                sprintf(
                    'administrateur.auto.%s@ordonnlink.test',
                    $suffixe
                )
            )
            ->setRoles([
                'ROLE_ADMIN',
            ])
            ->setPassword(
                'hash-test-administrateur'
            )
            ->setActif(true);

        $utilisateurCible = (new Utilisateur())
            ->setEmail(
                sprintf(
                    'utilisateur.temoin.%s@ordonnlink.test',
                    $suffixe
                )
            )
            ->setRoles([
                'ROLE_PATIENT',
            ])
            ->setPassword(
                'hash-test-utilisateur-temoin'
            )
            ->setActif(true);

        $this->entityManager->persist(
            $administrateur
        );

        $this->entityManager->persist(
            $utilisateurCible
        );

        $this->entityManager->flush();

        $idAdministrateur =
            $administrateur->getIdUtilisateur();

        $idUtilisateurCible =
            $utilisateurCible->getIdUtilisateur();

        if (
            $idAdministrateur === null
            || $idUtilisateurCible === null
        ) {
            self::fail(
                'Les utilisateurs de test doivent être enregistrés.'
            );
        }

        $connection = $this->entityManager
            ->getConnection();

        $nombreUtilisateursAvant = (int) $connection->fetchOne(
            'SELECT COUNT(*) FROM utilisateur'
        );

        $this->client->loginUser(
            $administrateur,
            'main'
        );

        /*
     * Initialise la session HTTP du compte administrateur.
     */
        $crawler = $this->client->request(
            'GET',
            '/admin/utilisateurs'
        );

        self::assertResponseIsSuccessful();

        /*
     * Le template ne doit pas proposer de formulaire pour
     * le compte administrateur actuellement connecté.
     */
        $urlBasculeAdministrateur = sprintf(
            '/admin/utilisateurs/%d/basculer-etat',
            $idAdministrateur
        );

        self::assertCount(
            0,
            $crawler->filter(
                sprintf(
                    'form[action="%s"]',
                    $urlBasculeAdministrateur
                )
            )
        );

        /*
     * Un véritable jeton CSRF est récupéré auprès du
     * gestionnaire Symfony pour tester la protection
     * métier du contrôleur, et non un refus CSRF.
     */
        $gestionnaireCsrf = static::getContainer()->get(
            'security.csrf.token_manager'
        );

        $container = static::getContainer();

        $requestStack = $container->get(
            'request_stack'
        );

        $gestionnaireCsrf = $container->get(
            'security.csrf.token_manager'
        );

        $identifiantCsrf = sprintf(
            'toggle-user-%d',
            $idAdministrateur
        );

        /*
 * Après la réponse HTTP, Symfony a retiré la requête
 * courante de la RequestStack. Le test la rattache
 * temporairement afin que le gestionnaire CSRF puisse
 * utiliser la véritable session du navigateur.
 */
        $requeteCourante = $this->client->getRequest();

        $requestStack->push(
            $requeteCourante
        );

        try {
            $jetonCsrf = $gestionnaireCsrf
                ->getToken(
                    $identifiantCsrf
                )
                ->getValue();

            /*
     * Le jeton vient d’être ajouté à la session.
     * Sa sauvegarde est nécessaire pour que la requête
     * POST suivante puisse le retrouver et le valider.
     */
            $requeteCourante
                ->getSession()
                ->save();
        } finally {
            $requestStack->pop();
        }

        self::assertNotSame(
            '',
            $jetonCsrf
        );

        /*
     * Tentative POST directe sur le compte connecté.
     */
        $this->client->request(
            'POST',
            $urlBasculeAdministrateur,
            [
                '_token' => $jetonCsrf,
            ]
        );

        self::assertResponseRedirects(
            '/admin/utilisateurs'
        );

        $this->client->followRedirect();

        self::assertResponseIsSuccessful();

        self::assertSelectorTextContains(
            'body',
            'Vous ne pouvez pas désactiver votre propre compte.'
        );

        /*
     * Le compte administrateur doit rester actif.
     */
        $etatAdministrateur = (int) $connection->fetchOne(
            <<<'SQL'
            SELECT actif
            FROM utilisateur
            WHERE idUtilisateur = :administrateur
        SQL,
            [
                'administrateur' => $idAdministrateur,
            ]
        );

        self::assertSame(
            1,
            $etatAdministrateur
        );

        /*
     * Le compte témoin ne doit pas être modifié.
     */
        $etatUtilisateurCible = (int) $connection->fetchOne(
            <<<'SQL'
            SELECT actif
            FROM utilisateur
            WHERE idUtilisateur = :utilisateur
        SQL,
            [
                'utilisateur' => $idUtilisateurCible,
            ]
        );

        self::assertSame(
            1,
            $etatUtilisateurCible
        );

        /*
     * Aucun utilisateur ne doit être créé ou supprimé.
     */
        self::assertSame(
            $nombreUtilisateursAvant,
            (int) $connection->fetchOne(
                'SELECT COUNT(*) FROM utilisateur'
            )
        );

        $administrateurApres = $connection->fetchAssociative(
            <<<'SQL'
            SELECT
                email,
                roles,
                actif
            FROM utilisateur
            WHERE idUtilisateur = :administrateur
            LIMIT 1
        SQL,
            [
                'administrateur' => $idAdministrateur,
            ]
        );

        self::assertIsArray(
            $administrateurApres
        );

        self::assertSame(
            (string) $administrateur->getEmail(),
            (string) $administrateurApres['email']
        );

        self::assertSame(
            1,
            (int) $administrateurApres['actif']
        );

        self::assertStringContainsString(
            'ROLE_ADMIN',
            (string) $administrateurApres['roles']
        );

        self::assertSame(
            'ordonnlink_test',
            (string) $connection->fetchOne(
                'SELECT DATABASE()'
            )
        );
    }
public function testUtilisateurNonAdministrateurNePeutPasGererLesComptes(): void
{
    $suffixe = bin2hex(
        random_bytes(6)
    );

    $utilisateurPatient = (new Utilisateur())
        ->setEmail(
            sprintf(
                'patient.non.admin.%s@ordonnlink.test',
                $suffixe
            )
        )
        ->setRoles([
            'ROLE_PATIENT',
        ])
        ->setPassword(
            'hash-test-patient'
        )
        ->setActif(true);

    $utilisateurCible = (new Utilisateur())
        ->setEmail(
            sprintf(
                'utilisateur.cible.admin.%s@ordonnlink.test',
                $suffixe
            )
        )
        ->setRoles([
            'ROLE_MEDECIN',
        ])
        ->setPassword(
            'hash-test-utilisateur-cible'
        )
        ->setActif(true);

    $this->entityManager->persist(
        $utilisateurPatient
    );

    $this->entityManager->persist(
        $utilisateurCible
    );

    $this->entityManager->flush();

    $idUtilisateurPatient =
        $utilisateurPatient->getIdUtilisateur();

    $idUtilisateurCible =
        $utilisateurCible->getIdUtilisateur();

    if (
        $idUtilisateurPatient === null
        || $idUtilisateurCible === null
    ) {
        self::fail(
            'Les utilisateurs de test doivent être enregistrés.'
        );
    }

    $connection = $this->entityManager
        ->getConnection();

    $nombreUtilisateursAvant = (int) $connection->fetchOne(
        'SELECT COUNT(*) FROM utilisateur'
    );

    $this->client->loginUser(
        $utilisateurPatient,
        'main'
    );

    /*
     * Le tableau de bord administrateur est interdit.
     */
    $this->client->request(
        'GET',
        '/admin/dashboard'
    );

    self::assertResponseStatusCodeSame(
        403
    );

    /*
     * La liste des utilisateurs est également interdite.
     */
    $this->client->request(
        'GET',
        '/admin/utilisateurs'
    );

    self::assertResponseStatusCodeSame(
        403
    );

    /*
     * Un POST direct doit être refusé avant même
     * le traitement du jeton CSRF.
     */
    $this->client->request(
        'POST',
        sprintf(
            '/admin/utilisateurs/%d/basculer-etat',
            $idUtilisateurCible
        ),
        [
            '_token' => 'jeton-sans-effet',
        ]
    );

    self::assertResponseStatusCodeSame(
        403
    );

    /*
     * Le compte cible doit rester actif.
     */
    $etatUtilisateurCible = (int) $connection->fetchOne(
        <<<'SQL'
            SELECT actif
            FROM utilisateur
            WHERE idUtilisateur = :utilisateur
        SQL,
        [
            'utilisateur' => $idUtilisateurCible,
        ]
    );

    self::assertSame(
        1,
        $etatUtilisateurCible
    );

    /*
     * Le compte patient connecté doit aussi rester actif.
     */
    $etatUtilisateurPatient = (int) $connection->fetchOne(
        <<<'SQL'
            SELECT actif
            FROM utilisateur
            WHERE idUtilisateur = :utilisateur
        SQL,
        [
            'utilisateur' => $idUtilisateurPatient,
        ]
    );

    self::assertSame(
        1,
        $etatUtilisateurPatient
    );

    /*
     * Aucun utilisateur ne doit être créé ou supprimé.
     */
    self::assertSame(
        $nombreUtilisateursAvant,
        (int) $connection->fetchOne(
            'SELECT COUNT(*) FROM utilisateur'
        )
    );

    self::assertSame(
        'ordonnlink_test',
        (string) $connection->fetchOne(
            'SELECT DATABASE()'
        )
    );
}
}
