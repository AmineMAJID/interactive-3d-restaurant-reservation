<?php

namespace App\Controller;

use App\Dto\ReservationUpdateRequest;
use App\Entity\Reservation;
use App\Entity\ReservationStatus;
use App\Service\BookingException;
use App\Service\ReservationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Exception\JsonException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Consultation, modification et annulation des réservations par l'employé.
 * Sous /admin, donc réservées aux employés connectés par la règle
 * access_control de security.yaml.
 *
 * L'annulation passe par DELETE (suppression logique : statut « annulée »,
 * jamais de suppression physique — l'historique est conservé).
 */
final class ReservationAdminController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ReservationService $reservations,
    ) {
    }

    /** GET /admin/reservations/{reference} — détail de la réservation. */
    #[Route('/admin/reservations/{reference}', name: 'admin_reservation_show', methods: ['GET'])]
    public function show(string $reference): JsonResponse
    {
        try {
            return $this->json(['reservation' => $this->reservations->detail($this->find($reference))]);
        } catch (BookingException $e) {
            return $this->error($e->getMessage(), $e->status);
        }
    }

    /** PATCH /admin/reservations/{reference} — modification partielle (date, time, tableId, guests, clientId, notes). */
    #[Route('/admin/reservations/{reference}', name: 'admin_reservation_update', methods: ['PATCH'])]
    public function update(string $reference, Request $request): JsonResponse
    {
        $body = $this->parseBody($request);
        if ($body instanceof JsonResponse) {
            return $body;
        }

        try {
            $reservation = $this->find($reference);
            $this->reservations->update($reservation, ReservationUpdateRequest::fromArray($body));
        } catch (JsonException) {
            return $this->error('Requête invalide.', 400);
        } catch (BookingException $e) {
            return $this->error($e->getMessage(), $e->status, $e->errors);
        }

        return $this->json(['reservation' => $this->reservations->detail($reservation)]);
    }

    /** PATCH /admin/reservations/{reference}/status — changer le statut (voir ReservationStatus). */
    #[Route('/admin/reservations/{reference}/status', name: 'admin_reservation_status', methods: ['PATCH'])]
    public function changeStatus(string $reference, Request $request): JsonResponse
    {
        if ('json' !== $request->getContentTypeFormat()) {
            return $this->error('Format JSON attendu.', 415);
        }

        try {
            $reservation = $this->find($reference);
        } catch (BookingException $e) {
            return $this->error($e->getMessage(), $e->status);
        }

        try {
            $body = $request->toArray();
        } catch (JsonException) {
            return $this->error('Requête invalide.', 400);
        }

        $current = $reservation->getStatus();
        $next = \is_string($body['status'] ?? null) ? ReservationStatus::tryFrom($body['status']) : null;

        if (!$next) {
            return $this->error('Statut inconnu.', 422, 'Statuts possibles : honoree ou annulee.');
        }
        if (!\in_array($next, $current->allowedNext(), true)) {
            $allowed = $current->allowedNext();
            $message = $allowed
                ? sprintf(
                    'Transition impossible : une réservation %s ne peut devenir que %s.',
                    strtolower($current->label()),
                    implode(' ou ', array_map(static fn (ReservationStatus $s) => strtolower($s->label()), $allowed)),
                )
                : sprintf('Une réservation %s est définitive : son statut ne peut plus changer.', strtolower($current->label()));

            return $this->error($message, 422, $message);
        }

        $reservation->setStatus($next);
        $this->em->flush();

        return $this->json([
            'reference' => $reservation->getReference(),
            'status' => $next->value,
            'label' => $next->label(),
        ]);
    }

    /** DELETE /admin/reservations/{reference} — annulation logique (statut « annulée »), idempotente. */
    #[Route('/admin/reservations/{reference}', name: 'admin_reservation_cancel', methods: ['DELETE'])]
    public function cancel(string $reference): JsonResponse
    {
        try {
            $reservation = $this->find($reference);
        } catch (BookingException $e) {
            return $this->error($e->getMessage(), $e->status);
        }

        if (ReservationStatus::Annulee !== $reservation->getStatus()) {
            $reservation->setStatus(ReservationStatus::Annulee);
            $this->em->flush();
        }

        return $this->json(null, 204);
    }

    private function find(string $reference): Reservation
    {
        return $this->em->getRepository(Reservation::class)->findOneBy(['reference' => $reference])
            ?? throw new BookingException('Réservation inconnue.', 404);
    }

    /** @return array<mixed>|JsonResponse corps JSON décodé, ou une erreur prête à renvoyer */
    private function parseBody(Request $request): array|JsonResponse
    {
        // Exiger du JSON empêche l'envoi par un formulaire d'un autre site (CSRF).
        if ('json' !== $request->getContentTypeFormat()) {
            return $this->error('Format JSON attendu.', 415);
        }

        try {
            return $request->toArray();
        } catch (JsonException) {
            return $this->error('Requête invalide.', 400);
        }
    }

    /** @param array<string, string> $errors */
    private function error(string $message, int $status, array|string $errors = []): JsonResponse
    {
        $fieldErrors = \is_string($errors) ? ['status' => $errors] : $errors;

        return $this->json(['message' => $message, 'errors' => (object) $fieldErrors], $status);
    }
}
