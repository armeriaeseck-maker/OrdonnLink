<?php

namespace App\Controller;

use App\Entity\Patient;
use App\Entity\Utilisateur;
use App\Repository\DelivranceRepository;
use App\Repository\MedecinRepository;
use App\Repository\OrdonnanceRepository;
use App\Repository\PatientRepository;
use App\Repository\PrescriptionRepository;
use App\Service\PriseEnChargeService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/medecin/patients')]
#[IsGranted('ROLE_MEDECIN')]
final class MedecinHistoriqueController extends AbstractController
{
    #[Route(
        '/{idPatient}/historique',
        name: 'app_medecin_patient_historique',
        requirements: ['idPatient' => '\d+'],
        methods: ['GET']
    )]
    public function consulter(
        int $idPatient,
        Request $request,
        PatientRepository $patientRepository,
        MedecinRepository $medecinRepository,
        OrdonnanceRepository $ordonnanceRepository,
        PrescriptionRepository $prescriptionRepository,
        DelivranceRepository $delivranceRepository,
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

        $patient = $patientRepository->find($idPatient);

        if (!$patient instanceof Patient) {
            throw $this->createNotFoundException(
                'Patient introuvable.'
            );
        }

        /*
         * L’historique partagé est accessible uniquement si
         * la prise en charge est active et autorisée.
         */
        if (
            !$priseEnChargeService->estAutorisee(
                $medecin,
                $patient
            )
        ) {
            throw $this->createAccessDeniedException(
                'La consultation de cet historique n’est pas autorisée.'
            );
        }

        $ordonnances = $ordonnanceRepository
            ->trouverHistoriquePourPatient($patient);

        $prescriptions = $prescriptionRepository
            ->trouverPourOrdonnances($ordonnances);

        $delivrances = $delivranceRepository
            ->trouverPourOrdonnances($ordonnances);

        /*
         * Classement des prescriptions par identifiant
         * d’ordonnance pour simplifier l’affichage Twig.
         */
        $prescriptionsParOrdonnance = [];

        foreach ($prescriptions as $prescription) {
            $ordonnance = $prescription->getOrdonnance();

            if ($ordonnance === null) {
                continue;
            }

            $idOrdonnance = $ordonnance->getIdOrdonnance();

            if ($idOrdonnance === null) {
                continue;
            }

            $prescriptionsParOrdonnance[$idOrdonnance][] =
                $prescription;
        }

        /*
         * Une ordonnance possède au maximum une délivrance.
         */
        $delivrancesParOrdonnance = [];

        foreach ($delivrances as $delivrance) {
            $ordonnance = $delivrance->getOrdonnance();

            if ($ordonnance === null) {
                continue;
            }

            $idOrdonnance = $ordonnance->getIdOrdonnance();

            if ($idOrdonnance === null) {
                continue;
            }

            $delivrancesParOrdonnance[$idOrdonnance] =
                $delivrance;
        }

        /*
         * Chaque ouverture autorisée de l’historique
         * est enregistrée dans le journal d’activité.
         */
        $priseEnChargeService
            ->journaliserConsultationHistorique(
                medecin: $medecin,
                patient: $patient,
                utilisateur: $utilisateur,
                adresseIp: $request->getClientIp()
            );

        return $this->render(
            'medecin_historique/index.html.twig',
            [
                'medecin' => $medecin,
                'patient' => $patient,
                'ordonnances' => $ordonnances,
                'prescriptionsParOrdonnance' =>
                    $prescriptionsParOrdonnance,
                'delivrancesParOrdonnance' =>
                    $delivrancesParOrdonnance,
            ]
        );
    }
}