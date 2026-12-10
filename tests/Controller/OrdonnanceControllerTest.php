<?php

namespace App\Tests\Controller;

use App\Tests\Factory\OrdonnanceTestDataFactory;
use App\Tests\Support\DatabaseTestHelper;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class OrdonnanceControllerTest extends WebTestCase
{
    private KernelBrowser $client;

    private EntityManagerInterface $entityManager;

    private OrdonnanceTestDataFactory $dataFactory;

    protected function setUp(): void
    {
        $this->client = static::createClient();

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

    public function testPrescripteurPeutConsulterOrdonnance(): void
    {
        $donnees = $this->dataFactory->creer();

        $this->client->loginUser(
            $donnees['utilisateurPrescripteur'],
            'main'
        );

        $this->client->request(
            'GET',
            $this->urlConsultation(
                $donnees['ordonnance']->getIdOrdonnance()
            )
        );

        self::assertResponseIsSuccessful();

        self::assertSelectorTextContains(
            'h1',
            'Ordonnance'
        );

        self::assertSelectorTextContains(
            'body',
            'Diagnostic fictif de test'
        );

        self::assertSelectorTextContains(
            'body',
            'Médicament fictif'
        );

        self::assertSelectorTextContains(
            'body',
            'Modification autorisée'
        );
    }

    public function testPatientProprietairePeutConsulterOrdonnance(): void
    {
        $donnees = $this->dataFactory->creer();

        $this->client->loginUser(
            $donnees['utilisateurPatient'],
            'main'
        );

        $this->client->request(
            'GET',
            $this->urlConsultation(
                $donnees['ordonnance']->getIdOrdonnance()
            )
        );

        self::assertResponseIsSuccessful();

        self::assertSelectorTextContains(
            'body',
            'Diagnostic fictif de test'
        );

        self::assertSelectorTextContains(
            'body',
            'Télécharger le PDF'
        );

        self::assertSelectorTextContains(
            'body',
            'Aucune modification n’est autorisée'
        );
    }

    public function testSecondMedecinSansAutorisationEstRefuse(): void
    {
        $donnees = $this->dataFactory->creer();

        $this->client->loginUser(
            $donnees['utilisateurSecondMedecin'],
            'main'
        );

        $this->client->request(
            'GET',
            $this->urlConsultation(
                $donnees['ordonnance']->getIdOrdonnance()
            )
        );

        self::assertResponseStatusCodeSame(
            403
        );
    }

    public function testSecondMedecinAutorisePeutConsulter(): void
    {
        $donnees = $this->dataFactory->creer(
            autoriserSecondMedecin: true
        );

        $this->client->loginUser(
            $donnees['utilisateurSecondMedecin'],
            'main'
        );

        $this->client->request(
            'GET',
            $this->urlConsultation(
                $donnees['ordonnance']->getIdOrdonnance()
            )
        );

        self::assertResponseIsSuccessful();

        self::assertSelectorTextContains(
            'body',
            'Diagnostic fictif de test'
        );

        self::assertSelectorTextContains(
            'body',
            'Télécharger le PDF'
        );

        self::assertSelectorTextContains(
            'body',
            'Aucune modification n’est autorisée'
        );
    }

    public function testSecondMedecinAutoriseNePeutPasModifier(): void
    {
        $donnees = $this->dataFactory->creer(
            autoriserSecondMedecin: true
        );

        $this->client->loginUser(
            $donnees['utilisateurSecondMedecin'],
            'main'
        );

        $this->client->request(
            'GET',
            $this->urlModification(
                $donnees['ordonnance']->getIdOrdonnance()
            )
        );

        self::assertResponseStatusCodeSame(
            403
        );
    }

    private function urlConsultation(
        ?int $idOrdonnance
    ): string {
        if ($idOrdonnance === null) {
            throw new \LogicException(
                'L’ordonnance de test doit être enregistrée.'
            );
        }

        return sprintf(
            '/ordonnances/%d',
            $idOrdonnance
        );
    }

    private function urlModification(
        ?int $idOrdonnance
    ): string {
        if ($idOrdonnance === null) {
            throw new \LogicException(
                'L’ordonnance de test doit être enregistrée.'
            );
        }

        return sprintf(
            '/medecin/ordonnances/%d/modifier',
            $idOrdonnance
        );
    }
}