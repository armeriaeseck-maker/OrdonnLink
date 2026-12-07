<?php

namespace App\Entity;

use App\Repository\PatientRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: PatientRepository::class)]
#[ORM\Table(name: 'patient')]
#[ORM\UniqueConstraint(
    name: 'uq_patient_numero_securite_sociale',
    columns: ['numeroSecuriteSociale']
)]
#[UniqueEntity(
    fields: ['numeroSecuriteSociale'],
    message: 'Ce numero de securite sociale est deja utilise.'
)]
#[UniqueEntity(
    fields: ['utilisateur'],
    message: 'Ce compte utilisateur possede deja un profil patient.'
)]
class Patient
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(
        name: 'idPatient',
        type: Types::INTEGER
    )]
    private ?int $idPatient = null;

    #[ORM\Column(
        name: 'nom',
        type: Types::STRING,
        length: 255
    )]
    #[Assert\NotBlank(
        message: 'Le nom du patient est obligatoire.'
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
        message: 'Le prenom du patient est obligatoire.'
    )]
    #[Assert\Length(
        max: 255,
        maxMessage: 'Le prenom ne peut pas depasser 255 caracteres.'
    )]
    private ?string $prenom = null;

    #[ORM\Column(
        name: 'numeroSecuriteSociale',
        type: Types::STRING,
        length: 255
    )]
    #[Assert\NotBlank(
        message: 'Le numero de securite sociale est obligatoire.'
    )]
    #[Assert\Length(
        max: 255,
        maxMessage: 'Le numero de securite sociale ne peut pas depasser 255 caracteres.'
    )]
    private ?string $numeroSecuriteSociale = null;

    #[ORM\Column(
        name: 'dateNaissance',
        type: Types::DATE_IMMUTABLE
    )]
    #[Assert\NotNull(
        message: 'La date de naissance est obligatoire.'
    )]
    #[Assert\LessThan(
        value: 'today',
        message: 'La date de naissance doit etre anterieure a aujourd hui.'
    )]
    private ?\DateTimeImmutable $dateNaissance = null;

    #[ORM\Column(
        name: 'adresse',
        type: Types::STRING,
        length: 255,
        nullable: true
    )]
    #[Assert\Length(
        max: 255,
        maxMessage: 'L adresse ne peut pas depasser 255 caracteres.'
    )]
    private ?string $adresse = null;

    #[ORM\Column(
        name: 'telephone',
        type: Types::STRING,
        length: 255,
        nullable: true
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
        return $this->idPatient;
    }

    public function getIdPatient(): ?int
    {
        return $this->idPatient;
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

    public function getNumeroSecuriteSociale(): ?string
    {
        return $this->numeroSecuriteSociale;
    }

    public function setNumeroSecuriteSociale(
        string $numeroSecuriteSociale
    ): static {
        $this->numeroSecuriteSociale = trim($numeroSecuriteSociale);

        return $this;
    }

    public function getDateNaissance(): ?\DateTimeImmutable
    {
        return $this->dateNaissance;
    }

    public function setDateNaissance(
        \DateTimeImmutable $dateNaissance
    ): static {
        $this->dateNaissance = $dateNaissance;

        return $this;
    }

    public function getAdresse(): ?string
    {
        return $this->adresse;
    }

    public function setAdresse(?string $adresse): static
    {
        $this->adresse = $adresse !== null
            ? trim($adresse)
            : null;

        return $this;
    }

    public function getTelephone(): ?string
    {
        return $this->telephone;
    }

    public function setTelephone(?string $telephone): static
    {
        $this->telephone = $telephone !== null
            ? trim($telephone)
            : null;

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
