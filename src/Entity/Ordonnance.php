<?php

namespace App\Entity;

use App\Repository\OrdonnanceRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: OrdonnanceRepository::class)]
#[ORM\Table(name: 'ordonnance')]
#[ORM\UniqueConstraint(
    name: 'uq_ordonnance_qr_code',
    columns: ['qrCode']
)]
#[UniqueEntity(
    fields: ['qrCode'],
    message: 'Ce QR Code est deja associe a une ordonnance.'
)]
class Ordonnance
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(
        name: 'idOrdonnance',
        type: Types::INTEGER
    )]
    private ?int $idOrdonnance = null;

    #[ORM\Column(
        name: 'dateCreation',
        type: Types::DATETIME_IMMUTABLE
    )]
    private \DateTimeImmutable $dateCreation;

    #[ORM\Column(
        name: 'statut',
        type: Types::STRING,
        length: 255
    )]
    #[Assert\NotBlank(
        message: 'Le statut de l ordonnance est obligatoire.'
    )]
    #[Assert\Length(
        max: 255,
        maxMessage: 'Le statut ne peut pas depasser 255 caracteres.'
    )]
    private ?string $statut = null;

    #[ORM\Column(
        name: 'qrCode',
        type: Types::STRING,
        length: 255
    )]
    #[Assert\NotBlank(
        message: 'Le QR Code est obligatoire.'
    )]
    #[Assert\Length(
        max: 255,
        maxMessage: 'Le QR Code ne peut pas depasser 255 caracteres.'
    )]
    private ?string $qrCode = null;

    #[ORM\Column(
        name: 'dateExpiration',
        type: Types::DATE_IMMUTABLE
    )]
    #[Assert\NotNull(
        message: 'La date d expiration est obligatoire.'
    )]
    private ?\DateTimeImmutable $dateExpiration = null;

    #[ORM\Column(
        name: 'fichierPDF',
        type: Types::STRING,
        length: 255
    )]
    #[Assert\NotBlank(
        message: 'Le chemin du fichier PDF est obligatoire.'
    )]
    #[Assert\Length(
        max: 255,
        maxMessage: 'Le chemin du fichier PDF ne peut pas depasser 255 caracteres.'
    )]
    private ?string $fichierPDF = null;

    #[ORM\Column(
        name: 'diagnostic',
        type: Types::STRING,
        length: 255
    )]
    #[Assert\NotBlank(
        message: 'Le diagnostic est obligatoire.'
    )]
    #[Assert\Length(
        max: 255,
        maxMessage: 'Le diagnostic ne peut pas depasser 255 caracteres.'
    )]
    private ?string $diagnostic = null;

    #[ORM\ManyToOne(
        targetEntity: Patient::class
    )]
    #[ORM\JoinColumn(
        name: 'fk_Patient',
        referencedColumnName: 'idPatient',
        nullable: false
    )]
    private ?Patient $patient = null;

    #[ORM\ManyToOne(
        targetEntity: Medecin::class
    )]
    #[ORM\JoinColumn(
        name: 'fk_Medecin',
        referencedColumnName: 'idMedecin',
        nullable: false
    )]
    private ?Medecin $medecin = null;

    public function __construct()
    {
        $this->dateCreation = new \DateTimeImmutable(
            'now',
            new \DateTimeZone('Europe/Paris')
        );
    }
    public function getId(): ?int
    {
        return $this->idOrdonnance;
    }

    public function getIdOrdonnance(): ?int
    {
        return $this->idOrdonnance;
    }

    public function getDateCreation(): \DateTimeImmutable
    {
        return $this->dateCreation;
    }

    public function setDateCreation(
        \DateTimeImmutable $dateCreation
    ): static {
        $this->dateCreation = $dateCreation;

        return $this;
    }

    public function getStatut(): ?string
    {
        return $this->statut;
    }

    public function setStatut(string $statut): static
    {
        $this->statut = trim($statut);

        return $this;
    }

    public function getQrCode(): ?string
    {
        return $this->qrCode;
    }

    public function setQrCode(string $qrCode): static
    {
        $this->qrCode = trim($qrCode);

        return $this;
    }

    public function getDateExpiration(): ?\DateTimeImmutable
    {
        return $this->dateExpiration;
    }

    public function setDateExpiration(
        \DateTimeImmutable $dateExpiration
    ): static {
        $this->dateExpiration = $dateExpiration;

        return $this;
    }

    public function getFichierPDF(): ?string
    {
        return $this->fichierPDF;
    }

    public function setFichierPDF(string $fichierPDF): static
    {
        $this->fichierPDF = trim($fichierPDF);

        return $this;
    }

    public function getDiagnostic(): ?string
    {
        return $this->diagnostic;
    }

    public function setDiagnostic(string $diagnostic): static
    {
        $this->diagnostic = trim($diagnostic);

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

    public function getMedecin(): ?Medecin
    {
        return $this->medecin;
    }

    public function setMedecin(Medecin $medecin): static
    {
        $this->medecin = $medecin;

        return $this;
    }

    public function estExpiree(): bool
    {
        return $this->dateExpiration !== null
            && $this->dateExpiration < new \DateTimeImmutable('today');
    }
}
