<?php

namespace App\Tests\Controller;

use App\Tests\Factory\OrdonnanceTestDataFactory;
use App\Tests\Support\DatabaseTestHelper;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class PharmacienDashboardControllerTest extends WebTestCase
{
    private KernelBrowser $client;

    private EntityManagerInterface $entityManager;

    private OrdonnanceTestDataFactory $dataFactory;

    protected function setUp(): void
    {
        $this->client = static::createClient();

        $this->client->disableReboot();

        $container = static::getContainer();

        $this->entityManager = $container->get(
            EntityManagerInterface::class
        );

        DatabaseTestHelper::reconstruireSchema(
            $this->entityManager
        );

        $this->dataFactory = new OrdonnanceTestDataFactory(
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

    public function testUtilisateurPharmacienExiste(): void
    {
        $donnees = $this->dataFactory->creer();

        self::assertArrayHasKey(
            'utilisateurPharmacien',
            $donnees
        );

        self::assertArrayHasKey(
            'pharmacien',
            $donnees
        );

        $utilisateurPharmacien =
            $donnees['utilisateurPharmacien'];

        self::assertContains(
            'ROLE_PHARMACIEN',
            $utilisateurPharmacien->getRoles()
        );
    }

    public function testPharmacienPeutAfficherSonDashboard(): void
    {
        $donnees = $this->dataFactory->creer();

        $utilisateurPharmacien =
            $donnees['utilisateurPharmacien'];

        $this->client->loginUser(
            $utilisateurPharmacien,
            'main'
        );

        $this->client->request(
            'GET',
            '/pharmacien/dashboard'
        );

        self::assertResponseIsSuccessful();

        self::assertSelectorTextContains(
            'body',
            'Tableau de bord pharmacien'
        );

        self::assertSelectorTextContains(
            'body',
            (string) $utilisateurPharmacien
                ->getUserIdentifier()
        );
    }
    public function testPharmacienPeutConsulterUneOrdonnanceActive(): void
    {
        $donnees = $this->dataFactory->creer();

        $utilisateurPharmacien =
            $donnees['utilisateurPharmacien'];

        $ordonnance =
            $donnees['ordonnance'];

        $this->client->loginUser(
            $utilisateurPharmacien,
            'main'
        );

        $this->client->request(
            'GET',
            sprintf(
                '/ordonnances/%d',
                $ordonnance->getIdOrdonnance()
            )
        );

        self::assertResponseIsSuccessful();

        self::assertSelectorTextContains(
            'body',
            'Ordonnance n°'
        );

        self::assertSelectorTextContains(
            'body',
            'Prescriptions'
        );

        self::assertSelectorTextContains(
            'body',
            'Médicament fictif'
        );
    }
}
