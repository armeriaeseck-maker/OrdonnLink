<?php

namespace App\Repository;

use App\Entity\Medecin;
use App\Entity\Patient;
use App\Entity\PriseEnChargePatient;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<PriseEnChargePatient>
 */
class PriseEnChargePatientRepository extends ServiceEntityRepository
{
    public const ETAT_ABSENTE = 'absente';

    public const ETAT_EN_ATTENTE = 'en_attente';

    public const ETAT_AUTORISEE = 'autorisee';

    public const ETAT_CLOTUREE = 'cloturee';

    public function __construct(
        ManagerRegistry $registry
    ) {
        parent::__construct(
            $registry,
            PriseEnChargePatient::class
        );
    }

    public function trouverPourMedecinEtPatient(
        Medecin $medecin,
        Patient $patient
    ): ?PriseEnChargePatient {
        return $this->findOneBy([
            'medecin' => $medecin,
            'patient' => $patient,
        ]);
    }

    public function determinerEtat(
        Medecin $medecin,
        Patient $patient
    ): string {
        $priseEnCharge =
            $this->trouverPourMedecinEtPatient(
                $medecin,
                $patient
            );

        if ($priseEnCharge === null) {
            return self::ETAT_ABSENTE;
        }

        if (!$priseEnCharge->isActif()) {
            return self::ETAT_CLOTUREE;
        }

        if (
            !$priseEnCharge
                ->isAutorisationConfirmee()
        ) {
            return self::ETAT_EN_ATTENTE;
        }

        return self::ETAT_AUTORISEE;
    }

    public function priseEnChargeAutorisee(
        Medecin $medecin,
        Patient $patient
    ): bool {
        return $this->determinerEtat(
            $medecin,
            $patient
        ) === self::ETAT_AUTORISEE;
    }

    /**
     * @return list<PriseEnChargePatient>
     */
    public function trouverDemandesEnAttentePourPatient(
        Patient $patient
    ): array {
        return $this->findBy(
            [
                'patient' => $patient,
                'actif' => true,
                'autorisationConfirmee' => false,
            ],
            [
                'dateDebut' => 'DESC',
            ]
        );
    }

    /**
     * @return list<PriseEnChargePatient>
     */
    public function trouverActivesPourMedecin(
        Medecin $medecin
    ): array {
        return $this->findBy(
            [
                'medecin' => $medecin,
                'actif' => true,
                'autorisationConfirmee' => true,
            ],
            [
                'dateDebut' => 'DESC',
            ]
        );
    }

    /**
     * @return list<PriseEnChargePatient>
     */
    public function trouverActivesPourPatient(
        Patient $patient
    ): array {
        return $this->findBy(
            [
                'patient' => $patient,
                'actif' => true,
                'autorisationConfirmee' => true,
            ],
            [
                'dateDebut' => 'DESC',
            ]
        );
    }

    /**
     * @return list<Patient>
     */
    public function trouverPatientsAutorisesPourMedecin(
        Medecin $medecin
    ): array {
        return $this->createQueryBuilder(
            'priseEnCharge'
        )
            ->select('patient')
            ->innerJoin(
                'priseEnCharge.patient',
                'patient'
            )
            ->andWhere(
                'priseEnCharge.medecin = :medecin'
            )
            ->andWhere(
                'priseEnCharge.actif = :actif'
            )
            ->andWhere(
                'priseEnCharge.autorisationConfirmee = :autorisee'
            )
            ->setParameter(
                'medecin',
                $medecin
            )
            ->setParameter(
                'actif',
                true
            )
            ->setParameter(
                'autorisee',
                true
            )
            ->orderBy(
                'patient.nom',
                'ASC'
            )
            ->addOrderBy(
                'patient.prenom',
                'ASC'
            )
            ->getQuery()
            ->getResult();
    }

    /**
     * Compte uniquement les patients dont la prise en charge
     * est active et confirmée pour le médecin concerné.
     */
    public function compterPatientsAutorisesPourMedecin(
        Medecin $medecin
    ): int {
        $resultat = $this->createQueryBuilder(
            'priseEnCharge'
        )
            ->select(
                'COUNT(DISTINCT patient.idPatient)'
            )
            ->innerJoin(
                'priseEnCharge.patient',
                'patient'
            )
            ->andWhere(
                'priseEnCharge.medecin = :medecin'
            )
            ->andWhere(
                'priseEnCharge.actif = :actif'
            )
            ->andWhere(
                'priseEnCharge.autorisationConfirmee = :autorisee'
            )
            ->setParameter(
                'medecin',
                $medecin
            )
            ->setParameter(
                'actif',
                true
            )
            ->setParameter(
                'autorisee',
                true
            )
            ->getQuery()
            ->getSingleScalarResult();

        return (int) $resultat;
    }
}
