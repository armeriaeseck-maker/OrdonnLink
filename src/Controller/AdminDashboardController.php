<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class AdminDashboardController extends AbstractController
{
    #[Route(
        '/admin/dashboard',
        name: 'app_admin_dashboard',
        methods: ['GET']
    )]
    public function index(): Response
    {
        return $this->render(
            'admin_dashboard/index.html.twig'
        );
    }
}
