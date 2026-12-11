<?php

namespace App\Repository;

use App\Entity\JournalActivite;
use App\Entity\Ordonnance;
use App\Entity\Patient;
use App\Entity\Utilisateur;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<JournalActivite>
 */
class JournalActiviteRepository extends ServiceEntityRepository
{
    private const LIMITE_HISTORIQUE = 100;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct(
            $registry,
            JournalActivite::class
        );
    }

    /**
     * @return list<JournalActivite>
     */
    public function trouverPourPatient(
        Patient $patient,
        int $limite = self::LIMITE_HISTORIQUE
    ): array {
        return $this->findBy(
            ['patient' => $patient],
            ['dateAction' => 'DESC'],
            $this->normaliserLimite($limite)
        );
    }

    /**
     * @return list<JournalActivite>
     */
    public function trouverPourOrdonnance(
        Ordonnance $ordonnance,
        int $limite = self::LIMITE_HISTORIQUE
    ): array {
        return $this->findBy(
            ['ordonnance' => $ordonnance],
            ['dateAction' => 'DESC'],
            $this->normaliserLimite($limite)
        );
    }

    /**
     * @return list<JournalActivite>
     */
    public function trouverPourUtilisateur(
        Utilisateur $utilisateur,
        int $limite = self::LIMITE_HISTORIQUE
    ): array {
        return $this->findBy(
            ['utilisateur' => $utilisateur],
            ['dateAction' => 'DESC'],
            $this->normaliserLimite($limite)
        );
    }

    /**
     * @return list<JournalActivite>
     */
    public function trouverParAction(
        string $action,
        int $limite = self::LIMITE_HISTORIQUE
    ): array {
        $action = strtoupper(trim($action));

        if ($action === '') {
            return [];
        }

        return $this->findBy(
            ['action' => $action],
            ['dateAction' => 'DESC'],
            $this->normaliserLimite($limite)
        );
    }

    /**
     * @return list<JournalActivite>
     */
    public function trouverAccesHistoriquePatient(
        Patient $patient,
        int $limite = self::LIMITE_HISTORIQUE
    ): array {
        return $this->createQueryBuilder('journal')
            ->andWhere('journal.patient = :patient')
            ->andWhere('journal.action = :action')
            ->setParameter('patient', $patient)
            ->setParameter(
                'action',
                'CONSULTATION_HISTORIQUE_PATIENT'
            )
            ->orderBy('journal.dateAction', 'DESC')
            ->setMaxResults(
                $this->normaliserLimite($limite)
            )
            ->getQuery()
            ->getResult();
    }

    /**
     * Retourne les journaux les plus récents pour
     * la consultation par un administrateur.
     *
     * @return list<JournalActivite>
     */
    public function trouverRecents(
        int $limite = self::LIMITE_HISTORIQUE
    ): array {
        return $this->findBy(
            [],
            [
                'dateAction' => 'DESC',
                'idJournalActivite' => 'DESC',
            ],
            $this->normaliserLimite($limite)
        );
    }

    private function normaliserLimite(int $limite): int
    {
        return max(
            1,
            min($limite, self::LIMITE_HISTORIQUE)
        );
    }
}