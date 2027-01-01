<?php

namespace App\Controller;

use App\Entity\ReservationStatus;
use App\Entity\User;
use App\Service\ReservationService;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Espace employé : planning du jour avec filtres, CRUD des tables et des
 * clients. L'interface consomme les API JSON sous /admin (voir
 * assets/admin/admin.js). Protégé par access_control (ROLE_EMPLOYEE).
 */
#[IsGranted(User::ROLE_EMPLOYEE)]
final class AdminController extends AbstractController
{
    public function __construct(private readonly ClockInterface $clock)
    {
    }

    #[Route('/admin', name: 'admin_home', methods: ['GET'])]
    public function home(): Response
    {
        $user = $this->getUser();
        $today = $this->clock->now()->setTimezone(new \DateTimeZone('Europe/Paris'))->format('Y-m-d');

        return $this->render('admin/home.html.twig', [
            'identifiant' => $user instanceof User ? $user->getIdentifiant() : '',
            'today' => $today,
            'slots' => ReservationService::SLOTS,
            'statuses' => array_map(
                static fn (ReservationStatus $status) => ['value' => $status->value, 'label' => $status->label()],
                ReservationStatus::cases(),
            ),
        ]);
    }
}
