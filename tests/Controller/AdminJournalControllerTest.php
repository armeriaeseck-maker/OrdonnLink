<?php

namespace App\Tests\Controller;

use App\Entity\JournalActivite;
use App\Entity\Utilisateur;
use App\Tests\Support\DatabaseTestHelper;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AdminJournalControllerTest extends WebTestCase
{
    private KernelBrowser $client;

    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();

        /*
         * Le même conteneur reste disponible après
         * les différentes requêtes HTTP du test.
         */
        $this->client->disableReboot();

        $this->entityManager = static::getContainer()->get(
            EntityManagerInterface::class
        );

        DatabaseTestHelper::reconstruireSchema(
            $this->entityManager
        );
    }

    protected function tearDown(): void
    {
        if ($this->entityManager->isOpen()) {
            $this->entityManager->clear();
            $this->entityManager->close();
        }

        parent::tearDown();
    }

    public function testAdministrateurAccedeAuxJournauxDepuisDashboard(): void
    {
        $administrateur = $this->creerUtilisateur(
            role: 'ROLE_ADMIN',
            prefixe: 'administrateur'
        );

        $this->client->loginUser(
            $administrateur,
            'main'
        );

        $crawler = $this->client->request(
            'GET',
            '/admin/dashboard'
        );

        self::assertResponseIsSuccessful();

        self::assertSelectorTextContains(
            'h1',
            'Tableau de bord administrateur'
        );

        $lienJournaux = $crawler->filter(
            'a[href="/admin/journaux"]'
        );

        self::assertCount(
            1,
            $lienJournaux
        );

        self::assertStringContainsString(
            'Consulter les journaux',
            trim(
                $lienJournaux->text()
            )
        );

        $this->client->click(
            $lienJournaux->link()
        );

        self::assertResponseIsSuccessful();

        self::assertSelectorTextContains(
            'h1',
            'Journaux d’activité'
        );

        self::assertSelectorTextContains(
            'body',
            'Aucun journal d’activité n’est disponible.'
        );

        self::assertSelectorExists(
            'a[href="/admin/dashboard"]'
        );

        self::assertSame(
            'ordonnlink_test',
            (string) $this->entityManager
                ->getConnection()
                ->fetchOne(
                    'SELECT DATABASE()'
                )
        );
    }

    public function testAdministrateurConsulteJournauxDuPlusRecentAuPlusAncien(): void
    {
        $administrateur = $this->creerUtilisateur(
            role: 'ROLE_ADMIN',
            prefixe: 'administrateur'
        );

        $utilisateurMetier = $this->creerUtilisateur(
            role: 'ROLE_MEDECIN',
            prefixe: 'medecin'
        );

        $emailUtilisateur =
            $utilisateurMetier->getEmail();

        if ($emailUtilisateur === null) {
            self::fail(
                'L’utilisateur métier doit posséder une adresse email.'
            );
        }

        $journalAncien = (new JournalActivite())
            ->setAction(
                'ACTION_TEST_ANCIENNE'
            )
            ->setDateAction(
                new \DateTimeImmutable(
                    '2026-12-10 09:15:00',
                    new \DateTimeZone('Europe/Paris')
                )
            )
            ->setAdresseIp(
                '192.0.2.10'
            )
            ->setDetails(
                'Événement ancien destiné au test administrateur.'
            )
            ->setUtilisateur(
                $utilisateurMetier
            );

        $journalRecent = (new JournalActivite())
            ->setAction(
                'ACTION_TEST_RECENTE'
            )
            ->setDateAction(
                new \DateTimeImmutable(
                    '2026-12-10 14:45:00',
                    new \DateTimeZone('Europe/Paris')
                )
            )
            ->setAdresseIp(
                '198.51.100.25'
            )
            ->setDetails(
                'Événement récent destiné au test administrateur.'
            )
            ->setUtilisateur(
                $utilisateurMetier
            );

        $this->entityManager->persist(
            $journalAncien
        );

        $this->entityManager->persist(
            $journalRecent
        );

        $this->entityManager->flush();

        if (
            $journalAncien->getIdJournalActivite() === null
            || $journalRecent->getIdJournalActivite() === null
        ) {
            self::fail(
                'Les journaux de test doivent être enregistrés.'
            );
        }

        $this->client->loginUser(
            $administrateur,
            'main'
        );

        $crawler = $this->client->request(
            'GET',
            '/admin/journaux'
        );

        self::assertResponseIsSuccessful();

        self::assertSelectorTextContains(
            'h1',
            'Journaux d’activité'
        );

        self::assertSelectorTextContains(
            'h2',
            'Événements récents'
        );

        self::assertSelectorExists(
            'table'
        );

        self::assertSelectorCount(
            2,
            'table tbody tr'
        );

        self::assertSelectorTextContains(
            'table',
            'ACTION_TEST_RECENTE'
        );

        self::assertSelectorTextContains(
            'table',
            'ACTION_TEST_ANCIENNE'
        );

        self::assertSelectorTextContains(
            'table',
            $emailUtilisateur
        );

        self::assertSelectorTextContains(
            'table',
            '198.51.100.25'
        );

        self::assertSelectorTextContains(
            'table',
            '192.0.2.10'
        );

        self::assertSelectorTextContains(
            'table',
            'Événement récent destiné au test administrateur.'
        );

        self::assertSelectorTextContains(
            'table',
            'Événement ancien destiné au test administrateur.'
        );

        /*
         * Les deux journaux n’ont ni patient ni ordonnance.
         * Les valeurs de remplacement doivent être affichées.
         */
        self::assertSelectorTextContains(
            'table',
            'Non concerné'
        );

        self::assertSelectorTextContains(
            'table',
            'Non concernée'
        );

        $lignes = $crawler->filter(
            'table tbody tr'
        );

        self::assertCount(
            2,
            $lignes
        );

        $premiereLigne = $lignes
            ->eq(0)
            ->text();

        $deuxiemeLigne = $lignes
            ->eq(1)
            ->text();

        /*
         * Le repository doit présenter le journal le plus
         * récent avant le journal le plus ancien.
         */
        self::assertStringContainsString(
            'ACTION_TEST_RECENTE',
            $premiereLigne
        );

        self::assertStringContainsString(
            '10/12/2026 14:45:00',
            $premiereLigne
        );

        self::assertStringContainsString(
            'ACTION_TEST_ANCIENNE',
            $deuxiemeLigne
        );

        self::assertStringContainsString(
            '10/12/2026 09:15:00',
            $deuxiemeLigne
        );

        self::assertSame(
            2,
            (int) $this->entityManager
                ->getConnection()
                ->fetchOne(
                    'SELECT COUNT(*) FROM journal_activite'
                )
        );

        self::assertSame(
            'ordonnlink_test',
            (string) $this->entityManager
                ->getConnection()
                ->fetchOne(
                    'SELECT DATABASE()'
                )
        );
    }

    public function testUtilisateurNonAdministrateurNePeutPasConsulterJournaux(): void
    {
        $utilisateurPatient = $this->creerUtilisateur(
            role: 'ROLE_PATIENT',
            prefixe: 'patient'
        );

        $journal = (new JournalActivite())
            ->setAction(
                'ACTION_CONFIDENTIELLE'
            )
            ->setDateAction(
                new \DateTimeImmutable(
                    '2026-12-10 16:00:00',
                    new \DateTimeZone('Europe/Paris')
                )
            )
            ->setAdresseIp(
                '203.0.113.8'
            )
            ->setDetails(
                'Ce journal est réservé à l’administrateur.'
            )
            ->setUtilisateur(
                $utilisateurPatient
            );

        $this->entityManager->persist(
            $journal
        );

        $this->entityManager->flush();

        $nombreJournauxAvant = (int) $this->entityManager
            ->getConnection()
            ->fetchOne(
                'SELECT COUNT(*) FROM journal_activite'
            );

        self::assertSame(
            1,
            $nombreJournauxAvant
        );

        $this->client->loginUser(
            $utilisateurPatient,
            'main'
        );

        $this->client->request(
            'GET',
            '/admin/journaux'
        );

        self::assertResponseStatusCodeSame(
            403
        );

        /*
         * La tentative d’accès refusée ne doit modifier
         * ou supprimer aucun journal.
         */
        self::assertSame(
            $nombreJournauxAvant,
            (int) $this->entityManager
                ->getConnection()
                ->fetchOne(
                    'SELECT COUNT(*) FROM journal_activite'
                )
        );

        self::assertSame(
            'ACTION_CONFIDENTIELLE',
            (string) $this->entityManager
                ->getConnection()
                ->fetchOne(
                    <<<'SQL'
                        SELECT action
                        FROM journal_activite
                        LIMIT 1
                    SQL
                )
        );

        self::assertSame(
            'ordonnlink_test',
            (string) $this->entityManager
                ->getConnection()
                ->fetchOne(
                    'SELECT DATABASE()'
                )
        );
    }

    private function creerUtilisateur(
        string $role,
        string $prefixe
    ): Utilisateur {
        $utilisateur = (new Utilisateur())
            ->setEmail(
                sprintf(
                    '%s.%s@ordonnlink.test',
                    $prefixe,
                    bin2hex(
                        random_bytes(6)
                    )
                )
            )
            ->setRoles([
                $role,
            ])
            ->setPassword(
                sprintf(
                    'hash-test-%s',
                    $prefixe
                )
            )
            ->setActif(true);

        $this->entityManager->persist(
            $utilisateur
        );

        $this->entityManager->flush();

        if ($utilisateur->getIdUtilisateur() === null) {
            self::fail(
                'L’utilisateur de test doit être enregistré.'
            );
        }

        return $utilisateur;
    }
}