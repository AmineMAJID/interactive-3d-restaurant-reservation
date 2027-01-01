<?php

namespace App\Dto;

/**
 * Champs d'une table pour la création (POST) et la modification partielle (PATCH).
 *
 * Tous les champs sont annulables : en création, « id » et « seats » sont
 * obligatoires et les champs 3D ont des valeurs par défaut ; en modification,
 * seuls les champs fournis sont appliqués.
 */
final class TableRequest
{
    public function __construct(
        public readonly ?int $id,
        public readonly ?int $seats,
        public readonly ?string $shape,
        public readonly int|float|null $x,
        public readonly int|float|null $z,
        public readonly ?string $zone,
    ) {
    }

    /** @param array<mixed> $data */
    public static function fromArray(array $data): self
    {
        $int = static fn (string $key): ?int => \is_int($data[$key] ?? null) ? $data[$key] : null;
        $num = static fn (string $key): int|float|null => (\is_int($data[$key] ?? null) || \is_float($data[$key] ?? null)) ? $data[$key] : null;
        $text = static fn (string $key): ?string => \is_string($data[$key] ?? null) ? trim($data[$key]) : null;

        return new self(
            $int('id'),
            $int('seats'),
            $text('shape'),
            $num('x'),
            $num('z'),
            $text('zone'),
        );
    }
}
