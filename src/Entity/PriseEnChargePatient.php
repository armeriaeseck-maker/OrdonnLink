<?php

namespace App\Entity;

use App\Repository\PriseEnChargePatientRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;

#[ORM\Entity(
    repositoryClass: PriseEnChargePatientRepository::class
)]
#[ORM\Table(name: 'prise_en_charge_patient')]
#[ORM\UniqueConstraint(
    name: 'uq_prise_en_charge_medecin_patient',
    columns: ['fk_Medecin', 'fk_Patient']
)]
#[UniqueEntity(
    fields: ['medecin', 'patient'],
    message: 'Ce medecin prend deja en charge ce patient.'
)]
class PriseEnChargePatient
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(
        name: 'idPriseEnChargePatient',
        type: Types::INTEGER
    )]
    private ?int $idPriseEnChargePatient = null;

    #[ORM\Column(
        name: 'dateDebut',
        type: Types::DATETIME_IMMUTABLE
    )]
    private \DateTimeImmutable $dateDebut;

    #[ORM\Column(
        name: 'dateFin',
        type: Types::DATETIME_IMMUTABLE,
        nullable: true
    )]
    private ?\DateTimeImmutable $dateFin = null;

    #[ORM\Column(
        name: 'actif',
        type: Types::BOOLEAN,
        options: ['default' => true]
    )]
    private bool $actif = true;

    #[ORM\Column(
        name: 'autorisationConfirmee',
        type: Types::BOOLEAN,
        options: ['default' => false]
    )]
    private bool $autorisationConfirmee = false;

    #[ORM\Column(
        name: 'dateAutorisation',
        type: Types::DATETIME_IMMUTABLE,
        nullable: true
    )]
    private ?\DateTimeImmutable $dateAutorisation = null;

    #[ORM\ManyToOne(
        targetEntity: Medecin::class
    )]
    #[ORM\JoinColumn(
        name: 'fk_Medecin',
        referencedColumnName: 'idMedecin',
        nullable: false,
        onDelete: 'RESTRICT'
    )]
    private ?Medecin $medecin = null;

    #[ORM\ManyToOne(
        targetEntity: Patient::class
    )]
    #[ORM\JoinColumn(
        name: 'fk_Patient',
        referencedColumnName: 'idPatient',
        nullable: false,
        onDelete: 'RESTRICT'
    )]
    private ?Patient $patient = null;

    public function __construct()
    {
        $this->dateDebut = new \DateTimeImmutable(
            'now',
            new \DateTimeZone('Europe/Paris')
        );
    }

    public function getId(): ?int
    {
        return $this->idPriseEnChargePatient;
    }

    public function getIdPriseEnChargePatient(): ?int
    {
        return $this->idPriseEnChargePatient;
    }

    public function getDateDebut(): \DateTimeImmutable
    {
        return $this->dateDebut;
    }

    public function setDateDebut(
        \DateTimeImmutable $dateDebut
    ): static {
        $this->dateDebut = $dateDebut;

        return $this;
    }

    public function getDateFin(): ?\DateTimeImmutable
    {
        return $this->dateFin;
    }

    public function setDateFin(
        ?\DateTimeImmutable $dateFin
    ): static {
        $this->dateFin = $dateFin;

        return $this;
    }

    public function isActif(): bool
    {
        return $this->actif;
    }

    public function setActif(bool $actif): static
    {
        $this->actif = $actif;

        return $this;
    }

    public function isAutorisationConfirmee(): bool
    {
        return $this->autorisationConfirmee;
    }

    public function setAutorisationConfirmee(
        bool $autorisationConfirmee
    ): static {
        $this->autorisationConfirmee = $autorisationConfirmee;

        if (
            $autorisationConfirmee
            && $this->dateAutorisation === null
        ) {
            $this->dateAutorisation = new \DateTimeImmutable(
                'now',
                new \DateTimeZone('Europe/Paris')
            );
        }

        return $this;
    }

    public function getDateAutorisation(): ?\DateTimeImmutable
    {
        return $this->dateAutorisation;
    }

    public function setDateAutorisation(
        ?\DateTimeImmutable $dateAutorisation
    ): static {
        $this->dateAutorisation = $dateAutorisation;

        return $this;
    }

    public function getMedecin(): ?Medecin
    {
        return $this->medecin;
    }

    public function setMedecin(Medecin $medecin): static
    {
        $this->medecin = $medecin;

        return $this;
    }

    public function getPatient(): ?Patient
    {
        return $this->patient;
    }

    public function setPatient(Patient $patient): static
    {
        $this->patient = $patient;

        return $this;
    }

    public function estAutorisee(): bool
    {
        return $this->actif
            && $this->autorisationConfirmee;
    }

    public function cloturer(): static
    {
        $this->actif = false;
        $this->dateFin = new \DateTimeImmutable(
            'now',
            new \DateTimeZone('Europe/Paris')
        );

        return $this;
    }

    public function reactiver(): static
    {
        $this->actif = true;
        $this->dateFin = null;

        return $this;
    }
}
