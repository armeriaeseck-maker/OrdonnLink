<?php

namespace App\Service;

use App\Entity\JournalActivite;
use App\Entity\Medecin;
use App\Entity\Ordonnance;
use App\Entity\Patient;
use App\Entity\PriseEnChargePatient;
use App\Entity\Utilisateur;
use App\Repository\PriseEnChargePatientRepository;
use Doctrine\ORM\EntityManagerInterface;

final class PriseEnChargeService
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

    public const ACTION_TELECHARGEMENT_PDF =
    'TELECHARGEMENT_PDF_ORDONNANCE';

    public const ACTION_MODIFICATION_ORDONNANCE =
    'MODIFICATION_ORDONNANCE';

    public const ACTION_VERIFICATION_QR =
    'VERIFICATION_QR_ORDONNANCE';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly PriseEnChargePatientRepository $repository
    ) {}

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

        /*
         * Une prise en charge déjà active ne doit pas être
         * traitée ou journalisée une seconde fois.
         */
        if (
            $priseEnCharge !== null
            && $priseEnCharge->isActif()
        ) {
            return $priseEnCharge;
        }

        $action = self::ACTION_DEMANDE;

        if ($priseEnCharge === null) {
            $priseEnCharge = (new PriseEnChargePatient())
                ->setMedecin($medecin)
                ->setPatient($patient)
                ->setActif(true)
                ->setAutorisationConfirmee(false);

            $this->entityManager->persist(
                $priseEnCharge
            );
        } else {
            /*
             * La prise en charge existe, mais elle est clôturée.
             * La même ligne est réactivée et doit de nouveau
             * attendre l’autorisation du patient.
             */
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
                'Demande de prise en charge par le médecin %s.',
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
                'La prise en charge est clôturée.'
            );
        }

        if ($priseEnCharge->isAutorisationConfirmee()) {
            throw new \LogicException(
                'La prise en charge est déjà autorisée.'
            );
        }

        $patient = $priseEnCharge->getPatient();

        if (!$patient instanceof Patient) {
            throw new \LogicException(
                'La prise en charge n’est associée à aucun patient.'
            );
        }

        $priseEnCharge->setAutorisationConfirmee(true);

        $this->journaliser(
            action: self::ACTION_AUTORISATION,
            utilisateur: $utilisateur,
            patient: $patient,
            adresseIp: $adresseIp,
            details: 'Le patient a autorisé la prise en charge.'
        );

        $this->entityManager->flush();
    }

    public function refuser(
        PriseEnChargePatient $priseEnCharge,
        Utilisateur $utilisateur,
        ?string $adresseIp = null
    ): void {
        if (!$priseEnCharge->isActif()) {
            throw new \LogicException(
                'La prise en charge est déjà clôturée.'
            );
        }

        if ($priseEnCharge->isAutorisationConfirmee()) {
            throw new \LogicException(
                'Une prise en charge déjà autorisée ne peut pas être refusée.'
            );
        }

        $patient = $priseEnCharge->getPatient();

        if (!$patient instanceof Patient) {
            throw new \LogicException(
                'La prise en charge n’est associée à aucun patient.'
            );
        }

        $priseEnCharge
            ->setAutorisationConfirmee(false)
            ->cloturer();

        $this->journaliser(
            action: self::ACTION_REFUS,
            utilisateur: $utilisateur,
            patient: $patient,
            adresseIp: $adresseIp,
            details: 'Le patient a refusé la prise en charge.'
        );

        $this->entityManager->flush();
    }

    public function cloturer(
        PriseEnChargePatient $priseEnCharge,
        Utilisateur $utilisateur,
        ?string $adresseIp = null
    ): void {
        if (!$priseEnCharge->isActif()) {
            throw new \LogicException(
                'La prise en charge est déjà clôturée.'
            );
        }

        $patient = $priseEnCharge->getPatient();

        if (!$patient instanceof Patient) {
            throw new \LogicException(
                'La prise en charge n’est associée à aucun patient.'
            );
        }

        $priseEnCharge->cloturer();

        $this->journaliser(
            action: self::ACTION_CLOTURE,
            utilisateur: $utilisateur,
            patient: $patient,
            adresseIp: $adresseIp,
            details: 'La prise en charge a été clôturée.'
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
                'La prise en charge du patient n’est pas autorisée.'
            );
        }

        $this->journaliser(
            action: self::ACTION_CONSULTATION_HISTORIQUE,
            utilisateur: $utilisateur,
            patient: $patient,
            adresseIp: $adresseIp,
            details: sprintf(
                'Historique consulté par le médecin %s.',
                $medecin->getNomComplet()
            )
        );

        $this->entityManager->flush();
    }

    public function journaliserTelechargementPdf(
        Ordonnance $ordonnance,
        Utilisateur $utilisateur,
        ?string $adresseIp = null
    ): void {
        $patient = $this->obtenirPatientOrdonnance(
            $ordonnance
        );

        $idOrdonnance = $this->obtenirIdOrdonnance(
            $ordonnance
        );

        $this->journaliser(
            action: self::ACTION_TELECHARGEMENT_PDF,
            utilisateur: $utilisateur,
            patient: $patient,
            ordonnance: $ordonnance,
            adresseIp: $adresseIp,
            details: sprintf(
                'Téléchargement sécurisé du PDF de l’ordonnance %d.',
                $idOrdonnance
            )
        );

        $this->entityManager->flush();
    }

    public function journaliserModificationOrdonnance(
        Ordonnance $ordonnance,
        Utilisateur $utilisateur,
        ?string $adresseIp = null
    ): void {
        $patient = $this->obtenirPatientOrdonnance(
            $ordonnance
        );

        $idOrdonnance = $this->obtenirIdOrdonnance(
            $ordonnance
        );

        $this->journaliser(
            action: self::ACTION_MODIFICATION_ORDONNANCE,
            utilisateur: $utilisateur,
            patient: $patient,
            ordonnance: $ordonnance,
            adresseIp: $adresseIp,
            details: sprintf(
                'Modification de l’ordonnance %d.',
                $idOrdonnance
            )
        );

        $this->entityManager->flush();
    }

    public function journaliserVerificationQr(
        Ordonnance $ordonnance,
        Utilisateur $utilisateur,
        ?string $adresseIp = null
    ): void {
        $patient = $this->obtenirPatientOrdonnance(
            $ordonnance
        );

        $idOrdonnance = $this->obtenirIdOrdonnance(
            $ordonnance
        );

        $statut = strtoupper(
            trim(
                (string) $ordonnance->getStatut()
            )
        );

        if ($statut === '') {
            $statut = 'INCONNU';
        }

        $etatVerification = $ordonnance->estExpiree()
            ? 'EXPIREE'
            : $statut;

        $this->journaliser(
            action: self::ACTION_VERIFICATION_QR,
            utilisateur: $utilisateur,
            patient: $patient,
            ordonnance: $ordonnance,
            adresseIp: $adresseIp,
            details: sprintf(
                'Vérification QR de l’ordonnance %d. État constaté : %s.',
                $idOrdonnance,
                $etatVerification
            )
        );

        $this->entityManager->flush();
    }

    private function obtenirPatientOrdonnance(
        Ordonnance $ordonnance
    ): Patient {
        $patient = $ordonnance->getPatient();

        if (!$patient instanceof Patient) {
            throw new \LogicException(
                'L’ordonnance n’est associée à aucun patient.'
            );
        }

        return $patient;
    }

    private function obtenirIdOrdonnance(
        Ordonnance $ordonnance
    ): int {
        $idOrdonnance = $ordonnance->getIdOrdonnance();

        if ($idOrdonnance === null) {
            throw new \LogicException(
                'L’ordonnance doit être enregistrée avant la journalisation.'
            );
        }

        return $idOrdonnance;
    }

    private function journaliser(
        string $action,
        Utilisateur $utilisateur,
        ?Patient $patient = null,
        ?Ordonnance $ordonnance = null,
        ?string $adresseIp = null,
        ?string $details = null
    ): JournalActivite {
        $journal = (new JournalActivite())
            ->setAction($action)
            ->setUtilisateur($utilisateur)
            ->setPatient($patient)
            ->setOrdonnance($ordonnance)
            ->setAdresseIp($adresseIp)
            ->setDetails($details);

        $this->entityManager->persist(
            $journal
        );

        return $journal;
    }
}
