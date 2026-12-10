<?php

namespace App\Tests\Controller;

use App\Tests\Factory\OrdonnanceTestDataFactory;
use App\Tests\Support\DatabaseTestHelper;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class MedecinHistoriqueControllerTest extends WebTestCase
{
    private const ACTION_CONSULTATION =
        'CONSULTATION_HISTORIQUE_PATIENT';

    private KernelBrowser $client;

    private EntityManagerInterface $entityManager;

    private OrdonnanceTestDataFactory $dataFactory;

    protected function setUp(): void
    {
        $this->client = static::createClient();

        /*
         * La conservation du noyau permet de contrôler
         * les données en base après la requête HTTP.
         */
        $this->client->disableReboot();

        $container = static::getContainer();

        $this->entityManager = $container->get(
            EntityManagerInterface::class
        );

        DatabaseTestHelper::reconstruireSchema(
            $this->entityManager
        );

        $this->dataFactory = new OrdonnanceTestDataFactory(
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

    public function testMedecinAutoriseConsulteHistoriqueEtJournalise(): void
    {
        $donnees = $this->dataFactory->creer(
            autoriserSecondMedecin: true
        );

        $patient = $donnees['patient'];
        $ordonnance = $donnees['ordonnance'];
        $utilisateur = $donnees[
            'utilisateurSecondMedecin'
        ];

        $idPatient = $this->idObligatoire(
            $patient->getIdPatient()
        );

        $connection = $this->entityManager
            ->getConnection();

        $nombreAvant = $this->compterConsultations();

        $this->client->loginUser(
            $utilisateur,
            'main'
        );

        $this->client->request(
            'GET',
            $this->urlHistorique(
                $idPatient
            )
        );

        self::assertResponseIsSuccessful();

        /*
         * Vérification du contenu général de l’historique.
         */
        self::assertSelectorTextContains(
            'h1',
            'Historique OrdonnLink du patient'
        );

        self::assertSelectorTextContains(
            'body',
            (string) $patient->getNom()
        );

        self::assertSelectorTextContains(
            'body',
            (string) $patient->getPrenom()
        );

        /*
         * Vérification de l’ordonnance du premier médecin.
         */
        self::assertSelectorTextContains(
            'body',
            sprintf(
                'Ordonnance n° %d',
                $this->idObligatoire(
                    $ordonnance->getIdOrdonnance()
                )
            )
        );

        self::assertSelectorTextContains(
            'body',
            'Diagnostic fictif de test'
        );

        self::assertSelectorTextContains(
            'body',
            'ACTIVE'
        );

        /*
         * Vérification de la prescription associée.
         */
        self::assertSelectorTextContains(
            'body',
            'Médicament fictif'
        );

        self::assertSelectorTextContains(
            'body',
            '500 mg'
        );

        self::assertSelectorTextContains(
            'body',
            'Une prise matin et soir'
        );

        /*
         * L’historique doit rester en lecture seule.
         */
        self::assertSelectorTextContains(
            'body',
            'Consultation uniquement'
        );

        self::assertSelectorNotExists(
            'form[action*="/modifier"]'
        );

        /*
         * Une consultation autorisée doit créer exactement
         * une nouvelle trace dans le journal.
         */
        self::assertSame(
            $nombreAvant + 1,
            $this->compterConsultations()
        );

        $journal = $this->dernierJournalConsultation();

        self::assertSame(
            self::ACTION_CONSULTATION,
            $journal['action']
        );

        self::assertSame(
            (string) $utilisateur
                ->getIdUtilisateur(),
            (string) $journal['fk_Utilisateur']
        );

        self::assertSame(
            (string) $idPatient,
            (string) $journal['fk_Patient']
        );

        /*
         * La consultation d’un historique patient n’est pas
         * associée à une ordonnance unique dans le journal.
         */
        self::assertNull(
            $journal['fk_Ordonnance']
        );

        self::assertSame(
            'ordonnlink_test',
            (string) $connection->fetchOne(
                'SELECT DATABASE()'
            )
        );
    }

    public function testMedecinSansAutorisationEstRefuseSansJournal(): void
    {
        /*
         * La factory crée une prise en charge active,
         * mais non confirmée lorsque le paramètre reste faux.
         */
        $donnees = $this->dataFactory->creer();

        $patient = $donnees['patient'];
        $utilisateur = $donnees[
            'utilisateurSecondMedecin'
        ];

        $idPatient = $this->idObligatoire(
            $patient->getIdPatient()
        );

        $nombreAvant = $this->compterConsultations();

        $this->client->loginUser(
            $utilisateur,
            'main'
        );

        $this->client->request(
            'GET',
            $this->urlHistorique(
                $idPatient
            )
        );

        self::assertResponseStatusCodeSame(
            403
        );

        /*
         * Un refus ne doit pas être enregistré comme
         * une consultation réussie de l’historique.
         */
        self::assertSame(
            $nombreAvant,
            $this->compterConsultations()
        );

        $nombrePourUtilisateur = (int) $this->entityManager
            ->getConnection()
            ->fetchOne(
                <<<'SQL'
                    SELECT COUNT(*)
                    FROM journal_activite
                    WHERE action =
                        'CONSULTATION_HISTORIQUE_PATIENT'
                      AND fk_Utilisateur = :utilisateur
                      AND fk_Patient = :patient
                SQL,
                [
                    'utilisateur' =>
                        $utilisateur->getIdUtilisateur(),
                    'patient' => $idPatient,
                ]
            );

        self::assertSame(
            0,
            $nombrePourUtilisateur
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

    private function compterConsultations(): int
    {
        return (int) $this->entityManager
            ->getConnection()
            ->fetchOne(
                <<<'SQL'
                    SELECT COUNT(*)
                    FROM journal_activite
                    WHERE action =
                        'CONSULTATION_HISTORIQUE_PATIENT'
                SQL
            );
    }

    /**
     * @return array{
     *     action: string,
     *     fk_Utilisateur: int|string,
     *     fk_Patient: int|string,
     *     fk_Ordonnance: int|string|null
     * }
     */
    private function dernierJournalConsultation(): array
    {
        $journal = $this->entityManager
            ->getConnection()
            ->fetchAssociative(
                <<<'SQL'
                    SELECT
                        action,
                        fk_Utilisateur,
                        fk_Patient,
                        fk_Ordonnance
                    FROM journal_activite
                    WHERE action =
                        'CONSULTATION_HISTORIQUE_PATIENT'
                    ORDER BY dateAction DESC
                    LIMIT 1
                SQL
            );

        if (!is_array($journal)) {
            self::fail(
                'Le journal de consultation est introuvable.'
            );
        }

        return $journal;
    }

    private function urlHistorique(
        int $idPatient
    ): string {
        return sprintf(
            '/medecin/patients/%d/historique',
            $idPatient
        );
    }

    private function idObligatoire(
        ?int $id
    ): int {
        if ($id === null) {
            throw new \LogicException(
                'L’entité de test doit être enregistrée.'
            );
        }

        return $id;
    }
}