<?php

namespace App\Dto;

/**
 * Champs d'un plat de la carte pour la création (POST) et la modification
 * partielle (PATCH) depuis l'onglet « Carte » de l'espace employé.
 *
 * Tous les champs sont annulables : en création, « name », « price » et
 * « category » sont obligatoires ; en modification, seuls les champs fournis
 * sont appliqués. « tags » est transmis brut (tableau de chaînes attendu) et
 * validé par le service pour renvoyer une erreur claire plutôt que de le
 * silencieusement ignorer.
 */
final class MenuRequest
{
    public function __construct(
        public readonly ?string $name,
        public readonly ?string $description,
        public readonly int|float|string|null $price,
        public readonly ?string $category,
        public readonly ?string $image,
        public readonly mixed $tags,
        public readonly ?bool $signature,
    ) {
    }

    /** @param array<mixed> $data */
    public static function fromArray(array $data): self
    {
        $text = static fn (string $key): ?string => \is_string($data[$key] ?? null) ? trim($data[$key]) : null;

        $price = $data['price'] ?? null;
        if (\is_string($price)) {
            $price = trim($price);
        }
        if (!\is_int($price) && !\is_float($price) && !\is_string($price)) {
            $price = null;
        }

        return new self(
            $text('name'),
            $text('description'),
            $price,
            $text('category'),
            $text('image'),
            $data['tags'] ?? null,
            \is_bool($data['signature'] ?? null) ? $data['signature'] : null,
        );
    }
}
