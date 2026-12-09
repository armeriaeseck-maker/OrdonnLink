<?php

namespace App\Controller;

use App\Entity\Ordonnance;
use App\Entity\Utilisateur;
use App\Repository\MedecinRepository;
use App\Repository\PatientRepository;
use App\Service\OrdonnancePdfGenerator;
use App\Service\PriseEnChargeService;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/ordonnances')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class OrdonnancePdfController extends AbstractController
{
    #[Route(
        '/{idOrdonnance}/pdf/telecharger',
        name: 'app_ordonnance_pdf_telecharger',
        requirements: ['idOrdonnance' => '\d+'],
        methods: ['GET']
    )]
    public function telecharger(
        #[MapEntity(id: 'idOrdonnance')]
        Ordonnance $ordonnance,
        Request $request,
        PatientRepository $patientRepository,
        MedecinRepository $medecinRepository,
        OrdonnancePdfGenerator $pdfGenerator,
        PriseEnChargeService $priseEnChargeService
    ): BinaryFileResponse {
        $utilisateur = $this->getUser();

        if (!$utilisateur instanceof Utilisateur) {
            throw $this->createAccessDeniedException(
                'Utilisateur non authentifié.'
            );
        }

        $patientOrdonnance = $ordonnance->getPatient();
        $medecinPrescripteur = $ordonnance->getMedecin();

        if (
            $patientOrdonnance === null
            || $medecinPrescripteur === null
        ) {
            throw $this->createNotFoundException(
                'Ordonnance incomplète.'
            );
        }

        $accesAutorise = false;

        /*
         * Le patient peut télécharger uniquement
         * ses propres ordonnances.
         */
        if ($this->isGranted('ROLE_PATIENT')) {
            $patientConnecte = $patientRepository->findOneBy([
                'utilisateur' => $utilisateur,
            ]);

            if (
                $patientConnecte !== null
                && $patientConnecte->getIdPatient()
                    === $patientOrdonnance->getIdPatient()
            ) {
                $accesAutorise = true;
            }
        }

        /*
         * Le médecin prescripteur peut télécharger le PDF.
         * Un autre médecin peut également le télécharger
         * si sa prise en charge du patient est autorisée.
         */
        if (
            !$accesAutorise
            && $this->isGranted('ROLE_MEDECIN')
        ) {
            $medecinConnecte = $medecinRepository->findOneBy([
                'utilisateur' => $utilisateur,
            ]);

            if ($medecinConnecte !== null) {
                $estPrescripteur =
                    $medecinConnecte->getIdMedecin()
                    === $medecinPrescripteur->getIdMedecin();

                $priseEnChargeAutorisee =
                    $priseEnChargeService->estAutorisee(
                        $medecinConnecte,
                        $patientOrdonnance
                    );

                $accesAutorise =
                    $estPrescripteur
                    || $priseEnChargeAutorisee;
            }
        }

        if (!$accesAutorise) {
            throw $this->createAccessDeniedException(
                'Le téléchargement de ce document n’est pas autorisé.'
            );
        }

        $fichierPdf = $ordonnance->getFichierPDF();

        if (
            $fichierPdf === null
            || trim($fichierPdf) === ''
        ) {
            throw $this->createNotFoundException(
                'Aucun PDF n’est associé à cette ordonnance.'
            );
        }

        if (!$pdfGenerator->existe($fichierPdf)) {
            throw $this->createNotFoundException(
                'Le fichier PDF demandé est introuvable.'
            );
        }

        $cheminAbsolu = $pdfGenerator->obtenirCheminAbsolu(
            $fichierPdf
        );

        /*
         * Le téléchargement est journalisé seulement
         * après la validation complète des droits
         * et la vérification de l’existence du fichier.
         */
        $priseEnChargeService->journaliserTelechargementPdf(
            ordonnance: $ordonnance,
            utilisateur: $utilisateur,
            adresseIp: $request->getClientIp()
        );

        $nomTelechargement = sprintf(
            'ordonnance-%d.pdf',
            $ordonnance->getIdOrdonnance()
        );

        $reponse = new BinaryFileResponse(
            $cheminAbsolu
        );

        $reponse->setContentDisposition(
            ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            $nomTelechargement
        );

        $reponse->headers->set(
            'Content-Type',
            'application/pdf'
        );

        $reponse->headers->set(
            'Cache-Control',
            'private, no-store, max-age=0'
        );

        $reponse->headers->set(
            'Pragma',
            'no-cache'
        );

        return $reponse;
    }
}