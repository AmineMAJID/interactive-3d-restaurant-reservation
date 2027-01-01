<?php

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'reservation')]
#[ORM\Index(name: 'reservation_slot_idx', columns: ['reservation_date', 'table_id'])]
#[ORM\Index(name: 'reservation_client_idx', columns: ['client_id'])]
#[ORM\UniqueConstraint(name: 'reservation_reference_uniq', columns: ['reference'])]
class Reservation
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 12)]
    private string $reference;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(name: 'client_id', nullable: false)]
        private Client $client,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(name: 'table_id', nullable: false)]
        private RestaurantTable $table,
        #[ORM\Column(type: Types::DATE_IMMUTABLE)]
        private \DateTimeImmutable $reservationDate,
        /** Heure d'arrivée en minutes depuis minuit. */
        #[ORM\Column]
        private int $startMinutes,
        #[ORM\Column]
        private int $guests,
        #[ORM\Column(type: Types::TEXT, nullable: true)]
        private ?string $notes,
        \DateTimeImmutable $createdAt,
        // Dernier paramètre : les réservations naissent « confirmée ».
        #[ORM\Column(length: 12, enumType: ReservationStatus::class)]
        private ReservationStatus $status = ReservationStatus::Confirmee,
    ) {
        $this->createdAt = $createdAt;
        $this->reference = strtoupper(bin2hex(random_bytes(4)));
    }

    public function getReference(): string
    {
        return $this->reference;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getClient(): Client
    {
        return $this->client;
    }

    public function getTable(): RestaurantTable
    {
        return $this->table;
    }

    public function getReservationDate(): \DateTimeImmutable
    {
        return $this->reservationDate;
    }

    public function getStartMinutes(): int
    {
        return $this->startMinutes;
    }

    public function getGuests(): int
    {
        return $this->guests;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    /** Modification par l'employé : re-association d'une table. */
    public function setTable(RestaurantTable $table): void
    {
        $this->table = $table;
    }

    public function setClient(Client $client): void
    {
        $this->client = $client;
    }

    public function setReservationDate(\DateTimeImmutable $reservationDate): void
    {
        $this->reservationDate = $reservationDate;
    }

    public function setStartMinutes(int $startMinutes): void
    {
        $this->startMinutes = $startMinutes;
    }

    public function setGuests(int $guests): void
    {
        $this->guests = $guests;
    }

    public function setNotes(?string $notes): void
    {
        $this->notes = $notes;
    }

    public function getStatus(): ReservationStatus
    {
        return $this->status;
    }

    public function setStatus(ReservationStatus $status): void
    {
        $this->status = $status;
    }

    /** @return list<string|int> ligne pour la commande app:reservations */
    public function toRow(): array
    {
        return [
            $this->reference,
            $this->status->label(),
            $this->reservationDate->format('d/m/Y'),
            sprintf('%02d:%02d', intdiv($this->startMinutes, 60), $this->startMinutes % 60),
            $this->table->getId(),
            $this->guests,
            $this->client->getNom(),
            $this->client->getTelephone() ?? '',
            $this->client->getEmail() ?? '',
            $this->notes ?? '',
        ];
    }
}
