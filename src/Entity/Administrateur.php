<?php

namespace App\Entity;

use App\Repository\AdministrateurRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: AdministrateurRepository::class)]
#[ORM\Table(name: 'administrateur')]
#[UniqueEntity(
    fields: ['utilisateur'],
    message: 'Ce compte utilisateur possede deja un profil administrateur.'
)]
class Administrateur
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(
        name: 'idAdministrateur',
        type: Types::INTEGER
    )]
    private ?int $idAdministrateur = null;

    #[ORM\Column(
        name: 'nom',
        type: Types::STRING,
        length: 255
    )]
    #[Assert\NotBlank(
        message: 'Le nom de l administrateur est obligatoire.'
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
        message: 'Le prenom de l administrateur est obligatoire.'
    )]
    #[Assert\Length(
        max: 255,
        maxMessage: 'Le prenom ne peut pas depasser 255 caracteres.'
    )]
    private ?string $prenom = null;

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
        return $this->idAdministrateur;
    }

    public function getIdAdministrateur(): ?int
    {
        return $this->idAdministrateur;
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
