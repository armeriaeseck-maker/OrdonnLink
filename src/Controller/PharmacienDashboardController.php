<?php

namespace App\Controller;

use App\Repository\OrdonnanceRepository;
use App\Security\Voter\OrdonnanceVoter;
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
        OrdonnanceRepository $ordonnanceRepository
    ): Response {
        $qrCode = trim(
            (string) $request->query->get(
                'qrCode',
                ''
            )
        );

        /*
         * Sans recherche, le tableau de bord est
         * simplement affiché.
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
         * Le repository retourne null lorsque le format
         * est incorrect ou lorsque le QR Code est inconnu.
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

        /*
         * Une ordonnance expirée, archivée ou déjà délivrée
         * ne doit pas être ouverte par le pharmacien.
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

        $idOrdonnance =
            $ordonnance->getIdOrdonnance();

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