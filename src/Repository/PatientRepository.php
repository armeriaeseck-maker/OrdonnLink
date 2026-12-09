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
    private const LIMITE_RECHERCHE = 20;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Patient::class);
    }

    /**
     * Recherche un patient à partir de son nom, prénom,
     * adresse e-mail ou numéro de sécurité sociale.
     *
     * @return list<Patient>
     */
    public function rechercherPourMedecin(
        string $recherche
    ): array {
        $recherche = trim($recherche);

        if (mb_strlen($recherche) < 2) {
            return [];
        }

        return $this->createQueryBuilder('patient')
            ->innerJoin('patient.utilisateur', 'utilisateur')
            ->andWhere(
                'LOWER(patient.nom) LIKE :recherche
                OR LOWER(patient.prenom) LIKE :recherche
                OR LOWER(utilisateur.email) LIKE :recherche
                OR patient.numeroSecuriteSociale LIKE :recherche'
            )
            ->setParameter(
                'recherche',
                '%' . mb_strtolower($recherche) . '%'
            )
            ->orderBy('patient.nom', 'ASC')
            ->addOrderBy('patient.prenom', 'ASC')
            ->setMaxResults(self::LIMITE_RECHERCHE)
            ->getQuery()
            ->getResult();
    }

    public function trouverParNumeroSecuriteSociale(
        string $numeroSecuriteSociale
    ): ?Patient {
        $numeroNormalise = $this->normaliserNumeroSecuriteSociale(
            $numeroSecuriteSociale
        );

        if ($numeroNormalise === '') {
            return null;
        }

        return $this->findOneBy([
            'numeroSecuriteSociale' => $numeroNormalise,
        ]);
    }

    public function existeAvecNumeroSecuriteSociale(
        string $numeroSecuriteSociale
    ): bool {
        return $this->trouverParNumeroSecuriteSociale(
            $numeroSecuriteSociale
        ) !== null;
    }

    private function normaliserNumeroSecuriteSociale(
        string $numeroSecuriteSociale
    ): string {
        return (string) preg_replace(
            '/\s+/',
            '',
            trim($numeroSecuriteSociale)
        );
    }
}