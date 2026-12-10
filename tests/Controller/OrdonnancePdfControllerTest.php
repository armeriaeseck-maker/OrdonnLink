<?php

namespace App\Tests\Controller;

use App\Service\OrdonnancePdfGenerator;
use App\Tests\Factory\OrdonnanceTestDataFactory;
use App\Tests\Support\DatabaseTestHelper;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class OrdonnancePdfControllerTest extends WebTestCase
{
    private KernelBrowser $client;

    private EntityManagerInterface $entityManager;

    private OrdonnancePdfGenerator $pdfGenerator;

    private OrdonnanceTestDataFactory $dataFactory;

    private ?string $fichierPdfCree = null;

    protected function setUp(): void
    {
        $this->client = static::createClient();

        $this->client->disableReboot();

        $container = static::getContainer();

        $this->entityManager = $container->get(
            EntityManagerInterface::class
        );

        $this->pdfGenerator = $container->get(
            OrdonnancePdfGenerator::class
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
        if ($this->fichierPdfCree !== null) {
            $this->pdfGenerator->supprimer(
                $this->fichierPdfCree
            );
        }

        if ($this->entityManager->isOpen()) {
            $this->entityManager->clear();
            $this->entityManager->close();
        }

        parent::tearDown();
    }

    public function testPatientTelechargePdfEtActionEstJournalisee(): void
    {
        $donnees = $this->dataFactory->creer();

        $ordonnance = $donnees['ordonnance'];
        $prescription = $donnees['prescription'];
        $utilisateur = $donnees['utilisateurPatient'];

        $nomPdf = $ordonnance->getFichierPDF();

        if ($nomPdf === null || trim($nomPdf) === '') {
            self::fail(
                'Le nom du PDF de test est obligatoire.'
            );
        }

        $this->fichierPdfCree = $this->pdfGenerator->generer(
            $ordonnance,
            $prescription,
            $nomPdf
        );

        self::assertTrue(
            $this->pdfGenerator->existe(
                $this->fichierPdfCree
            )
        );

        $connection = $this->entityManager
            ->getConnection();

        $nombreAvant = (int) $connection->fetchOne(
            "SELECT COUNT(*) FROM journal_activite
             WHERE action = 'TELECHARGEMENT_PDF_ORDONNANCE'"
        );

        $this->client->loginUser(
            $utilisateur,
            'main'
        );

        $this->client->request(
            'GET',
            sprintf(
                '/ordonnances/%d/pdf/telecharger',
                $this->idObligatoire(
                    $ordonnance->getIdOrdonnance()
                )
            )
        );

        self::assertResponseIsSuccessful();

        $reponse = $this->client->getResponse();

        self::assertInstanceOf(
            BinaryFileResponse::class,
            $reponse
        );

        self::assertResponseHeaderSame(
            'Content-Type',
            'application/pdf'
        );

        $disposition = $reponse
            ->headers
            ->get('Content-Disposition');

        self::assertNotNull($disposition);

        self::assertStringContainsString(
            'attachment',
            $disposition
        );

        self::assertStringContainsString(
            sprintf(
                'ordonnance-%d.pdf',
                $this->idObligatoire(
                    $ordonnance->getIdOrdonnance()
                )
            ),
            $disposition
        );

        $nombreApres = (int) $connection->fetchOne(
            "SELECT COUNT(*) FROM journal_activite
             WHERE action = 'TELECHARGEMENT_PDF_ORDONNANCE'"
        );

        self::assertSame(
            $nombreAvant + 1,
            $nombreApres
        );

        $journal = $connection->fetchAssociative(
            "SELECT action, fk_Utilisateur, fk_Patient, fk_Ordonnance
             FROM journal_activite
             WHERE action = 'TELECHARGEMENT_PDF_ORDONNANCE'
             ORDER BY dateAction DESC
             LIMIT 1"
        );

        self::assertIsArray($journal);

        self::assertSame(
            'TELECHARGEMENT_PDF_ORDONNANCE',
            $journal['action']
        );

        self::assertSame(
            (string) $utilisateur->getIdUtilisateur(),
            (string) $journal['fk_Utilisateur']
        );

        self::assertSame(
            (string) $donnees['patient']->getIdPatient(),
            (string) $journal['fk_Patient']
        );

        self::assertSame(
            (string) $ordonnance->getIdOrdonnance(),
            (string) $journal['fk_Ordonnance']
        );
    }

    private function idObligatoire(?int $id): int
    {
        if ($id === null) {
            throw new \LogicException(
                'L’entité de test doit être enregistrée.'
            );
        }

        return $id;
    }
}