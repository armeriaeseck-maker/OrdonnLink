<?php

namespace App\Controller;

use App\Entity\Ordonnance;
use App\Repository\DelivranceRepository;
use App\Repository\PrescriptionRepository;
use App\Security\Voter\OrdonnanceVoter;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/ordonnances')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class OrdonnanceConsultationController extends AbstractController
{
    #[Route(
        '/{idOrdonnance}',
        name: 'app_ordonnance_consulter',
        requirements: [
            'idOrdonnance' => '\d+',
        ],
        methods: ['GET']
    )]
    public function consulter(
        #[MapEntity(id: 'idOrdonnance')]
        Ordonnance $ordonnance,
        PrescriptionRepository $prescriptionRepository,
        DelivranceRepository $delivranceRepository
    ): Response {
        /*
         * Le patient propriétaire, le médecin prescripteur
         * ou un médecin autorisé peut consulter l’ordonnance.
         */
        $this->denyAccessUnlessGranted(
            OrdonnanceVoter::VIEW,
            $ordonnance,
            'La consultation de cette ordonnance n’est pas autorisée.'
        );

        $prescriptions = $prescriptionRepository
            ->trouverPourOrdonnance($ordonnance);

        $delivrance = $delivranceRepository
            ->trouverPourOrdonnance($ordonnance);

        return $this->render(
            'ordonnance/consulter.html.twig',
            [
                'ordonnance' => $ordonnance,
                'prescriptions' => $prescriptions,
                'delivrance' => $delivrance,
            ]
        );
    }
}