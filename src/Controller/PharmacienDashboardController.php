<?php

namespace App\Controller;

use App\Entity\Utilisateur;
use App\Repository\OrdonnanceRepository;
use App\Security\Voter\OrdonnanceVoter;
use App\Service\PriseEnChargeService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/pharmacien')]
#[IsGranted('ROLE_PHARMACIEN')]
final class PharmacienDashboardController extends AbstractController
{
    #[Route(
        '/dashboard',
        name: 'app_pharmacien_dashboard',
        methods: ['GET']
    )]
    public function index(
        Request $request,
        OrdonnanceRepository $ordonnanceRepository,
        PriseEnChargeService $priseEnChargeService
    ): Response {
        $qrCode = trim(
            (string) $request->query->get(
                'qrCode',
                ''
            )
        );

        /*
         * Sans recherche, le tableau de bord est simplement
         * affiché et aucune vérification n’est journalisée.
         */
        if ($qrCode === '') {
            return $this->render(
                'pharmacien_dashboard/index.html.twig',
                [
                    'qrCodeRecherche' => '',
                ]
            );
        }

        $ordonnance = $ordonnanceRepository
            ->trouverParQrCode(
                $qrCode
            );

        /*
         * Le repository retourne null lorsque le format est
         * incorrect ou lorsque le QR Code est inconnu.
         *
         * Aucune ordonnance fiable ne peut alors être
         * associée à un journal d’activité.
         */
        if ($ordonnance === null) {
            $this->addFlash(
                'danger',
                'Aucune ordonnance ne correspond à ce QR Code.'
            );

            return $this->render(
                'pharmacien_dashboard/index.html.twig',
                [
                    'qrCodeRecherche' => $qrCode,
                ],
                new Response(
                    status: Response::HTTP_NOT_FOUND
                )
            );
        }

        $utilisateur = $this->getUser();

        if (!$utilisateur instanceof Utilisateur) {
            throw $this->createAccessDeniedException(
                'Utilisateur non authentifié.'
            );
        }

        /*
         * Une ordonnance a réellement été retrouvée.
         * La vérification QR est donc journalisée avant
         * l’évaluation de son caractère consultable ou
         * délivrable.
         *
         * Une ordonnance expirée, archivée ou déjà délivrée
         * doit pouvoir être identifiée comme telle dans la
         * traçabilité, sans autoriser une nouvelle délivrance.
         */
        $priseEnChargeService->journaliserVerificationQr(
            ordonnance: $ordonnance,
            utilisateur: $utilisateur,
            adresseIp: $request->getClientIp()
        );

        /*
         * Une ordonnance expirée, archivée ou déjà délivrée
         * ne doit pas être ouverte dans la page médicale
         * détaillée par le pharmacien.
         */
        if (
            !$this->isGranted(
                OrdonnanceVoter::VIEW,
                $ordonnance
            )
        ) {
            $this->addFlash(
                'warning',
                'Cette ordonnance ne peut pas être consultée ou délivrée.'
            );

            return $this->render(
                'pharmacien_dashboard/index.html.twig',
                [
                    'qrCodeRecherche' => $qrCode,
                ],
                new Response(
                    status: Response::HTTP_FORBIDDEN
                )
            );
        }

        $idOrdonnance = $ordonnance->getIdOrdonnance();

        if ($idOrdonnance === null) {
            throw $this->createNotFoundException(
                'L’ordonnance demandée est introuvable.'
            );
        }

        return $this->redirectToRoute(
            'app_ordonnance_consulter',
            [
                'idOrdonnance' => $idOrdonnance,
            ]
        );
    }
}