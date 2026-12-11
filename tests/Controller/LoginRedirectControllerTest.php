<?php

namespace App\Tests\Controller;

use App\Entity\Utilisateur;
use App\Tests\Support\DatabaseTestHelper;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class LoginRedirectControllerTest extends WebTestCase
{
    private KernelBrowser $client;

    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();

        $this->client->disableReboot();

        $this->entityManager = static::getContainer()->get(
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

    public function testAdministrateurEstRedirigeVersSonDashboard(): void
    {
        $utilisateur = $this->creerUtilisateur([
            'ROLE_ADMIN',
        ]);

        $this->verifierRedirection(
            $utilisateur,
            '/admin/dashboard'
        );
    }

    public function testMedecinEstRedirigeVersSonDashboard(): void
    {
        $utilisateur = $this->creerUtilisateur([
            'ROLE_MEDECIN',
        ]);

        $this->verifierRedirection(
            $utilisateur,
            '/medecin/dashboard'
        );
    }

    public function testPatientEstRedirigeVersSonDashboard(): void
    {
        $utilisateur = $this->creerUtilisateur([
            'ROLE_PATIENT',
        ]);

        $this->verifierRedirection(
            $utilisateur,
            '/patient/dashboard'
        );
    }

    public function testPharmacienEstRedirigeVersSonDashboard(): void
    {
        $utilisateur = $this->creerUtilisateur([
            'ROLE_PHARMACIEN',
        ]);

        $this->verifierRedirection(
            $utilisateur,
            '/pharmacien/dashboard'
        );
    }

    public function testRoleAdministrateurEstPrioritaire(): void
    {
        $utilisateur = $this->creerUtilisateur([
            'ROLE_PATIENT',
            'ROLE_PHARMACIEN',
            'ROLE_MEDECIN',
            'ROLE_ADMIN',
        ]);

        $this->verifierRedirection(
            $utilisateur,
            '/admin/dashboard'
        );

        self::assertContains(
            'ROLE_ADMIN',
            $utilisateur->getRoles()
        );

        self::assertContains(
            'ROLE_MEDECIN',
            $utilisateur->getRoles()
        );
    }

    public function testUtilisateurSansRoleMetierEstRedirigeVersDeconnexion(): void
    {
        $utilisateur = $this->creerUtilisateur([]);

        $this->client->loginUser(
            $utilisateur,
            'main'
        );

        $this->client->request(
            'GET',
            '/apres-connexion'
        );

        self::assertResponseRedirects(
            '/logout'
        );

        $session = $this->client
            ->getRequest()
            ->getSession();

        $messages = $session
            ->getFlashBag()
            ->peek('danger');

        self::assertCount(
            1,
            $messages
        );

        self::assertSame(
            'Aucun profil métier valide n’est associé à ce compte.',
            $messages[0]
        );

        self::assertTrue(
            $utilisateur->isActif()
        );
    }

    public function testVisiteurNonAuthentifieEstRedirigeVersDeconnexion(): void
    {
        $this->client->request(
            'GET',
            '/apres-connexion'
        );

        self::assertResponseRedirects(
            '/logout'
        );
    }

    /**
     * @param list<string> $roles
     */
    private function creerUtilisateur(
        array $roles
    ): Utilisateur {
        $utilisateur = (new Utilisateur())
            ->setEmail(
                sprintf(
                    'redirection.%s@ordonnlink.test',
                    bin2hex(
                        random_bytes(6)
                    )
                )
            )
            ->setRoles(
                $roles
            )
            ->setPassword(
                'hash-test-redirection'
            )
            ->setActif(true);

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

    private function verifierRedirection(
        Utilisateur $utilisateur,
        string $destination
    ): void {
        $this->client->loginUser(
            $utilisateur,
            'main'
        );

        $this->client->request(
            'GET',
            '/apres-connexion'
        );

        self::assertResponseRedirects(
            $destination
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
}