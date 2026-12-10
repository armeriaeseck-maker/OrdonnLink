<?php

namespace App\Tests\Controller;

use App\Service\OrdonnancePdfGenerator;
use App\Tests\Factory\OrdonnanceTestDataFactory;
use App\Tests\Support\DatabaseTestHelper;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class OrdonnancePdfMedecinControllerTest extends WebTestCase
{
    private const ACTION_TELECHARGEMENT =
        'TELECHARGEMENT_PDF_ORDONNANCE';

    private KernelBrowser $client;

    private EntityManagerInterface $entityManager;

    private OrdonnancePdfGenerator $pdfGenerator;

    private OrdonnanceTestDataFactory $dataFactory;

    private ?string $fichierPdfCree = null;

    protected function setUp(): void
    {
        $this->client = static::createClient();

        /*
         * Le même conteneur reste disponible après la requête.
         * Le test peut ainsi contrôler les journaux en base.
         */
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

            $this->fichierPdfCree = null;
        }

        if ($this->entityManager->isOpen()) {
            $this->entityManager->clear();
            $this->entityManager->close();
        }

        parent::tearDown();
    }

    public function testSecondMedecinAutoriseTelechargePdfEtJournalise(): void
    {
        $donnees = $this->dataFactory->creer(
            autoriserSecondMedecin: true
        );

        $ordonnance = $donnees['ordonnance'];
        $prescription = $donnees['prescription'];
        $utilisateur = $donnees[
            'utilisateurSecondMedecin'
        ];

        $nomPdf = $ordonnance->getFichierPDF();

        if (
            $nomPdf === null
            || trim($nomPdf) === ''
        ) {
            self::fail(
                'Le nom du PDF de test est obligatoire.'
            );
        }

        /*
         * Création d’un véritable PDF dans le stockage privé.
         */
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

        $nombreAvant = $this->compterTelechargements();

        $this->client->loginUser(
            $utilisateur,
            'main'
        );

        $this->client->request(
            'GET',
            $this->urlTelechargement(
                $ordonnance->getIdOrdonnance()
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

        /*
         * Symfony peut réordonner ou compléter Cache-Control.
         * On vérifie donc les directives plutôt que la chaîne
         * complète dans un ordre déterminé.
         */
        $cacheControl = $reponse
            ->headers
            ->get('Cache-Control');

        self::assertNotNull(
            $cacheControl
        );

        self::assertStringContainsString(
            'private',
            $cacheControl
        );

        self::assertStringContainsString(
            'no-store',
            $cacheControl
        );

        self::assertStringContainsString(
            'max-age=0',
            $cacheControl
        );

        self::assertResponseHeaderSame(
            'Pragma',
            'no-cache'
        );

        $this->verifierDispositionTelechargement(
            $reponse,
            $ordonnance->getIdOrdonnance()
        );

        self::assertSame(
            $nombreAvant + 1,
            $this->compterTelechargements()
        );

        $journal = $this->dernierJournalTelechargement();

        self::assertSame(
            self::ACTION_TELECHARGEMENT,
            $journal['action']
        );

        self::assertSame(
            (string) $utilisateur
                ->getIdUtilisateur(),
            (string) $journal['fk_Utilisateur']
        );

        self::assertSame(
            (string) $donnees['patient']
                ->getIdPatient(),
            (string) $journal['fk_Patient']
        );

        self::assertSame(
            (string) $ordonnance
                ->getIdOrdonnance(),
            (string) $journal['fk_Ordonnance']
        );

        /*
         * Contrôle supplémentaire de l’isolation du test.
         */
        self::assertSame(
            'ordonnlink_test',
            (string) $connection->fetchOne(
                'SELECT DATABASE()'
            )
        );
    }

    private function compterTelechargements(): int
    {
        return (int) $this->entityManager
            ->getConnection()
            ->fetchOne(
                <<<'SQL'
                    SELECT COUNT(*)
                    FROM journal_activite
                    WHERE action =
                        'TELECHARGEMENT_PDF_ORDONNANCE'
                SQL
            );
    }

    /**
     * @return array{
     *     action: string,
     *     fk_Utilisateur: int|string,
     *     fk_Patient: int|string,
     *     fk_Ordonnance: int|string
     * }
     */
    private function dernierJournalTelechargement(): array
    {
        $journal = $this->entityManager
            ->getConnection()
            ->fetchAssociative(
                <<<'SQL'
                    SELECT
                        action,
                        fk_Utilisateur,
                        fk_Patient,
                        fk_Ordonnance
                    FROM journal_activite
                    WHERE action =
                        'TELECHARGEMENT_PDF_ORDONNANCE'
                    ORDER BY dateAction DESC
                    LIMIT 1
                SQL
            );

        if (!is_array($journal)) {
            self::fail(
                'Le journal du téléchargement est introuvable.'
            );
        }

        return $journal;
    }

    private function verifierDispositionTelechargement(
        BinaryFileResponse $reponse,
        ?int $idOrdonnance
    ): void {
        $disposition = $reponse
            ->headers
            ->get('Content-Disposition');

        self::assertNotNull(
            $disposition
        );

        self::assertStringContainsString(
            'attachment',
            $disposition
        );

        self::assertStringContainsString(
            sprintf(
                'ordonnance-%d.pdf',
                $this->idObligatoire(
                    $idOrdonnance
                )
            ),
            $disposition
        );
    }

    private function urlTelechargement(
        ?int $idOrdonnance
    ): string {
        return sprintf(
            '/ordonnances/%d/pdf/telecharger',
            $this->idObligatoire(
                $idOrdonnance
            )
        );
    }

    private function idObligatoire(
        ?int $id
    ): int {
        if ($id === null) {
            throw new \LogicException(
                'L’entité de test doit être enregistrée.'
            );
        }

        return $id;
    }
}