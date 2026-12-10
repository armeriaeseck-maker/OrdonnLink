<?php

namespace App\Tests\Security\Voter;

use App\Entity\Medecin;
use App\Entity\Ordonnance;
use App\Entity\Patient;
use App\Entity\Prescription;
use App\Entity\PriseEnChargePatient;
use App\Entity\Utilisateur;
use App\Security\Voter\OrdonnanceVoter;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final class OrdonnanceVoterTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;

    private AuthorizationCheckerInterface $authorizationChecker;

    private TokenStorageInterface $tokenStorage;

    protected function setUp(): void
    {
        self::bootKernel();

        $container = static::getContainer();

        $this->entityManager = $container->get(
            EntityManagerInterface::class
        );

        $this->authorizationChecker = $container->get(
            AuthorizationCheckerInterface::class
        );

        $this->tokenStorage = $container->get(
            TokenStorageInterface::class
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
         * Suppression de toutes les tables de la base de test.
         * Les contraintes étrangères sont désactivées pendant
         * cette remise à zéro, puis toujours réactivées.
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
         * Reconstruction complète du schéma depuis
         * le mapping Doctrine actuel.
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
    }

    protected function tearDown(): void
    {
        $this->tokenStorage->setToken(null);

        $this->entityManager->close();

        parent::tearDown();
    }

    public function testDroitsDuMedecinPrescripteur(): void
    {
        $donnees = $this->creerDonneesDeTest();

        $this->connecterUtilisateur(
            $donnees['utilisateurPrescripteur']
        );

        self::assertTrue(
            $this->authorizationChecker->isGranted(
                OrdonnanceVoter::VIEW,
                $donnees['ordonnance']
            )
        );

        self::assertTrue(
            $this->authorizationChecker->isGranted(
                OrdonnanceVoter::DOWNLOAD,
                $donnees['ordonnance']
            )
        );

        self::assertTrue(
            $this->authorizationChecker->isGranted(
                OrdonnanceVoter::EDIT,
                $donnees['ordonnance']
            )
        );
    }

    public function testSecondMedecinSansAutorisationEstRefuse(): void
    {
        $donnees = $this->creerDonneesDeTest();

        $this->connecterUtilisateur(
            $donnees['utilisateurSecondMedecin']
        );

        self::assertFalse(
            $this->authorizationChecker->isGranted(
                OrdonnanceVoter::VIEW,
                $donnees['ordonnance']
            )
        );

        self::assertFalse(
            $this->authorizationChecker->isGranted(
                OrdonnanceVoter::DOWNLOAD,
                $donnees['ordonnance']
            )
        );

        self::assertFalse(
            $this->authorizationChecker->isGranted(
                OrdonnanceVoter::EDIT,
                $donnees['ordonnance']
            )
        );
    }

    public function testSecondMedecinAutoriseConsulteSansModifier(): void
    {
        $donnees = $this->creerDonneesDeTest(
            autoriserSecondMedecin: true
        );

        $this->connecterUtilisateur(
            $donnees['utilisateurSecondMedecin']
        );

        self::assertTrue(
            $this->authorizationChecker->isGranted(
                OrdonnanceVoter::VIEW,
                $donnees['ordonnance']
            )
        );

        self::assertTrue(
            $this->authorizationChecker->isGranted(
                OrdonnanceVoter::DOWNLOAD,
                $donnees['ordonnance']
            )
        );

        self::assertFalse(
            $this->authorizationChecker->isGranted(
                OrdonnanceVoter::EDIT,
                $donnees['ordonnance']
            )
        );
    }

    public function testPatientProprietaireConsulteSansModifier(): void
    {
        $donnees = $this->creerDonneesDeTest();

        $this->connecterUtilisateur(
            $donnees['utilisateurPatient']
        );

        self::assertTrue(
            $this->authorizationChecker->isGranted(
                OrdonnanceVoter::VIEW,
                $donnees['ordonnance']
            )
        );

        self::assertTrue(
            $this->authorizationChecker->isGranted(
                OrdonnanceVoter::DOWNLOAD,
                $donnees['ordonnance']
            )
        );

        self::assertFalse(
            $this->authorizationChecker->isGranted(
                OrdonnanceVoter::EDIT,
                $donnees['ordonnance']
            )
        );
    }

    public function testPrescripteurNeModifiePasOrdonnanceArchivee(): void
    {
        $donnees = $this->creerDonneesDeTest();

        $donnees['ordonnance']->setStatut(
            'ARCHIVEE'
        );

        $this->entityManager->flush();

        $this->connecterUtilisateur(
            $donnees['utilisateurPrescripteur']
        );

        self::assertTrue(
            $this->authorizationChecker->isGranted(
                OrdonnanceVoter::VIEW,
                $donnees['ordonnance']
            )
        );

        self::assertTrue(
            $this->authorizationChecker->isGranted(
                OrdonnanceVoter::DOWNLOAD,
                $donnees['ordonnance']
            )
        );

        self::assertFalse(
            $this->authorizationChecker->isGranted(
                OrdonnanceVoter::EDIT,
                $donnees['ordonnance']
            )
        );
    }

    /**
     * @return array{
     *     utilisateurPrescripteur: Utilisateur,
     *     utilisateurSecondMedecin: Utilisateur,
     *     utilisateurPatient: Utilisateur,
     *     ordonnance: Ordonnance
     * }
     */
    private function creerDonneesDeTest(
        bool $autoriserSecondMedecin = false
    ): array {
        $utilisateurPrescripteur = (new Utilisateur())
            ->setEmail(
                'prescripteur.test@ordonnlink.test'
            )
            ->setRoles([
                'ROLE_MEDECIN',
            ])
            ->setPassword(
                'hash-test-prescripteur'
            )
            ->setActif(true);

        $utilisateurSecondMedecin = (new Utilisateur())
            ->setEmail(
                'second.medecin.test@ordonnlink.test'
            )
            ->setRoles([
                'ROLE_MEDECIN',
            ])
            ->setPassword(
                'hash-test-second-medecin'
            )
            ->setActif(true);

        $utilisateurPatient = (new Utilisateur())
            ->setEmail(
                'patient.voter.test@ordonnlink.test'
            )
            ->setRoles([
                'ROLE_PATIENT',
            ])
            ->setPassword(
                'hash-test-patient'
            )
            ->setActif(true);

        $medecinPrescripteur = (new Medecin())
            ->setNom('Prescripteur')
            ->setPrenom('Test')
            ->setSpecialite(
                'Médecine générale'
            )
            ->setNumeroOrdre(
                'TEST-VOTER-0001'
            )
            ->setTelephone(
                '0600000001'
            )
            ->setUtilisateur(
                $utilisateurPrescripteur
            );

        $secondMedecin = (new Medecin())
            ->setNom('Second')
            ->setPrenom('Test')
            ->setSpecialite(
                'Médecine générale'
            )
            ->setNumeroOrdre(
                'TEST-VOTER-0002'
            )
            ->setTelephone(
                '0600000002'
            )
            ->setUtilisateur(
                $utilisateurSecondMedecin
            );

        $patient = (new Patient())
            ->setNom('Patient')
            ->setPrenom('Test')
            ->setNumeroSecuriteSociale(
                'TEST-VOTER-0000001'
            )
            ->setDateNaissance(
                new \DateTimeImmutable(
                    '1990-01-01'
                )
            )
            ->setAdresse(
                'Adresse fictive'
            )
            ->setTelephone(
                '0600000003'
            )
            ->setUtilisateur(
                $utilisateurPatient
            );

        $ordonnance = (new Ordonnance())
            ->setPatient($patient)
            ->setMedecin(
                $medecinPrescripteur
            )
            ->setStatut('ACTIVE')
            ->setQrCode(
                'qr-test-voter-0001'
            )
            ->setDateExpiration(
                new \DateTimeImmutable(
                    '+30 days'
                )
            )
            ->setFichierPDF(
                'ordonnance-test-voter.pdf'
            )
            ->setDiagnostic(
                'Diagnostic fictif de test'
            );

        $prescription = (new Prescription())
            ->setOrdonnance($ordonnance)
            ->setNomMedicament(
                'Médicament fictif'
            )
            ->setDosage('500 mg')
            ->setPosologie(
                'Une prise matin et soir'
            )
            ->setDureeTraitement(
                '5 jours'
            )
            ->setQuantite(10)
            ->setInstruction(
                'Instruction fictive'
            );

        $priseEnCharge = (new PriseEnChargePatient())
            ->setMedecin($secondMedecin)
            ->setPatient($patient)
            ->setActif(true)
            ->setAutorisationConfirmee(
                $autoriserSecondMedecin
            );

        $this->entityManager->persist(
            $utilisateurPrescripteur
        );

        $this->entityManager->persist(
            $utilisateurSecondMedecin
        );

        $this->entityManager->persist(
            $utilisateurPatient
        );

        $this->entityManager->persist(
            $medecinPrescripteur
        );

        $this->entityManager->persist(
            $secondMedecin
        );

        $this->entityManager->persist(
            $patient
        );

        $this->entityManager->persist(
            $ordonnance
        );

        $this->entityManager->persist(
            $prescription
        );

        $this->entityManager->persist(
            $priseEnCharge
        );

        $this->entityManager->flush();

        return [
            'utilisateurPrescripteur' =>
                $utilisateurPrescripteur,
            'utilisateurSecondMedecin' =>
                $utilisateurSecondMedecin,
            'utilisateurPatient' =>
                $utilisateurPatient,
            'ordonnance' =>
                $ordonnance,
        ];
    }

    private function connecterUtilisateur(
        Utilisateur $utilisateur
    ): void {
        $token = new UsernamePasswordToken(
            $utilisateur,
            'main',
            $utilisateur->getRoles()
        );

        $this->tokenStorage->setToken(
            $token
        );
    }
}