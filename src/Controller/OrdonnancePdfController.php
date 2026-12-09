<?php

namespace App\Controller;

use App\Entity\Ordonnance;
use App\Entity\Utilisateur;
use App\Security\Voter\OrdonnanceVoter;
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
        requirements: [
            'idOrdonnance' => '\d+',
        ],
        methods: ['GET']
    )]
    public function telecharger(
        #[MapEntity(id: 'idOrdonnance')]
        Ordonnance $ordonnance,
        Request $request,
        OrdonnancePdfGenerator $pdfGenerator,
        PriseEnChargeService $priseEnChargeService
    ): BinaryFileResponse {
        $utilisateur = $this->getUser();

        if (!$utilisateur instanceof Utilisateur) {
            throw $this->createAccessDeniedException(
                'Utilisateur non authentifié.'
            );
        }

        /*
         * Le Voter centralise les droits de téléchargement :
         *
         * - patient propriétaire ;
         * - médecin prescripteur ;
         * - médecin ayant une prise en charge autorisée.
         */
        $this->denyAccessUnlessGranted(
            OrdonnanceVoter::DOWNLOAD,
            $ordonnance,
            'Le téléchargement de ce document n’est pas autorisé.'
        );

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

        $cheminAbsolu = $pdfGenerator
            ->obtenirCheminAbsolu($fichierPdf);

        /*
         * La journalisation intervient uniquement après :
         *
         * - validation de l’identité ;
         * - validation du droit par le Voter ;
         * - vérification de l’existence du PDF privé.
         */
        $priseEnChargeService->journaliserTelechargementPdf(
            ordonnance: $ordonnance,
            utilisateur: $utilisateur,
            adresseIp: $request->getClientIp()
        );

        $idOrdonnance = $ordonnance->getIdOrdonnance();

        if ($idOrdonnance === null) {
            throw $this->createNotFoundException(
                'L’ordonnance demandée est invalide.'
            );
        }

        $nomTelechargement = sprintf(
            'ordonnance-%d.pdf',
            $idOrdonnance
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