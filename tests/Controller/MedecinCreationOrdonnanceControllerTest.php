<?php

namespace App\Tests\Controller;

use App\Entity\Ordonnance;
use App\Entity\Prescription;
use App\Service\OrdonnancePdfGenerator;
use App\Service\QrCodeGenerator;
use App\Tests\Factory\OrdonnanceTestDataFactory;
use App\Tests\Support\DatabaseTestHelper;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Twig\Environment;


final class MedecinCreationOrdonnanceControllerTest extends WebTestCase
{
    private KernelBrowser $client;

    private EntityManagerInterface $entityManager;

    private OrdonnanceTestDataFactory $dataFactory;

    private OrdonnancePdfGenerator $pdfGenerator;

    private QrCodeGenerator $qrCodeGenerator;

    private ?string $fichierPdfCree = null;

    private ?string $cheminQrCree = null;

    protected function setUp(): void
    {
        $this->client = static::createClient();

        /*
         * La conservation du noyau permet de contrôler
         * les entités après la soumission du formulaire.
         */
        $this->client->disableReboot();

        $container = static::getContainer();

        $this->entityManager = $container->get(
            EntityManagerInterface::class
        );

        $this->pdfGenerator = $container->get(
            OrdonnancePdfGenerator::class
        );

        $this->qrCodeGenerator = $container->get(
            QrCodeGenerator::class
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

        if ($this->cheminQrCree !== null) {
            $this->qrCodeGenerator->supprimer(
                $this->cheminQrCree
            );

            $this->cheminQrCree = null;
        }

        if ($this->entityManager->isOpen()) {
            $this->entityManager->clear();
            $this->entityManager->close();
        }

        parent::tearDown();
    }

    public function testSecondMedecinAutoriseCreeSaPropreOrdonnance(): void
    {
        $donnees = $this->dataFactory->creer(
            autoriserSecondMedecin: true
        );

        $patient = $donnees['patient'];
        $secondMedecin = $donnees['secondMedecin'];
        $ordonnanceInitiale = $donnees['ordonnance'];
        $utilisateurSecondMedecin =
            $donnees['utilisateurSecondMedecin'];

        $idPatient = $this->idObligatoire(
            $patient->getIdPatient()
        );

        $idOrdonnanceInitiale = $this->idObligatoire(
            $ordonnanceInitiale->getIdOrdonnance()
        );

        $repositoryOrdonnance = $this->entityManager
            ->getRepository(Ordonnance::class);

        $repositoryPrescription = $this->entityManager
            ->getRepository(Prescription::class);

        $nombreOrdonnancesAvant = $repositoryOrdonnance
            ->count([]);

        $nombrePrescriptionsAvant = $repositoryPrescription
            ->count([]);

        $this->client->loginUser(
            $utilisateurSecondMedecin,
            'main'
        );

        /*
         * Ouverture du formulaire réel de création.
         */
        $crawler = $this->client->request(
            'GET',
            $this->urlCreation(
                $idPatient
            )
        );

        self::assertResponseIsSuccessful();

        self::assertSelectorTextContains(
            'body',
            (string) $patient->getNom()
        );

        self::assertSelectorTextContains(
            'body',
            (string) $patient->getPrenom()
        );

        self::assertSelectorTextContains(
            'body',
            (string) $secondMedecin->getNom()
        );

        self::assertSelectorExists(
            'form'
        );

        /*
         * Le formulaire rendu contient automatiquement
         * le véritable jeton CSRF Symfony.
         */
        $formulaire = $crawler
            ->filter('form')
            ->form([
                'ordonnance[diagnostic]' =>
                'Diagnostic de création CA-22',
                'ordonnance[dateExpiration]' => (new \DateTimeImmutable('+45 days'))
                    ->format('Y-m-d'),
                'ordonnance[prescription][nomMedicament]' =>
                'Médicament CA-22',
                'ordonnance[prescription][dosage]' =>
                '250 mg',
                'ordonnance[prescription][posologie]' =>
                'Une prise le matin',
                'ordonnance[prescription][dureeTraitement]' =>
                '7 jours',
                'ordonnance[prescription][quantite]' =>
                '14',
                'ordonnance[prescription][instruction]' =>
                'À prendre après le repas',
            ]);

        self::assertSame(
            'POST',
            strtoupper(
                $formulaire->getMethod()
            )
        );

        self::assertNotSame(
            '',
            (string) $formulaire['ordonnance[_token]']
                ->getValue()
        );

        $this->client->submit(
            $formulaire
        );

        /*
         * Le contrôleur redirige vers le dashboard avec
         * l’adresse e-mail du patient comme recherche.
         */
        self::assertResponseRedirects();

        $localisation = $this->client
            ->getResponse()
            ->headers
            ->get('Location');

        self::assertNotNull(
            $localisation
        );

        self::assertStringContainsString(
            '/medecin/dashboard',
            $localisation
        );

        self::assertStringContainsString(
            'recherche=',
            $localisation
        );

        /*
         * Les données sont rechargées depuis Doctrine afin
         * de contrôler l’enregistrement réellement effectué.
         */
        $this->entityManager->clear();

        self::assertSame(
            $nombreOrdonnancesAvant + 1,
            $repositoryOrdonnance->count([])
        );

        self::assertSame(
            $nombrePrescriptionsAvant + 1,
            $repositoryPrescription->count([])
        );

        $ordonnanceCreee = $repositoryOrdonnance->findOneBy(
            [
                'medecin' => $secondMedecin,
                'patient' => $patient,
            ],
            [
                'idOrdonnance' => 'DESC',
            ]
        );

        self::assertInstanceOf(
            Ordonnance::class,
            $ordonnanceCreee
        );

        $idOrdonnanceCreee = $this->idObligatoire(
            $ordonnanceCreee->getIdOrdonnance()
        );

        self::assertNotSame(
            $idOrdonnanceInitiale,
            $idOrdonnanceCreee
        );

        self::assertSame(
            'Diagnostic de création CA-22',
            $ordonnanceCreee->getDiagnostic()
        );

        self::assertSame(
            'ACTIVE',
            $ordonnanceCreee->getStatut()
        );

        self::assertSame(
            $idPatient,
            $ordonnanceCreee
                ->getPatient()
                ?->getIdPatient()
        );

        self::assertSame(
            $secondMedecin->getIdMedecin(),
            $ordonnanceCreee
                ->getMedecin()
                ?->getIdMedecin()
        );

        /*
         * L’ordonnance initiale reste attribuée au premier
         * médecin et n’est pas transformée par la création.
         */
        $ordonnanceInitialeRechargee =
            $repositoryOrdonnance->find(
                $idOrdonnanceInitiale
            );

        self::assertInstanceOf(
            Ordonnance::class,
            $ordonnanceInitialeRechargee
        );

        self::assertSame(
            $donnees['medecinPrescripteur']
                ->getIdMedecin(),
            $ordonnanceInitialeRechargee
                ->getMedecin()
                ?->getIdMedecin()
        );

        /*
         * Une seule prescription doit appartenir à la
         * nouvelle ordonnance.
         */
        $prescriptions = $repositoryPrescription->findBy([
            'ordonnance' => $ordonnanceCreee,
        ]);

        self::assertCount(
            1,
            $prescriptions
        );

        $prescription = $prescriptions[0];

        self::assertInstanceOf(
            Prescription::class,
            $prescription
        );

        self::assertSame(
            'Médicament CA-22',
            $prescription->getNomMedicament()
        );

        self::assertSame(
            '250 mg',
            $prescription->getDosage()
        );

        self::assertSame(
            'Une prise le matin',
            $prescription->getPosologie()
        );

        self::assertSame(
            '7 jours',
            $prescription->getDureeTraitement()
        );

        self::assertSame(
            14,
            $prescription->getQuantite()
        );

        self::assertSame(
            'À prendre après le repas',
            $prescription->getInstruction()
        );

        /*
         * Contrôle du PDF privé généré.
         */
        $fichierPdf = $ordonnanceCreee->getFichierPDF();

        self::assertNotNull(
            $fichierPdf
        );

        self::assertNotSame(
            '',
            trim($fichierPdf)
        );

        $this->fichierPdfCree = $fichierPdf;

        self::assertTrue(
            $this->pdfGenerator->existe(
                $fichierPdf
            )
        );

        /*
         * Le champ qrCode contient l’identifiant commun.
         * Le contrôleur produit le fichier public
         * ordonnance-{identifiant}.png.
         */
        $identifiantQr = $ordonnanceCreee->getQrCode();

        self::assertNotNull(
            $identifiantQr
        );

        self::assertNotSame(
            '',
            trim($identifiantQr)
        );

        self::assertMatchesRegularExpression(
            '/^[a-f0-9]{32}$/',
            $identifiantQr
        );

        $this->cheminQrCree = sprintf(
            '/uploads/qrcodes/ordonnance-%s.png',
            $identifiantQr
        );

        $cheminQrAbsolu = sprintf(
            '%s/public%s',
            static::getContainer()->getParameter(
                'kernel.project_dir'
            ),
            $this->cheminQrCree
        );

        self::assertFileExists(
            $cheminQrAbsolu
        );

        /*
         * Le PDF généré doit contenir au moins une image.
         * Dans ce parcours, cette image correspond au QR Code
         * préparé avant la génération du document.
         */
        $cheminPdfAbsolu = $this->pdfGenerator
            ->obtenirCheminAbsolu(
                $fichierPdf
            );

        self::assertFileExists(
            $cheminPdfAbsolu
        );

        $contenuPdf = file_get_contents(
            $cheminPdfAbsolu
        );

        self::assertNotFalse(
            $contenuPdf
        );

        self::assertStringContainsString(
            '/Subtype /Image',
            $contenuPdf,
            'Le PDF doit contenir l’image du QR Code.'
        );

        /*
         * Protection finale contre une exécution dans
         * la base de développement.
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

    public function testTemplatePdfAfficheIdentiteEtValidationDuMedecinPrescripteur(): void
    {
        $donnees = $this->dataFactory->creer(
            autoriserSecondMedecin: true
        );

        $ordonnance =
            $donnees['ordonnance'];

        $prescription =
            $donnees['prescription'];

        $medecinPrescripteur =
            $donnees['medecinPrescripteur'];

        $secondMedecin =
            $donnees['secondMedecin'];

        $dateGeneration = new \DateTimeImmutable(
            '2026-12-10 15:30:45',
            new \DateTimeZone(
                'Europe/Paris'
            )
        );

        $twig = static::getContainer()->get(
            Environment::class
        );

        self::assertInstanceOf(
            Environment::class,
            $twig
        );

        /*
         * Le template est contrôlé avant sa conversion
         * binaire par Dompdf. Cela permet de vérifier
         * précisément les informations professionnelles
         * transmises au document.
         */
        $html = $twig->render(
            'pdf/ordonnance.html.twig',
            [
                'ordonnance' => $ordonnance,
                'prescription' => $prescription,
                'qrCodeDataUri' => null,
                'dateGeneration' => $dateGeneration,
            ]
        );

        /*
         * Le document doit identifier le médecin ayant
         * réellement créé l’ordonnance.
         */
        self::assertStringContainsString(
            $medecinPrescripteur->getNomComplet(),
            $html
        );

        self::assertStringContainsString(
            (string) $medecinPrescripteur
                ->getSpecialite(),
            $html
        );

        self::assertStringContainsString(
            (string) $medecinPrescripteur
                ->getNumeroOrdre(),
            $html
        );

        self::assertStringContainsString(
            (string) $medecinPrescripteur
                ->getTelephone(),
            $html
        );

        /*
         * La validation doit afficher la date transmise
         * au template et la mention OrdonnLink attendue.
         */
        self::assertStringContainsString(
            '10/12/2026 à 15:30:45',
            $html
        );

        self::assertStringContainsString(
            'Signé électroniquement par OrdonnLink',
            $html
        );

        self::assertStringContainsString(
            'Validation du médecin prescripteur',
            $html
        );

        self::assertStringContainsString(
            'ne constitue pas une signature électronique qualifiée',
            $html
        );

        /*
         * Les informations professionnelles d’un autre
         * médecin ne doivent pas apparaître dans le PDF.
         */
        self::assertStringNotContainsString(
            (string) $secondMedecin
                ->getNumeroOrdre(),
            $html
        );

        self::assertStringNotContainsString(
            $secondMedecin->getNomComplet(),
            $html
        );

        /*
         * Les données médicales attendues restent présentes
         * dans le document destiné aux utilisateurs autorisés.
         */
        self::assertStringContainsString(
            (string) $ordonnance->getDiagnostic(),
            $html
        );

        self::assertStringContainsString(
            (string) $prescription
                ->getNomMedicament(),
            $html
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

    private function urlCreation(
        int $idPatient
    ): string {
        return sprintf(
            '/medecin/ordonnances/nouvelle/patient/%d',
            $idPatient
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
