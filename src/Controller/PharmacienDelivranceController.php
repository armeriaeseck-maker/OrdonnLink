<?php

namespace App\Controller;

use App\Entity\Delivrance;
use App\Entity\JournalActivite;
use App\Entity\Ordonnance;
use App\Entity\Utilisateur;
use App\Repository\DelivranceRepository;
use App\Repository\PharmacienRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/pharmacien/ordonnances')]
#[IsGranted('ROLE_PHARMACIEN')]
final class PharmacienDelivranceController extends AbstractController
{
    private const ACTION_DELIVRANCE =
    'DELIVRANCE_ORDONNANCE';

    #[Route(
        '/{idOrdonnance}/delivrer',
        name: 'app_pharmacien_ordonnance_delivrer',
        requirements: [
            'idOrdonnance' => '\d+',
        ],
        methods: ['POST']
    )]
    public function delivrer(
        #[MapEntity(id: 'idOrdonnance')]
        Ordonnance $ordonnance,
        Request $request,
        PharmacienRepository $pharmacienRepository,
        DelivranceRepository $delivranceRepository,
        EntityManagerInterface $entityManager
    ): RedirectResponse {
        $utilisateur = $this->getUser();

        if (!$utilisateur instanceof Utilisateur) {
            throw $this->createAccessDeniedException(
                'Utilisateur pharmacien non authentifié.'
            );
        }

        $pharmacien = $pharmacienRepository->findOneBy([
            'utilisateur' => $utilisateur,
        ]);

        if ($pharmacien === null) {
            throw $this->createAccessDeniedException(
                'Aucun profil pharmacien valide n’est associé à ce compte.'
            );
        }

        $idOrdonnance =
            $ordonnance->getIdOrdonnance();

        if ($idOrdonnance === null) {
            throw $this->createNotFoundException(
                'L’ordonnance demandée est introuvable.'
            );
        }

        $jetonCsrf = (string) $request
            ->request
            ->get(
                '_token',
                ''
            );

        if (
            !$this->isCsrfTokenValid(
                sprintf(
                    'delivrance_ordonnance_%d',
                    $idOrdonnance
                ),
                $jetonCsrf
            )
        ) {
            throw $this->createAccessDeniedException(
                'Le jeton de sécurité de la délivrance est invalide.'
            );
        }

        /*
         * Le voter vérifie que l’ordonnance est ACTIVE,
         * non expirée et qu’elle n’a pas déjà été délivrée.
         */
        $this->denyAccessUnlessGranted(
            'ORDONNANCE_VIEW',
            $ordonnance,
            'Cette ordonnance ne peut pas être délivrée.'
        );

        if (
            $delivranceRepository
            ->trouverPourOrdonnance($ordonnance)
            !== null
        ) {
            $this->addFlash(
                'warning',
                'Cette ordonnance a déjà fait l’objet d’une délivrance.'
            );

            return $this->redirectToRoute(
                'app_pharmacien_dashboard'
            );
        }

        if (
            strtoupper(
                (string) $ordonnance->getStatut()
            ) !== 'ACTIVE'
            || $ordonnance->estExpiree()
        ) {
            $this->addFlash(
                'danger',
                'Cette ordonnance ne peut pas être délivrée.'
            );

            return $this->redirectToRoute(
                'app_pharmacien_dashboard'
            );
        }

        $patient =
            $ordonnance->getPatient();

        if ($patient === null) {
            throw new \LogicException(
                'L’ordonnance doit être associée à un patient.'
            );
        }

        $delivrance = (new Delivrance())
            ->setStatut('DELIVREE')
            ->setCommentaire(null)
            ->setPharmacien($pharmacien)
            ->setOrdonnance($ordonnance);

        $ordonnance->setStatut(
            'DELIVREE'
        );

        $journal = (new JournalActivite())
            ->setAction(
                self::ACTION_DELIVRANCE
            )
            ->setUtilisateur(
                $utilisateur
            )
            ->setPatient(
                $patient
            )
            ->setOrdonnance(
                $ordonnance
            )
            ->setAdresseIp(
                $request->getClientIp()
            )
            ->setDetails(
                sprintf(
                    'Délivrance de l’ordonnance n° %d enregistrée par le pharmacien.',
                    $idOrdonnance
                )
            );

        /*
         * La délivrance, le changement de statut et
         * le journal sont enregistrés ensemble.
         */
        $entityManager->persist(
            $delivrance
        );

        $entityManager->persist(
            $journal
        );

        $entityManager->flush();

        $this->addFlash(
            'success',
            'Délivrance enregistrée avec succès.'
        );

        return $this->redirectToRoute(
            'app_pharmacien_dashboard'
        );
    }
}
