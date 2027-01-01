<?php

namespace App\Controller;

use App\Dto\ReservationRequest;
use App\Service\BookingException;
use App\Service\ReservationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Exception\JsonException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class ReservationController extends AbstractController
{
    public function __construct(private readonly ReservationService $reservations)
    {
    }

    #[Route('/', name: 'reservation_index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('reservation/index.html.twig');
    }

    #[Route('/api/availability', name: 'api_availability', methods: ['GET'])]
    public function availability(Request $request): JsonResponse
    {
        try {
            // guests facultatif : « 12 », « abc » ou « » — parse manuel pour
            // renvoyer du 422 plutôt qu'une exception d'InputBag.
            $raw = $request->query->getString('guests');
            $guests = null;
            if ('' !== $raw) {
                $guests = filter_var($raw, \FILTER_VALIDATE_INT);
                if (false === $guests) {
                    return $this->error('Vérifiez les informations saisies.', 422, ['guests' => 'Nombre de personnes invalide.']);
                }
            }

            return $this->json(['tables' => $this->reservations->availability(
                $request->query->getString('date'),
                $request->query->getString('time'),
                $guests,
            )]);
        } catch (BookingException $e) {
            return $this->error($e->getMessage(), $e->status, $e->errors);
        }
    }

    #[Route('/api/reservations', name: 'api_reservation_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        // Exiger du JSON empêche l'envoi par un formulaire d'un autre site (CSRF).
        if ('json' !== $request->getContentTypeFormat()) {
            return $this->error('Format JSON attendu.', 415);
        }

        try {
            $reservation = $this->reservations->book(ReservationRequest::fromArray($request->toArray()));
        } catch (JsonException) {
            return $this->error('Requête invalide.', 400);
        } catch (BookingException $e) {
            return $this->error($e->getMessage(), $e->status, $e->errors);
        }

        return $this->json(['reference' => $reservation->getReference()], Response::HTTP_CREATED);
    }

    /** @param array<string, string> $errors */
    private function error(string $message, int $status, array $errors = []): JsonResponse
    {
        return $this->json(['message' => $message, 'errors' => (object) $errors], $status);
    }
}
