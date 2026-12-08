<?php

namespace App\Controller;

use App\Entity\Ordonnance;
use App\Entity\Patient;
use App\Entity\Utilisateur;
use App\Form\OrdonnanceType;
use App\Repository\MedecinRepository;
use App\Repository\PatientRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/medecin/ordonnances')]
#[IsGranted('ROLE_MEDECIN')]
final class MedecinOrdonnanceController extends AbstractController
{
    #[Route(
        '/nouvelle/patient/{idPatient}',
        name: 'app_medecin_ordonnance_new',
        requirements: ['idPatient' => '\d+'],
        methods: ['GET', 'POST']
    )]
    public function nouvelle(
        int $idPatient,
        Request $request,
        PatientRepository $patientRepository,
        MedecinRepository $medecinRepository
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

        $patient = $patientRepository->find($idPatient);

        if (!$patient instanceof Patient) {
            throw $this->createNotFoundException(
                'Patient introuvable.'
            );
        }

        $ordonnance = new Ordonnance();

        $ordonnance
            ->setPatient($patient)
            ->setMedecin($medecin);

        $formulaire = $this->createForm(
            OrdonnanceType::class,
            $ordonnance,
            [
                'method' => 'POST',
            ]
        );

        $formulaire->handleRequest($request);

        return $this->render(
            'medecin_ordonnance/new.html.twig',
            [
                'medecin' => $medecin,
                'patient' => $patient,
                'formulaire' => $formulaire,
            ]
        );
    }
}
