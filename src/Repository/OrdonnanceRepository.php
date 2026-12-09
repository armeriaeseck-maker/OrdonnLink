<?php

namespace App\Repository;

use App\Entity\Ordonnance;
use App\Entity\Patient;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Ordonnance>
 */
class OrdonnanceRepository extends ServiceEntityRepository
{
    private const LIMITE_HISTORIQUE = 100;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Ordonnance::class);
    }

    /**
     * Retourne les ordonnances d’un patient, de la plus récente
     * à la plus ancienne.
     *
     * @return list<Ordonnance>
     */
    public function trouverHistoriquePourPatient(
        Patient $patient,
        int $limite = self::LIMITE_HISTORIQUE
    ): array {
        return $this->createQueryBuilder('ordonnance')
            ->addSelect('medecin')
            ->innerJoin(
                'ordonnance.medecin',
                'medecin'
            )
            ->andWhere('ordonnance.patient = :patient')
            ->setParameter('patient', $patient)
            ->orderBy(
                'ordonnance.dateCreation',
                'DESC'
            )
            ->setMaxResults(
                $this->normaliserLimite($limite)
            )
            ->getQuery()
            ->getResult();
    }

    private function normaliserLimite(int $limite): int
    {
        return max(
            1,
            min($limite, self::LIMITE_HISTORIQUE)
        );
    }
}