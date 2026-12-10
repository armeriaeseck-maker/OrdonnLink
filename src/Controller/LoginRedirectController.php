<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class LoginRedirectController extends AbstractController
{
    #[Route(
        '/apres-connexion',
        name: 'app_login_redirect',
        methods: ['GET']
    )]
    public function index(): Response
    {
        if ($this->isGranted('ROLE_ADMIN')) {
            return $this->redirectToRoute(
                'app_admin_dashboard'
            );
        }

        if ($this->isGranted('ROLE_MEDECIN')) {
            return $this->redirectToRoute(
                'app_medecin_dashboard'
            );
        }

        if ($this->isGranted('ROLE_PATIENT')) {
            return $this->redirectToRoute(
                'app_patient_dashboard'
            );
        }

        if ($this->isGranted('ROLE_PHARMACIEN')) {
            return $this->redirectToRoute(
                'app_pharmacien_dashboard'
            );
        }

        $this->addFlash(
            'danger',
            'Aucun profil métier valide n’est associé à ce compte.'
        );

        return $this->redirectToRoute(
            'app_logout'
        );
    }
}
