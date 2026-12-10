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

        $idOrdonnance =
            $ordonnance->getIdOrdonnance();

        if ($idOrdonnance === null) {
            self::fail(
                'L’ordonnance de test doit être enregistrée.'
            );
        }

        $this->client->loginUser(
            $utilisateurPharmacien,
            'main'
        );

        $this->client->request(
            'GET',
            sprintf(
                '/ordonnances/%d',
                $idOrdonnance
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

    public function testPharmacienPeutCreerUneDelivrance(): void
    {
        $donnees = $this->dataFactory->creer();

        $utilisateurPharmacien =
            $donnees['utilisateurPharmacien'];

        $pharmacien =
            $donnees['pharmacien'];

        $ordonnance =
            $donnees['ordonnance'];

        $idOrdonnance =
            $ordonnance->getIdOrdonnance();

        $idPharmacien =
            $pharmacien->getIdPharmacien();

        if (
            $idOrdonnance === null
            || $idPharmacien === null
        ) {
            self::fail(
                'Les données de test doivent être enregistrées.'
            );
        }

        $this->client->loginUser(
            $utilisateurPharmacien,
            'main'
        );

        /*
         * La consultation doit proposer au pharmacien
         * un formulaire de délivrance protégé par CSRF.
         */
        $crawler = $this->client->request(
            'GET',
            sprintf(
                '/ordonnances/%d',
                $idOrdonnance
            )
        );

        self::assertResponseIsSuccessful();

        $urlDelivrance = sprintf(
            '/pharmacien/ordonnances/%d/delivrer',
            $idOrdonnance
        );

        $formulaires = $crawler->filter(
            sprintf(
                'form[action="%s"]',
                $urlDelivrance
            )
        );

        /*
         * Donne un échec lisible tant que le formulaire
         * de délivrance n’est pas encore implémenté.
         */
        self::assertCount(
            1,
            $formulaires,
            'Le formulaire de délivrance doit être affiché.'
        );

        $formulaire = $formulaires->form();

        self::assertSame(
            'POST',
            strtoupper(
                $formulaire->getMethod()
            )
        );

        self::assertNotSame(
            '',
            (string) $formulaire['_token']
                ->getValue()
        );

        $this->client->submit(
            $formulaire
        );

        /*
         * Après la délivrance, l’ordonnance n’est plus
         * consultable par le pharmacien. Le contrôleur
         * redirige donc vers son tableau de bord.
         */
        self::assertResponseRedirects(
            '/pharmacien/dashboard'
        );

        $connection = $this->entityManager
            ->getConnection();

        $delivrance = $connection->fetchAssociative(
            <<<'SQL'
                SELECT
                    statut,
                    commentaire,
                    fk_Pharmacien,
                    fk_Ordonnance
                FROM delivrance
                WHERE fk_Ordonnance = :ordonnance
                LIMIT 1
            SQL,
            [
                'ordonnance' => $idOrdonnance,
            ]
        );

        self::assertIsArray(
            $delivrance
        );

        self::assertSame(
            'DELIVREE',
            (string) $delivrance['statut']
        );

        self::assertSame(
            (string) $idPharmacien,
            (string) $delivrance['fk_Pharmacien']
        );

        self::assertSame(
            (string) $idOrdonnance,
            (string) $delivrance['fk_Ordonnance']
        );

        $statutOrdonnance = $connection->fetchOne(
            <<<'SQL'
                SELECT statut
                FROM ordonnance
                WHERE idOrdonnance = :ordonnance
            SQL,
            [
                'ordonnance' => $idOrdonnance,
            ]
        );

        self::assertSame(
            'DELIVREE',
            (string) $statutOrdonnance
        );

        $nombreDelivrances = (int) $connection->fetchOne(
            <<<'SQL'
                SELECT COUNT(*)
                FROM delivrance
                WHERE fk_Ordonnance = :ordonnance
            SQL,
            [
                'ordonnance' => $idOrdonnance,
            ]
        );

        self::assertSame(
            1,
            $nombreDelivrances
        );

        /*
         * Protection contre toute exécution accidentelle
         * dans la base de développement.
         */
        self::assertSame(
            'ordonnlink_test',
            (string) $connection->fetchOne(
                'SELECT DATABASE()'
            )
        );
    }
    public function testPharmacienNePeutPasDelivrerDeuxFoisLaMemeOrdonnance(): void
    {
        $donnees = $this->dataFactory->creer();

        $utilisateurPharmacien =
            $donnees['utilisateurPharmacien'];

        $ordonnance =
            $donnees['ordonnance'];

        $idOrdonnance =
            $ordonnance->getIdOrdonnance();

        if ($idOrdonnance === null) {
            self::fail(
                'L’ordonnance de test doit être enregistrée.'
            );
        }

        $this->client->loginUser(
            $utilisateurPharmacien,
            'main'
        );

        $urlConsultation = sprintf(
            '/ordonnances/%d',
            $idOrdonnance
        );

        $urlDelivrance = sprintf(
            '/pharmacien/ordonnances/%d/delivrer',
            $idOrdonnance
        );

        $crawler = $this->client->request(
            'GET',
            $urlConsultation
        );

        self::assertResponseIsSuccessful();

        $formulaires = $crawler->filter(
            sprintf(
                'form[action="%s"]',
                $urlDelivrance
            )
        );

        self::assertCount(
            1,
            $formulaires
        );

        $formulaire = $formulaires->form();

        $jetonCsrf = (string) $formulaire['_token']
            ->getValue();

        self::assertNotSame(
            '',
            $jetonCsrf
        );

        /*
     * Première délivrance autorisée.
     */
        $this->client->submit(
            $formulaire
        );

        self::assertResponseRedirects(
            '/pharmacien/dashboard'
        );

        /*
     * Deuxième tentative avec le même pharmacien,
     * la même ordonnance et un jeton CSRF valide.
     *
     * L’ordonnance étant désormais DELIVREE,
     * le voter doit refuser la nouvelle opération.
     */
        $this->client->request(
            'POST',
            $urlDelivrance,
            [
                '_token' => $jetonCsrf,
            ]
        );

        self::assertResponseStatusCodeSame(
            403
        );

        $connection = $this->entityManager
            ->getConnection();

        $nombreDelivrances = (int) $connection->fetchOne(
            <<<'SQL'
            SELECT COUNT(*)
            FROM delivrance
            WHERE fk_Ordonnance = :ordonnance
        SQL,
            [
                'ordonnance' => $idOrdonnance,
            ]
        );

        self::assertSame(
            1,
            $nombreDelivrances
        );

        $statutOrdonnance = $connection->fetchOne(
            <<<'SQL'
            SELECT statut
            FROM ordonnance
            WHERE idOrdonnance = :ordonnance
        SQL,
            [
                'ordonnance' => $idOrdonnance,
            ]
        );

        self::assertSame(
            'DELIVREE',
            (string) $statutOrdonnance
        );

        self::assertSame(
            'ordonnlink_test',
            (string) $connection->fetchOne(
                'SELECT DATABASE()'
            )
        );
    }
}
