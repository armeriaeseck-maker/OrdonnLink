<?php

namespace App\Tests\Security\Voter;

use App\Entity\Utilisateur;
use App\Security\Voter\OrdonnanceVoter;
use App\Tests\Factory\OrdonnanceTestDataFactory;
use App\Tests\Support\DatabaseTestHelper;
use Doctrine\ORM\EntityManagerInterface;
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

        DatabaseTestHelper::reconstruireSchema(
            $this->entityManager
        );

        $this->dataFactory = new OrdonnanceTestDataFactory(
            $this->entityManager
        );
    }

    protected function tearDown(): void
    {
        $this->tokenStorage->setToken(null);

        if ($this->entityManager->isOpen()) {
            $this->entityManager->clear();
            $this->entityManager->close();
        }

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

    public function testPharmacienNePeutPasConsulterOrdonnance(): void
    {
        $donnees = $this->dataFactory->creer();

        $this->connecterUtilisateur(
            $donnees['utilisateurPharmacien']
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
    public function testPharmacienPourraConsulterOrdonnanceActive(): void
    {
        $donnees = $this->dataFactory->creer();

        $this->connecterUtilisateur(
            $donnees['utilisateurPharmacien']
        );

        self::assertTrue(
            $this->authorizationChecker->isGranted(
                OrdonnanceVoter::VIEW,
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
}
