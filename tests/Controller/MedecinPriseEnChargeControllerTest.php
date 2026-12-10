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
}