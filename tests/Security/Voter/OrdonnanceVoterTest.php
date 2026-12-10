<?php

namespace App\Tests\Security\Voter;

use App\Entity\Utilisateur;
use App\Security\Voter\OrdonnanceVoter;
use App\Tests\Factory\OrdonnanceTestDataFactory;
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

    private OrdonnanceTestDataFactory $dataFactory;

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

        /*
         * La factory est initialisée après la reconstruction
         * du schéma afin de créer les données propres
         * à chaque scénario de test.
         */
        $this->dataFactory = new OrdonnanceTestDataFactory(
            $this->entityManager
        );
    }

    protected function tearDown(): void
    {
        $this->tokenStorage->setToken(null);

        $this->entityManager->clear();
        $this->entityManager->close();

        parent::tearDown();
    }

    public function testDroitsDuMedecinPrescripteur(): void
    {
        $donnees = $this->dataFactory->creer();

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
        $donnees = $this->dataFactory->creer();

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
        $donnees = $this->dataFactory->creer(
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
        $donnees = $this->dataFactory->creer();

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
        $donnees = $this->dataFactory->creer(
            statutOrdonnance: 'ARCHIVEE'
        );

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