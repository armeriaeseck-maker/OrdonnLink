<?php

namespace App\Tests\Controller;

use App\Tests\Factory\OrdonnanceTestDataFactory;
use App\Tests\Support\DatabaseTestHelper;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use App\Entity\Patient;
use App\Entity\Utilisateur;

final class PatientPriseEnChargeControllerTest extends WebTestCase
{
    private const ACTION_AUTORISATION =
    'AUTORISATION_PRISE_EN_CHARGE';

    private KernelBrowser $client;

    private EntityManagerInterface $entityManager;

    private OrdonnanceTestDataFactory $dataFactory;

    protected function setUp(): void
    {
        $this->client = static::createClient();

        /*
         * Le noyau reste actif afin de pouvoir vérifier
         * la base après les requêtes HTTP.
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

    public function testPatientConfirmePriseEnChargeEtJournalise(): void
    {
        /*
         * Par défaut, la factory crée une prise en charge :
         * - active ;
         * - non encore autorisée.
         */
        $donnees = $this->dataFactory->creer();

        $utilisateurPatient =
            $donnees['utilisateurPatient'];

        $patient =
            $donnees['patient'];

        $secondMedecin =
            $donnees['secondMedecin'];

        $priseEnCharge =
            $donnees['priseEnCharge'];

        $idUtilisateurPatient =
            $utilisateurPatient->getIdUtilisateur();

        $idPatient =
            $patient->getIdPatient();

        $idSecondMedecin =
            $secondMedecin->getIdMedecin();

        $idPriseEnCharge =
            $priseEnCharge->getIdPriseEnChargePatient();

        if (
            $idUtilisateurPatient === null
            || $idPatient === null
            || $idSecondMedecin === null
            || $idPriseEnCharge === null
        ) {
            self::fail(
                'Les données de test doivent être enregistrées.'
            );
        }

        $this->client->loginUser(
            $utilisateurPatient,
            'main'
        );

        /*
         * Le dashboard doit afficher la demande en attente
         * et les véritables formulaires Symfony.
         */
        $crawler = $this->client->request(
            'GET',
            '/patient/dashboard'
        );

        self::assertResponseIsSuccessful();

        $urlConfirmation = sprintf(
            '/patient/prise-en-charge/%d/confirmer',
            $idPriseEnCharge
        );

        $formulaires = $crawler->filter(
            sprintf(
                'form[action="%s"]',
                $urlConfirmation
            )
        );

        self::assertCount(
            1,
            $formulaires,
            'Le formulaire de confirmation doit être affiché.'
        );

        $formulaire = $formulaires->form();

        self::assertSame(
            'POST',
            strtoupper(
                $formulaire->getMethod()
            )
        );

        self::assertTrue(
            $formulaire->has('_token')
        );

        self::assertNotSame(
            '',
            (string) $formulaire['_token']
                ->getValue()
        );

        /*
         * Le véritable formulaire rendu est soumis.
         */
        $this->client->submit(
            $formulaire
        );

        self::assertResponseRedirects(
            '/patient/dashboard'
        );

        $this->client->followRedirect();

        self::assertResponseIsSuccessful();

        /*
         * La demande confirmée ne doit plus être affichée
         * dans la liste des demandes en attente.
         */
        self::assertSelectorNotExists(
            sprintf(
                'form[action="%s"]',
                $urlConfirmation
            )
        );

        $connection = $this->entityManager
            ->getConnection();

        /*
         * Vérification de l’autorisation en base.
         */
        $priseEnChargeEnBase =
            $connection->fetchAssociative(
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
            $priseEnChargeEnBase
        );

        self::assertSame(
            1,
            (int) $priseEnChargeEnBase['actif']
        );

        self::assertSame(
            1,
            (int) $priseEnChargeEnBase['autorisationConfirmee']
        );

        self::assertNotNull(
            $priseEnChargeEnBase['dateAutorisation']
        );

        self::assertNull(
            $priseEnChargeEnBase['dateFin']
        );

        self::assertSame(
            (string) $idSecondMedecin,
            (string) $priseEnChargeEnBase['fk_Medecin']
        );

        self::assertSame(
            (string) $idPatient,
            (string) $priseEnChargeEnBase['fk_Patient']
        );

        /*
         * Une confirmation réussie doit créer exactement
         * un journal d’autorisation.
         */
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
                  AND fk_Utilisateur = :utilisateur
                  AND fk_Patient = :patient
                ORDER BY dateAction DESC
                LIMIT 1
            SQL,
            [
                'action' => self::ACTION_AUTORISATION,
                'utilisateur' => $idUtilisateurPatient,
                'patient' => $idPatient,
            ]
        );

        self::assertIsArray(
            $journal,
            'La confirmation doit créer un journal d’autorisation.'
        );

        self::assertSame(
            self::ACTION_AUTORISATION,
            (string) $journal['action']
        );

        self::assertSame(
            (string) $idUtilisateurPatient,
            (string) $journal['fk_Utilisateur']
        );

        self::assertSame(
            (string) $idPatient,
            (string) $journal['fk_Patient']
        );

        /*
         * L’autorisation concerne une prise en charge,
         * pas une ordonnance particulière.
         */
        self::assertNull(
            $journal['fk_Ordonnance']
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

        $nombreJournaux = (int) $connection->fetchOne(
            <<<'SQL'
                SELECT COUNT(*)
                FROM journal_activite
                WHERE action = :action
                  AND fk_Utilisateur = :utilisateur
                  AND fk_Patient = :patient
            SQL,
            [
                'action' => self::ACTION_AUTORISATION,
                'utilisateur' => $idUtilisateurPatient,
                'patient' => $idPatient,
            ]
        );

        self::assertSame(
            1,
            $nombreJournaux
        );

        /*
         * Protection contre l’utilisation accidentelle
         * de la base de développement.
         */
        self::assertSame(
            'ordonnlink_test',
            (string) $connection->fetchOne(
                'SELECT DATABASE()'
            )
        );
    }
    public function testPatientRefusePriseEnChargeEtJournalise(): void
    {
        $donnees = $this->dataFactory->creer();

        $utilisateurPatient =
            $donnees['utilisateurPatient'];

        $patient =
            $donnees['patient'];

        $secondMedecin =
            $donnees['secondMedecin'];

        $priseEnCharge =
            $donnees['priseEnCharge'];

        $idUtilisateurPatient =
            $utilisateurPatient->getIdUtilisateur();

        $idPatient =
            $patient->getIdPatient();

        $idSecondMedecin =
            $secondMedecin->getIdMedecin();

        $idPriseEnCharge =
            $priseEnCharge->getIdPriseEnChargePatient();

        if (
            $idUtilisateurPatient === null
            || $idPatient === null
            || $idSecondMedecin === null
            || $idPriseEnCharge === null
        ) {
            self::fail(
                'Les données de test doivent être enregistrées.'
            );
        }

        $this->client->loginUser(
            $utilisateurPatient,
            'main'
        );

        /*
     * Le dashboard affiche la demande en attente
     * et son formulaire réel de refus.
     */
        $crawler = $this->client->request(
            'GET',
            '/patient/dashboard'
        );

        self::assertResponseIsSuccessful();

        $urlRefus = sprintf(
            '/patient/prise-en-charge/%d/refuser',
            $idPriseEnCharge
        );

        $formulaires = $crawler->filter(
            sprintf(
                'form[action="%s"]',
                $urlRefus
            )
        );

        self::assertCount(
            1,
            $formulaires,
            'Le formulaire de refus doit être affiché.'
        );

        $formulaire = $formulaires->form();

        self::assertSame(
            'POST',
            strtoupper(
                $formulaire->getMethod()
            )
        );

        self::assertTrue(
            $formulaire->has('_token')
        );

        self::assertNotSame(
            '',
            (string) $formulaire['_token']
                ->getValue()
        );

        $this->client->submit(
            $formulaire
        );

        self::assertResponseRedirects(
            '/patient/dashboard'
        );

        $this->client->followRedirect();

        self::assertResponseIsSuccessful();

        /*
     * Une demande refusée n’est plus en attente.
     */
        self::assertSelectorNotExists(
            sprintf(
                'form[action="%s"]',
                $urlRefus
            )
        );

        $connection = $this->entityManager
            ->getConnection();

        /*
     * Vérification de la clôture en base.
     */
        $priseEnChargeEnBase =
            $connection->fetchAssociative(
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
            $priseEnChargeEnBase
        );

        self::assertSame(
            0,
            (int) $priseEnChargeEnBase['actif']
        );

        self::assertSame(
            0,
            (int) $priseEnChargeEnBase['autorisationConfirmee']
        );

        self::assertNull(
            $priseEnChargeEnBase['dateAutorisation']
        );

        self::assertNotNull(
            $priseEnChargeEnBase['dateFin']
        );

        self::assertSame(
            (string) $idSecondMedecin,
            (string) $priseEnChargeEnBase['fk_Medecin']
        );

        self::assertSame(
            (string) $idPatient,
            (string) $priseEnChargeEnBase['fk_Patient']
        );

        /*
     * Un refus réussi doit créer exactement
     * un journal REFUS_PRISE_EN_CHARGE.
     */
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
              AND fk_Utilisateur = :utilisateur
              AND fk_Patient = :patient
            ORDER BY dateAction DESC
            LIMIT 1
        SQL,
            [
                'action' => 'REFUS_PRISE_EN_CHARGE',
                'utilisateur' => $idUtilisateurPatient,
                'patient' => $idPatient,
            ]
        );

        self::assertIsArray(
            $journal,
            'Le refus doit créer un journal d’activité.'
        );

        self::assertSame(
            'REFUS_PRISE_EN_CHARGE',
            (string) $journal['action']
        );

        self::assertSame(
            (string) $idUtilisateurPatient,
            (string) $journal['fk_Utilisateur']
        );

        self::assertSame(
            (string) $idPatient,
            (string) $journal['fk_Patient']
        );

        self::assertNull(
            $journal['fk_Ordonnance']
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

        $nombreJournaux = (int) $connection->fetchOne(
            <<<'SQL'
            SELECT COUNT(*)
            FROM journal_activite
            WHERE action = :action
              AND fk_Utilisateur = :utilisateur
              AND fk_Patient = :patient
        SQL,
            [
                'action' => 'REFUS_PRISE_EN_CHARGE',
                'utilisateur' => $idUtilisateurPatient,
                'patient' => $idPatient,
            ]
        );

        self::assertSame(
            1,
            $nombreJournaux
        );

        self::assertSame(
            'ordonnlink_test',
            (string) $connection->fetchOne(
                'SELECT DATABASE()'
            )
        );
    }
    public function testPatientNePeutPasConfirmerAvecJetonCsrfInvalide(): void
    {
        $donnees = $this->dataFactory->creer();

        $utilisateurPatient =
            $donnees['utilisateurPatient'];

        $patient =
            $donnees['patient'];

        $priseEnCharge =
            $donnees['priseEnCharge'];

        $idUtilisateurPatient =
            $utilisateurPatient->getIdUtilisateur();

        $idPatient =
            $patient->getIdPatient();

        $idPriseEnCharge =
            $priseEnCharge->getIdPriseEnChargePatient();

        if (
            $idUtilisateurPatient === null
            || $idPatient === null
            || $idPriseEnCharge === null
        ) {
            self::fail(
                'Les données de test doivent être enregistrées.'
            );
        }

        $this->client->loginUser(
            $utilisateurPatient,
            'main'
        );

        /*
     * Initialise une véritable session HTTP
     * pour le patient connecté.
     */
        $this->client->request(
            'GET',
            '/patient/dashboard'
        );

        self::assertResponseIsSuccessful();

        /*
     * La confirmation est volontairement envoyée
     * avec un jeton CSRF incorrect.
     */
        $this->client->request(
            'POST',
            sprintf(
                '/patient/prise-en-charge/%d/confirmer',
                $idPriseEnCharge
            ),
            [
                '_token' => 'jeton-csrf-invalide',
            ]
        );

        self::assertResponseStatusCodeSame(
            403
        );

        $connection = $this->entityManager
            ->getConnection();

        /*
     * La prise en charge doit rester active,
     * mais non autorisée.
     */

        $priseEnChargeEnBase = $connection->fetchAssociative(
            <<<'SQL'
        SELECT
            actif,
            autorisationConfirmee,
            dateAutorisation,
            dateFin,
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
            $priseEnChargeEnBase
        );

        self::assertSame(
            1,
            (int) $priseEnChargeEnBase['actif']
        );

        self::assertSame(
            0,
            (int) $priseEnChargeEnBase['autorisationConfirmee']
        );

        self::assertNull(
            $priseEnChargeEnBase['dateAutorisation']
        );

        self::assertNull(
            $priseEnChargeEnBase['dateFin']
        );

        self::assertSame(
            (string) $idPatient,
            (string) $priseEnChargeEnBase['fk_Patient']
        );

        /*
     * Une tentative refusée ne doit créer aucun
     * journal d’autorisation.
     */
        $nombreAutorisations = (int) $connection->fetchOne(
            <<<'SQL'
            SELECT COUNT(*)
            FROM journal_activite
            WHERE action = :action
              AND fk_Utilisateur = :utilisateur
              AND fk_Patient = :patient
        SQL,
            [
                'action' => self::ACTION_AUTORISATION,
                'utilisateur' => $idUtilisateurPatient,
                'patient' => $idPatient,
            ]
        );

        self::assertSame(
            0,
            $nombreAutorisations
        );

        /*
     * La tentative ne doit pas non plus être enregistrée
     * comme un refus métier du patient.
     */
        $nombreRefus = (int) $connection->fetchOne(
            <<<'SQL'
            SELECT COUNT(*)
            FROM journal_activite
            WHERE action = :action
              AND fk_Utilisateur = :utilisateur
              AND fk_Patient = :patient
        SQL,
            [
                'action' => 'REFUS_PRISE_EN_CHARGE',
                'utilisateur' => $idUtilisateurPatient,
                'patient' => $idPatient,
            ]
        );

        self::assertSame(
            0,
            $nombreRefus
        );

        self::assertSame(
            'ordonnlink_test',
            (string) $connection->fetchOne(
                'SELECT DATABASE()'
            )
        );
    }
    public function testAutrePatientNePeutPasConfirmerLaDemande(): void
    {
        $donnees = $this->dataFactory->creer();

        $patientProprietaire =
            $donnees['patient'];

        $priseEnCharge =
            $donnees['priseEnCharge'];

        $idPatientProprietaire =
            $patientProprietaire->getIdPatient();

        $idPriseEnCharge =
            $priseEnCharge->getIdPriseEnChargePatient();

        if (
            $idPatientProprietaire === null
            || $idPriseEnCharge === null
        ) {
            self::fail(
                'Les données de test doivent être enregistrées.'
            );
        }

        /*
     * Création d’un second compte patient distinct.
     */
        $suffixe = bin2hex(
            random_bytes(6)
        );

        $utilisateurAutrePatient = (new Utilisateur())
            ->setEmail(
                sprintf(
                    'autre.patient.%s@ordonnlink.test',
                    $suffixe
                )
            )
            ->setRoles([
                'ROLE_PATIENT',
            ])
            ->setPassword(
                'hash-test-autre-patient'
            )
            ->setActif(true);

        $autrePatient = (new Patient())
            ->setNom(
                'Autre'
            )
            ->setPrenom(
                'Patient'
            )
            ->setNumeroSecuriteSociale(
                sprintf(
                    'AUTRE-TEST-%s',
                    $suffixe
                )
            )
            ->setDateNaissance(
                new \DateTimeImmutable(
                    '1992-02-02'
                )
            )
            ->setAdresse(
                'Adresse autre patient'
            )
            ->setTelephone(
                '0600000099'
            )
            ->setUtilisateur(
                $utilisateurAutrePatient
            );

        $this->entityManager->persist(
            $utilisateurAutrePatient
        );

        $this->entityManager->persist(
            $autrePatient
        );

        $this->entityManager->flush();

        $idUtilisateurAutrePatient =
            $utilisateurAutrePatient->getIdUtilisateur();

        $idAutrePatient =
            $autrePatient->getIdPatient();

        if (
            $idUtilisateurAutrePatient === null
            || $idAutrePatient === null
        ) {
            self::fail(
                'Le second patient doit être enregistré.'
            );
        }

        $this->client->loginUser(
            $utilisateurAutrePatient,
            'main'
        );

        /*
     * La demande appartient au patient principal.
     * Le second patient tente directement de la confirmer.
     *
     * La vérification de propriété est réalisée avant
     * celle du jeton CSRF dans le contrôleur.
     */
        $this->client->request(
            'POST',
            sprintf(
                '/patient/prise-en-charge/%d/confirmer',
                $idPriseEnCharge
            ),
            [
                '_token' => 'jeton-non-utilise',
            ]
        );

        self::assertResponseStatusCodeSame(
            403
        );

        $connection = $this->entityManager
            ->getConnection();

        /*
     * La prise en charge du patient principal
     * doit rester totalement inchangée.
     */
        $priseEnChargeEnBase =
            $connection->fetchAssociative(
                <<<'SQL'
                SELECT
                    actif,
                    autorisationConfirmee,
                    dateAutorisation,
                    dateFin,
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
            $priseEnChargeEnBase
        );

        self::assertSame(
            1,
            (int) $priseEnChargeEnBase['actif']
        );

        self::assertSame(
            0,
            (int) $priseEnChargeEnBase['autorisationConfirmee']
        );

        self::assertNull(
            $priseEnChargeEnBase['dateAutorisation']
        );

        self::assertNull(
            $priseEnChargeEnBase['dateFin']
        );

        self::assertSame(
            (string) $idPatientProprietaire,
            (string) $priseEnChargeEnBase['fk_Patient']
        );

        /*
     * Aucun journal d’autorisation ne doit être créé
     * pour le patient propriétaire ou l’autre patient.
     */
        $nombreAutorisations = (int) $connection->fetchOne(
            <<<'SQL'
            SELECT COUNT(*)
            FROM journal_activite
            WHERE action = :action
              AND (
                    fk_Patient = :patientProprietaire
                    OR fk_Patient = :autrePatient
                  )
        SQL,
            [
                'action' => self::ACTION_AUTORISATION,
                'patientProprietaire' => $idPatientProprietaire,
                'autrePatient' => $idAutrePatient,
            ]
        );

        self::assertSame(
            0,
            $nombreAutorisations
        );

        /*
     * La tentative interdite ne doit pas non plus
     * créer un journal de refus métier.
     */
        $nombreRefus = (int) $connection->fetchOne(
            <<<'SQL'
            SELECT COUNT(*)
            FROM journal_activite
            WHERE action = :action
              AND (
                    fk_Patient = :patientProprietaire
                    OR fk_Patient = :autrePatient
                  )
        SQL,
            [
                'action' => 'REFUS_PRISE_EN_CHARGE',
                'patientProprietaire' => $idPatientProprietaire,
                'autrePatient' => $idAutrePatient,
            ]
        );

        self::assertSame(
            0,
            $nombreRefus
        );

        /*
     * Aucun journal ne doit être associé au compte
     * du patient non propriétaire.
     */
        $nombreJournauxAutrePatient =
            (int) $connection->fetchOne(
                <<<'SQL'
                SELECT COUNT(*)
                FROM journal_activite
                WHERE fk_Utilisateur = :utilisateur
            SQL,
                [
                    'utilisateur' =>
                    $idUtilisateurAutrePatient,
                ]
            );

        self::assertSame(
            0,
            $nombreJournauxAutrePatient
        );

        self::assertSame(
            'ordonnlink_test',
            (string) $connection->fetchOne(
                'SELECT DATABASE()'
            )
        );
    }
    public function testPatientNePeutPasConfirmerDeuxFoisLaMemePriseEnCharge(): void
    {
        $donnees = $this->dataFactory->creer();

        $utilisateurPatient =
            $donnees['utilisateurPatient'];

        $patient =
            $donnees['patient'];

        $priseEnCharge =
            $donnees['priseEnCharge'];

        $idUtilisateurPatient =
            $utilisateurPatient->getIdUtilisateur();

        $idPatient =
            $patient->getIdPatient();

        $idPriseEnCharge =
            $priseEnCharge->getIdPriseEnChargePatient();

        if (
            $idUtilisateurPatient === null
            || $idPatient === null
            || $idPriseEnCharge === null
        ) {
            self::fail(
                'Les données de test doivent être enregistrées.'
            );
        }

        $this->client->loginUser(
            $utilisateurPatient,
            'main'
        );

        /*
     * Récupération du formulaire réel et du jeton CSRF.
     */
        $crawler = $this->client->request(
            'GET',
            '/patient/dashboard'
        );

        self::assertResponseIsSuccessful();

        $urlConfirmation = sprintf(
            '/patient/prise-en-charge/%d/confirmer',
            $idPriseEnCharge
        );

        $formulaires = $crawler->filter(
            sprintf(
                'form[action="%s"]',
                $urlConfirmation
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
     * Première confirmation autorisée.
     */
        $this->client->submit(
            $formulaire
        );

        self::assertResponseRedirects(
            '/patient/dashboard'
        );

        /*
     * La même confirmation est envoyée une deuxième fois.
     * Le contrôleur doit la refuser fonctionnellement
     * et rediriger sans créer de nouvelle autorisation.
     */
        $this->client->request(
            'POST',
            $urlConfirmation,
            [
                '_token' => $jetonCsrf,
            ]
        );

        self::assertResponseRedirects(
            '/patient/dashboard'
        );

        $this->client->followRedirect();

        self::assertResponseIsSuccessful();

        /*
     * La demande déjà traitée ne doit plus apparaître
     * dans la liste des demandes en attente.
     */
        self::assertSelectorNotExists(
            sprintf(
                'form[action="%s"]',
                $urlConfirmation
            )
        );

        $connection = $this->entityManager
            ->getConnection();

        /*
     * La prise en charge reste active et autorisée.
     */
        $priseEnChargeEnBase =
            $connection->fetchAssociative(
                <<<'SQL'
                SELECT
                    actif,
                    autorisationConfirmee,
                    dateAutorisation,
                    dateFin,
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
            $priseEnChargeEnBase
        );

        self::assertSame(
            1,
            (int) $priseEnChargeEnBase['actif']
        );

        self::assertSame(
            1,
            (int) $priseEnChargeEnBase['autorisationConfirmee']
        );

        self::assertNotNull(
            $priseEnChargeEnBase['dateAutorisation']
        );

        self::assertNull(
            $priseEnChargeEnBase['dateFin']
        );

        self::assertSame(
            (string) $idPatient,
            (string) $priseEnChargeEnBase['fk_Patient']
        );

        /*
     * Seule la première confirmation doit générer
     * un journal d’autorisation.
     */
        $nombreAutorisations = (int) $connection->fetchOne(
            <<<'SQL'
            SELECT COUNT(*)
            FROM journal_activite
            WHERE action = :action
              AND fk_Utilisateur = :utilisateur
              AND fk_Patient = :patient
        SQL,
            [
                'action' => self::ACTION_AUTORISATION,
                'utilisateur' => $idUtilisateurPatient,
                'patient' => $idPatient,
            ]
        );

        self::assertSame(
            1,
            $nombreAutorisations
        );

        /*
     * La seconde tentative ne doit pas être enregistrée
     * comme un refus métier.
     */
        $nombreRefus = (int) $connection->fetchOne(
            <<<'SQL'
            SELECT COUNT(*)
            FROM journal_activite
            WHERE action = :action
              AND fk_Utilisateur = :utilisateur
              AND fk_Patient = :patient
        SQL,
            [
                'action' => 'REFUS_PRISE_EN_CHARGE',
                'utilisateur' => $idUtilisateurPatient,
                'patient' => $idPatient,
            ]
        );

        self::assertSame(
            0,
            $nombreRefus
        );

        self::assertSame(
            'ordonnlink_test',
            (string) $connection->fetchOne(
                'SELECT DATABASE()'
            )
        );
    }
public function testPatientNePeutPasRefuserDeuxFoisLaMemePriseEnCharge(): void
{
    $donnees = $this->dataFactory->creer();

    $utilisateurPatient =
        $donnees['utilisateurPatient'];

    $patient =
        $donnees['patient'];

    $priseEnCharge =
        $donnees['priseEnCharge'];

    $idUtilisateurPatient =
        $utilisateurPatient->getIdUtilisateur();

    $idPatient =
        $patient->getIdPatient();

    $idPriseEnCharge =
        $priseEnCharge->getIdPriseEnChargePatient();

    if (
        $idUtilisateurPatient === null
        || $idPatient === null
        || $idPriseEnCharge === null
    ) {
        self::fail(
            'Les données de test doivent être enregistrées.'
        );
    }

    $this->client->loginUser(
        $utilisateurPatient,
        'main'
    );

    /*
     * Récupération du formulaire réel de refus
     * et de son jeton CSRF.
     */
    $crawler = $this->client->request(
        'GET',
        '/patient/dashboard'
    );

    self::assertResponseIsSuccessful();

    $urlRefus = sprintf(
        '/patient/prise-en-charge/%d/refuser',
        $idPriseEnCharge
    );

    $formulaires = $crawler->filter(
        sprintf(
            'form[action="%s"]',
            $urlRefus
        )
    );

    self::assertCount(
        1,
        $formulaires
    );

    $formulaire = $formulaires->form();

    self::assertSame(
        'POST',
        strtoupper(
            $formulaire->getMethod()
        )
    );

    $jetonCsrf = (string) $formulaire['_token']
        ->getValue();

    self::assertNotSame(
        '',
        $jetonCsrf
    );

    /*
     * Premier refus autorisé.
     */
    $this->client->submit(
        $formulaire
    );

    self::assertResponseRedirects(
        '/patient/dashboard'
    );

    /*
     * Le même refus est envoyé une deuxième fois.
     * La prise en charge étant déjà clôturée, le
     * contrôleur doit rediriger sans nouvel effet.
     */
    $this->client->request(
        'POST',
        $urlRefus,
        [
            '_token' => $jetonCsrf,
        ]
    );

    self::assertResponseRedirects(
        '/patient/dashboard'
    );

    $this->client->followRedirect();

    self::assertResponseIsSuccessful();

    /*
     * La demande clôturée ne doit plus figurer
     * parmi les demandes en attente.
     */
    self::assertSelectorNotExists(
        sprintf(
            'form[action="%s"]',
            $urlRefus
        )
    );

    $connection = $this->entityManager
        ->getConnection();

    /*
     * La prise en charge doit rester clôturée
     * et non autorisée.
     */
    $priseEnChargeEnBase =
        $connection->fetchAssociative(
            <<<'SQL'
                SELECT
                    actif,
                    autorisationConfirmee,
                    dateAutorisation,
                    dateFin,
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
        $priseEnChargeEnBase
    );

    self::assertSame(
        0,
        (int) $priseEnChargeEnBase['actif']
    );

    self::assertSame(
        0,
        (int) $priseEnChargeEnBase[
            'autorisationConfirmee'
        ]
    );

    self::assertNull(
        $priseEnChargeEnBase['dateAutorisation']
    );

    self::assertNotNull(
        $priseEnChargeEnBase['dateFin']
    );

    self::assertSame(
        (string) $idPatient,
        (string) $priseEnChargeEnBase['fk_Patient']
    );

    /*
     * Seul le premier refus doit avoir créé
     * un journal REFUS_PRISE_EN_CHARGE.
     */
    $nombreRefus = (int) $connection->fetchOne(
        <<<'SQL'
            SELECT COUNT(*)
            FROM journal_activite
            WHERE action = :action
              AND fk_Utilisateur = :utilisateur
              AND fk_Patient = :patient
        SQL,
        [
            'action' => 'REFUS_PRISE_EN_CHARGE',
            'utilisateur' => $idUtilisateurPatient,
            'patient' => $idPatient,
        ]
    );

    self::assertSame(
        1,
        $nombreRefus
    );

    /*
     * Aucun journal d’autorisation ne doit exister.
     */
    $nombreAutorisations = (int) $connection->fetchOne(
        <<<'SQL'
            SELECT COUNT(*)
            FROM journal_activite
            WHERE action = :action
              AND fk_Utilisateur = :utilisateur
              AND fk_Patient = :patient
        SQL,
        [
            'action' => self::ACTION_AUTORISATION,
            'utilisateur' => $idUtilisateurPatient,
            'patient' => $idPatient,
        ]
    );

    self::assertSame(
        0,
        $nombreAutorisations
    );

    self::assertSame(
        'ordonnlink_test',
        (string) $connection->fetchOne(
            'SELECT DATABASE()'
        )
    );
}

}
