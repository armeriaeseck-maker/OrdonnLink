<?php

namespace App\Entity;

use App\Repository\UtilisateurRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: UtilisateurRepository::class)]
#[ORM\Table(name: 'utilisateur')]
#[ORM\UniqueConstraint(
    name: 'uq_utilisateur_email',
    columns: ['email']
)]
#[UniqueEntity(
    fields: ['email'],
    message: 'Cette adresse email est deja utilisee.'
)]
class Utilisateur implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(
        name: 'idUtilisateur',
        type: Types::INTEGER
    )]
    private ?int $idUtilisateur = null;

    #[ORM\Column(
        name: 'email',
        type: Types::STRING,
        length: 255
    )]
    #[Assert\NotBlank(
        message: 'L adresse email est obligatoire.'
    )]
    #[Assert\Email(
        message: 'L adresse email n est pas valide.'
    )]
    private ?string $email = null;

    /**
     * @var list<string>
     */
    #[ORM\Column(
        name: 'roles',
        type: Types::JSON
    )]
    private array $roles = [];

    #[ORM\Column(
        name: 'motDePasse',
        type: Types::STRING,
        length: 255
    )]
    private ?string $motDePasse = null;

    #[ORM\Column(
        name: 'actif',
        type: Types::BOOLEAN,
        options: ['default' => true]
    )]
    private bool $actif = true;

    #[ORM\Column(
        name: 'derniereConnexion',
        type: Types::DATETIME_IMMUTABLE,
        nullable: true
    )]
    private ?\DateTimeImmutable $derniereConnexion = null;

    #[ORM\Column(
        name: 'dateCreation',
        type: Types::DATETIME_IMMUTABLE
    )]
    private \DateTimeImmutable $dateCreation;

    public function __construct()
    {
        $this->dateCreation = new \DateTimeImmutable(
            'now',
            new \DateTimeZone('Europe/Paris')
        );
    }

    public function getId(): ?int
    {
        return $this->idUtilisateur;
    }

    public function getIdUtilisateur(): ?int
    {
        return $this->idUtilisateur;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(string $email): static
    {
        $this->email = mb_strtolower(trim($email));

        return $this;
    }

    /**
     * Identifiant utilise par Symfony Security.
     */
    public function getUserIdentifier(): string
    {
        return (string) $this->email;
    }

    /**
     * @return list<string>
     */
    public function getRoles(): array
    {
        $roles = $this->roles;

        // Tout utilisateur authentifie possede au minimum ROLE_USER.
        $roles[] = 'ROLE_USER';

        return array_values(array_unique($roles));
    }

    /**
     * @param list<string> $roles
     */
    public function setRoles(array $roles): static
    {
        $rolesAutorises = [
            'ROLE_MEDECIN',
            'ROLE_PATIENT',
            'ROLE_PHARMACIEN',
            'ROLE_ADMIN',
        ];

        $this->roles = array_values(
            array_unique(
                array_intersect($roles, $rolesAutorises)
            )
        );

        return $this;
    }

    /**
     * Retourne le mot de passe hache.
     */
    public function getPassword(): ?string
    {
        return $this->motDePasse;
    }

    /**
     * Enregistre un mot de passe deja hache.
     */
    public function setPassword(string $motDePasse): static
    {
        $this->motDePasse = $motDePasse;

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

    public function getDerniereConnexion(): ?\DateTimeImmutable
    {
        return $this->derniereConnexion;
    }

    public function setDerniereConnexion(
        ?\DateTimeImmutable $derniereConnexion
    ): static {
        $this->derniereConnexion = $derniereConnexion;

        return $this;
    }

    public function actualiserDerniereConnexion(): static
    {
        $this->derniereConnexion = new \DateTimeImmutable(
            'now',
            new \DateTimeZone('Europe/Paris')
        );

        return $this;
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

    /**
     * Evite de conserver directement le hash du mot de passe
     * dans les donnees de session serialisees.
     */
    public function __serialize(): array
    {
        $data = (array) $this;

        $property = "\0" . self::class . "\0motDePasse";

        if ($this->motDePasse !== null) {
            $data[$property] = hash(
                'crc32c',
                $this->motDePasse
            );
        }

        return $data;
    }

    #[\Deprecated]
    public function eraseCredentials(): void
    {
        // Aucun mot de passe en clair n'est conserve dans cette entite.
    }
}
