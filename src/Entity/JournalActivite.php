<?php

namespace App\Entity;

use App\Repository\JournalActiviteRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(
    repositoryClass: JournalActiviteRepository::class
)]
#[ORM\Table(name: 'journal_activite')]
class JournalActivite
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(
        name: 'idJournalActivite',
        type: Types::INTEGER
    )]
    private ?int $idJournalActivite = null;

    #[ORM\Column(
        name: 'action',
        type: Types::STRING,
        length: 100
    )]
    private ?string $action = null;

    #[ORM\Column(
        name: 'dateAction',
        type: Types::DATETIME_IMMUTABLE
    )]
    private \DateTimeImmutable $dateAction;

    #[ORM\Column(
        name: 'adresseIp',
        type: Types::STRING,
        length: 45,
        nullable: true
    )]
    private ?string $adresseIp = null;

    #[ORM\Column(
        name: 'details',
        type: Types::TEXT,
        nullable: true
    )]
    private ?string $details = null;

    #[ORM\ManyToOne(
        targetEntity: Utilisateur::class
    )]
    #[ORM\JoinColumn(
        name: 'fk_Utilisateur',
        referencedColumnName: 'idUtilisateur',
        nullable: false,
        onDelete: 'RESTRICT'
    )]
    private ?Utilisateur $utilisateur = null;

    #[ORM\ManyToOne(
        targetEntity: Patient::class
    )]
    #[ORM\JoinColumn(
        name: 'fk_Patient',
        referencedColumnName: 'idPatient',
        nullable: true,
        onDelete: 'SET NULL'
    )]
    private ?Patient $patient = null;

    #[ORM\ManyToOne(
        targetEntity: Ordonnance::class
    )]
    #[ORM\JoinColumn(
        name: 'fk_Ordonnance',
        referencedColumnName: 'idOrdonnance',
        nullable: true,
        onDelete: 'SET NULL'
    )]
    private ?Ordonnance $ordonnance = null;

    public function __construct()
    {
        $this->dateAction = new \DateTimeImmutable(
            'now',
            new \DateTimeZone('Europe/Paris')
        );
    }

    public function getId(): ?int
    {
        return $this->idJournalActivite;
    }

    public function getIdJournalActivite(): ?int
    {
        return $this->idJournalActivite;
    }

    public function getAction(): ?string
    {
        return $this->action;
    }

    public function setAction(string $action): static
    {
        $this->action = strtoupper(trim($action));

        return $this;
    }

    public function getDateAction(): \DateTimeImmutable
    {
        return $this->dateAction;
    }

    public function setDateAction(
        \DateTimeImmutable $dateAction
    ): static {
        $this->dateAction = $dateAction;

        return $this;
    }

    public function getAdresseIp(): ?string
    {
        return $this->adresseIp;
    }

    public function setAdresseIp(?string $adresseIp): static
    {
        $this->adresseIp = $adresseIp !== null
            ? trim($adresseIp)
            : null;

        return $this;
    }

    public function getDetails(): ?string
    {
        return $this->details;
    }

    public function setDetails(?string $details): static
    {
        $this->details = $details !== null
            ? trim($details)
            : null;

        return $this;
    }

    public function getUtilisateur(): ?Utilisateur
    {
        return $this->utilisateur;
    }

    public function setUtilisateur(
        Utilisateur $utilisateur
    ): static {
        $this->utilisateur = $utilisateur;

        return $this;
    }

    public function getPatient(): ?Patient
    {
        return $this->patient;
    }

    public function setPatient(?Patient $patient): static
    {
        $this->patient = $patient;

        return $this;
    }

    public function getOrdonnance(): ?Ordonnance
    {
        return $this->ordonnance;
    }

    public function setOrdonnance(
        ?Ordonnance $ordonnance
    ): static {
        $this->ordonnance = $ordonnance;

        return $this;
    }
}
