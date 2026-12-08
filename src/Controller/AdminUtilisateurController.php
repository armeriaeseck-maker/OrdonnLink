<?php

namespace App\Controller;

use App\Entity\Utilisateur;
use App\Repository\UtilisateurRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/utilisateurs')]
#[IsGranted('ROLE_ADMIN')]
final class AdminUtilisateurController extends AbstractController
{
    #[Route(
        '',
        name: 'app_admin_utilisateur_index',
        methods: ['GET']
    )]
    public function index(
        UtilisateurRepository $utilisateurRepository
    ): Response {
        $utilisateurs = $utilisateurRepository->findBy(
            [],
            ['dateCreation' => 'DESC']
        );

        return $this->render(
            'admin_utilisateur/index.html.twig',
            [
                'utilisateurs' => $utilisateurs,
            ]
        );
    }

    #[Route(
        '/{id}/basculer-etat',
        name: 'app_admin_utilisateur_toggle',
        requirements: ['id' => '\d+'],
        methods: ['POST']
    )]
    public function basculerEtat(
        int $id,
        Request $request,
        UtilisateurRepository $utilisateurRepository,
        EntityManagerInterface $entityManager
    ): Response {
        $utilisateur = $utilisateurRepository->find($id);

        if (!$utilisateur instanceof Utilisateur) {
            throw $this->createNotFoundException(
                'Utilisateur introuvable.'
            );
        }

        $jetonValide = $this->isCsrfTokenValid(
            'toggle-user-' . $utilisateur->getIdUtilisateur(),
            (string) $request->request->get('_token')
        );

        if (!$jetonValide) {
            throw $this->createAccessDeniedException(
                'Jeton de sécurité invalide.'
            );
        }

        $administrateurConnecte = $this->getUser();

        if (
            $administrateurConnecte instanceof Utilisateur
            && $administrateurConnecte->getIdUtilisateur()
            === $utilisateur->getIdUtilisateur()
        ) {
            $this->addFlash(
                'danger',
                'Vous ne pouvez pas désactiver votre propre compte.'
            );

            return $this->redirectToRoute(
                'app_admin_utilisateur_index'
            );
        }

        $utilisateur->setActif(
            !$utilisateur->isActif()
        );

        $entityManager->flush();

        $message = $utilisateur->isActif()
            ? 'Le compte a été activé.'
            : 'Le compte a été désactivé.';

        $this->addFlash('success', $message);

        return $this->redirectToRoute(
            'app_admin_utilisateur_index'
        );
    }
}
