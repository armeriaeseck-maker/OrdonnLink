<?php

namespace App\Repository;

use App\Entity\Patient;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Patient>
 */
class PatientRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Patient::class);
    }
    /**
     * @return list<\App\Entity\Patient>
     */
    public function rechercherPourMedecin(
        string $recherche
    ): array {
        return $this->createQueryBuilder('p')
            ->innerJoin('p.utilisateur', 'u')
            ->andWhere(
                'LOWER(p.nom) LIKE LOWER(:recherche)
            OR LOWER(p.prenom) LIKE LOWER(:recherche)
            OR LOWER(u.email) LIKE LOWER(:recherche)
            OR p.numeroSecuriteSociale LIKE :recherche'
            )
            ->setParameter(
                'recherche',
                '%' . $recherche . '%'
            )
            ->orderBy('p.nom', 'ASC')
            ->addOrderBy('p.prenom', 'ASC')
            ->getQuery()
            ->getResult();
    }

    //    /**
    //     * @return Patient[] Returns an array of Patient objects
    //     */
    //    public function findByExampleField($value): array
    //    {
    //        return $this->createQueryBuilder('p')
    //            ->andWhere('p.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->orderBy('p.id', 'ASC')
    //            ->setMaxResults(10)
    //            ->getQuery()
    //            ->getResult()
    //        ;
    //    }

    //    public function findOneBySomeField($value): ?Patient
    //    {
    //        return $this->createQueryBuilder('p')
    //            ->andWhere('p.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->getQuery()
    //            ->getOneOrNullResult()
    //        ;
    //    }
}
