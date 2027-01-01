<?php

namespace App\Service;

use App\Dto\ReservationRequest;
use App\Dto\ReservationUpdateRequest;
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
    public function availability(string $date, string $time, ?int $guests = null): array
    {
        $errors = $this->slotErrors($date, $time);
        if (null !== $guests && ($guests < 1 || $guests > 30)) {
            $errors['guests'] = 'Nombre de personnes invalide (1 à 30).';
        }
        if ($errors) {
            throw new BookingException(reset($errors), 422, $errors);
        }

        $taken = array_flip($this->takenTableIds($date, $time));
        $tables = $this->em->getRepository(RestaurantTable::class)->findBy([], ['id' => 'ASC']);

        if (null !== $guests) {
            // Cahier des charges : « Rechercher les tables disponibles pour une
            // date, un créneau et un nombre de personnes » — seules les tables
            // libres de capacité suffisante sont renvoyées.
            return array_values(array_map(
                static fn (RestaurantTable $table) => $table->toArray() + ['reserved' => false],
                array_filter(
                    $tables,
                    static fn (RestaurantTable $table) => $table->getSeats() >= $guests && !isset($taken[$table->getId()]),
                ),
            ));
        }

        // Sans guests : toutes les tables avec leur état (la vue 3D dessine
        // toute la salle et distingue libre / réservée / trop petite).
        return array_map(
            static fn (RestaurantTable $table) => $table->toArray() + ['reserved' => isset($taken[$table->getId()])],
            $tables,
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

    /** Détail complet d'une réservation pour l'interface employé. */
    public function detail(Reservation $reservation): array
    {
        return [
            'reference' => $reservation->getReference(),
            'status' => $reservation->getStatus()->value,
            'label' => $reservation->getStatus()->label(),
            'date' => $reservation->getReservationDate()->format('Y-m-d'),
            'time' => $this->toTime($reservation->getStartMinutes()),
            'tableId' => $reservation->getTable()->getId(),
            'tableZone' => $reservation->getTable()->getZone(),
            'guests' => $reservation->getGuests(),
            'notes' => $reservation->getNotes(),
            'client' => $reservation->getClient()->toArray(),
        ];
    }

    /**
     * Modification par l'employé : mêmes règles que la création (capacité,
     * créneau de 2 h sans chevauchement, date et créneau valides), en
     * excluant la réservation modifiée de son propre contrôle de conflit.
     */
    public function update(Reservation $reservation, ReservationUpdateRequest $request): Reservation
    {
        if (ReservationStatus::Annulee === $reservation->getStatus()) {
            throw new BookingException('Une réservation annulée est définitive : elle ne peut plus être modifiée.', 422);
        }

        $finalDate = $request->date ?? $reservation->getReservationDate()->format('Y-m-d');
        $finalTime = $request->time ?? $this->toTime($reservation->getStartMinutes());
        $finalGuests = $request->guests ?? $reservation->getGuests();

        $errors = [];
        if (null !== $request->date || null !== $request->time) {
            $errors = $this->slotErrors($finalDate, $finalTime);
        }

        $table = $reservation->getTable();
        if (null !== $request->tableId && $request->tableId !== $table->getId()) {
            $table = $this->em->find(RestaurantTable::class, $request->tableId)
                ?? throw new BookingException('Table inconnue.', 404);
        }

        if ((null !== $request->guests || null !== $request->tableId)
            && ($finalGuests < 1 || $finalGuests > $table->getSeats())) {
            $errors['guests'] = sprintf('Entre 1 et %d convives pour cette table.', $table->getSeats());
        }

        $client = $reservation->getClient();
        if (null !== $request->clientId && $request->clientId !== $client->getId()) {
            $client = $this->em->find(Client::class, $request->clientId)
                ?? throw new BookingException('Client inconnu.', 404);
        }

        if ($errors) {
            throw new BookingException('Vérifiez les informations saisies.', 422, $errors);
        }

        // Cahier des charges : pas de chevauchement pour une même table.
        // Inutile si seuls les convives, la fiche client ou les notes changent.
        $tableMoved = null !== $request->tableId && $table->getId() !== $reservation->getTable()->getId();
        if (null !== $request->date || null !== $request->time || $tableMoved) {
            if (\in_array($table->getId(), $this->takenTableIds($finalDate, $finalTime, $reservation), true)) {
                throw new BookingException('Cette table est déjà réservée sur ce créneau.', 409);
            }
        }

        $reservation->setTable($table);
        $reservation->setClient($client);
        $reservation->setReservationDate(new \DateTimeImmutable($finalDate));
        $reservation->setStartMinutes($this->toMinutes($finalTime));
        $reservation->setGuests($finalGuests);
        if (null !== $request->notes) {
            $reservation->setNotes('' === $request->notes ? null : $request->notes);
        }
        $this->em->flush();

        return $reservation;
    }

    /** @return list<int> */
    private function takenTableIds(string $date, string $time, ?Reservation $exclude = null): array
    {
        $start = $this->toMinutes($time);

        $dql = 'SELECT IDENTITY(r.table) FROM App\Entity\Reservation r
             WHERE r.reservationDate = :date AND r.status <> :cancelled
               AND r.startMinutes > :min AND r.startMinutes < :max';
        if (null !== $exclude) {
            $dql .= ' AND r.id <> :excluded';
        }

        $query = $this->em->createQuery($dql)
            ->setParameter('date', new \DateTimeImmutable($date), 'date_immutable')
            // Cahier des charges : une réservation annulée ne bloque plus la table.
            ->setParameter('cancelled', ReservationStatus::Annulee->value)
            ->setParameter('min', $start - self::DURATION_MINUTES)
            ->setParameter('max', $start + self::DURATION_MINUTES);

        if (null !== $exclude) {
            $query->setParameter('excluded', $exclude->getId());
        }

        return array_map(intval(...), $query->getSingleColumnResult());
    }

    private function toMinutes(string $time): int
    {
        [$hours, $minutes] = array_map(intval(...), explode(':', $time));

        return $hours * 60 + $minutes;
    }

    private function toTime(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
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
