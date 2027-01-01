<?php

namespace App\Service;

use App\Entity\Reservation;
use App\Entity\ReservationStatus;
use App\Entity\RestaurantTable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Planning journalier de l'espace employé (cahier des charges : « Afficher le
 * planning journalier et filtrer les réservations par table ou statut »).
 *
 * Contrairement à la réservation, le planning consulte aussi les jours passés :
 * seule la forme de la date est validée, pas son ordre.
 */
final class PlanningService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
    ) {
    }

    /** @return array<string, mixed> journée, résumé (indépendant des filtres) et réservations triées */
    public function daily(string $date = '', ?int $tableId = null, string $status = ''): array
    {
        $errors = [];
        $date = trim($date);
        if ('' === $date) {
            // Sans date : le jour courant, heure du restaurant (Europe/Paris).
            $date = $this->clock->now()->setTimezone(new \DateTimeZone('Europe/Paris'))->format('Y-m-d');
        }
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$parsed || $parsed->format('Y-m-d') !== $date) {
            $errors['date'] = 'Date invalide.';
        }

        $statusFilter = null;
        if ('' !== $status) {
            $statusFilter = ReservationStatus::tryFrom($status)
                ?? throw new BookingException('Statut inconnu.', 422, ['status' => 'Statuts possibles : confirmee, honoree, annulee.']);
        }

        $table = null;
        if (null !== $tableId) {
            $table = $this->em->find(RestaurantTable::class, $tableId)
                ?? throw new BookingException('Table inconnue.', 404);
        }

        if ($errors) {
            throw new BookingException('Paramètres de planning invalides.', 422, $errors);
        }

        $qb = $this->em->createQueryBuilder()
            ->select('r', 'c', 't')
            ->from(Reservation::class, 'r')
            ->join('r.client', 'c')
            ->join('r.table', 't')
            ->where('r.reservationDate = :date')
            ->setParameter('date', new \DateTimeImmutable($date), 'date_immutable')
            ->orderBy('r.startMinutes', 'ASC')
            ->addOrderBy('t.id', 'ASC');
        if (null !== $table) {
            $qb->andWhere('r.table = :table')->setParameter('table', $table->getId());
        }
        if (null !== $statusFilter) {
            $qb->andWhere('r.status = :status')->setParameter('status', $statusFilter->value);
        }

        /** @var list<Reservation> $reservations */
        $reservations = $qb->getQuery()->getResult();

        // Résumé de la journée entière, indépendant des filtres appliqués.
        $counts = ['confirmee' => 0, 'honoree' => 0, 'annulee' => 0];
        foreach ($this->em->getConnection()->fetchAllAssociative(
            'SELECT status, COUNT(*) AS n FROM reservation WHERE reservation_date = :date GROUP BY status',
            ['date' => $date],
        ) as $row) {
            $counts[$row['status']] = (int) $row['n'];
        }

        return [
            'date' => $date,
            'filters' => ['tableId' => $table?->getId(), 'status' => $statusFilter?->value],
            'summary' => ['total' => array_sum($counts)] + $counts,
            'reservations' => array_map($this->present(...), $reservations),
        ];
    }

    /** @return array<string, mixed> */
    private function present(Reservation $reservation): array
    {
        return [
            'reference' => $reservation->getReference(),
            'status' => $reservation->getStatus()->value,
            'label' => $reservation->getStatus()->label(),
            'date' => $reservation->getReservationDate()->format('Y-m-d'),
            'time' => sprintf('%02d:%02d', intdiv($reservation->getStartMinutes(), 60), $reservation->getStartMinutes() % 60),
            'startMinutes' => $reservation->getStartMinutes(),
            'tableId' => $reservation->getTable()->getId(),
            'tableZone' => $reservation->getTable()->getZone(),
            'guests' => $reservation->getGuests(),
            'notes' => $reservation->getNotes(),
            'createdAt' => $reservation->getCreatedAt()->format('Y-m-d H:i'),
            'client' => $reservation->getClient()->toArray(),
        ];
    }
}
