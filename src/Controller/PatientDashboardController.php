<?php

namespace App\Controller;

use App\Entity\PriseEnChargePatient;
use App\Entity\Utilisateur;
use App\Repository\OrdonnanceRepository;
use App\Repository\PatientRepository;
use App\Repository\PriseEnChargePatientRepository;
use App\Service\PriseEnChargeService;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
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
        OrdonnanceRepository $ordonnanceRepository,
        PriseEnChargePatientRepository $priseEnChargeRepository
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

        $demandesEnAttente = $priseEnChargeRepository
            ->trouverDemandesEnAttentePourPatient($patient);

        return $this->render(
            'patient_dashboard/index.html.twig',
            [
                'patient' => $patient,
                'ordonnances' => $ordonnances,
                'demandesEnAttente' => $demandesEnAttente,
            ]
        );
    }

    #[Route(
        '/prise-en-charge/{idPriseEnChargePatient}/confirmer',
        name: 'app_patient_prise_en_charge_confirmer',
        requirements: [
            'idPriseEnChargePatient' => '\d+',
        ],
        methods: ['POST']
    )]
    public function confirmerPriseEnCharge(
        #[MapEntity(id: 'idPriseEnChargePatient')]
        PriseEnChargePatient $priseEnCharge,
        Request $request,
        PatientRepository $patientRepository,
        PriseEnChargeService $priseEnChargeService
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

        if (
            $priseEnCharge->getPatient()?->getIdPatient()
            !== $patient->getIdPatient()
        ) {
            throw $this->createAccessDeniedException(
                'Cette demande ne concerne pas ce patient.'
            );
        }

        $identifiantCsrf = sprintf(
            'confirmer-prise-en-charge-%d',
            $priseEnCharge->getIdPriseEnChargePatient()
        );

        if (
            !$this->isCsrfTokenValid(
                $identifiantCsrf,
                $request->request->getString('_token')
            )
        ) {
            throw $this->createAccessDeniedException(
                'Jeton de sécurité invalide.'
            );
        }

        if (
            !$priseEnCharge->isActif()
            || $priseEnCharge->isAutorisationConfirmee()
        ) {
            $this->addFlash(
                'warning',
                'Cette demande ne peut plus être confirmée.'
            );

            return $this->redirectToRoute(
                'app_patient_dashboard'
            );
        }

        $priseEnChargeService->confirmer(
            priseEnCharge: $priseEnCharge,
            utilisateur: $utilisateur,
            adresseIp: $request->getClientIp()
        );

        $this->addFlash(
            'success',
            'La prise en charge a été autorisée.'
        );

        return $this->redirectToRoute(
            'app_patient_dashboard'
        );
    }

    #[Route(
        '/prise-en-charge/{idPriseEnChargePatient}/refuser',
        name: 'app_patient_prise_en_charge_refuser',
        requirements: [
            'idPriseEnChargePatient' => '\d+',
        ],
        methods: ['POST']
    )]
    public function refuserPriseEnCharge(
        #[MapEntity(id: 'idPriseEnChargePatient')]
        PriseEnChargePatient $priseEnCharge,
        Request $request,
        PatientRepository $patientRepository,
        PriseEnChargeService $priseEnChargeService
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

        if (
            $priseEnCharge->getPatient()?->getIdPatient()
            !== $patient->getIdPatient()
        ) {
            throw $this->createAccessDeniedException(
                'Cette demande ne concerne pas ce patient.'
            );
        }

        $identifiantCsrf = sprintf(
            'refuser-prise-en-charge-%d',
            $priseEnCharge->getIdPriseEnChargePatient()
        );

        if (
            !$this->isCsrfTokenValid(
                $identifiantCsrf,
                $request->request->getString('_token')
            )
        ) {
            throw $this->createAccessDeniedException(
                'Jeton de sécurité invalide.'
            );
        }

        if (
            !$priseEnCharge->isActif()
            || $priseEnCharge->isAutorisationConfirmee()
        ) {
            $this->addFlash(
                'warning',
                'Cette demande ne peut plus être refusée.'
            );

            return $this->redirectToRoute(
                'app_patient_dashboard'
            );
        }

        $priseEnChargeService->refuser(
            priseEnCharge: $priseEnCharge,
            utilisateur: $utilisateur,
            adresseIp: $request->getClientIp()
        );

        $this->addFlash(
            'success',
            'La demande de prise en charge a été refusée.'
        );

        return $this->redirectToRoute(
            'app_patient_dashboard'
        );
    }
}