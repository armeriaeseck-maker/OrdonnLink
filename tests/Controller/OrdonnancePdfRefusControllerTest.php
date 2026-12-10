<?php

namespace App\Tests\Controller;

use App\Service\OrdonnancePdfGenerator;
use App\Tests\Factory\OrdonnanceTestDataFactory;
use App\Tests\Support\DatabaseTestHelper;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class OrdonnancePdfRefusControllerTest extends WebTestCase
{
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

    public function testSecondMedecinSansAutorisationNeTelechargePas(): void
    {
        /*
         * La prise en charge du second médecin est créée,
         * mais son autorisation reste non confirmée.
         */
        $donnees = $this->dataFactory->creer();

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
         * Un véritable PDF est créé dans le stockage privé.
         * Le refus doit donc provenir des droits, et non
         * de l’absence du fichier.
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

        self::assertResponseStatusCodeSame(
            403
        );

        /*
         * Une tentative refusée ne doit pas être enregistrée
         * comme un téléchargement réussi.
         */
        self::assertSame(
            $nombreAvant,
            $this->compterTelechargements()
        );

        /*
         * Le refus d’accès ne doit pas supprimer le PDF privé.
         * Le fichier sera ensuite nettoyé par tearDown().
         */
        self::assertNotNull(
            $this->fichierPdfCree
        );

        self::assertTrue(
            $this->pdfGenerator->existe(
                $this->fichierPdfCree
            )
        );

        /*
         * Contrôle supplémentaire de l’isolation du test.
         */
        self::assertSame(
            'ordonnlink_test',
            (string) $this->entityManager
                ->getConnection()
                ->fetchOne(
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