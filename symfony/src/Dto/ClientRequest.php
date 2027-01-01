<?php

namespace App\Dto;

/**
 * Champs d'une fiche client pour la création (POST) et la modification (PATCH).
 *
 * null = champ non fourni (inchangé en modification) ; chaîne vide = effacement
 * du contact en modification, ou champ absent à la création.
 */
final class ClientRequest
{
    public function __construct(
        public readonly ?string $nom,
        public readonly ?string $telephone,
        public readonly ?string $email,
    ) {
    }

    /** @param array<mixed> $data */
    public static function fromArray(array $data): self
    {
        $text = static fn (string $key): ?string => \is_string($data[$key] ?? null) ? trim($data[$key]) : null;

        return new self(
            $text('nom'),
            $text('telephone'),
            $text('email'),
        );
    }
}
