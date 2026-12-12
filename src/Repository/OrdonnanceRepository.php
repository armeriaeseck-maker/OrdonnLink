<?php

namespace App\Repository;

use App\Entity\Medecin;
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

    public function __construct(
        ManagerRegistry $registry
    ) {
        parent::__construct(
            $registry,
            Ordonnance::class
        );
    }

    /**
     * Retourne les ordonnances d’un patient,
     * de la plus récente à la plus ancienne.
     *
     * @return list<Ordonnance>
     */
    public function trouverHistoriquePourPatient(
        Patient $patient,
        int $limite = self::LIMITE_HISTORIQUE
    ): array {
        return $this->createQueryBuilder(
            'ordonnance'
        )
            ->addSelect(
                'medecin'
            )
            ->innerJoin(
                'ordonnance.medecin',
                'medecin'
            )
            ->andWhere(
                'ordonnance.patient = :patient'
            )
            ->setParameter(
                'patient',
                $patient
            )
            ->orderBy(
                'ordonnance.dateCreation',
                'DESC'
            )
            ->setMaxResults(
                $this->normaliserLimite(
                    $limite
                )
            )
            ->getQuery()
            ->getResult();
    }

    /**
     * Recherche une ordonnance à partir de la valeur
     * exacte contenue dans son QR Code.
     */
    public function trouverParQrCode(
        string $qrCode
    ): ?Ordonnance {
        $qrCodeNormalise = strtolower(
            trim(
                $qrCode
            )
        );

        /*
         * La création des ordonnances utilise :
         *
         * bin2hex(random_bytes(16))
         *
         * La valeur attendue contient donc exactement
         * 32 caractères hexadécimaux.
         */
        if (
            preg_match(
                '/^[a-f0-9]{32}$/',
                $qrCodeNormalise
            ) !== 1
        ) {
            return null;
        }

        return $this->findOneBy([
            'qrCode' => $qrCodeNormalise,
        ]);
    }

    /**
     * Compte toutes les ordonnances créées par le médecin.
     */
    public function compterPourMedecin(
        Medecin $medecin
    ): int {
        $resultat = $this->createQueryBuilder(
            'ordonnance'
        )
            ->select(
                'COUNT(ordonnance.idOrdonnance)'
            )
            ->andWhere(
                'ordonnance.medecin = :medecin'
            )
            ->setParameter(
                'medecin',
                $medecin
            )
            ->getQuery()
            ->getSingleScalarResult();

        return (int) $resultat;
    }

    /**
     * Compte les ordonnances créées par le médecin
     * pendant la journée courante en Europe/Paris.
     */
    public function compterCreeesAujourdhuiPourMedecin(
        Medecin $medecin,
        ?\DateTimeImmutable $maintenant = null
    ): int {
        $fuseauHoraire = new \DateTimeZone(
            'Europe/Paris'
        );

        $maintenant ??= new \DateTimeImmutable(
            'now',
            $fuseauHoraire
        );

        /*
         * La valeur éventuellement fournie est convertie
         * dans le fuseau métier avant de calculer les
         * bornes de la journée.
         */
        $maintenantParis = $maintenant->setTimezone(
            $fuseauHoraire
        );

        $debutJournee = $maintenantParis->setTime(
            0,
            0,
            0
        );

        $debutJourneeSuivante = $debutJournee->modify(
            '+1 day'
        );

        $resultat = $this->createQueryBuilder(
            'ordonnance'
        )
            ->select(
                'COUNT(ordonnance.idOrdonnance)'
            )
            ->andWhere(
                'ordonnance.medecin = :medecin'
            )
            ->andWhere(
                'ordonnance.dateCreation >= :debutJournee'
            )
            ->andWhere(
                'ordonnance.dateCreation < :debutJourneeSuivante'
            )
            ->setParameter(
                'medecin',
                $medecin
            )
            ->setParameter(
                'debutJournee',
                $debutJournee
            )
            ->setParameter(
                'debutJourneeSuivante',
                $debutJourneeSuivante
            )
            ->getQuery()
            ->getSingleScalarResult();

        return (int) $resultat;
    }

    private function normaliserLimite(
        int $limite
    ): int {
        return max(
            1,
            min(
                $limite,
                self::LIMITE_HISTORIQUE
            )
        );
    }
}
