<?php

namespace App\Tests\Repository;

use App\Repository\OrdonnanceRepository;
use App\Tests\Factory\OrdonnanceTestDataFactory;
use App\Tests\Support\DatabaseTestHelper;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class OrdonnanceRepositoryTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;

    private OrdonnanceRepository $ordonnanceRepository;

    private OrdonnanceTestDataFactory $dataFactory;

    protected function setUp(): void
    {
        self::bootKernel();

        $container = static::getContainer();

        $this->entityManager = $container->get(
            EntityManagerInterface::class
        );

        DatabaseTestHelper::reconstruireSchema(
            $this->entityManager
        );

        $this->ordonnanceRepository = $container->get(
            OrdonnanceRepository::class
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

    public function testQrCodeExactRetrouveOrdonnance(): void
    {
        $donnees = $this->dataFactory->creer();

        $ordonnanceAttendues =
            $donnees['ordonnance'];

        $qrCode =
            $ordonnanceAttendues->getQrCode();

        $idOrdonnance =
            $ordonnanceAttendues->getIdOrdonnance();

        if (
            $qrCode === null
            || $idOrdonnance === null
        ) {
            self::fail(
                'L’ordonnance de test doit posséder un QR Code et être enregistrée.'
            );
        }

        $ordonnanceTrouvee =
            $this->ordonnanceRepository
                ->trouverParQrCode(
                    $qrCode
                );

        self::assertNotNull(
            $ordonnanceTrouvee
        );

        self::assertSame(
            $idOrdonnance,
            $ordonnanceTrouvee->getIdOrdonnance()
        );

        self::assertSame(
            $qrCode,
            $ordonnanceTrouvee->getQrCode()
        );

        self::assertNotNull(
            $ordonnanceTrouvee->getPatient()
        );

        self::assertNotNull(
            $ordonnanceTrouvee->getMedecin()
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

    public function testQrCodeEstNormaliseAvantRecherche(): void
    {
        $donnees = $this->dataFactory->creer();

        $ordonnanceAttendues =
            $donnees['ordonnance'];

        $qrCode =
            $ordonnanceAttendues->getQrCode();

        $idOrdonnance =
            $ordonnanceAttendues->getIdOrdonnance();

        if (
            $qrCode === null
            || $idOrdonnance === null
        ) {
            self::fail(
                'L’ordonnance de test doit posséder un QR Code et être enregistrée.'
            );
        }

        $qrCodeAvecEspacesEtMajuscules = sprintf(
            '  %s  ',
            strtoupper($qrCode)
        );

        $ordonnanceTrouvee =
            $this->ordonnanceRepository
                ->trouverParQrCode(
                    $qrCodeAvecEspacesEtMajuscules
                );

        self::assertNotNull(
            $ordonnanceTrouvee
        );

        self::assertSame(
            $idOrdonnance,
            $ordonnanceTrouvee->getIdOrdonnance()
        );

        self::assertSame(
            strtolower($qrCode),
            strtolower(
                (string) $ordonnanceTrouvee->getQrCode()
            )
        );
    }

    public function testQrCodeInvalideRetourneNull(): void
    {
        self::assertNull(
            $this->ordonnanceRepository
                ->trouverParQrCode('')
        );

        self::assertNull(
            $this->ordonnanceRepository
                ->trouverParQrCode('   ')
        );

        self::assertNull(
            $this->ordonnanceRepository
                ->trouverParQrCode('abc123')
        );

        self::assertNull(
            $this->ordonnanceRepository
                ->trouverParQrCode(
                    str_repeat('g', 32)
                )
        );

        self::assertNull(
            $this->ordonnanceRepository
                ->trouverParQrCode(
                    str_repeat('a', 31)
                )
        );

        self::assertNull(
            $this->ordonnanceRepository
                ->trouverParQrCode(
                    str_repeat('a', 33)
                )
        );
    }

    public function testQrCodeValideMaisInconnuRetourneNull(): void
    {
        $donnees = $this->dataFactory->creer();

        $qrCodeExistant =
            strtolower(
                (string) $donnees['ordonnance']
                    ->getQrCode()
            );

        $qrCodeInconnu =
            str_repeat('f', 32);

        if ($qrCodeInconnu === $qrCodeExistant) {
            $qrCodeInconnu =
                str_repeat('e', 32);
        }

        self::assertNull(
            $this->ordonnanceRepository
                ->trouverParQrCode(
                    $qrCodeInconnu
                )
        );
    }
}