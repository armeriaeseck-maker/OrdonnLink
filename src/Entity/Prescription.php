<?php

namespace App\Entity;

use App\Repository\PrescriptionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: PrescriptionRepository::class)]
#[ORM\Table(name: 'prescription')]
class Prescription
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(
        name: 'idPrescription',
        type: Types::INTEGER
    )]
    private ?int $idPrescription = null;

    #[ORM\Column(
        name: 'nomMedicament',
        type: Types::STRING,
        length: 255
    )]
    #[Assert\NotBlank(
        message: 'Le nom du medicament est obligatoire.'
    )]
    #[Assert\Length(
        max: 255,
        maxMessage: 'Le nom du medicament ne peut pas depasser 255 caracteres.'
    )]
    private ?string $nomMedicament = null;

    #[ORM\Column(
        name: 'dosage',
        type: Types::STRING,
        length: 255
    )]
    #[Assert\NotBlank(
        message: 'Le dosage est obligatoire.'
    )]
    #[Assert\Length(
        max: 255,
        maxMessage: 'Le dosage ne peut pas depasser 255 caracteres.'
    )]
    private ?string $dosage = null;

    #[ORM\Column(
        name: 'posologie',
        type: Types::STRING,
        length: 255
    )]
    #[Assert\NotBlank(
        message: 'La posologie est obligatoire.'
    )]
    #[Assert\Length(
        max: 255,
        maxMessage: 'La posologie ne peut pas depasser 255 caracteres.'
    )]
    private ?string $posologie = null;

    #[ORM\Column(
        name: 'dureeTraitement',
        type: Types::STRING,
        length: 255
    )]
    #[Assert\NotBlank(
        message: 'La duree du traitement est obligatoire.'
    )]
    #[Assert\Length(
        max: 255,
        maxMessage: 'La duree du traitement ne peut pas depasser 255 caracteres.'
    )]
    private ?string $dureeTraitement = null;

    #[ORM\Column(
        name: 'quantite',
        type: Types::INTEGER
    )]
    #[Assert\NotNull(
        message: 'La quantite est obligatoire.'
    )]
    #[Assert\Positive(
        message: 'La quantite doit etre strictement superieure a zero.'
    )]
    private ?int $quantite = null;

    #[ORM\Column(
        name: 'instruction',
        type: Types::STRING,
        length: 255
    )]
    #[Assert\NotBlank(
        message: 'L instruction est obligatoire.'
    )]
    #[Assert\Length(
        max: 255,
        maxMessage: 'L instruction ne peut pas depasser 255 caracteres.'
    )]
    private ?string $instruction = null;

    #[ORM\ManyToOne(
        targetEntity: Ordonnance::class
    )]
    #[ORM\JoinColumn(
        name: 'fk_Ordonnance',
        referencedColumnName: 'idOrdonnance',
        nullable: false
    )]
    private ?Ordonnance $ordonnance = null;

    public function getId(): ?int
    {
        return $this->idPrescription;
    }

    public function getIdPrescription(): ?int
    {
        return $this->idPrescription;
    }

    public function getNomMedicament(): ?string
    {
        return $this->nomMedicament;
    }

    public function setNomMedicament(string $nomMedicament): static
    {
        $this->nomMedicament = trim($nomMedicament);

        return $this;
    }

    public function getDosage(): ?string
    {
        return $this->dosage;
    }

    public function setDosage(string $dosage): static
    {
        $this->dosage = trim($dosage);

        return $this;
    }

    public function getPosologie(): ?string
    {
        return $this->posologie;
    }

    public function setPosologie(string $posologie): static
    {
        $this->posologie = trim($posologie);

        return $this;
    }

    public function getDureeTraitement(): ?string
    {
        return $this->dureeTraitement;
    }

    public function setDureeTraitement(string $dureeTraitement): static
    {
        $this->dureeTraitement = trim($dureeTraitement);

        return $this;
    }

    public function getQuantite(): ?int
    {
        return $this->quantite;
    }

    public function setQuantite(int $quantite): static
    {
        $this->quantite = $quantite;

        return $this;
    }

    public function getInstruction(): ?string
    {
        return $this->instruction;
    }

    public function setInstruction(string $instruction): static
    {
        $this->instruction = trim($instruction);

        return $this;
    }

    public function getOrdonnance(): ?Ordonnance
    {
        return $this->ordonnance;
    }

    public function setOrdonnance(Ordonnance $ordonnance): static
    {
        $this->ordonnance = $ordonnance;

        return $this;
    }
}
