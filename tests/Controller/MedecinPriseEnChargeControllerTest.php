<?php

namespace App\Tests\Controller;

use App\Tests\Factory\OrdonnanceTestDataFactory;
use App\Tests\Support\DatabaseTestHelper;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class MedecinPriseEnChargeControllerTest extends WebTestCase
{
    private KernelBrowser $client;

    private EntityManagerInterface $entityManager;

    private OrdonnanceTestDataFactory $dataFactory;

    protected function setUp(): void
    {
        $this->client = static::createClient();

        /*
         * Le même conteneur reste disponible après les requêtes,
         * afin de contrôler les données enregistrées en base.
         */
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

    public function testSecondMedecinRetrouvePatientSansCreerDoublon(): void
    {
        $donnees = $this->dataFactory->creer();

        $patient = $donnees['patient'];
        $secondMedecin = $donnees['secondMedecin'];
        $utilisateurPatient = $donnees[
            'utilisateurPatient'
        ];
        $utilisateurSecondMedecin = $donnees[
            'utilisateurSecondMedecin'
        ];

        /*
         * La factory crée une prise en charge par défaut
         * pour les tests d’autorisation. Elle est supprimée
         * afin de tester une véritable première demande.
         */
        $this->entityManager->remove(
            $donnees['priseEnCharge']
        );

        $this->entityManager->flush();

        $idPatient = $patient->getIdPatient();
        $idMedecin = $secondMedecin->getIdMedecin();

        if (
            $idPatient === null
            || $idMedecin === null
        ) {
            self::fail(
                'Les données de test doivent être enregistrées.'
            );
        }

        $connection = $this->entityManager
            ->getConnection();

        $nombrePatientsAvant = (int) $connection->fetchOne(
            'SELECT COUNT(*) FROM patient'
        );

        $nombrePrisesEnChargeAvant = (int) $connection->fetchOne(
            <<<'SQL'
                SELECT COUNT(*)
                FROM prise_en_charge_patient
                WHERE fk_Medecin = :medecin
                  AND fk_Patient = :patient
            SQL,
            [
                'medecin' => $idMedecin,
                'patient' => $idPatient,
            ]
        );

        self::assertSame(
            0,
            $nombrePrisesEnChargeAvant
        );

        $nombreJournauxAvant = (int) $connection->fetchOne(
            <<<'SQL'
                SELECT COUNT(*)
                FROM journal_activite
                WHERE action = 'DEMANDE_PRISE_EN_CHARGE'
            SQL
        );

        $this->client->loginUser(
            $utilisateurSecondMedecin,
            'main'
        );

        /*
         * Recherche réelle du patient existant.
         */
        $crawler = $this->client->request(
            'GET',
            '/medecin/dashboard?recherche=Patient'
        );

        self::assertResponseIsSuccessful();

        /*
         * Le tableau affiche le nom avant le prénom.
         * Les deux valeurs sont donc contrôlées séparément.
         */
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
            (string) $utilisateurPatient->getEmail()
        );

        self::assertSelectorTextContains(
            'body',
            'Aucune demande'
        );

        /*
         * Le formulaire réellement rendu fournit le token CSRF.
         */
        $urlDemande = sprintf(
            '/medecin/patient/%d/prise-en-charge/demander',
            $idPatient
        );

        $formulaire = $crawler
            ->filter(
                sprintf(
                    'form[action="%s"]',
                    $urlDemande
                )
            )
            ->form();

        self::assertSame(
            'POST',
            strtoupper(
                $formulaire->getMethod()
            )
        );

        /*
         * Le formulaire contient le véritable jeton CSRF
         * généré dans la session du médecin connecté.
         */
        self::assertNotSame(
            '',
            (string) $formulaire['_token']
                ->getValue()
        );

        $this->client->submit(
            $formulaire
        );

        self::assertResponseRedirects(
            '/medecin/dashboard?recherche=Patient'
        );

        $this->client->followRedirect();

        self::assertResponseIsSuccessful();

        /*
         * Après la demande, le bouton est remplacé par
         * l’état d’attente d’autorisation.
         */
        self::assertSelectorTextContains(
            'body',
            'Demande en attente'
        );

        /*
         * CA-19 : le patient existant est réutilisé.
         * Aucune seconde fiche patient n’est créée.
         */
        $nombrePatientsApres = (int) $connection->fetchOne(
            'SELECT COUNT(*) FROM patient'
        );

        self::assertSame(
            $nombrePatientsAvant,
            $nombrePatientsApres
        );

        $nombrePrisesEnChargeApres = (int) $connection->fetchOne(
            <<<'SQL'
                SELECT COUNT(*)
                FROM prise_en_charge_patient
                WHERE fk_Medecin = :medecin
                  AND fk_Patient = :patient
            SQL,
            [
                'medecin' => $idMedecin,
                'patient' => $idPatient,
            ]
        );

        self::assertSame(
            1,
            $nombrePrisesEnChargeApres
        );

        $priseEnCharge = $connection->fetchAssociative(
            <<<'SQL'
                SELECT
                    actif,
                    autorisationConfirmee,
                    fk_Medecin,
                    fk_Patient
                FROM prise_en_charge_patient
                WHERE fk_Medecin = :medecin
                  AND fk_Patient = :patient
                LIMIT 1
            SQL,
            [
                'medecin' => $idMedecin,
                'patient' => $idPatient,
            ]
        );

        self::assertIsArray(
            $priseEnCharge
        );

        self::assertSame(
            '1',
            (string) $priseEnCharge['actif']
        );

        self::assertSame(
            '0',
            (string) $priseEnCharge[
                'autorisationConfirmee'
            ]
        );

        self::assertSame(
            (string) $idMedecin,
            (string) $priseEnCharge['fk_Medecin']
        );

        self::assertSame(
            (string) $idPatient,
            (string) $priseEnCharge['fk_Patient']
        );

        /*
         * La demande doit être journalisée une seule fois.
         */
        $nombreJournauxApres = (int) $connection->fetchOne(
            <<<'SQL'
                SELECT COUNT(*)
                FROM journal_activite
                WHERE action = 'DEMANDE_PRISE_EN_CHARGE'
            SQL
        );

        self::assertSame(
            $nombreJournauxAvant + 1,
            $nombreJournauxApres
        );

        $journal = $connection->fetchAssociative(
            <<<'SQL'
                SELECT
                    action,
                    fk_Utilisateur,
                    fk_Patient
                FROM journal_activite
                WHERE action = 'DEMANDE_PRISE_EN_CHARGE'
                ORDER BY dateAction DESC
                LIMIT 1
            SQL
        );

        self::assertIsArray(
            $journal
        );

        self::assertSame(
            'DEMANDE_PRISE_EN_CHARGE',
            $journal['action']
        );

        self::assertSame(
            (string) $utilisateurSecondMedecin
                ->getIdUtilisateur(),
            (string) $journal['fk_Utilisateur']
        );

        self::assertSame(
            (string) $idPatient,
            (string) $journal['fk_Patient']
        );

        /*
         * Protection finale contre toute exécution
         * accidentelle dans la base de développement.
         */
        self::assertSame(
            'ordonnlink_test',
            (string) $connection->fetchOne(
                'SELECT DATABASE()'
            )
        );
    }
public function testSecondMedecinReactivePriseEnChargeSansCreerDoublon(): void
{
    $donnees = $this->dataFactory->creer(
        autoriserSecondMedecin: true
    );

    $patient = $donnees['patient'];
    $secondMedecin = $donnees['secondMedecin'];
    $utilisateurSecondMedecin =
        $donnees['utilisateurSecondMedecin'];
    $priseEnCharge = $donnees['priseEnCharge'];

    $idPatient = $patient->getIdPatient();
    $idMedecin = $secondMedecin->getIdMedecin();
    $idPriseEnCharge =
        $priseEnCharge->getIdPriseEnChargePatient();

    if (
        $idPatient === null
        || $idMedecin === null
        || $idPriseEnCharge === null
    ) {
        self::fail(
            'Les données de test doivent être enregistrées.'
        );
    }

    /*
     * La prise en charge est initialement autorisée.
     * Elle est clôturée afin de préparer une véritable
     * réactivation depuis le dashboard médecin.
     */
    $priseEnCharge->cloturer();

    $this->entityManager->flush();

    $connection = $this->entityManager
        ->getConnection();

    $etatAvant = $connection->fetchAssociative(
        <<<'SQL'
            SELECT
                actif,
                autorisationConfirmee,
                dateAutorisation,
                dateFin,
                fk_Medecin,
                fk_Patient
            FROM prise_en_charge_patient
            WHERE idPriseEnChargePatient = :priseEnCharge
            LIMIT 1
        SQL,
        [
            'priseEnCharge' => $idPriseEnCharge,
        ]
    );

    self::assertIsArray(
        $etatAvant
    );

    self::assertSame(
        0,
        (int) $etatAvant['actif']
    );

    self::assertSame(
        1,
        (int) $etatAvant[
            'autorisationConfirmee'
        ]
    );

    self::assertNotNull(
        $etatAvant['dateAutorisation']
    );

    self::assertNotNull(
        $etatAvant['dateFin']
    );

    $nombrePatientsAvant = (int) $connection->fetchOne(
        'SELECT COUNT(*) FROM patient'
    );

    $nombrePrisesEnChargeAvant = (int) $connection->fetchOne(
        <<<'SQL'
            SELECT COUNT(*)
            FROM prise_en_charge_patient
            WHERE fk_Medecin = :medecin
              AND fk_Patient = :patient
        SQL,
        [
            'medecin' => $idMedecin,
            'patient' => $idPatient,
        ]
    );

    self::assertSame(
        1,
        $nombrePrisesEnChargeAvant
    );

    $nombreReactivationsAvant = (int) $connection->fetchOne(
        <<<'SQL'
            SELECT COUNT(*)
            FROM journal_activite
            WHERE action =
                'REACTIVATION_PRISE_EN_CHARGE'
              AND fk_Utilisateur = :utilisateur
              AND fk_Patient = :patient
        SQL,
        [
            'utilisateur' =>
                $utilisateurSecondMedecin
                    ->getIdUtilisateur(),
            'patient' => $idPatient,
        ]
    );

    $nombreDemandesAvant = (int) $connection->fetchOne(
        <<<'SQL'
            SELECT COUNT(*)
            FROM journal_activite
            WHERE action =
                'DEMANDE_PRISE_EN_CHARGE'
              AND fk_Utilisateur = :utilisateur
              AND fk_Patient = :patient
        SQL,
        [
            'utilisateur' =>
                $utilisateurSecondMedecin
                    ->getIdUtilisateur(),
            'patient' => $idPatient,
        ]
    );

    $this->client->loginUser(
        $utilisateurSecondMedecin,
        'main'
    );

    /*
     * Recherche du patient et récupération du véritable
     * formulaire Symfony de réactivation.
     */
    $crawler = $this->client->request(
        'GET',
        '/medecin/dashboard?recherche=Patient'
    );

    self::assertResponseIsSuccessful();

    self::assertSelectorTextContains(
        'body',
        'Clôturée'
    );

        $urlDemande = sprintf(
        '/medecin/patient/%d/prise-en-charge/demander',
        $idPatient
    );

    $formulaires = $crawler->filter(
        sprintf(
            'form[action="%s"]',
            $urlDemande
        )
    );

    self::assertCount(
        1,
        $formulaires
    );

    self::assertSelectorTextContains(
        sprintf(
            'form[action="%s"] button[type="submit"]',
            $urlDemande
        ),
        'Réactiver la prise en charge'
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

    /*
     * Soumission du véritable formulaire de réactivation.
     */
    $this->client->submit(
        $formulaire
    );

    self::assertResponseRedirects(
        '/medecin/dashboard?recherche=Patient'
    );

    $this->client->followRedirect();

    self::assertResponseIsSuccessful();

    self::assertSelectorTextContains(
        'body',
        'Demande en attente'
    );

    /*
     * La même ligne doit être réactivée.
     */
    $etatApres = $connection->fetchAssociative(
        <<<'SQL'
            SELECT
                idPriseEnChargePatient,
                actif,
                autorisationConfirmee,
                dateAutorisation,
                dateFin,
                fk_Medecin,
                fk_Patient
            FROM prise_en_charge_patient
            WHERE fk_Medecin = :medecin
              AND fk_Patient = :patient
            LIMIT 1
        SQL,
        [
            'medecin' => $idMedecin,
            'patient' => $idPatient,
        ]
    );

    self::assertIsArray(
        $etatApres
    );

    self::assertSame(
        (string) $idPriseEnCharge,
        (string) $etatApres[
            'idPriseEnChargePatient'
        ]
    );

    self::assertSame(
        1,
        (int) $etatApres['actif']
    );

    self::assertSame(
        0,
        (int) $etatApres[
            'autorisationConfirmee'
        ]
    );

    self::assertNull(
        $etatApres['dateAutorisation']
    );

    self::assertNull(
        $etatApres['dateFin']
    );

    self::assertSame(
        (string) $idMedecin,
        (string) $etatApres['fk_Medecin']
    );

    self::assertSame(
        (string) $idPatient,
        (string) $etatApres['fk_Patient']
    );

    /*
     * Aucun patient et aucune prise en charge
     * supplémentaire ne doivent être créés.
     */
    self::assertSame(
        $nombrePatientsAvant,
        (int) $connection->fetchOne(
            'SELECT COUNT(*) FROM patient'
        )
    );

    self::assertSame(
        $nombrePrisesEnChargeAvant,
        (int) $connection->fetchOne(
            <<<'SQL'
                SELECT COUNT(*)
                FROM prise_en_charge_patient
                WHERE fk_Medecin = :medecin
                  AND fk_Patient = :patient
            SQL,
            [
                'medecin' => $idMedecin,
                'patient' => $idPatient,
            ]
        )
    );

    /*
     * La réactivation doit créer exactement une trace.
     */
    $nombreReactivationsApres = (int) $connection->fetchOne(
        <<<'SQL'
            SELECT COUNT(*)
            FROM journal_activite
            WHERE action =
                'REACTIVATION_PRISE_EN_CHARGE'
              AND fk_Utilisateur = :utilisateur
              AND fk_Patient = :patient
        SQL,
        [
            'utilisateur' =>
                $utilisateurSecondMedecin
                    ->getIdUtilisateur(),
            'patient' => $idPatient,
        ]
    );

    self::assertSame(
        $nombreReactivationsAvant + 1,
        $nombreReactivationsApres
    );

    /*
     * La réactivation ne doit pas être enregistrée
     * comme une nouvelle première demande.
     */
    $nombreDemandesApres = (int) $connection->fetchOne(
        <<<'SQL'
            SELECT COUNT(*)
            FROM journal_activite
            WHERE action =
                'DEMANDE_PRISE_EN_CHARGE'
              AND fk_Utilisateur = :utilisateur
              AND fk_Patient = :patient
        SQL,
        [
            'utilisateur' =>
                $utilisateurSecondMedecin
                    ->getIdUtilisateur(),
            'patient' => $idPatient,
        ]
    );

    self::assertSame(
        $nombreDemandesAvant,
        $nombreDemandesApres
    );

    $journal = $connection->fetchAssociative(
        <<<'SQL'
            SELECT
                action,
                fk_Utilisateur,
                fk_Patient,
                fk_Ordonnance
            FROM journal_activite
            WHERE action =
                'REACTIVATION_PRISE_EN_CHARGE'
              AND fk_Utilisateur = :utilisateur
              AND fk_Patient = :patient
            ORDER BY dateAction DESC
            LIMIT 1
        SQL,
        [
            'utilisateur' =>
                $utilisateurSecondMedecin
                    ->getIdUtilisateur(),
            'patient' => $idPatient,
        ]
    );

    self::assertIsArray(
        $journal
    );

    self::assertSame(
        'REACTIVATION_PRISE_EN_CHARGE',
        (string) $journal['action']
    );

    self::assertSame(
        (string) $utilisateurSecondMedecin
            ->getIdUtilisateur(),
        (string) $journal['fk_Utilisateur']
    );

    self::assertSame(
        (string) $idPatient,
        (string) $journal['fk_Patient']
    );

    self::assertNull(
        $journal['fk_Ordonnance']
    );

    self::assertSame(
        'ordonnlink_test',
        (string) $connection->fetchOne(
            'SELECT DATABASE()'
        )
    );
}
public function testSecondMedecinNePeutPasDemanderAvecJetonCsrfInvalide(): void
{
    $donnees = $this->dataFactory->creer();

    $patient = $donnees['patient'];
    $secondMedecin = $donnees['secondMedecin'];
    $utilisateurSecondMedecin =
        $donnees['utilisateurSecondMedecin'];

    /*
     * Suppression de la prise en charge créée par la factory
     * afin de tester une véritable tentative de création.
     */
    $this->entityManager->remove(
        $donnees['priseEnCharge']
    );

    $this->entityManager->flush();

    $idPatient = $patient->getIdPatient();
    $idMedecin = $secondMedecin->getIdMedecin();
    $idUtilisateurSecondMedecin =
        $utilisateurSecondMedecin->getIdUtilisateur();

    if (
        $idPatient === null
        || $idMedecin === null
        || $idUtilisateurSecondMedecin === null
    ) {
        self::fail(
            'Les données de test doivent être enregistrées.'
        );
    }

    $connection = $this->entityManager
        ->getConnection();

    $nombrePatientsAvant = (int) $connection->fetchOne(
        'SELECT COUNT(*) FROM patient'
    );

    $nombrePrisesEnChargeAvant = (int) $connection->fetchOne(
        <<<'SQL'
            SELECT COUNT(*)
            FROM prise_en_charge_patient
            WHERE fk_Medecin = :medecin
              AND fk_Patient = :patient
        SQL,
        [
            'medecin' => $idMedecin,
            'patient' => $idPatient,
        ]
    );

    self::assertSame(
        0,
        $nombrePrisesEnChargeAvant
    );

    $nombreDemandesAvant = (int) $connection->fetchOne(
        <<<'SQL'
            SELECT COUNT(*)
            FROM journal_activite
            WHERE action = 'DEMANDE_PRISE_EN_CHARGE'
              AND fk_Utilisateur = :utilisateur
              AND fk_Patient = :patient
        SQL,
        [
            'utilisateur' => $idUtilisateurSecondMedecin,
            'patient' => $idPatient,
        ]
    );

    $nombreReactivationsAvant = (int) $connection->fetchOne(
        <<<'SQL'
            SELECT COUNT(*)
            FROM journal_activite
            WHERE action = 'REACTIVATION_PRISE_EN_CHARGE'
              AND fk_Utilisateur = :utilisateur
              AND fk_Patient = :patient
        SQL,
        [
            'utilisateur' => $idUtilisateurSecondMedecin,
            'patient' => $idPatient,
        ]
    );

    $this->client->loginUser(
        $utilisateurSecondMedecin,
        'main'
    );

    /*
     * Initialise une véritable session HTTP.
     */
    $this->client->request(
        'GET',
        '/medecin/dashboard?recherche=Patient'
    );

    self::assertResponseIsSuccessful();

    /*
     * Tentative de demande avec un faux jeton CSRF.
     */
    $this->client->request(
        'POST',
        sprintf(
            '/medecin/patient/%d/prise-en-charge/demander',
            $idPatient
        ),
        [
            '_token' => 'jeton-csrf-invalide',
        ]
    );

    self::assertResponseStatusCodeSame(
        403
    );

    /*
     * Aucune prise en charge ne doit être créée.
     */
    $nombrePrisesEnChargeApres = (int) $connection->fetchOne(
        <<<'SQL'
            SELECT COUNT(*)
            FROM prise_en_charge_patient
            WHERE fk_Medecin = :medecin
              AND fk_Patient = :patient
        SQL,
        [
            'medecin' => $idMedecin,
            'patient' => $idPatient,
        ]
    );

    self::assertSame(
        $nombrePrisesEnChargeAvant,
        $nombrePrisesEnChargeApres
    );

    self::assertSame(
        0,
        $nombrePrisesEnChargeApres
    );

    /*
     * Aucun patient ne doit être créé en doublon.
     */
    self::assertSame(
        $nombrePatientsAvant,
        (int) $connection->fetchOne(
            'SELECT COUNT(*) FROM patient'
        )
    );

    /*
     * Aucun journal de première demande ne doit être ajouté.
     */
    $nombreDemandesApres = (int) $connection->fetchOne(
        <<<'SQL'
            SELECT COUNT(*)
            FROM journal_activite
            WHERE action = 'DEMANDE_PRISE_EN_CHARGE'
              AND fk_Utilisateur = :utilisateur
              AND fk_Patient = :patient
        SQL,
        [
            'utilisateur' => $idUtilisateurSecondMedecin,
            'patient' => $idPatient,
        ]
    );

    self::assertSame(
        $nombreDemandesAvant,
        $nombreDemandesApres
    );

    /*
     * Aucun journal de réactivation ne doit être ajouté.
     */
    $nombreReactivationsApres = (int) $connection->fetchOne(
        <<<'SQL'
            SELECT COUNT(*)
            FROM journal_activite
            WHERE action = 'REACTIVATION_PRISE_EN_CHARGE'
              AND fk_Utilisateur = :utilisateur
              AND fk_Patient = :patient
        SQL,
        [
            'utilisateur' => $idUtilisateurSecondMedecin,
            'patient' => $idPatient,
        ]
    );

    self::assertSame(
        $nombreReactivationsAvant,
        $nombreReactivationsApres
    );

    /*
     * Les comptes et profils concernés doivent rester présents.
     */
    self::assertSame(
        1,
        (int) $connection->fetchOne(
            <<<'SQL'
                SELECT COUNT(*)
                FROM utilisateur
                WHERE idUtilisateur = :utilisateur
                  AND actif = 1
            SQL,
            [
                'utilisateur' => $idUtilisateurSecondMedecin,
            ]
        )
    );

    self::assertSame(
        1,
        (int) $connection->fetchOne(
            <<<'SQL'
                SELECT COUNT(*)
                FROM patient
                WHERE idPatient = :patient
            SQL,
            [
                'patient' => $idPatient,
            ]
        )
    );

    self::assertSame(
        'ordonnlink_test',
        (string) $connection->fetchOne(
            'SELECT DATABASE()'
        )
    );
}
public function testDemandeDejaEnAttenteNeCreeNiDoublonNiNouveauJournal(): void
{
    $donnees = $this->dataFactory->creer();

    $patient = $donnees['patient'];
    $secondMedecin = $donnees['secondMedecin'];
    $utilisateurSecondMedecin =
        $donnees['utilisateurSecondMedecin'];
    $priseEnCharge = $donnees['priseEnCharge'];

    $idPatient = $patient->getIdPatient();
    $idMedecin = $secondMedecin->getIdMedecin();
    $idPriseEnCharge =
        $priseEnCharge->getIdPriseEnChargePatient();
    $idUtilisateur =
        $utilisateurSecondMedecin->getIdUtilisateur();

    if (
        $idPatient === null
        || $idMedecin === null
        || $idPriseEnCharge === null
        || $idUtilisateur === null
    ) {
        self::fail(
            'Les données de test doivent être enregistrées.'
        );
    }

    $connection = $this->entityManager
        ->getConnection();

    /*
     * La factory fournit déjà une prise en charge active
     * dont l’autorisation n’est pas encore confirmée.
     */
    $etatAvant = $connection->fetchAssociative(
        <<<'SQL'
            SELECT
                idPriseEnChargePatient,
                actif,
                autorisationConfirmee,
                dateAutorisation,
                dateFin,
                fk_Medecin,
                fk_Patient
            FROM prise_en_charge_patient
            WHERE idPriseEnChargePatient = :priseEnCharge
            LIMIT 1
        SQL,
        [
            'priseEnCharge' => $idPriseEnCharge,
        ]
    );

    self::assertIsArray(
        $etatAvant
    );

    self::assertSame(
        1,
        (int) $etatAvant['actif']
    );

    self::assertSame(
        0,
        (int) $etatAvant['autorisationConfirmee']
    );

    self::assertNull(
        $etatAvant['dateAutorisation']
    );

    self::assertNull(
        $etatAvant['dateFin']
    );

    $nombrePrisesEnChargeAvant = (int) $connection->fetchOne(
        <<<'SQL'
            SELECT COUNT(*)
            FROM prise_en_charge_patient
            WHERE fk_Medecin = :medecin
              AND fk_Patient = :patient
        SQL,
        [
            'medecin' => $idMedecin,
            'patient' => $idPatient,
        ]
    );

    self::assertSame(
        1,
        $nombrePrisesEnChargeAvant
    );

    $nombreDemandesAvant = (int) $connection->fetchOne(
        <<<'SQL'
            SELECT COUNT(*)
            FROM journal_activite
            WHERE action = 'DEMANDE_PRISE_EN_CHARGE'
              AND fk_Utilisateur = :utilisateur
              AND fk_Patient = :patient
        SQL,
        [
            'utilisateur' => $idUtilisateur,
            'patient' => $idPatient,
        ]
    );

    $nombreReactivationsAvant = (int) $connection->fetchOne(
        <<<'SQL'
            SELECT COUNT(*)
            FROM journal_activite
            WHERE action = 'REACTIVATION_PRISE_EN_CHARGE'
              AND fk_Utilisateur = :utilisateur
              AND fk_Patient = :patient
        SQL,
        [
            'utilisateur' => $idUtilisateur,
            'patient' => $idPatient,
        ]
    );

    $this->client->loginUser(
        $utilisateurSecondMedecin,
        'main'
    );

    /*
     * Le dashboard n’affiche plus de formulaire lorsqu’une
     * demande est déjà en attente. Il initialise toutefois
     * la session utilisée pour produire le jeton CSRF.
     */
    $crawler = $this->client->request(
        'GET',
        '/medecin/dashboard?recherche=Patient'
    );

    self::assertResponseIsSuccessful();

    self::assertSelectorTextContains(
        'body',
        'Demande en attente'
    );

    $urlDemande = sprintf(
        '/medecin/patient/%d/prise-en-charge/demander',
        $idPatient
    );

    self::assertCount(
        0,
        $crawler->filter(
            sprintf(
                'form[action="%s"]',
                $urlDemande
            )
        )
    );

    /*
     * Génération d’un véritable jeton correspondant à
     * la route, afin de tester la règle métier et non
     * la protection CSRF.
     */
    $container = static::getContainer();

    $requestStack = $container->get(
        'request_stack'
    );

    $gestionnaireCsrf = $container->get(
        'security.csrf.token_manager'
    );

    $requeteCourante = $this->client->getRequest();

    $requestStack->push(
        $requeteCourante
    );

    try {
        $jetonCsrf = $gestionnaireCsrf
            ->getToken(
                sprintf(
                    'demander-prise-en-charge-%d',
                    $idPatient
                )
            )
            ->getValue();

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
     * Simulation d’un POST direct contournant l’interface.
     */
    $this->client->request(
        'POST',
        $urlDemande,
        [
            '_token' => $jetonCsrf,
        ]
    );

    self::assertResponseRedirects(
        '/medecin/dashboard?recherche=Patient'
    );

    /*
     * La prise en charge existante doit rester identique.
     */
    $etatApres = $connection->fetchAssociative(
        <<<'SQL'
            SELECT
                idPriseEnChargePatient,
                actif,
                autorisationConfirmee,
                dateAutorisation,
                dateFin,
                fk_Medecin,
                fk_Patient
            FROM prise_en_charge_patient
            WHERE idPriseEnChargePatient = :priseEnCharge
            LIMIT 1
        SQL,
        [
            'priseEnCharge' => $idPriseEnCharge,
        ]
    );

    self::assertIsArray(
        $etatApres
    );

    self::assertSame(
        $etatAvant,
        $etatApres
    );

    self::assertSame(
        $nombrePrisesEnChargeAvant,
        (int) $connection->fetchOne(
            <<<'SQL'
                SELECT COUNT(*)
                FROM prise_en_charge_patient
                WHERE fk_Medecin = :medecin
                  AND fk_Patient = :patient
            SQL,
            [
                'medecin' => $idMedecin,
                'patient' => $idPatient,
            ]
        )
    );

    /*
     * Une demande déjà en attente ne doit produire
     * aucun nouveau journal.
     */
    $nombreDemandesApres = (int) $connection->fetchOne(
        <<<'SQL'
            SELECT COUNT(*)
            FROM journal_activite
            WHERE action = 'DEMANDE_PRISE_EN_CHARGE'
              AND fk_Utilisateur = :utilisateur
              AND fk_Patient = :patient
        SQL,
        [
            'utilisateur' => $idUtilisateur,
            'patient' => $idPatient,
        ]
    );

    self::assertSame(
        $nombreDemandesAvant,
        $nombreDemandesApres
    );

    $nombreReactivationsApres = (int) $connection->fetchOne(
        <<<'SQL'
            SELECT COUNT(*)
            FROM journal_activite
            WHERE action = 'REACTIVATION_PRISE_EN_CHARGE'
              AND fk_Utilisateur = :utilisateur
              AND fk_Patient = :patient
        SQL,
        [
            'utilisateur' => $idUtilisateur,
            'patient' => $idPatient,
        ]
    );

    self::assertSame(
        $nombreReactivationsAvant,
        $nombreReactivationsApres
    );

    self::assertSame(
        'ordonnlink_test',
        (string) $connection->fetchOne(
            'SELECT DATABASE()'
        )
    );
}
public function testPriseEnChargeDejaAutoriseeResteInchangee(): void
{
    $donnees = $this->dataFactory->creer(
        autoriserSecondMedecin: true
    );

    $patient = $donnees['patient'];
    $secondMedecin = $donnees['secondMedecin'];
    $utilisateurSecondMedecin =
        $donnees['utilisateurSecondMedecin'];
    $priseEnCharge = $donnees['priseEnCharge'];

    $idPatient = $patient->getIdPatient();
    $idMedecin = $secondMedecin->getIdMedecin();
    $idPriseEnCharge =
        $priseEnCharge->getIdPriseEnChargePatient();
    $idUtilisateur =
        $utilisateurSecondMedecin->getIdUtilisateur();

    if (
        $idPatient === null
        || $idMedecin === null
        || $idPriseEnCharge === null
        || $idUtilisateur === null
    ) {
        self::fail(
            'Les données de test doivent être enregistrées.'
        );
    }

    $connection = $this->entityManager
        ->getConnection();

    /*
     * La factory fournit ici une prise en charge active,
     * autorisée et datée.
     */
    $etatAvant = $connection->fetchAssociative(
        <<<'SQL'
            SELECT
                idPriseEnChargePatient,
                actif,
                autorisationConfirmee,
                dateAutorisation,
                dateDebut,
                dateFin,
                fk_Medecin,
                fk_Patient
            FROM prise_en_charge_patient
            WHERE idPriseEnChargePatient = :priseEnCharge
            LIMIT 1
        SQL,
        [
            'priseEnCharge' => $idPriseEnCharge,
        ]
    );

    self::assertIsArray(
        $etatAvant
    );

    self::assertSame(
        1,
        (int) $etatAvant['actif']
    );

    self::assertSame(
        1,
        (int) $etatAvant['autorisationConfirmee']
    );

    self::assertNotNull(
        $etatAvant['dateAutorisation']
    );

    self::assertNull(
        $etatAvant['dateFin']
    );

    $nombrePrisesEnChargeAvant = (int) $connection->fetchOne(
        <<<'SQL'
            SELECT COUNT(*)
            FROM prise_en_charge_patient
            WHERE fk_Medecin = :medecin
              AND fk_Patient = :patient
        SQL,
        [
            'medecin' => $idMedecin,
            'patient' => $idPatient,
        ]
    );

    self::assertSame(
        1,
        $nombrePrisesEnChargeAvant
    );

    $nombreDemandesAvant = (int) $connection->fetchOne(
        <<<'SQL'
            SELECT COUNT(*)
            FROM journal_activite
            WHERE action = 'DEMANDE_PRISE_EN_CHARGE'
              AND fk_Utilisateur = :utilisateur
              AND fk_Patient = :patient
        SQL,
        [
            'utilisateur' => $idUtilisateur,
            'patient' => $idPatient,
        ]
    );

    $nombreReactivationsAvant = (int) $connection->fetchOne(
        <<<'SQL'
            SELECT COUNT(*)
            FROM journal_activite
            WHERE action = 'REACTIVATION_PRISE_EN_CHARGE'
              AND fk_Utilisateur = :utilisateur
              AND fk_Patient = :patient
        SQL,
        [
            'utilisateur' => $idUtilisateur,
            'patient' => $idPatient,
        ]
    );

    $this->client->loginUser(
        $utilisateurSecondMedecin,
        'main'
    );

    /*
     * Le dashboard doit présenter la prise en charge
     * comme autorisée, sans nouveau formulaire de demande.
     */
    $crawler = $this->client->request(
        'GET',
        '/medecin/dashboard?recherche=Patient'
    );

    self::assertResponseIsSuccessful();

    self::assertSelectorTextContains(
        'body',
        'Autorisée'
    );

    $urlDemande = sprintf(
        '/medecin/patient/%d/prise-en-charge/demander',
        $idPatient
    );

    self::assertCount(
        0,
        $crawler->filter(
            sprintf(
                'form[action="%s"]',
                $urlDemande
            )
        )
    );

    /*
     * Génération d’un véritable jeton CSRF pour simuler
     * un POST direct contournant l’interface.
     */
    $container = static::getContainer();

    $requestStack = $container->get(
        'request_stack'
    );

    $gestionnaireCsrf = $container->get(
        'security.csrf.token_manager'
    );

    $requeteCourante = $this->client->getRequest();

    $requestStack->push(
        $requeteCourante
    );

    try {
        $jetonCsrf = $gestionnaireCsrf
            ->getToken(
                sprintf(
                    'demander-prise-en-charge-%d',
                    $idPatient
                )
            )
            ->getValue();

        /*
         * La sauvegarde rend le jeton disponible pour
         * la requête HTTP suivante.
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

    $this->client->request(
        'POST',
        $urlDemande,
        [
            '_token' => $jetonCsrf,
        ]
    );

    self::assertResponseRedirects(
        '/medecin/dashboard?recherche=Patient'
    );

    /*
     * Le retour anticipé du service doit conserver
     * strictement toutes les données existantes.
     */
    $etatApres = $connection->fetchAssociative(
        <<<'SQL'
            SELECT
                idPriseEnChargePatient,
                actif,
                autorisationConfirmee,
                dateAutorisation,
                dateDebut,
                dateFin,
                fk_Medecin,
                fk_Patient
            FROM prise_en_charge_patient
            WHERE idPriseEnChargePatient = :priseEnCharge
            LIMIT 1
        SQL,
        [
            'priseEnCharge' => $idPriseEnCharge,
        ]
    );

    self::assertIsArray(
        $etatApres
    );

    self::assertSame(
        $etatAvant,
        $etatApres
    );

    self::assertSame(
        (string) $idPriseEnCharge,
        (string) $etatApres[
            'idPriseEnChargePatient'
        ]
    );

    self::assertSame(
        1,
        (int) $etatApres['actif']
    );

    self::assertSame(
        1,
        (int) $etatApres['autorisationConfirmee']
    );

    self::assertSame(
        (string) $etatAvant['dateAutorisation'],
        (string) $etatApres['dateAutorisation']
    );

    self::assertSame(
        $nombrePrisesEnChargeAvant,
        (int) $connection->fetchOne(
            <<<'SQL'
                SELECT COUNT(*)
                FROM prise_en_charge_patient
                WHERE fk_Medecin = :medecin
                  AND fk_Patient = :patient
            SQL,
            [
                'medecin' => $idMedecin,
                'patient' => $idPatient,
            ]
        )
    );

    /*
     * Aucun nouveau journal de demande ou de
     * réactivation ne doit être ajouté.
     */
    $nombreDemandesApres = (int) $connection->fetchOne(
        <<<'SQL'
            SELECT COUNT(*)
            FROM journal_activite
            WHERE action = 'DEMANDE_PRISE_EN_CHARGE'
              AND fk_Utilisateur = :utilisateur
              AND fk_Patient = :patient
        SQL,
        [
            'utilisateur' => $idUtilisateur,
            'patient' => $idPatient,
        ]
    );

    self::assertSame(
        $nombreDemandesAvant,
        $nombreDemandesApres
    );

    $nombreReactivationsApres = (int) $connection->fetchOne(
        <<<'SQL'
            SELECT COUNT(*)
            FROM journal_activite
            WHERE action = 'REACTIVATION_PRISE_EN_CHARGE'
              AND fk_Utilisateur = :utilisateur
              AND fk_Patient = :patient
        SQL,
        [
            'utilisateur' => $idUtilisateur,
            'patient' => $idPatient,
        ]
    );

    self::assertSame(
        $nombreReactivationsAvant,
        $nombreReactivationsApres
    );

    self::assertSame(
        'ordonnlink_test',
        (string) $connection->fetchOne(
            'SELECT DATABASE()'
        )
    );
}
    public function testDashboardAfficheDesStatistiquesLimiteesAuMedecinConnecte(): void
    {
        $donnees = $this->dataFactory->creer(
            autoriserSecondMedecin: true
        );

        $utilisateurPrescripteur =
            $donnees['utilisateurPrescripteur'];

        $utilisateurSecondMedecin =
            $donnees['utilisateurSecondMedecin'];

        /*
         * Le médecin prescripteur possède l’ordonnance
         * initiale, mais aucune prise en charge autorisée
         * n’est enregistrée à son nom dans cette fabrique.
         */
        $this->client->loginUser(
            $utilisateurPrescripteur,
            'main'
        );

        $this->client->request(
            'GET',
            '/medecin/dashboard'
        );

        self::assertResponseIsSuccessful();

        self::assertSelectorCount(
            3,
            '.stat-card'
        );

        self::assertSelectorTextContains(
            '.stat-card:nth-child(1)',
            'Patients suivis'
        );

        self::assertSelectorTextContains(
            '.stat-card:nth-child(1) .stat-card__value',
            '0'
        );

        self::assertSelectorTextContains(
            '.stat-card:nth-child(2)',
            'Ordonnances créées'
        );

        self::assertSelectorTextContains(
            '.stat-card:nth-child(2) .stat-card__value',
            '1'
        );

        self::assertSelectorTextContains(
            '.stat-card:nth-child(3)',
            'Créées aujourd’hui'
        );

        self::assertSelectorTextContains(
            '.stat-card:nth-child(3) .stat-card__value',
            '1'
        );

        /*
         * Le second médecin suit le patient, mais aucune
         * ordonnance ne lui appartient dans ces données.
         */
        $this->client->loginUser(
            $utilisateurSecondMedecin,
            'main'
        );

        $this->client->request(
            'GET',
            '/medecin/dashboard'
        );

        self::assertResponseIsSuccessful();

        self::assertSelectorCount(
            3,
            '.stat-card'
        );

        self::assertSelectorTextContains(
            '.stat-card:nth-child(1) .stat-card__value',
            '1'
        );

        self::assertSelectorTextContains(
            '.stat-card:nth-child(2) .stat-card__value',
            '0'
        );

        self::assertSelectorTextContains(
            '.stat-card:nth-child(3) .stat-card__value',
            '0'
        );

        self::assertSame(
            'ordonnlink_test',
            (string) $this->entityManager
                ->getConnection()
                ->fetchOne(
                    'SELECT DATABASE()'
                )
        );
    }}