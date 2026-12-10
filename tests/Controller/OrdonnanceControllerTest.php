<?php

namespace App\Tests\Controller;

use App\Tests\Factory\OrdonnanceTestDataFactory;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class OrdonnanceControllerTest extends WebTestCase
{
    private KernelBrowser $client;

    private EntityManagerInterface $entityManager;

    private OrdonnanceTestDataFactory $dataFactory;

    protected function setUp(): void
    {
        $this->client = static::createClient();

        $container = static::getContainer();

        $this->entityManager = $container->get(
            EntityManagerInterface::class
        );

        $this->entityManager
            ->getConfiguration()
            ->setUseSchemaEditorApi(true);

        $connection = $this->entityManager
            ->getConnection();

        /*
         * Protection obligatoire : les tests destructifs
         * doivent uniquement s’exécuter dans ordonnlink_test.
         */
        $baseCourante = $connection
            ->executeQuery(
                'SELECT DATABASE()'
            )
            ->fetchOne();

        if ($baseCourante !== 'ordonnlink_test') {
            throw new \RuntimeException(
                sprintf(
                    'Base de test incorrecte : %s.',
                    (string) $baseCourante
                )
            );
        }

        /*
         * Suppression de toutes les tables de la base test.
         */
        $connection->executeStatement(
            'SET FOREIGN_KEY_CHECKS = 0'
        );

        try {
            $tables = $connection
                ->executeQuery('SHOW TABLES')
                ->fetchFirstColumn();

            foreach ($tables as $table) {
                if (!is_string($table)) {
                    continue;
                }

                $nomTableSecurise = str_replace(
                    '`',
                    '``',
                    $table
                );

                $connection->executeStatement(
                    sprintf(
                        'DROP TABLE IF EXISTS `%s`',
                        $nomTableSecurise
                    )
                );
            }
        } finally {
            $connection->executeStatement(
                'SET FOREIGN_KEY_CHECKS = 1'
            );
        }

        /*
         * Reconstruction du schéma depuis le mapping actuel.
         */
        $schemaTool = new SchemaTool(
            $this->entityManager
        );

        $metadata = $this->entityManager
            ->getMetadataFactory()
            ->getAllMetadata();

        $schemaTool->createSchema(
            $metadata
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

    public function testPrescripteurPeutConsulterOrdonnance(): void
    {
        $donnees = $this->dataFactory->creer();

        $this->client->loginUser(
            $donnees['utilisateurPrescripteur'],
            'main'
        );

        $this->client->request(
            'GET',
            $this->urlConsultation(
                $donnees['ordonnance']->getIdOrdonnance()
            )
        );

        self::assertResponseIsSuccessful();

        self::assertSelectorTextContains(
            'h1',
            'Ordonnance'
        );

        self::assertSelectorTextContains(
            'body',
            'Diagnostic fictif de test'
        );

        self::assertSelectorTextContains(
            'body',
            'Médicament fictif'
        );

        self::assertSelectorTextContains(
            'body',
            'Modification autorisée'
        );
    }

    public function testPatientProprietairePeutConsulterOrdonnance(): void
    {
        $donnees = $this->dataFactory->creer();

        $this->client->loginUser(
            $donnees['utilisateurPatient'],
            'main'
        );

        $this->client->request(
            'GET',
            $this->urlConsultation(
                $donnees['ordonnance']->getIdOrdonnance()
            )
        );

        self::assertResponseIsSuccessful();

        self::assertSelectorTextContains(
            'body',
            'Diagnostic fictif de test'
        );

        self::assertSelectorTextContains(
            'body',
            'Télécharger le PDF'
        );

        self::assertSelectorTextContains(
            'body',
            'Aucune modification n’est autorisée'
        );
    }

    public function testSecondMedecinSansAutorisationEstRefuse(): void
    {
        $donnees = $this->dataFactory->creer();

        $this->client->loginUser(
            $donnees['utilisateurSecondMedecin'],
            'main'
        );

        $this->client->request(
            'GET',
            $this->urlConsultation(
                $donnees['ordonnance']->getIdOrdonnance()
            )
        );

        self::assertResponseStatusCodeSame(
            403
        );
    }

    public function testSecondMedecinAutorisePeutConsulter(): void
    {
        $donnees = $this->dataFactory->creer(
            autoriserSecondMedecin: true
        );

        $this->client->loginUser(
            $donnees['utilisateurSecondMedecin'],
            'main'
        );

        $this->client->request(
            'GET',
            $this->urlConsultation(
                $donnees['ordonnance']->getIdOrdonnance()
            )
        );

        self::assertResponseIsSuccessful();

        self::assertSelectorTextContains(
            'body',
            'Diagnostic fictif de test'
        );

        self::assertSelectorTextContains(
            'body',
            'Télécharger le PDF'
        );

        self::assertSelectorTextContains(
            'body',
            'Aucune modification n’est autorisée'
        );
    }

    public function testSecondMedecinAutoriseNePeutPasModifier(): void
    {
        $donnees = $this->dataFactory->creer(
            autoriserSecondMedecin: true
        );

        $this->client->loginUser(
            $donnees['utilisateurSecondMedecin'],
            'main'
        );

        $this->client->request(
            'GET',
            $this->urlModification(
                $donnees['ordonnance']->getIdOrdonnance()
            )
        );

        self::assertResponseStatusCodeSame(
            403
        );
    }

    private function urlConsultation(
        ?int $idOrdonnance
    ): string {
        if ($idOrdonnance === null) {
            throw new \LogicException(
                'L’ordonnance de test doit être enregistrée.'
            );
        }

        return sprintf(
            '/ordonnances/%d',
            $idOrdonnance
        );
    }

    private function urlModification(
        ?int $idOrdonnance
    ): string {
        if ($idOrdonnance === null) {
            throw new \LogicException(
                'L’ordonnance de test doit être enregistrée.'
            );
        }

        return sprintf(
            '/medecin/ordonnances/%d/modifier',
            $idOrdonnance
        );
    }
}