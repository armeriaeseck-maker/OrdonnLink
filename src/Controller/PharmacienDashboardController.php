<?php

namespace App\Controller;

use App\Entity\Ordonnance;
use App\Entity\Utilisateur;
use App\Repository\DelivranceRepository;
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
        DelivranceRepository $delivranceRepository,
        PriseEnChargeService $priseEnChargeService
    ): Response {
        $qrCode = trim(
            (string) $request->query->get(
                'qrCode',
                ''
            )
        );

        /*
         * Sans recherche, le tableau de bord est affiché
         * sans résultat de vérification.
         */
        if ($qrCode === '') {
            return $this->afficherDashboard(
                qrCodeRecherche: ''
            );
        }

        $ordonnance = $ordonnanceRepository
            ->trouverParQrCode(
                $qrCode
            );

        /*
         * Un QR Code mal formé ou inconnu ne doit révéler
         * aucune information sur les ordonnances enregistrées.
         */
        if (!$ordonnance instanceof Ordonnance) {
            return $this->afficherDashboard(
                qrCodeRecherche: $qrCode,
                resultatVerification: [
                    'etat' => 'INCONNUE',
                    'badge' => 'danger',
                    'titre' => 'Ordonnance inconnue',
                    'message' =>
                        'Aucune ordonnance ne correspond à ce QR Code.',
                    'reference' => null,
                    'dateExpiration' => null,
                ],
                statutHttp: Response::HTTP_NOT_FOUND
            );
        }

        $utilisateur = $this->getUser();

        if (!$utilisateur instanceof Utilisateur) {
            throw $this->createAccessDeniedException(
                'Utilisateur non authentifié.'
            );
        }

        /*
         * Toute ordonnance réellement retrouvée est
         * journalisée avant l’évaluation de son état.
         */
        $priseEnChargeService->journaliserVerificationQr(
            ordonnance: $ordonnance,
            utilisateur: $utilisateur,
            adresseIp: $request->getClientIp()
        );

        /*
         * Une ordonnance active, non expirée et non délivrée
         * peut être ouverte dans la page médicale sécurisée.
         */
        if (
            $this->isGranted(
                OrdonnanceVoter::VIEW,
                $ordonnance
            )
        ) {
            $idOrdonnance = $ordonnance
                ->getIdOrdonnance();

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

        $resultatVerification =
            $this->construireResultatVerification(
                $ordonnance,
                $delivranceRepository
            );

        /*
         * La vérification a trouvé une ordonnance, mais
         * son état empêche l’accès aux données médicales.
         */
        return $this->afficherDashboard(
            qrCodeRecherche: $qrCode,
            resultatVerification: $resultatVerification,
            statutHttp: Response::HTTP_FORBIDDEN
        );
    }

    /**
     * @return array{
     *     etat: string,
     *     badge: string,
     *     titre: string,
     *     message: string,
     *     reference: int|null,
     *     dateExpiration: \DateTimeImmutable|null
     * }
     */
    private function construireResultatVerification(
        Ordonnance $ordonnance,
        DelivranceRepository $delivranceRepository
    ): array {
        $reference = $ordonnance->getIdOrdonnance();

        $dateExpiration =
            $ordonnance->getDateExpiration();

        /*
         * L’expiration est calculée à partir de la date,
         * même si le statut enregistré reste ACTIVE.
         */
        if ($ordonnance->estExpiree()) {
            return [
                'etat' => 'EXPIREE',
                'badge' => 'danger',
                'titre' => 'Ordonnance expirée',
                'message' =>
                    'Cette ordonnance a dépassé sa date d’expiration et ne peut pas être délivrée.',
                'reference' => $reference,
                'dateExpiration' => $dateExpiration,
            ];
        }

        $statut = strtoupper(
            trim(
                (string) $ordonnance->getStatut()
            )
        );

        $delivrance = $delivranceRepository
            ->trouverPourOrdonnance(
                $ordonnance
            );

        /*
         * La délivrance enregistrée est contrôlée en plus
         * du statut afin de conserver une vérification sûre
         * même en présence d’une donnée incohérente.
         */
        if (
            $statut === 'DELIVREE'
            || $delivrance !== null
        ) {
            return [
                'etat' => 'DELIVREE',
                'badge' => 'neutral',
                'titre' => 'Ordonnance déjà délivrée',
                'message' =>
                    'Une délivrance a déjà été enregistrée pour cette ordonnance.',
                'reference' => $reference,
                'dateExpiration' => $dateExpiration,
            ];
        }

        if ($statut === 'ARCHIVEE') {
            return [
                'etat' => 'ARCHIVEE',
                'badge' => 'warning',
                'titre' => 'Ordonnance archivée',
                'message' =>
                    'Cette ordonnance est archivée et ne peut pas être délivrée.',
                'reference' => $reference,
                'dateExpiration' => $dateExpiration,
            ];
        }

        /*
         * Cette réponse couvre un statut inattendu sans
         * exposer de donnée médicale.
         */
        return [
            'etat' => 'INDISPONIBLE',
            'badge' => 'warning',
            'titre' => 'Ordonnance indisponible',
            'message' =>
                'Cette ordonnance ne peut pas être consultée ou délivrée.',
            'reference' => $reference,
            'dateExpiration' => $dateExpiration,
        ];
    }

    /**
     * @param array{
     *     etat: string,
     *     badge: string,
     *     titre: string,
     *     message: string,
     *     reference: int|null,
     *     dateExpiration: \DateTimeImmutable|null
     * }|null $resultatVerification
     */
    private function afficherDashboard(
        string $qrCodeRecherche,
        ?array $resultatVerification = null,
        int $statutHttp = Response::HTTP_OK
    ): Response {
        return $this->render(
            'pharmacien_dashboard/index.html.twig',
            [
                'qrCodeRecherche' => $qrCodeRecherche,
                'resultatVerification' =>
                    $resultatVerification,
            ],
            new Response(
                status: $statutHttp
            )
        );
    }
}