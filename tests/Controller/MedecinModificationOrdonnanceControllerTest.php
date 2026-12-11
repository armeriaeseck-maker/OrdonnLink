<?php

namespace App\Tests\Controller;

use App\Entity\Ordonnance;
use App\Entity\Prescription;
use App\Service\OrdonnancePdfGenerator;
use App\Tests\Factory\OrdonnanceTestDataFactory;
use App\Tests\Support\DatabaseTestHelper;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class MedecinModificationOrdonnanceControllerTest extends WebTestCase
{
    private const ACTION_MODIFICATION =
        'MODIFICATION_ORDONNANCE';

    private KernelBrowser $client;

    private EntityManagerInterface $entityManager;

    private OrdonnanceTestDataFactory $dataFactory;

    private OrdonnancePdfGenerator $pdfGenerator;

    private ?string $fichierPdfCree = null;

    protected function setUp(): void
    {
        $this->client = static::createClient();

        /*
         * La conservation du noyau permet de contrôler
         * les données après la requête HTTP.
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

    public function testPrescripteurModifieOrdonnanceEtJournalise(): void
    {
        $donnees = $this->dataFactory->creer();

        $utilisateurPrescripteur =
            $donnees['utilisateurPrescripteur'];

        $medecinPrescripteur =
            $donnees['medecinPrescripteur'];

        $patient =
            $donnees['patient'];

        $ordonnance =
            $donnees['ordonnance'];

        $prescription =
            $donnees['prescription'];

        $idUtilisateurPrescripteur =
            $utilisateurPrescripteur->getIdUtilisateur();

        $idMedecinPrescripteur =
            $medecinPrescripteur->getIdMedecin();

        $idPatient =
            $patient->getIdPatient();

        $idOrdonnance =
            $ordonnance->getIdOrdonnance();

        $idPrescription =
            $prescription->getIdPrescription();

        $nomPdf =
            $ordonnance->getFichierPDF();

        if (
            $idUtilisateurPrescripteur === null
            || $idMedecinPrescripteur === null
            || $idPatient === null
            || $idOrdonnance === null
            || $idPrescription === null
            || $nomPdf === null
            || trim($nomPdf) === ''
        ) {
            self::fail(
                'Les données de test doivent être enregistrées.'
            );
        }

        /*
         * La factory enregistre le nom du PDF en base,
         * mais le contrôleur exige également que le fichier
         * existe dans le stockage privé.
         */
        $this->fichierPdfCree = $this->pdfGenerator->generer(
            $ordonnance,
            $prescription,
            $nomPdf
        );

        self::assertSame(
            $nomPdf,
            $this->fichierPdfCree
        );

        self::assertTrue(
            $this->pdfGenerator->existe(
                $nomPdf
            )
        );

        $cheminPdf = $this->pdfGenerator
            ->obtenirCheminAbsolu(
                $nomPdf
            );

        $contenuPdfAvant = file_get_contents(
            $cheminPdf
        );

        self::assertIsString(
            $contenuPdfAvant
        );

        self::assertNotSame(
            '',
            $contenuPdfAvant
        );

        $repositoryOrdonnance = $this->entityManager
            ->getRepository(Ordonnance::class);

        $repositoryPrescription = $this->entityManager
            ->getRepository(Prescription::class);

        $nombreOrdonnancesAvant =
            $repositoryOrdonnance->count([]);

        $nombrePrescriptionsAvant =
            $repositoryPrescription->count([]);

        $connection = $this->entityManager
            ->getConnection();

        $nombreJournauxAvant = (int) $connection->fetchOne(
            <<<'SQL'
                SELECT COUNT(*)
                FROM journal_activite
                WHERE action = :action
                  AND fk_Ordonnance = :ordonnance
            SQL,
            [
                'action' => self::ACTION_MODIFICATION,
                'ordonnance' => $idOrdonnance,
            ]
        );

        $this->client->loginUser(
            $utilisateurPrescripteur,
            'main'
        );

        $urlModification = sprintf(
            '/medecin/ordonnances/%d/modifier',
            $idOrdonnance
        );

        /*
         * Ouverture du formulaire réel de modification.
         */
        $crawler = $this->client->request(
            'GET',
            $urlModification
        );

        self::assertResponseIsSuccessful();

        self::assertSelectorTextContains(
            'h1',
            'Modifier l’ordonnance'
        );

        self::assertSelectorTextContains(
            'body',
            (string) $patient->getNom()
        );

        self::assertSelectorTextContains(
            'body',
            (string) $medecinPrescripteur->getNom()
        );

        $dateExpirationModifiee =
            new \DateTimeImmutable('+60 days');

        $formulaire = $crawler
            ->filter('form')
            ->form([
                'ordonnance[diagnostic]' =>
                    'Diagnostic modifié par le prescripteur',
                'ordonnance[dateExpiration]' =>
                    $dateExpirationModifiee->format('Y-m-d'),
                'ordonnance[prescription][nomMedicament]' =>
                    'Médicament modifié',
                'ordonnance[prescription][dosage]' =>
                    '750 mg',
                'ordonnance[prescription][posologie]' =>
                    'Une prise trois fois par jour',
                'ordonnance[prescription][dureeTraitement]' =>
                    '10 jours',
                'ordonnance[prescription][quantite]' =>
                    '30',
                'ordonnance[prescription][instruction]' =>
                    'À prendre pendant le repas',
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

        self::assertResponseRedirects(
            sprintf(
                '/ordonnances/%d',
                $idOrdonnance
            )
        );

        /*
         * Les données sont rechargées depuis la base.
         */
        $this->entityManager->clear();

        self::assertSame(
            $nombreOrdonnancesAvant,
            $repositoryOrdonnance->count([])
        );

        self::assertSame(
            $nombrePrescriptionsAvant,
            $repositoryPrescription->count([])
        );

        $ordonnanceModifiee =
            $repositoryOrdonnance->find(
                $idOrdonnance
            );

        self::assertInstanceOf(
            Ordonnance::class,
            $ordonnanceModifiee
        );

        self::assertSame(
            'Diagnostic modifié par le prescripteur',
            $ordonnanceModifiee->getDiagnostic()
        );

        self::assertSame(
            'ACTIVE',
            $ordonnanceModifiee->getStatut()
        );

        self::assertSame(
            $dateExpirationModifiee->format('Y-m-d'),
            $ordonnanceModifiee
                ->getDateExpiration()
                ?->format('Y-m-d')
        );

        self::assertSame(
            $idPatient,
            $ordonnanceModifiee
                ->getPatient()
                ?->getIdPatient()
        );

        self::assertSame(
            $idMedecinPrescripteur,
            $ordonnanceModifiee
                ->getMedecin()
                ?->getIdMedecin()
        );

        self::assertSame(
            $nomPdf,
            $ordonnanceModifiee->getFichierPDF()
        );

        /*
         * La prescription existante doit être modifiée,
         * sans création d’une deuxième prescription.
         */
        $prescriptionModifiee =
            $repositoryPrescription->find(
                $idPrescription
            );

        self::assertInstanceOf(
            Prescription::class,
            $prescriptionModifiee
        );

        self::assertSame(
            $idPrescription,
            $prescriptionModifiee->getIdPrescription()
        );

        self::assertSame(
            'Médicament modifié',
            $prescriptionModifiee->getNomMedicament()
        );

        self::assertSame(
            '750 mg',
            $prescriptionModifiee->getDosage()
        );

        self::assertSame(
            'Une prise trois fois par jour',
            $prescriptionModifiee->getPosologie()
        );

        self::assertSame(
            '10 jours',
            $prescriptionModifiee->getDureeTraitement()
        );

        self::assertSame(
            30,
            $prescriptionModifiee->getQuantite()
        );

        self::assertSame(
            'À prendre pendant le repas',
            $prescriptionModifiee->getInstruction()
        );

        self::assertSame(
            $idOrdonnance,
            $prescriptionModifiee
                ->getOrdonnance()
                ?->getIdOrdonnance()
        );

        /*
         * Le PDF doit toujours exister sous le même nom.
         */
        self::assertTrue(
            $this->pdfGenerator->existe(
                $nomPdf
            )
        );

        $contenuPdfApres = file_get_contents(
            $cheminPdf
        );

        self::assertIsString(
            $contenuPdfApres
        );

        self::assertNotSame(
            '',
            $contenuPdfApres
        );

        /*
         * Le PDF régénéré doit être différent du document
         * produit avec les anciennes données.
         */
        self::assertNotSame(
            hash('sha256', $contenuPdfAvant),
            hash('sha256', $contenuPdfApres)
        );

        /*
         * Une modification réussie doit créer exactement
         * un nouveau journal MODIFICATION_ORDONNANCE.
         */
        $nombreJournauxApres = (int) $connection->fetchOne(
            <<<'SQL'
                SELECT COUNT(*)
                FROM journal_activite
                WHERE action = :action
                  AND fk_Ordonnance = :ordonnance
            SQL,
            [
                'action' => self::ACTION_MODIFICATION,
                'ordonnance' => $idOrdonnance,
            ]
        );

        self::assertSame(
            $nombreJournauxAvant + 1,
            $nombreJournauxApres
        );

        $journal = $connection->fetchAssociative(
            <<<'SQL'
                SELECT
                    action,
                    adresseIp,
                    details,
                    fk_Utilisateur,
                    fk_Patient,
                    fk_Ordonnance
                FROM journal_activite
                WHERE action = :action
                  AND fk_Ordonnance = :ordonnance
                ORDER BY dateAction DESC
                LIMIT 1
            SQL,
            [
                'action' => self::ACTION_MODIFICATION,
                'ordonnance' => $idOrdonnance,
            ]
        );

        self::assertIsArray(
            $journal,
            'La modification doit créer un journal d’activité.'
        );

        self::assertSame(
            self::ACTION_MODIFICATION,
            (string) $journal['action']
        );

        self::assertSame(
            (string) $idUtilisateurPrescripteur,
            (string) $journal['fk_Utilisateur']
        );

        self::assertSame(
            (string) $idPatient,
            (string) $journal['fk_Patient']
        );

        self::assertSame(
            (string) $idOrdonnance,
            (string) $journal['fk_Ordonnance']
        );

        self::assertNotSame(
            '',
            trim(
                (string) $journal['adresseIp']
            )
        );

        self::assertNotSame(
            '',
            trim(
                (string) $journal['details']
            )
        );

        self::assertSame(
            'ordonnlink_test',
            (string) $connection->fetchOne(
                'SELECT DATABASE()'
            )
        );
    }
public function testPrescripteurNePeutPasModifierOrdonnanceDelivree(): void
{
    $donnees = $this->dataFactory->creer(
        statutOrdonnance: 'DELIVREE'
    );

    $utilisateurPrescripteur =
        $donnees['utilisateurPrescripteur'];

    $medecinPrescripteur =
        $donnees['medecinPrescripteur'];

    $patient =
        $donnees['patient'];

    $ordonnance =
        $donnees['ordonnance'];

    $prescription =
        $donnees['prescription'];

    $idUtilisateurPrescripteur =
        $utilisateurPrescripteur->getIdUtilisateur();

    $idMedecinPrescripteur =
        $medecinPrescripteur->getIdMedecin();

    $idPatient =
        $patient->getIdPatient();

    $idOrdonnance =
        $ordonnance->getIdOrdonnance();

    $idPrescription =
        $prescription->getIdPrescription();

    $nomPdf =
        $ordonnance->getFichierPDF();

    if (
        $idUtilisateurPrescripteur === null
        || $idMedecinPrescripteur === null
        || $idPatient === null
        || $idOrdonnance === null
        || $idPrescription === null
        || $nomPdf === null
        || trim($nomPdf) === ''
    ) {
        self::fail(
            'Les données de test doivent être enregistrées.'
        );
    }

    /*
     * Un véritable PDF est créé afin de confirmer que
     * le refus provient bien des droits de modification.
     */
    $this->fichierPdfCree = $this->pdfGenerator->generer(
        $ordonnance,
        $prescription,
        $nomPdf
    );

    $cheminPdf = $this->pdfGenerator
        ->obtenirCheminAbsolu(
            $nomPdf
        );

    $contenuPdfAvant = file_get_contents(
        $cheminPdf
    );

    self::assertIsString(
        $contenuPdfAvant
    );

    self::assertNotSame(
        '',
        $contenuPdfAvant
    );

    $connection = $this->entityManager
        ->getConnection();

    $nombreOrdonnancesAvant = (int) $connection->fetchOne(
        'SELECT COUNT(*) FROM ordonnance'
    );

    $nombrePrescriptionsAvant = (int) $connection->fetchOne(
        'SELECT COUNT(*) FROM prescription'
    );

    $nombreJournauxAvant = (int) $connection->fetchOne(
        <<<'SQL'
            SELECT COUNT(*)
            FROM journal_activite
            WHERE action = :action
              AND fk_Ordonnance = :ordonnance
        SQL,
        [
            'action' => self::ACTION_MODIFICATION,
            'ordonnance' => $idOrdonnance,
        ]
    );

    $this->client->loginUser(
        $utilisateurPrescripteur,
        'main'
    );

    /*
     * Même le prescripteur ne peut pas ouvrir l’édition
     * d’une ordonnance déjà délivrée.
     */
    $this->client->request(
        'GET',
        sprintf(
            '/medecin/ordonnances/%d/modifier',
            $idOrdonnance
        )
    );

    self::assertResponseStatusCodeSame(
        403
    );

    /*
     * Rechargement des données pour vérifier
     * qu’aucune mutation n’a eu lieu.
     */
    $this->entityManager->clear();

    $ordonnanceApres = $this->entityManager
        ->getRepository(Ordonnance::class)
        ->find(
            $idOrdonnance
        );

    $prescriptionApres = $this->entityManager
        ->getRepository(Prescription::class)
        ->find(
            $idPrescription
        );

    self::assertInstanceOf(
        Ordonnance::class,
        $ordonnanceApres
    );

    self::assertInstanceOf(
        Prescription::class,
        $prescriptionApres
    );

    self::assertSame(
        'DELIVREE',
        $ordonnanceApres->getStatut()
    );

    self::assertSame(
        'Diagnostic fictif de test',
        $ordonnanceApres->getDiagnostic()
    );

    self::assertSame(
        $idPatient,
        $ordonnanceApres
            ->getPatient()
            ?->getIdPatient()
    );

    self::assertSame(
        $idMedecinPrescripteur,
        $ordonnanceApres
            ->getMedecin()
            ?->getIdMedecin()
    );

    self::assertSame(
        $nomPdf,
        $ordonnanceApres->getFichierPDF()
    );

    self::assertSame(
        'Médicament fictif',
        $prescriptionApres->getNomMedicament()
    );

    self::assertSame(
        '500 mg',
        $prescriptionApres->getDosage()
    );

    self::assertSame(
        'Une prise matin et soir',
        $prescriptionApres->getPosologie()
    );

    self::assertSame(
        '5 jours',
        $prescriptionApres->getDureeTraitement()
    );

    self::assertSame(
        10,
        $prescriptionApres->getQuantite()
    );

    self::assertSame(
        'Instruction fictive',
        $prescriptionApres->getInstruction()
    );

    self::assertSame(
        $nombreOrdonnancesAvant,
        (int) $connection->fetchOne(
            'SELECT COUNT(*) FROM ordonnance'
        )
    );

    self::assertSame(
        $nombrePrescriptionsAvant,
        (int) $connection->fetchOne(
            'SELECT COUNT(*) FROM prescription'
        )
    );

    /*
     * Aucun journal de modification ne doit être ajouté.
     */
    $nombreJournauxApres = (int) $connection->fetchOne(
        <<<'SQL'
            SELECT COUNT(*)
            FROM journal_activite
            WHERE action = :action
              AND fk_Ordonnance = :ordonnance
        SQL,
        [
            'action' => self::ACTION_MODIFICATION,
            'ordonnance' => $idOrdonnance,
        ]
    );

    self::assertSame(
        $nombreJournauxAvant,
        $nombreJournauxApres
    );

    /*
     * Le PDF ne doit pas avoir été régénéré.
     */
    self::assertTrue(
        $this->pdfGenerator->existe(
            $nomPdf
        )
    );

    $contenuPdfApres = file_get_contents(
        $cheminPdf
    );

    self::assertIsString(
        $contenuPdfApres
    );

    self::assertSame(
        hash('sha256', $contenuPdfAvant),
        hash('sha256', $contenuPdfApres)
    );

    /*
     * Aucun faux journal ne doit être associé
     * au prescripteur pour cette tentative.
     */
    $nombrePourUtilisateur = (int) $connection->fetchOne(
        <<<'SQL'
            SELECT COUNT(*)
            FROM journal_activite
            WHERE action = :action
              AND fk_Utilisateur = :utilisateur
              AND fk_Ordonnance = :ordonnance
        SQL,
        [
            'action' => self::ACTION_MODIFICATION,
            'utilisateur' => $idUtilisateurPrescripteur,
            'ordonnance' => $idOrdonnance,
        ]
    );

    self::assertSame(
        0,
        $nombrePourUtilisateur
    );

    self::assertSame(
        'ordonnlink_test',
        (string) $connection->fetchOne(
            'SELECT DATABASE()'
        )
    );
}
public function testPrescripteurNePeutPasModifierOrdonnanceArchivee(): void
{
    $donnees = $this->dataFactory->creer(
        statutOrdonnance: 'ARCHIVEE'
    );

    $utilisateurPrescripteur =
        $donnees['utilisateurPrescripteur'];

    $ordonnance =
        $donnees['ordonnance'];

    $prescription =
        $donnees['prescription'];

    $idUtilisateurPrescripteur =
        $utilisateurPrescripteur->getIdUtilisateur();

    $idOrdonnance =
        $ordonnance->getIdOrdonnance();

    $idPrescription =
        $prescription->getIdPrescription();

    $nomPdf =
        $ordonnance->getFichierPDF();

    if (
        $idUtilisateurPrescripteur === null
        || $idOrdonnance === null
        || $idPrescription === null
        || $nomPdf === null
        || trim($nomPdf) === ''
    ) {
        self::fail(
            'Les données de test doivent être enregistrées.'
        );
    }

    /*
     * Un véritable PDF est créé pour vérifier que
     * le refus provient bien des droits d’accès.
     */
    $this->fichierPdfCree = $this->pdfGenerator->generer(
        $ordonnance,
        $prescription,
        $nomPdf
    );

    self::assertTrue(
        $this->pdfGenerator->existe(
            $nomPdf
        )
    );

    $cheminPdf = $this->pdfGenerator
        ->obtenirCheminAbsolu(
            $nomPdf
        );

    $contenuPdfAvant = file_get_contents(
        $cheminPdf
    );

    self::assertIsString(
        $contenuPdfAvant
    );

    self::assertNotSame(
        '',
        $contenuPdfAvant
    );

    $connection = $this->entityManager
        ->getConnection();

    /*
     * Les valeurs métier sont enregistrées avant
     * la tentative de modification.
     */
    $ordonnanceAvant = $connection->fetchAssociative(
        <<<'SQL'
            SELECT
                statut,
                diagnostic,
                dateExpiration,
                fichierPDF,
                fk_Medecin,
                fk_Patient
            FROM ordonnance
            WHERE idOrdonnance = :ordonnance
            LIMIT 1
        SQL,
        [
            'ordonnance' => $idOrdonnance,
        ]
    );

    self::assertIsArray(
        $ordonnanceAvant
    );

    $prescriptionAvant = $connection->fetchAssociative(
        <<<'SQL'
            SELECT
                nomMedicament,
                dosage,
                posologie,
                dureeTraitement,
                quantite,
                instruction,
                fk_Ordonnance
            FROM prescription
            WHERE idPrescription = :prescription
            LIMIT 1
        SQL,
        [
            'prescription' => $idPrescription,
        ]
    );

    self::assertIsArray(
        $prescriptionAvant
    );

    $nombreOrdonnancesAvant = (int) $connection->fetchOne(
        'SELECT COUNT(*) FROM ordonnance'
    );

    $nombrePrescriptionsAvant = (int) $connection->fetchOne(
        'SELECT COUNT(*) FROM prescription'
    );

    $nombreJournauxAvant = (int) $connection->fetchOne(
        <<<'SQL'
            SELECT COUNT(*)
            FROM journal_activite
            WHERE action = :action
              AND fk_Ordonnance = :ordonnance
        SQL,
        [
            'action' => self::ACTION_MODIFICATION,
            'ordonnance' => $idOrdonnance,
        ]
    );

    $this->client->loginUser(
        $utilisateurPrescripteur,
        'main'
    );

    /*
     * Une ordonnance ARCHIVEE ne peut pas être modifiée,
     * y compris par son médecin prescripteur.
     */
    $this->client->request(
        'GET',
        sprintf(
            '/medecin/ordonnances/%d/modifier',
            $idOrdonnance
        )
    );

    self::assertResponseStatusCodeSame(
        403
    );

    /*
     * Les données sont relues directement depuis la base.
     */
    $ordonnanceApres = $connection->fetchAssociative(
        <<<'SQL'
            SELECT
                statut,
                diagnostic,
                dateExpiration,
                fichierPDF,
                fk_Medecin,
                fk_Patient
            FROM ordonnance
            WHERE idOrdonnance = :ordonnance
            LIMIT 1
        SQL,
        [
            'ordonnance' => $idOrdonnance,
        ]
    );

    self::assertIsArray(
        $ordonnanceApres
    );

    self::assertSame(
        $ordonnanceAvant,
        $ordonnanceApres
    );

    self::assertSame(
        'ARCHIVEE',
        (string) $ordonnanceApres['statut']
    );

    $prescriptionApres = $connection->fetchAssociative(
        <<<'SQL'
            SELECT
                nomMedicament,
                dosage,
                posologie,
                dureeTraitement,
                quantite,
                instruction,
                fk_Ordonnance
            FROM prescription
            WHERE idPrescription = :prescription
            LIMIT 1
        SQL,
        [
            'prescription' => $idPrescription,
        ]
    );

    self::assertIsArray(
        $prescriptionApres
    );

    self::assertSame(
        $prescriptionAvant,
        $prescriptionApres
    );

    /*
     * Aucune entité supplémentaire ne doit être créée.
     */
    self::assertSame(
        $nombreOrdonnancesAvant,
        (int) $connection->fetchOne(
            'SELECT COUNT(*) FROM ordonnance'
        )
    );

    self::assertSame(
        $nombrePrescriptionsAvant,
        (int) $connection->fetchOne(
            'SELECT COUNT(*) FROM prescription'
        )
    );

    /*
     * Aucun journal de modification ne doit être ajouté.
     */
    $nombreJournauxApres = (int) $connection->fetchOne(
        <<<'SQL'
            SELECT COUNT(*)
            FROM journal_activite
            WHERE action = :action
              AND fk_Ordonnance = :ordonnance
        SQL,
        [
            'action' => self::ACTION_MODIFICATION,
            'ordonnance' => $idOrdonnance,
        ]
    );

    self::assertSame(
        $nombreJournauxAvant,
        $nombreJournauxApres
    );

    $nombreJournauxUtilisateur = (int) $connection->fetchOne(
        <<<'SQL'
            SELECT COUNT(*)
            FROM journal_activite
            WHERE action = :action
              AND fk_Utilisateur = :utilisateur
              AND fk_Ordonnance = :ordonnance
        SQL,
        [
            'action' => self::ACTION_MODIFICATION,
            'utilisateur' => $idUtilisateurPrescripteur,
            'ordonnance' => $idOrdonnance,
        ]
    );

    self::assertSame(
        0,
        $nombreJournauxUtilisateur
    );

    /*
     * Le PDF doit rester présent et strictement identique.
     */
    self::assertTrue(
        $this->pdfGenerator->existe(
            $nomPdf
        )
    );

    $contenuPdfApres = file_get_contents(
        $cheminPdf
    );

    self::assertIsString(
        $contenuPdfApres
    );

    self::assertSame(
        hash('sha256', $contenuPdfAvant),
        hash('sha256', $contenuPdfApres)
    );

    self::assertSame(
        'ordonnlink_test',
        (string) $connection->fetchOne(
            'SELECT DATABASE()'
        )
    );
}

}