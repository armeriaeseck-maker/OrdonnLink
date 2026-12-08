<?php

namespace App\Controller;

use App\Entity\Utilisateur;
use App\Repository\MedecinRepository;
use App\Repository\PatientRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/medecin')]
#[IsGranted('ROLE_MEDECIN')]
final class MedecinDashboardController extends AbstractController
{
    #[Route(
        '/dashboard',
        name: 'app_medecin_dashboard',
        methods: ['GET']
    )]
    public function index(
        Request $request,
        MedecinRepository $medecinRepository,
        PatientRepository $patientRepository
    ): Response {
        $utilisateur = $this->getUser();

        if (!$utilisateur instanceof Utilisateur) {
            throw $this->createAccessDeniedException(
                'Utilisateur non authentifié.'
            );
        }

        $medecin = $medecinRepository->findOneBy([
            'utilisateur' => $utilisateur,
        ]);

        if ($medecin === null) {
            throw $this->createNotFoundException(
                'Aucun profil médecin associé à ce compte.'
            );
        }

        $recherche = trim(
            (string) $request->query->get('recherche', '')
        );

        $patients = [];

        if ($recherche !== '') {
            $patients = $patientRepository
                ->rechercherPourMedecin($recherche);
        }

        return $this->render(
            'medecin_dashboard/index.html.twig',
            [
                'medecin' => $medecin,
                'recherche' => $recherche,
                'patients' => $patients,
            ]
        );
    }
}
