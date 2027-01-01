<?php

namespace App\Service;

use App\Dto\ReservationRequest;
use App\Entity\Client;
use App\Entity\Reservation;
use App\Entity\ReservationStatus;
use App\Entity\RestaurantTable;
use App\Repository\ClientRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/** Règles métier de la réservation. */
final class ReservationService
{
    public const SLOTS = ['12:00', '12:30', '13:00', '13:30', '14:00', '19:00', '19:30', '20:00', '20:30', '21:00', '21:30'];
    public const DURATION_MINUTES = 120;
    public const MAX_DAYS = 60;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ValidatorInterface $validator,
        private readonly ClockInterface $clock,
        private readonly ClientRepository $clients,
    ) {
    }

    /** @return list<array<string, mixed>> toutes les tables avec leur état sur le créneau */
    public function availability(string $date, string $time): array
    {
        $errors = $this->slotErrors($date, $time);
        if ($errors) {
            throw new BookingException(reset($errors), 422, $errors);
        }

        $taken = array_flip($this->takenTableIds($date, $time));

        return array_map(
            static fn (RestaurantTable $table) => $table->toArray() + ['reserved' => isset($taken[$table->getId()])],
            $this->em->getRepository(RestaurantTable::class)->findBy([], ['id' => 'ASC']),
        );
    }

    public function book(ReservationRequest $request): Reservation
    {
        $table = $this->em->find(RestaurantTable::class, $request->tableId)
            ?? throw new BookingException('Table inconnue.');

        $errors = $this->slotErrors($request->date, $request->time);
        foreach ($this->validator->validate($request) as $violation) {
            $errors[$violation->getPropertyPath()] ??= (string) $violation->getMessage();
        }
        if ($request->guests < 1 || $request->guests > $table->getSeats()) {
            $errors['guests'] = sprintf('Entre 1 et %d convives pour cette table.', $table->getSeats());
        }
        if ($errors) {
            throw new BookingException('Vérifiez les informations saisies.', 422, $errors);
        }

        $reservation = $this->em->wrapInTransaction(function () use ($request): ?Reservation {
            // Verrou sur la table (SELECT ... FOR UPDATE) : pas de double réservation simultanée.
            $table = $this->em->find(RestaurantTable::class, $request->tableId, LockMode::PESSIMISTIC_WRITE);
            if (\in_array($table->getId(), $this->takenTableIds($request->date, $request->time), true)) {
                return null;
            }

            // Cahier des charges : « Réservation : client, table, … ». La fiche client
            // est réutilisée si ce contact a déjà réservé, sinon créée à la volée.
            $client = $this->clients->findOneMatching($request->email, $request->phone)
                ?? new Client($request->name, $request->phone, $request->email);
            $this->em->persist($client);

            $reservation = new Reservation(
                $client,
                $table,
                new \DateTimeImmutable($request->date),
                $this->toMinutes($request->time),
                $request->guests,
                '' === $request->notes ? null : $request->notes,
                $this->clock->now(),
            );
            $this->em->persist($reservation);

            return $reservation;
        });

        return $reservation ?? throw new BookingException('Cette table vient d’être réservée sur ce créneau.', 409);
    }

    /** @return list<int> */
    private function takenTableIds(string $date, string $time): array
    {
        $start = $this->toMinutes($time);

        $ids = $this->em->createQuery(
            'SELECT IDENTITY(r.table) FROM App\Entity\Reservation r
             WHERE r.reservationDate = :date AND r.status <> :cancelled
               AND r.startMinutes > :min AND r.startMinutes < :max'
        )
            ->setParameter('date', new \DateTimeImmutable($date), 'date_immutable')
            // Cahier des charges : une réservation annulée ne bloque plus la table.
            ->setParameter('cancelled', ReservationStatus::Annulee->value)
            ->setParameter('min', $start - self::DURATION_MINUTES)
            ->setParameter('max', $start + self::DURATION_MINUTES)
            ->getSingleColumnResult();

        return array_map(intval(...), $ids);
    }

    private function toMinutes(string $time): int
    {
        [$hours, $minutes] = array_map(intval(...), explode(':', $time));

        return $hours * 60 + $minutes;
    }

    /** @return array<string, string> */
    private function slotErrors(string $date, string $time): array
    {
        $errors = [];
        $now = $this->clock->now()->setTimezone(new \DateTimeZone('Europe/Paris'));
        $today = $now->format('Y-m-d');
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        if (!$parsed || $parsed->format('Y-m-d') !== $date) {
            $errors['date'] = 'Date invalide.';
        } elseif ($date < $today) {
            $errors['date'] = 'Cette date est passée.';
        } elseif ($date > $now->modify('+'.self::MAX_DAYS.' days')->format('Y-m-d')) {
            $errors['date'] = sprintf('Réservation possible %d jours à l’avance maximum.', self::MAX_DAYS);
        }

        if (!\in_array($time, self::SLOTS, true)) {
            $errors['time'] = 'Ce créneau n’est pas proposé.';
        } elseif ($date === $today && $time <= $now->format('H:i')) {
            $errors['time'] = 'Ce créneau est déjà passé.';
        }

        return $errors;
    }
}
