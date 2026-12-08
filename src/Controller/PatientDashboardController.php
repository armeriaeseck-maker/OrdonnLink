<?php

namespace App\Controller;

use App\Entity\Utilisateur;
use App\Repository\OrdonnanceRepository;
use App\Repository\PatientRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/patient')]
#[IsGranted('ROLE_PATIENT')]
final class PatientDashboardController extends AbstractController
{
    #[Route(
        '/dashboard',
        name: 'app_patient_dashboard',
        methods: ['GET']
    )]
    public function index(
        PatientRepository $patientRepository,
        OrdonnanceRepository $ordonnanceRepository
    ): Response {
        $utilisateur = $this->getUser();

        if (!$utilisateur instanceof Utilisateur) {
            throw $this->createAccessDeniedException(
                'Utilisateur non authentifié.'
            );
        }

        $patient = $patientRepository->findOneBy([
            'utilisateur' => $utilisateur,
        ]);

        if ($patient === null) {
            throw $this->createNotFoundException(
                'Aucun profil patient associé à ce compte.'
            );
        }

        $ordonnances = $ordonnanceRepository->findBy(
            ['patient' => $patient],
            ['dateCreation' => 'DESC']
        );

        return $this->render(
            'patient_dashboard/index.html.twig',
            [
                'patient' => $patient,
                'ordonnances' => $ordonnances,
            ]
        );
    }
}
