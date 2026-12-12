<?php

namespace App\Controller;

use App\Entity\Patient;
use App\Entity\Utilisateur;
use App\Repository\MedecinRepository;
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
        PatientRepository $patientRepository,
        PriseEnChargePatientRepository $priseEnChargeRepository,
        OrdonnanceRepository $ordonnanceRepository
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

        /*
         * Les statistiques sont calculées uniquement pour
         * le médecin actuellement authentifié.
         *
         * Elles ne contiennent aucune donnée médicale
         * sensible ni aucune information appartenant à
         * un autre médecin.
         */
        $statistiques = [
            'patientsSuivis' =>
            $priseEnChargeRepository
                ->compterPatientsAutorisesPourMedecin(
                    $medecin
                ),
            'ordonnancesTotal' =>
            $ordonnanceRepository
                ->compterPourMedecin(
                    $medecin
                ),
            'ordonnancesAujourdhui' =>
            $ordonnanceRepository
                ->compterCreeesAujourdhuiPourMedecin(
                    $medecin
                ),
        ];

        $recherche = trim(
            (string) $request->query->get(
                'recherche',
                ''
            )
        );

        $patients = [];

        if ($recherche !== '') {
            $patients = $patientRepository
                ->rechercherPourMedecin(
                    $recherche
                );
        }

        $etatsPriseEnCharge = [];

        foreach ($patients as $patient) {
            $idPatient = $patient->getIdPatient();

            if ($idPatient === null) {
                continue;
            }

            $etatsPriseEnCharge[$idPatient] =
                $priseEnChargeRepository
                ->determinerEtat(
                    $medecin,
                    $patient
                );
        }

        return $this->render(
            'medecin_dashboard/index.html.twig',
            [
                'medecin' => $medecin,
                'statistiques' => $statistiques,
                'recherche' => $recherche,
                'patients' => $patients,
                'etatsPriseEnCharge' =>
                $etatsPriseEnCharge,
            ]
        );
    }

    #[Route(
        '/patient/{idPatient}/prise-en-charge/demander',
        name: 'app_medecin_prise_en_charge_demander',
        requirements: [
            'idPatient' => '\d+',
        ],
        methods: ['POST']
    )]
    public function demanderPriseEnCharge(
        #[MapEntity(id: 'idPatient')]
        Patient $patient,
        Request $request,
        MedecinRepository $medecinRepository,
        PriseEnChargeService $priseEnChargeService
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

        $idPatient = $patient->getIdPatient();

        if ($idPatient === null) {
            throw $this->createNotFoundException(
                'Le patient demandé est introuvable.'
            );
        }

        $identifiantCsrf = sprintf(
            'demander-prise-en-charge-%d',
            $idPatient
        );

        $jetonCsrf = $request->request->getString(
            '_token'
        );

        if (
            !$this->isCsrfTokenValid(
                $identifiantCsrf,
                $jetonCsrf
            )
        ) {
            throw $this->createAccessDeniedException(
                'Jeton de sécurité invalide.'
            );
        }

        $priseEnChargeService->demander(
            medecin: $medecin,
            patient: $patient,
            utilisateur: $utilisateur,
            adresseIp: $request->getClientIp()
        );

        $this->addFlash(
            'success',
            'La demande de prise en charge a été enregistrée.'
        );

        return $this->redirectToRoute(
            'app_medecin_dashboard',
            [
                'recherche' => $patient->getNom(),
            ]
        );
    }
}
