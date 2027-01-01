<?php

namespace App\Controller;

use App\Service\BookingException;
use App\Service\PlanningService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/** Planning journalier des réservations — employé connecté (sous /admin). */
final class PlanningController extends AbstractController
{
    public function __construct(private readonly PlanningService $planning)
    {
    }

    /** GET /admin/planning?date=…&tableId=…&status=… — journée, filtres facultatifs. */
    #[Route('/admin/planning', name: 'admin_planning', methods: ['GET'])]
    public function daily(Request $request): JsonResponse
    {
        try {
            return $this->json($this->planning->daily(
                $request->query->getString('date'),
                $request->query->getInt('tableId') ?: null,
                $request->query->getString('status'),
            ));
        } catch (BookingException $e) {
            return $this->json(['message' => $e->getMessage(), 'errors' => (object) $e->errors], $e->status);
        }
    }
}
