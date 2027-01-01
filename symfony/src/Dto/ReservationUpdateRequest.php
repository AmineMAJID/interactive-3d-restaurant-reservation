<?php

namespace App\Dto;

use App\Service\BookingException;

/**
 * Modification partielle d'une réservation par l'employé (PATCH).
 *
 * null = champ non fourni (inchangé) ; chaîne vide pour « notes » = effacement.
 * Les champs de type incorrect sont rejetés plutôt qu'ignorés.
 */
final class ReservationUpdateRequest
{
    public function __construct(
        public readonly ?string $date,
        public readonly ?string $time,
        public readonly ?int $tableId,
        public readonly ?int $guests,
        public readonly ?int $clientId,
        public readonly ?string $notes,
    ) {
    }

    /** @param array<mixed> $data */
    public static function fromArray(array $data): self
    {
        $int = static function (string $key) use ($data): ?int {
            $value = $data[$key] ?? null;
            if (null === $value) {
                return null;
            }
            if (!\is_int($value)) {
                throw new BookingException(sprintf('Champ « %s » invalide.', $key), 422, [$key => 'Nombre entier attendu.']);
            }

            return $value;
        };
        $text = static function (string $key) use ($data): ?string {
            $value = $data[$key] ?? null;
            if (null === $value) {
                return null;
            }
            if (!\is_string($value)) {
                throw new BookingException(sprintf('Champ « %s » invalide.', $key), 422, [$key => 'Texte attendu.']);
            }

            return trim($value);
        };

        return new self(
            $text('date'),
            $text('time'),
            $int('tableId'),
            $int('guests'),
            $int('clientId'),
            $text('notes'),
        );
    }
}
