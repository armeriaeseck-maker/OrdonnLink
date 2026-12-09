<?php

namespace App\Repository;

use App\Entity\Delivrance;
use App\Entity\Ordonnance;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Delivrance>
 */
class DelivranceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct(
            $registry,
            Delivrance::class
        );
    }

    public function trouverPourOrdonnance(
        Ordonnance $ordonnance
    ): ?Delivrance {
        return $this->findOneBy([
            'ordonnance' => $ordonnance,
        ]);
    }

    /**
     * @param list<Ordonnance> $ordonnances
     *
     * @return list<Delivrance>
     */
    public function trouverPourOrdonnances(
        array $ordonnances
    ): array {
        if ($ordonnances === []) {
            return [];
        }

        return $this->createQueryBuilder('delivrance')
            ->addSelect('ordonnance')
            ->addSelect('pharmacien')
            ->innerJoin(
                'delivrance.ordonnance',
                'ordonnance'
            )
            ->innerJoin(
                'delivrance.pharmacien',
                'pharmacien'
            )
            ->andWhere(
                'delivrance.ordonnance IN (:ordonnances)'
            )
            ->setParameter(
                'ordonnances',
                $ordonnances
            )
            ->orderBy(
                'delivrance.dateDelivrance',
                'DESC'
            )
            ->getQuery()
            ->getResult();
    }
}