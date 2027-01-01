<?php

namespace App\Controller;

use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Espace employé. Les modules de gestion (tables, clients, réservations,
 * planning) seront ajoutés sous /admin, déjà couvert par le firewall.
 */
#[IsGranted(User::ROLE_EMPLOYEE)]
final class AdminController extends AbstractController
{
    #[Route('/admin', name: 'admin_home', methods: ['GET'])]
    public function home(): Response
    {
        $user = $this->getUser();

        return $this->render('admin/home.html.twig', [
            'identifiant' => $user instanceof User ? $user->getIdentifiant() : '',
        ]);
    }
}
