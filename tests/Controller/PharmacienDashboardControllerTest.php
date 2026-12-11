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

        $patient =
            $donnees['patient'];

        $ordonnance =
            $donnees['ordonnance'];

        $idOrdonnance =
            $ordonnance->getIdOrdonnance();

        $idPharmacien =
            $pharmacien->getIdPharmacien();

        $idPatient =
            $patient->getIdPatient();

        $idUtilisateurPharmacien =
            $utilisateurPharmacien->getIdUtilisateur();

        if (
            $idOrdonnance === null
            || $idPharmacien === null
            || $idPatient === null
            || $idUtilisateurPharmacien === null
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

        self::assertResponseRedirects(
            '/pharmacien/dashboard'
        );

        $connection = $this->entityManager
            ->getConnection();

        /*
     * Vérification de la délivrance créée.
     */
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
     * Vérification du changement de statut.
     */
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

        /*
     * Vérification du journal de la délivrance.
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
              AND fk_Ordonnance = :ordonnance
            LIMIT 1
        SQL,
            [
                'action' => 'DELIVRANCE_ORDONNANCE',
                'ordonnance' => $idOrdonnance,
            ]
        );

        self::assertIsArray(
            $journal,
            'La délivrance réussie doit créer un journal d’activité.'
        );

        self::assertSame(
            'DELIVRANCE_ORDONNANCE',
            (string) $journal['action']
        );

        self::assertSame(
            (string) $idUtilisateurPharmacien,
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

        /*
     * Une seule journalisation doit être créée.
     */
        $nombreJournaux = (int) $connection->fetchOne(
            <<<'SQL'
            SELECT COUNT(*)
            FROM journal_activite
            WHERE action = :action
              AND fk_Ordonnance = :ordonnance
        SQL,
            [
                'action' => 'DELIVRANCE_ORDONNANCE',
                'ordonnance' => $idOrdonnance,
            ]
        );

        self::assertSame(
            1,
            $nombreJournaux
        );

        /*
     * Protection contre toute utilisation accidentelle
     * de la base de développement.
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

        /*
     * Récupération du formulaire réel et du jeton CSRF.
     */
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
     * La deuxième tentative doit être refusée.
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

        /*
     * Une seule délivrance doit exister.
     */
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
     * Seule la première délivrance réussie doit avoir
     * créé un journal. La tentative refusée ne doit pas
     * créer de deuxième journal.
     */
        $nombreJournaux = (int) $connection->fetchOne(
            <<<'SQL'
            SELECT COUNT(*)
            FROM journal_activite
            WHERE action = :action
              AND fk_Ordonnance = :ordonnance
        SQL,
            [
                'action' => 'DELIVRANCE_ORDONNANCE',
                'ordonnance' => $idOrdonnance,
            ]
        );

        self::assertSame(
            1,
            $nombreJournaux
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


    public function testPharmacienNePeutPasDelivrerUneOrdonnanceExpiree(): void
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

        /*
     * L’ordonnance est encore ACTIVE et non expirée.
     * Le formulaire fournit un véritable jeton CSRF.
     */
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
     * L’ordonnance reste ACTIVE mais devient expirée.
     */
        $ordonnance->setDateExpiration(
            new \DateTimeImmutable(
                'yesterday'
            )
        );

        $this->entityManager->flush();

        /*
     * La consultation doit être refusée.
     */
        $this->client->request(
            'GET',
            $urlConsultation
        );

        self::assertResponseStatusCodeSame(
            403
        );

        /*
     * La délivrance directe doit également être refusée.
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

        /*
     * Aucune délivrance ne doit être créée.
     */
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
            0,
            $nombreDelivrances
        );

        /*
     * Aucun journal de délivrance réussie
     * ne doit être créé.
     */
        $nombreJournaux = (int) $connection->fetchOne(
            <<<'SQL'
            SELECT COUNT(*)
            FROM journal_activite
            WHERE action = :action
              AND fk_Ordonnance = :ordonnance
        SQL,
            [
                'action' => 'DELIVRANCE_ORDONNANCE',
                'ordonnance' => $idOrdonnance,
            ]
        );

        self::assertSame(
            0,
            $nombreJournaux
        );

        /*
     * L’expiration ne modifie pas automatiquement
     * le statut stocké de l’ordonnance.
     */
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
            'ACTIVE',
            (string) $statutOrdonnance
        );

        self::assertSame(
            'ordonnlink_test',
            (string) $connection->fetchOne(
                'SELECT DATABASE()'
            )
        );
    }


    public function testPharmacienNePeutPasDelivrerAvecJetonCsrfInvalide(): void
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

        /*
     * Initialise la session HTTP du pharmacien.
     */
        $this->client->request(
            'GET',
            '/pharmacien/dashboard'
        );

        self::assertResponseIsSuccessful();

        /*
     * Envoi volontaire d’un jeton CSRF incorrect.
     */
        $this->client->request(
            'POST',
            sprintf(
                '/pharmacien/ordonnances/%d/delivrer',
                $idOrdonnance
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
     * Aucune délivrance ne doit être créée.
     */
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
            0,
            $nombreDelivrances
        );

        /*
     * Aucun journal de délivrance réussie
     * ne doit être créé.
     */
        $nombreJournaux = (int) $connection->fetchOne(
            <<<'SQL'
            SELECT COUNT(*)
            FROM journal_activite
            WHERE action = :action
              AND fk_Ordonnance = :ordonnance
        SQL,
            [
                'action' => 'DELIVRANCE_ORDONNANCE',
                'ordonnance' => $idOrdonnance,
            ]
        );

        self::assertSame(
            0,
            $nombreJournaux
        );

        /*
     * Le statut doit rester ACTIVE.
     */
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
            'ACTIVE',
            (string) $statutOrdonnance
        );

        self::assertSame(
            'ordonnlink_test',
            (string) $connection->fetchOne(
                'SELECT DATABASE()'
            )
        );
    }

    public function testPharmacienNePeutPasDelivrerUneOrdonnanceArchivee(): void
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

        /*
     * L’ordonnance est encore ACTIVE. Le formulaire
     * fournit donc un véritable jeton CSRF.
     */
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
     * L’ordonnance devient ensuite ARCHIVEE.
     */
        $ordonnance->setStatut(
            'ARCHIVEE'
        );

        $this->entityManager->flush();

        /*
     * La consultation doit être refusée.
     */
        $this->client->request(
            'GET',
            $urlConsultation
        );

        self::assertResponseStatusCodeSame(
            403
        );

        /*
     * La délivrance directe doit également être refusée,
     * même avec le véritable jeton CSRF.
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

        /*
     * Aucune délivrance ne doit être créée.
     */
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
            0,
            $nombreDelivrances
        );

        /*
     * Aucun journal de délivrance réussie
     * ne doit être créé.
     */
        $nombreJournaux = (int) $connection->fetchOne(
            <<<'SQL'
            SELECT COUNT(*)
            FROM journal_activite
            WHERE action = :action
              AND fk_Ordonnance = :ordonnance
        SQL,
            [
                'action' => 'DELIVRANCE_ORDONNANCE',
                'ordonnance' => $idOrdonnance,
            ]
        );

        self::assertSame(
            0,
            $nombreJournaux
        );

        /*
     * Le statut ARCHIVEE doit être conservé.
     */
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
            'ARCHIVEE',
            (string) $statutOrdonnance
        );

        self::assertSame(
            'ordonnlink_test',
            (string) $connection->fetchOne(
                'SELECT DATABASE()'
            )
        );
    }

    public function testPharmacienRechercheUneOrdonnanceParQrCode(): void
    {
        $donnees = $this->dataFactory->creer();

        $utilisateurPharmacien =
            $donnees['utilisateurPharmacien'];

        $ordonnance =
            $donnees['ordonnance'];

        $patient =
            $donnees['patient'];

        $idOrdonnance =
            $ordonnance->getIdOrdonnance();

        $idPatient =
            $patient->getIdPatient();

        $idUtilisateurPharmacien =
            $utilisateurPharmacien->getIdUtilisateur();

        $qrCode =
            $ordonnance->getQrCode();

        if (
            $idOrdonnance === null
            || $idPatient === null
            || $idUtilisateurPharmacien === null
            || $qrCode === null
        ) {
            self::fail(
                'Les données de test doivent être enregistrées avec un QR Code.'
            );
        }

        $connection = $this->entityManager
            ->getConnection();

        /*
         * Aucune vérification QR ne doit exister avant
         * l’exécution de la recherche.
         */
        $nombreJournauxAvant = (int) $connection->fetchOne(
            <<<'SQL'
                SELECT COUNT(*)
                FROM journal_activite
                WHERE action = :action
                  AND fk_Ordonnance = :ordonnance
            SQL,
            [
                'action' =>
                    'VERIFICATION_QR_ORDONNANCE',
                'ordonnance' => $idOrdonnance,
            ]
        );

        self::assertSame(
            0,
            $nombreJournauxAvant
        );

        $this->client->loginUser(
            $utilisateurPharmacien,
            'main'
        );

        /*
         * Le QR Code est volontairement entouré d’espaces
         * et converti en majuscules pour vérifier sa
         * normalisation par le repository.
         */
        $this->client->request(
            'GET',
            '/pharmacien/dashboard',
            [
                'qrCode' => sprintf(
                    '  %s  ',
                    strtoupper($qrCode)
                ),
            ]
        );

        self::assertResponseRedirects(
            sprintf(
                '/ordonnances/%d',
                $idOrdonnance
            )
        );

        /*
         * La recherche QR doit créer une trace avant la
         * redirection vers la consultation détaillée.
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
                  AND fk_Ordonnance = :ordonnance
                ORDER BY dateAction DESC
                LIMIT 1
            SQL,
            [
                'action' =>
                    'VERIFICATION_QR_ORDONNANCE',
                'ordonnance' => $idOrdonnance,
            ]
        );

        self::assertIsArray(
            $journal,
            'Le journal de vérification QR doit exister.'
        );

        self::assertSame(
            'VERIFICATION_QR_ORDONNANCE',
            (string) $journal['action']
        );

        self::assertSame(
            (string) $idUtilisateurPharmacien,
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

        $details = (string) $journal['details'];

        self::assertStringContainsString(
            sprintf(
                'Vérification QR de l’ordonnance %d.',
                $idOrdonnance
            ),
            $details
        );

        self::assertStringContainsString(
            'État constaté : ACTIVE.',
            $details
        );

        /*
         * Le journal ne doit contenir ni le jeton QR,
         * ni le diagnostic, ni les informations médicales
         * provenant de la prescription.
         */
        self::assertStringNotContainsString(
            strtolower($qrCode),
            strtolower($details)
        );

        self::assertStringNotContainsString(
            'Médicament fictif',
            $details
        );

        self::assertStringNotContainsString(
            (string) $ordonnance->getDiagnostic(),
            $details
        );

        $nombreJournauxApres = (int) $connection->fetchOne(
            <<<'SQL'
                SELECT COUNT(*)
                FROM journal_activite
                WHERE action = :action
                  AND fk_Ordonnance = :ordonnance
            SQL,
            [
                'action' =>
                    'VERIFICATION_QR_ORDONNANCE',
                'ordonnance' => $idOrdonnance,
            ]
        );

        self::assertSame(
            $nombreJournauxAvant + 1,
            $nombreJournauxApres
        );

        /*
         * L’ordonnance active doit ensuite rester
         * consultable par le pharmacien.
         */
        $this->client->followRedirect();

        self::assertResponseIsSuccessful();

        self::assertSelectorTextContains(
            'body',
            sprintf(
                'Ordonnance n° %d',
                $idOrdonnance
            )
        );

        self::assertSelectorTextContains(
            'body',
            'Médicament fictif'
        );

        /*
         * La consultation après redirection ne doit pas
         * produire une deuxième vérification QR.
         */
        $nombreJournauxFinal = (int) $connection->fetchOne(
            <<<'SQL'
                SELECT COUNT(*)
                FROM journal_activite
                WHERE action = :action
                  AND fk_Ordonnance = :ordonnance
            SQL,
            [
                'action' =>
                    'VERIFICATION_QR_ORDONNANCE',
                'ordonnance' => $idOrdonnance,
            ]
        );

        self::assertSame(
            $nombreJournauxApres,
            $nombreJournauxFinal
        );

        /*
         * Protection finale contre une exécution
         * dans la base de développement.
         */
        self::assertSame(
            'ordonnlink_test',
            (string) $connection->fetchOne(
                'SELECT DATABASE()'
            )
        );
    }
    public function testRechercheQrMalFormeAfficheUneErreur(): void
    {
        $donnees = $this->dataFactory->creer();

        $utilisateurPharmacien =
            $donnees['utilisateurPharmacien'];

        $qrCodeInvalide =
            'qr-invalide';

        $this->client->loginUser(
            $utilisateurPharmacien,
            'main'
        );

        $this->client->request(
            'GET',
            '/pharmacien/dashboard',
            [
                'qrCode' => $qrCodeInvalide,
            ]
        );

        self::assertResponseStatusCodeSame(
            404
        );

        self::assertSelectorTextContains(
            'body',
            'Aucune ordonnance ne correspond à ce QR Code.'
        );

        self::assertInputValueSame(
            'qrCode',
            $qrCodeInvalide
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
    public function testRechercheQrValideMaisInconnuAfficheUneErreur(): void
    {
        $donnees = $this->dataFactory->creer();

        $utilisateurPharmacien =
            $donnees['utilisateurPharmacien'];

        $qrCodeExistant = strtolower(
            (string) $donnees['ordonnance']
                ->getQrCode()
        );

        $qrCodeInconnu =
            str_repeat('f', 32);

        if ($qrCodeInconnu === $qrCodeExistant) {
            $qrCodeInconnu =
                str_repeat('e', 32);
        }

        $this->client->loginUser(
            $utilisateurPharmacien,
            'main'
        );

        $this->client->request(
            'GET',
            '/pharmacien/dashboard',
            [
                'qrCode' => $qrCodeInconnu,
            ]
        );

        self::assertResponseStatusCodeSame(
            404
        );

        self::assertSelectorTextContains(
            'body',
            'Aucune ordonnance ne correspond à ce QR Code.'
        );

        self::assertInputValueSame(
            'qrCode',
            $qrCodeInconnu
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
    public function testRechercheQrOrdonnanceArchiveeAfficheUneErreur(): void
    {
        $donnees = $this->dataFactory->creer(
            statutOrdonnance: 'ARCHIVEE'
        );

        $utilisateurPharmacien =
            $donnees['utilisateurPharmacien'];

        $ordonnance =
            $donnees['ordonnance'];

        $qrCode =
            $ordonnance->getQrCode();

        $idOrdonnance =
            $ordonnance->getIdOrdonnance();

        if (
            $qrCode === null
            || $idOrdonnance === null
        ) {
            self::fail(
                'L’ordonnance de test doit être enregistrée avec un QR Code.'
            );
        }

        $this->client->loginUser(
            $utilisateurPharmacien,
            'main'
        );

        $this->client->request(
            'GET',
            '/pharmacien/dashboard',
            [
                'qrCode' => $qrCode,
            ]
        );

        self::assertResponseStatusCodeSame(
            403
        );

        self::assertSelectorTextContains(
            'body',
            'Ordonnance archivée'
        );

        self::assertSelectorTextContains(
            'body',
            'Cette ordonnance est archivée et ne peut pas être délivrée.'
        );

        self::assertSelectorTextContains(
            '.badge--warning',
            'ARCHIVEE'
        );

        self::assertSelectorTextNotContains(
            'body',
            (string) $ordonnance->getDiagnostic()
        );

        self::assertSelectorTextNotContains(
            'body',
            'Médicament fictif'
        );

        self::assertInputValueSame(
            'qrCode',
            $qrCode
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
            0,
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
            'ARCHIVEE',
            (string) $statutOrdonnance
        );

        self::assertSame(
            'ordonnlink_test',
            (string) $connection->fetchOne(
                'SELECT DATABASE()'
            )
        );
    }
    public function testRechercheQrOrdonnanceExpireeAfficheUneErreur(): void
    {
        $donnees = $this->dataFactory->creer();

        $utilisateurPharmacien =
            $donnees['utilisateurPharmacien'];

        $ordonnance =
            $donnees['ordonnance'];

        $qrCode =
            $ordonnance->getQrCode();

        $idOrdonnance =
            $ordonnance->getIdOrdonnance();

        if (
            $qrCode === null
            || $idOrdonnance === null
        ) {
            self::fail(
                'L’ordonnance de test doit être enregistrée avec un QR Code.'
            );
        }

        /*
         * L’ordonnance reste ACTIVE, mais elle devient expirée.
         */
        $ordonnance->setDateExpiration(
            new \DateTimeImmutable(
                'yesterday'
            )
        );

        $this->entityManager->flush();

        $this->client->loginUser(
            $utilisateurPharmacien,
            'main'
        );

        $this->client->request(
            'GET',
            '/pharmacien/dashboard',
            [
                'qrCode' => $qrCode,
            ]
        );

        self::assertResponseStatusCodeSame(
            403
        );

        self::assertSelectorTextContains(
            'body',
            'Ordonnance expirée'
        );

        self::assertSelectorTextContains(
            'body',
            'Cette ordonnance a dépassé sa date d’expiration et ne peut pas être délivrée.'
        );

        self::assertSelectorTextContains(
            '.badge--danger',
            'EXPIREE'
        );

        self::assertSelectorTextNotContains(
            'body',
            (string) $ordonnance->getDiagnostic()
        );

        self::assertSelectorTextNotContains(
            'body',
            'Médicament fictif'
        );

        self::assertInputValueSame(
            'qrCode',
            $qrCode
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
            0,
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
            'ACTIVE',
            (string) $statutOrdonnance
        );

        self::assertSame(
            'ordonnlink_test',
            (string) $connection->fetchOne(
                'SELECT DATABASE()'
            )
        );
    }
    public function testRechercheQrOrdonnanceDejaDelivreeAfficheUneErreur(): void
    {
        $donnees = $this->dataFactory->creer();

        $utilisateurPharmacien =
            $donnees['utilisateurPharmacien'];

        $ordonnance =
            $donnees['ordonnance'];

        $qrCode =
            $ordonnance->getQrCode();

        $idOrdonnance =
            $ordonnance->getIdOrdonnance();

        if (
            $qrCode === null
            || $idOrdonnance === null
        ) {
            self::fail(
                'L’ordonnance de test doit être enregistrée avec un QR Code.'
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

        /*
         * Première délivrance autorisée depuis
         * le formulaire réel.
         */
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

        $this->client->submit(
            $formulaires->form()
        );

        self::assertResponseRedirects(
            '/pharmacien/dashboard'
        );

        /*
         * La même ordonnance est ensuite recherchée par QR.
         * Son état DELIVREE doit empêcher une autre
         * délivrance et l’accès aux données médicales.
         */
        $this->client->request(
            'GET',
            '/pharmacien/dashboard',
            [
                'qrCode' => $qrCode,
            ]
        );

        self::assertResponseStatusCodeSame(
            403
        );

        self::assertSelectorTextContains(
            'body',
            'Ordonnance déjà délivrée'
        );

        self::assertSelectorTextContains(
            'body',
            'Une délivrance a déjà été enregistrée pour cette ordonnance.'
        );

        self::assertSelectorTextContains(
            '.badge--neutral',
            'DELIVREE'
        );

        self::assertSelectorTextNotContains(
            'body',
            (string) $ordonnance->getDiagnostic()
        );

        self::assertSelectorTextNotContains(
            'body',
            'Médicament fictif'
        );

        self::assertInputValueSame(
            'qrCode',
            $qrCode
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
    public function testDashboardAfficheLeFormulaireDeRechercheQr(): void
    {
        $donnees = $this->dataFactory->creer();

        $utilisateurPharmacien =
            $donnees['utilisateurPharmacien'];

        $this->client->loginUser(
            $utilisateurPharmacien,
            'main'
        );

        $crawler = $this->client->request(
            'GET',
            '/pharmacien/dashboard'
        );

        self::assertResponseIsSuccessful();

        $formulaires = $crawler->filter(
            'form[action="/pharmacien/dashboard"]'
        );

        self::assertCount(
            1,
            $formulaires
        );

        $formulaire = $formulaires->form();

        self::assertSame(
            'GET',
            strtoupper(
                $formulaire->getMethod()
            )
        );

        self::assertTrue(
            $formulaire->has('qrCode')
        );

        $champQr = $crawler->filter(
            'input[name="qrCode"]'
        );

        self::assertCount(
            1,
            $champQr
        );

        self::assertSame(
            '32',
            $champQr->attr('minlength')
        );

        self::assertSame(
            '32',
            $champQr->attr('maxlength')
        );

        self::assertSame(
            '[A-Fa-f0-9]{32}',
            $champQr->attr('pattern')
        );

        self::assertTrue(
            $champQr->getNode(0)
                ->hasAttribute('required')
        );

        self::assertSelectorTextContains(
            'button[type="submit"]',
            'Rechercher l’ordonnance'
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
}
