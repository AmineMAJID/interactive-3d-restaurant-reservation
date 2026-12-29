<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final class ReservationRequest
{
    public function __construct(
        public readonly int $tableId,
        public readonly string $date,
        public readonly string $time,
        public readonly int $guests,
        #[Assert\Length(min: 2, max: 80, minMessage: 'Indiquez votre nom (2 à 80 caractères).', maxMessage: 'Indiquez votre nom (2 à 80 caractères).')]
        public readonly string $name,
        #[Assert\NotBlank(message: 'Numéro de téléphone invalide.')]
        #[Assert\Regex(pattern: '/^(?=(?:\D*\d){8})\+?[0-9 .()-]{8,20}$/', message: 'Numéro de téléphone invalide.')]
        public readonly string $phone,
        #[Assert\NotBlank(message: 'Adresse e-mail invalide.')]
        #[Assert\Email(message: 'Adresse e-mail invalide.')]
        #[Assert\Length(max: 120, maxMessage: 'Adresse e-mail invalide.')]
        public readonly string $email,
        #[Assert\Length(max: 500, maxMessage: '500 caractères maximum.')]
        public readonly string $notes,
    ) {
    }

    /** @param array<mixed> $data */
    public static function fromArray(array $data): self
    {
        $text = static fn (string $key): string => \is_string($data[$key] ?? null) ? trim($data[$key]) : '';
        $int = static fn (string $key): int => \is_int($data[$key] ?? null) ? $data[$key] : 0;

        return new self(
            $int('tableId'),
            $text('date'),
            $text('time'),
            $int('guests'),
            $text('name'),
            $text('phone'),
            $text('email'),
            $text('notes'),
        );
    }
}
