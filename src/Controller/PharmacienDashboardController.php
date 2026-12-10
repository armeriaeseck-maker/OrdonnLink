<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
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
    public function index(): Response
    {
        return $this->render(
            'pharmacien_dashboard/index.html.twig'
        );
    }
}