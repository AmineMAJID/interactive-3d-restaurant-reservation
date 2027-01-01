<?php

namespace App\Controller;

use App\Entity\Reservation;
use App\Entity\ReservationStatus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Exception\JsonException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Actions employé sur les réservations. Sous /admin, donc réservées aux
 * employés connectés par la règle access_control de security.yaml.
 * Exiger du JSON empêche l'envoi par un formulaire d'un autre site (CSRF).
 */
final class ReservationAdminController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /** PATCH /admin/reservations/{reference}/status — corps : {"status": "honoree"|"annulee"}. */
    #[Route('/admin/reservations/{reference}/status', name: 'admin_reservation_status', methods: ['PATCH'])]
    public function changeStatus(string $reference, Request $request): JsonResponse
    {
        if ('json' !== $request->getContentTypeFormat()) {
            return $this->fail(415, 'Format JSON attendu.');
        }

        $reservation = $this->em->getRepository(Reservation::class)->findOneBy(['reference' => $reference]);
        if (!$reservation) {
            return $this->fail(404, 'Réservation inconnue.');
        }

        try {
            $body = $request->toArray();
        } catch (JsonException) {
            return $this->fail(400, 'Requête invalide.');
        }

        $current = $reservation->getStatus();
        $next = \is_string($body['status'] ?? null) ? ReservationStatus::tryFrom($body['status']) : null;

        if (!$next) {
            return $this->fail(422, 'Statut inconnu.', 'Statuts possibles : honoree ou annulee.');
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

            return $this->fail(422, $message, $message);
        }

        $reservation->setStatus($next);
        $this->em->flush();

        return $this->json([
            'reference' => $reservation->getReference(),
            'status' => $next->value,
            'label' => $next->label(),
        ]);
    }

    private function fail(int $status, string $message, string $fieldMessage = ''): JsonResponse
    {
        return $this->json(['message' => $message, 'errors' => ['status' => $fieldMessage ?: $message]], $status);
    }
}
