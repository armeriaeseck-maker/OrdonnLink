<?php

namespace App\Entity;

use App\Repository\MedecinRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: MedecinRepository::class)]
#[ORM\Table(name: 'medecin')]
#[ORM\UniqueConstraint(
    name: 'uq_medecin_numero_ordre',
    columns: ['numeroOrdre']
)]
#[UniqueEntity(
    fields: ['numeroOrdre'],
    message: 'Ce numero d ordre est deja utilise.'
)]
#[UniqueEntity(
    fields: ['utilisateur'],
    message: 'Ce compte utilisateur possede deja un profil medecin.'
)]
class Medecin
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(
        name: 'idMedecin',
        type: Types::INTEGER
    )]
    private ?int $idMedecin = null;

    #[ORM\Column(
        name: 'nom',
        type: Types::STRING,
        length: 255
    )]
    #[Assert\NotBlank(
        message: 'Le nom du medecin est obligatoire.'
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
        message: 'Le prenom du medecin est obligatoire.'
    )]
    #[Assert\Length(
        max: 255,
        maxMessage: 'Le prenom ne peut pas depasser 255 caracteres.'
    )]
    private ?string $prenom = null;

    #[ORM\Column(
        name: 'specialite',
        type: Types::STRING,
        length: 255
    )]
    #[Assert\NotBlank(
        message: 'La specialite du medecin est obligatoire.'
    )]
    #[Assert\Length(
        max: 255,
        maxMessage: 'La specialite ne peut pas depasser 255 caracteres.'
    )]
    private ?string $specialite = null;

    #[ORM\Column(
        name: 'numeroOrdre',
        type: Types::STRING,
        length: 255
    )]
    #[Assert\NotBlank(
        message: 'Le numero d ordre du medecin est obligatoire.'
    )]
    #[Assert\Length(
        max: 255,
        maxMessage: 'Le numero d ordre ne peut pas depasser 255 caracteres.'
    )]
    private ?string $numeroOrdre = null;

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
        return $this->idMedecin;
    }

    public function getIdMedecin(): ?int
    {
        return $this->idMedecin;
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

    public function getSpecialite(): ?string
    {
        return $this->specialite;
    }

    public function setSpecialite(string $specialite): static
    {
        $this->specialite = trim($specialite);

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
