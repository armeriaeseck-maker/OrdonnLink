<?php

namespace App\Tests\Factory;

use App\Entity\Medecin;
use App\Entity\Ordonnance;
use App\Entity\Patient;
use App\Entity\Prescription;
use App\Entity\PriseEnChargePatient;
use App\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;

final class OrdonnanceTestDataFactory
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager
    ) {
    }

    /**
     * @return array{
     *     utilisateurPrescripteur: Utilisateur,
     *     utilisateurSecondMedecin: Utilisateur,
     *     utilisateurPatient: Utilisateur,
     *     medecinPrescripteur: Medecin,
     *     secondMedecin: Medecin,
     *     patient: Patient,
     *     ordonnance: Ordonnance,
     *     prescription: Prescription,
     *     priseEnCharge: PriseEnChargePatient
     * }
     */
    public function creer(
        bool $autoriserSecondMedecin = false,
        string $statutOrdonnance = 'ACTIVE'
    ): array {
        $suffixe = bin2hex(
            random_bytes(6)
        );

        $utilisateurPrescripteur = (new Utilisateur())
            ->setEmail(
                sprintf(
                    'prescripteur.%s@ordonnlink.test',
                    $suffixe
                )
            )
            ->setRoles([
                'ROLE_MEDECIN',
            ])
            ->setPassword(
                'hash-test-prescripteur'
            )
            ->setActif(true);

        $utilisateurSecondMedecin = (new Utilisateur())
            ->setEmail(
                sprintf(
                    'second.medecin.%s@ordonnlink.test',
                    $suffixe
                )
            )
            ->setRoles([
                'ROLE_MEDECIN',
            ])
            ->setPassword(
                'hash-test-second-medecin'
            )
            ->setActif(true);

        $utilisateurPatient = (new Utilisateur())
            ->setEmail(
                sprintf(
                    'patient.%s@ordonnlink.test',
                    $suffixe
                )
            )
            ->setRoles([
                'ROLE_PATIENT',
            ])
            ->setPassword(
                'hash-test-patient'
            )
            ->setActif(true);

        $medecinPrescripteur = (new Medecin())
            ->setNom('Prescripteur')
            ->setPrenom('Test')
            ->setSpecialite(
                'Médecine générale'
            )
            ->setNumeroOrdre(
                sprintf(
                    'TEST-PRESCRIPTEUR-%s',
                    $suffixe
                )
            )
            ->setTelephone(
                '0600000001'
            )
            ->setUtilisateur(
                $utilisateurPrescripteur
            );

        $secondMedecin = (new Medecin())
            ->setNom('Second')
            ->setPrenom('Test')
            ->setSpecialite(
                'Médecine générale'
            )
            ->setNumeroOrdre(
                sprintf(
                    'TEST-SECOND-%s',
                    $suffixe
                )
            )
            ->setTelephone(
                '0600000002'
            )
            ->setUtilisateur(
                $utilisateurSecondMedecin
            );

        $patient = (new Patient())
            ->setNom('Patient')
            ->setPrenom('Test')
            ->setNumeroSecuriteSociale(
                sprintf(
                    'TEST-%s',
                    $suffixe
                )
            )
            ->setDateNaissance(
                new \DateTimeImmutable(
                    '1990-01-01'
                )
            )
            ->setAdresse(
                'Adresse fictive'
            )
            ->setTelephone(
                '0600000003'
            )
            ->setUtilisateur(
                $utilisateurPatient
            );

        $ordonnance = (new Ordonnance())
            ->setPatient($patient)
            ->setMedecin(
                $medecinPrescripteur
            )
            ->setStatut(
                $statutOrdonnance
            )
            ->setQrCode(
                sprintf(
                    'qr-test-%s',
                    $suffixe
                )
            )
            ->setDateExpiration(
                new \DateTimeImmutable(
                    '+30 days'
                )
            )
            ->setFichierPDF(
                sprintf(
                    'ordonnance-test-%s.pdf',
                    $suffixe
                )
            )
            ->setDiagnostic(
                'Diagnostic fictif de test'
            );

        $prescription = (new Prescription())
            ->setOrdonnance($ordonnance)
            ->setNomMedicament(
                'Médicament fictif'
            )
            ->setDosage('500 mg')
            ->setPosologie(
                'Une prise matin et soir'
            )
            ->setDureeTraitement(
                '5 jours'
            )
            ->setQuantite(10)
            ->setInstruction(
                'Instruction fictive'
            );

        $priseEnCharge = (new PriseEnChargePatient())
            ->setMedecin($secondMedecin)
            ->setPatient($patient)
            ->setActif(true)
            ->setAutorisationConfirmee(
                $autoriserSecondMedecin
            );

        $this->entityManager->persist(
            $utilisateurPrescripteur
        );

        $this->entityManager->persist(
            $utilisateurSecondMedecin
        );

        $this->entityManager->persist(
            $utilisateurPatient
        );

        $this->entityManager->persist(
            $medecinPrescripteur
        );

        $this->entityManager->persist(
            $secondMedecin
        );

        $this->entityManager->persist(
            $patient
        );

        $this->entityManager->persist(
            $ordonnance
        );

        $this->entityManager->persist(
            $prescription
        );

        $this->entityManager->persist(
            $priseEnCharge
        );

        $this->entityManager->flush();

        return [
            'utilisateurPrescripteur' =>
                $utilisateurPrescripteur,
            'utilisateurSecondMedecin' =>
                $utilisateurSecondMedecin,
            'utilisateurPatient' =>
                $utilisateurPatient,
            'medecinPrescripteur' =>
                $medecinPrescripteur,
            'secondMedecin' =>
                $secondMedecin,
            'patient' =>
                $patient,
            'ordonnance' =>
                $ordonnance,
            'prescription' =>
                $prescription,
            'priseEnCharge' =>
                $priseEnCharge,
        ];
    }
}