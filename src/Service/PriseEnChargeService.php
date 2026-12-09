<?php

namespace App\Service;

use App\Entity\JournalActivite;
use App\Entity\Medecin;
use App\Entity\Patient;
use App\Entity\PriseEnChargePatient;
use App\Entity\Utilisateur;
use App\Repository\PriseEnChargePatientRepository;
use Doctrine\ORM\EntityManagerInterface;

class PriseEnChargeService
{
    public const ACTION_DEMANDE =
        'DEMANDE_PRISE_EN_CHARGE';

    public const ACTION_REACTIVATION =
        'REACTIVATION_PRISE_EN_CHARGE';

    public const ACTION_AUTORISATION =
        'AUTORISATION_PRISE_EN_CHARGE';

    public const ACTION_REFUS =
        'REFUS_PRISE_EN_CHARGE';

    public const ACTION_CLOTURE =
        'CLOTURE_PRISE_EN_CHARGE';

    public const ACTION_CONSULTATION_HISTORIQUE =
        'CONSULTATION_HISTORIQUE_PATIENT';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly PriseEnChargePatientRepository $repository
    ) {
    }

    public function demander(
        Medecin $medecin,
        Patient $patient,
        Utilisateur $utilisateur,
        ?string $adresseIp = null
    ): PriseEnChargePatient {
        $priseEnCharge = $this->repository
            ->trouverPourMedecinEtPatient(
                $medecin,
                $patient
            );

        $action = self::ACTION_DEMANDE;

        if ($priseEnCharge === null) {
            $priseEnCharge = (new PriseEnChargePatient())
                ->setMedecin($medecin)
                ->setPatient($patient)
                ->setActif(true)
                ->setAutorisationConfirmee(false);

            $this->entityManager->persist($priseEnCharge);
        } elseif (!$priseEnCharge->isActif()) {
            $priseEnCharge
                ->reactiver()
                ->setAutorisationConfirmee(false)
                ->setDateAutorisation(null);

            $action = self::ACTION_REACTIVATION;
        }

        $this->journaliser(
            action: $action,
            utilisateur: $utilisateur,
            patient: $patient,
            adresseIp: $adresseIp,
            details: sprintf(
                'Demande de prise en charge par le medecin %s.',
                $medecin->getNomComplet()
            )
        );

        $this->entityManager->flush();

        return $priseEnCharge;
    }

    public function confirmer(
        PriseEnChargePatient $priseEnCharge,
        Utilisateur $utilisateur,
        ?string $adresseIp = null
    ): void {
        if (!$priseEnCharge->isActif()) {
            throw new \LogicException(
                'La prise en charge est cloturee.'
            );
        }

        $priseEnCharge
            ->setAutorisationConfirmee(true);

        $this->journaliser(
            action: self::ACTION_AUTORISATION,
            utilisateur: $utilisateur,
            patient: $priseEnCharge->getPatient(),
            adresseIp: $adresseIp,
            details: 'Le patient a autorise la prise en charge.'
        );

        $this->entityManager->flush();
    }

    public function refuser(
        PriseEnChargePatient $priseEnCharge,
        Utilisateur $utilisateur,
        ?string $adresseIp = null
    ): void {
        $priseEnCharge
            ->setAutorisationConfirmee(false)
            ->cloturer();

        $this->journaliser(
            action: self::ACTION_REFUS,
            utilisateur: $utilisateur,
            patient: $priseEnCharge->getPatient(),
            adresseIp: $adresseIp,
            details: 'Le patient a refuse la prise en charge.'
        );

        $this->entityManager->flush();
    }

    public function cloturer(
        PriseEnChargePatient $priseEnCharge,
        Utilisateur $utilisateur,
        ?string $adresseIp = null
    ): void {
        $priseEnCharge->cloturer();

        $this->journaliser(
            action: self::ACTION_CLOTURE,
            utilisateur: $utilisateur,
            patient: $priseEnCharge->getPatient(),
            adresseIp: $adresseIp,
            details: 'La prise en charge a ete cloturee.'
        );

        $this->entityManager->flush();
    }

    public function estAutorisee(
        Medecin $medecin,
        Patient $patient
    ): bool {
        return $this->repository->priseEnChargeAutorisee(
            $medecin,
            $patient
        );
    }

    public function journaliserConsultationHistorique(
        Medecin $medecin,
        Patient $patient,
        Utilisateur $utilisateur,
        ?string $adresseIp = null
    ): void {
        if (!$this->estAutorisee($medecin, $patient)) {
            throw new \LogicException(
                'La prise en charge du patient n est pas autorisee.'
            );
        }

        $this->journaliser(
            action: self::ACTION_CONSULTATION_HISTORIQUE,
            utilisateur: $utilisateur,
            patient: $patient,
            adresseIp: $adresseIp,
            details: sprintf(
                'Historique consulte par le medecin %s.',
                $medecin->getNomComplet()
            )
        );

        $this->entityManager->flush();
    }

    private function journaliser(
        string $action,
        Utilisateur $utilisateur,
        ?Patient $patient = null,
        ?string $adresseIp = null,
        ?string $details = null
    ): JournalActivite {
        $journal = (new JournalActivite())
            ->setAction($action)
            ->setUtilisateur($utilisateur)
            ->setPatient($patient)
            ->setAdresseIp($adresseIp)
            ->setDetails($details);

        $this->entityManager->persist($journal);

        return $journal;
    }
}