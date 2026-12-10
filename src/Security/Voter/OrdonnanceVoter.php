<?php

namespace App\Security\Voter;

use App\Entity\Ordonnance;
use App\Entity\Utilisateur;
use App\Repository\MedecinRepository;
use App\Repository\PatientRepository;
use App\Repository\PriseEnChargePatientRepository;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use App\Repository\DelivranceRepository;
use App\Repository\PharmacienRepository;

final class OrdonnanceVoter extends Voter
{
    public const VIEW = 'ORDONNANCE_VIEW';
    public const EDIT = 'ORDONNANCE_EDIT';
    public const DOWNLOAD = 'ORDONNANCE_DOWNLOAD';

    public function __construct(
        private readonly PatientRepository $patientRepository,
        private readonly MedecinRepository $medecinRepository,
        private readonly PriseEnChargePatientRepository
        $priseEnChargeRepository,
        private readonly PharmacienRepository
        $pharmacienRepository,
        private readonly DelivranceRepository
        $delivranceRepository
    ) {}

    protected function supports(
        string $attribute,
        mixed $subject
    ): bool {
        return in_array(
            $attribute,
            [
                self::VIEW,
                self::EDIT,
                self::DOWNLOAD,
            ],
            true
        ) && $subject instanceof Ordonnance;
    }

    protected function voteOnAttribute(
        string $attribute,
        mixed $subject,
        TokenInterface $token
    ): bool {
        $utilisateur = $token->getUser();

        if (!$utilisateur instanceof Utilisateur) {
            return false;
        }

        if (!$subject instanceof Ordonnance) {
            return false;
        }

        return match ($attribute) {
            self::VIEW => $this->peutConsulter(
                $subject,
                $utilisateur
            ),
            self::EDIT => $this->peutModifier(
                $subject,
                $utilisateur
            ),
            self::DOWNLOAD => $this->peutTelecharger(
                $subject,
                $utilisateur
            ),
            default => false,
        };
    }

    private function peutConsulter(
        Ordonnance $ordonnance,
        Utilisateur $utilisateur
    ): bool {
        if (
            $this->estPatientProprietaire(
                $ordonnance,
                $utilisateur
            )
        ) {
            return true;
        }

        if (
            $this->estMedecinAutorise(
                $ordonnance,
                $utilisateur
            )
        ) {
            return true;
        }

        return $this->estPharmacienAutorise(
            $ordonnance,
            $utilisateur
        );
    }

    private function peutTelecharger(
        Ordonnance $ordonnance,
        Utilisateur $utilisateur
    ): bool {
        if (
            $this->estPharmacienAutorise(
                $ordonnance,
                $utilisateur
            )
        ) {
            return false;
        }

        return $this->estPatientProprietaire(
            $ordonnance,
            $utilisateur
        )
            || $this->estMedecinAutorise(
                $ordonnance,
                $utilisateur
            );
    }
    private function peutModifier(
        Ordonnance $ordonnance,
        Utilisateur $utilisateur
    ): bool {
        $medecinConnecte = $this->medecinRepository
            ->findOneBy([
                'utilisateur' => $utilisateur,
            ]);

        if ($medecinConnecte === null) {
            return false;
        }

        $medecinPrescripteur = $ordonnance->getMedecin();

        if ($medecinPrescripteur === null) {
            return false;
        }

        if (
            $medecinConnecte->getIdMedecin()
            !== $medecinPrescripteur->getIdMedecin()
        ) {
            return false;
        }

        /*
         * Seule une ordonnance active peut être modifiée.
         * Les statuts délivré et archivé restent donc exclus.
         */
        return strtoupper(
            (string) $ordonnance->getStatut()
        ) === 'ACTIVE';
    }
    private function estPharmacienAutorise(
        Ordonnance $ordonnance,
        Utilisateur $utilisateur
    ): bool {
        $pharmacienConnecte = $this->pharmacienRepository
            ->findOneBy([
                'utilisateur' => $utilisateur,
            ]);

        if ($pharmacienConnecte === null) {
            return false;
        }

        if (
            strtoupper(
                (string) $ordonnance->getStatut()
            ) !== 'ACTIVE'
        ) {
            return false;
        }

        if ($ordonnance->estExpiree()) {
            return false;
        }

        return $this->delivranceRepository
            ->trouverPourOrdonnance($ordonnance)
            === null;
    }

    private function estPatientProprietaire(
        Ordonnance $ordonnance,
        Utilisateur $utilisateur
    ): bool {
        $patientConnecte = $this->patientRepository
            ->findOneBy([
                'utilisateur' => $utilisateur,
            ]);

        $patientOrdonnance = $ordonnance->getPatient();

        if (
            $patientConnecte === null
            || $patientOrdonnance === null
        ) {
            return false;
        }

        return $patientConnecte->getIdPatient()
            === $patientOrdonnance->getIdPatient();
    }

    private function estMedecinAutorise(
        Ordonnance $ordonnance,
        Utilisateur $utilisateur
    ): bool {
        $medecinConnecte = $this->medecinRepository
            ->findOneBy([
                'utilisateur' => $utilisateur,
            ]);

        $patient = $ordonnance->getPatient();
        $medecinPrescripteur = $ordonnance->getMedecin();

        if (
            $medecinConnecte === null
            || $patient === null
            || $medecinPrescripteur === null
        ) {
            return false;
        }

        /*
         * Le médecin prescripteur conserve l’accès à
         * l’ordonnance créée par son propre compte.
         */
        if (
            $medecinConnecte->getIdMedecin()
            === $medecinPrescripteur->getIdMedecin()
        ) {
            return true;
        }

        /*
         * Un autre médecin doit avoir une prise en charge
         * active et autorisée pour ce patient.
         */
        return $this->priseEnChargeRepository
            ->priseEnChargeAutorisee(
                $medecinConnecte,
                $patient
            );
    }
}
