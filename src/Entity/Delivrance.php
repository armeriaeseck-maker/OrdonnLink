<?php

namespace App\Entity;

use App\Repository\DelivranceRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: DelivranceRepository::class)]
#[ORM\Table(name: 'delivrance')]
#[UniqueEntity(
    fields: ['ordonnance'],
    message: 'Cette ordonnance a deja fait l objet d une delivrance.'
)]
class Delivrance
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(
        name: 'idDelivrance',
        type: Types::INTEGER
    )]
    private ?int $idDelivrance = null;

    #[ORM\Column(
        name: 'dateDelivrance',
        type: Types::DATETIME_IMMUTABLE
    )]
    private \DateTimeImmutable $dateDelivrance;

    #[ORM\Column(
        name: 'statut',
        type: Types::STRING,
        length: 255
    )]
    #[Assert\NotBlank(
        message: 'Le statut de la delivrance est obligatoire.'
    )]
    #[Assert\Length(
        max: 255,
        maxMessage: 'Le statut ne peut pas depasser 255 caracteres.'
    )]
    private ?string $statut = null;

    #[ORM\Column(
        name: 'commentaire',
        type: Types::STRING,
        length: 255,
        nullable: true
    )]
    #[Assert\Length(
        max: 255,
        maxMessage: 'Le commentaire ne peut pas depasser 255 caracteres.'
    )]
    private ?string $commentaire = null;

    #[ORM\ManyToOne(
        targetEntity: Pharmacien::class
    )]
    #[ORM\JoinColumn(
        name: 'fk_Pharmacien',
        referencedColumnName: 'idPharmacien',
        nullable: false
    )]
    private ?Pharmacien $pharmacien = null;

    #[ORM\OneToOne(
        targetEntity: Ordonnance::class
    )]
    #[ORM\JoinColumn(
        name: 'fk_Ordonnance',
        referencedColumnName: 'idOrdonnance',
        nullable: false,
        unique: true
    )]
    private ?Ordonnance $ordonnance = null;

    public function __construct()
    {
        $this->dateDelivrance = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->idDelivrance;
    }

    public function getIdDelivrance(): ?int
    {
        return $this->idDelivrance;
    }

    public function getDateDelivrance(): \DateTimeImmutable
    {
        return $this->dateDelivrance;
    }

    public function setDateDelivrance(
        \DateTimeImmutable $dateDelivrance
    ): static {
        $this->dateDelivrance = $dateDelivrance;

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

    public function getCommentaire(): ?string
    {
        return $this->commentaire;
    }

    public function setCommentaire(?string $commentaire): static
    {
        $this->commentaire = $commentaire !== null
            ? trim($commentaire)
            : null;

        return $this;
    }

    public function getPharmacien(): ?Pharmacien
    {
        return $this->pharmacien;
    }

    public function setPharmacien(Pharmacien $pharmacien): static
    {
        $this->pharmacien = $pharmacien;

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
