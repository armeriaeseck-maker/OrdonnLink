<?php

namespace App\Entity;

use App\Repository\PharmacienRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: PharmacienRepository::class)]
#[ORM\Table(name: 'pharmacien')]
#[ORM\UniqueConstraint(
    name: 'uq_pharmacien_numero_ordre',
    columns: ['numeroOrdre']
)]
#[UniqueEntity(
    fields: ['numeroOrdre'],
    message: 'Ce numero d ordre est deja utilise.'
)]
#[UniqueEntity(
    fields: ['utilisateur'],
    message: 'Ce compte utilisateur possede deja un profil pharmacien.'
)]
class Pharmacien
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(
        name: 'idPharmacien',
        type: Types::INTEGER
    )]
    private ?int $idPharmacien = null;

    #[ORM\Column(
        name: 'nom',
        type: Types::STRING,
        length: 255
    )]
    #[Assert\NotBlank(
        message: 'Le nom du pharmacien est obligatoire.'
    )]
    #[Assert\Length(
        max: 255,
        maxMessage: 'Le nom ne peut pas depasser 255 caracteres.'
    )]
    private ?string $nom = null;

    #[ORM\Column(
        name: 'prenom',
        type: Types::STRING,
        length: 255
    )]
    #[Assert\NotBlank(
        message: 'Le prenom du pharmacien est obligatoire.'
    )]
    #[Assert\Length(
        max: 255,
        maxMessage: 'Le prenom ne peut pas depasser 255 caracteres.'
    )]
    private ?string $prenom = null;

    #[ORM\Column(
        name: 'numeroOrdre',
        type: Types::STRING,
        length: 255
    )]
    #[Assert\NotBlank(
        message: 'Le numero d ordre du pharmacien est obligatoire.'
    )]
    #[Assert\Length(
        max: 255,
        maxMessage: 'Le numero d ordre ne peut pas depasser 255 caracteres.'
    )]
    private ?string $numeroOrdre = null;

    #[ORM\Column(
        name: 'nomPharmacie',
        type: Types::STRING,
        length: 255
    )]
    #[Assert\NotBlank(
        message: 'Le nom de la pharmacie est obligatoire.'
    )]
    #[Assert\Length(
        max: 255,
        maxMessage: 'Le nom de la pharmacie ne peut pas depasser 255 caracteres.'
    )]
    private ?string $nomPharmacie = null;

    #[ORM\Column(
        name: 'adressePharmacie',
        type: Types::STRING,
        length: 255
    )]
    #[Assert\NotBlank(
        message: 'L adresse de la pharmacie est obligatoire.'
    )]
    #[Assert\Length(
        max: 255,
        maxMessage: 'L adresse de la pharmacie ne peut pas depasser 255 caracteres.'
    )]
    private ?string $adressePharmacie = null;

    #[ORM\Column(
        name: 'telephone',
        type: Types::STRING,
        length: 255
    )]
    #[Assert\NotBlank(
        message: 'Le numero de telephone est obligatoire.'
    )]
    #[Assert\Length(
        max: 255,
        maxMessage: 'Le numero de telephone ne peut pas depasser 255 caracteres.'
    )]
    private ?string $telephone = null;

    #[ORM\OneToOne(
        targetEntity: Utilisateur::class
    )]
    #[ORM\JoinColumn(
        name: 'idUtilisateur',
        referencedColumnName: 'idUtilisateur',
        nullable: false,
        unique: true
    )]
    private ?Utilisateur $utilisateur = null;

    public function getId(): ?int
    {
        return $this->idPharmacien;
    }

    public function getIdPharmacien(): ?int
    {
        return $this->idPharmacien;
    }

    public function getNom(): ?string
    {
        return $this->nom;
    }

    public function setNom(string $nom): static
    {
        $this->nom = trim($nom);

        return $this;
    }

    public function getPrenom(): ?string
    {
        return $this->prenom;
    }

    public function setPrenom(string $prenom): static
    {
        $this->prenom = trim($prenom);

        return $this;
    }

    public function getNumeroOrdre(): ?string
    {
        return $this->numeroOrdre;
    }

    public function setNumeroOrdre(string $numeroOrdre): static
    {
        $this->numeroOrdre = trim($numeroOrdre);

        return $this;
    }

    public function getNomPharmacie(): ?string
    {
        return $this->nomPharmacie;
    }

    public function setNomPharmacie(string $nomPharmacie): static
    {
        $this->nomPharmacie = trim($nomPharmacie);

        return $this;
    }

    public function getAdressePharmacie(): ?string
    {
        return $this->adressePharmacie;
    }

    public function setAdressePharmacie(
        string $adressePharmacie
    ): static {
        $this->adressePharmacie = trim($adressePharmacie);

        return $this;
    }

    public function getTelephone(): ?string
    {
        return $this->telephone;
    }

    public function setTelephone(string $telephone): static
    {
        $this->telephone = trim($telephone);

        return $this;
    }

    public function getUtilisateur(): ?Utilisateur
    {
        return $this->utilisateur;
    }

    public function setUtilisateur(Utilisateur $utilisateur): static
    {
        $this->utilisateur = $utilisateur;

        return $this;
    }

    public function getNomComplet(): string
    {
        return trim(
            sprintf(
                '%s %s',
                $this->prenom ?? '',
                $this->nom ?? ''
            )
        );
    }
}
