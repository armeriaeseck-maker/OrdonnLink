<?php

namespace App\Repository;

use App\Entity\Ordonnance;
use App\Entity\Prescription;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Prescription>
 */
class PrescriptionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct(
            $registry,
            Prescription::class
        );
    }

    /**
     * @return list<Prescription>
     */
    public function trouverPourOrdonnance(
        Ordonnance $ordonnance
    ): array {
        return $this->findBy(
            ['ordonnance' => $ordonnance],
            ['idPrescription' => 'ASC']
        );
    }

    /**
     * @param list<Ordonnance> $ordonnances
     *
     * @return list<Prescription>
     */
    public function trouverPourOrdonnances(
        array $ordonnances
    ): array {
        if ($ordonnances === []) {
            return [];
        }

        return $this->createQueryBuilder('prescription')
            ->addSelect('ordonnance')
            ->innerJoin(
                'prescription.ordonnance',
                'ordonnance'
            )
            ->andWhere(
                'prescription.ordonnance IN (:ordonnances)'
            )
            ->setParameter(
                'ordonnances',
                $ordonnances
            )
            ->orderBy(
                'ordonnance.dateCreation',
                'DESC'
            )
            ->addOrderBy(
                'prescription.idPrescription',
                'ASC'
            )
            ->getQuery()
            ->getResult();
    }
}