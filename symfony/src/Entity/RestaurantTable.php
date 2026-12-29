<?php

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'restaurant_table')]
class RestaurantTable
{
    public function __construct(
        // Numéro affiché dans la salle : choisi par le restaurateur, pas auto-généré.
        #[ORM\Id, ORM\Column]
        private int $id,
        #[ORM\Column]
        private int $seats,
        #[ORM\Column(length: 10)]
        private string $shape,
        #[ORM\Column(type: Types::SMALLFLOAT)]
        private float $x,
        #[ORM\Column(type: Types::SMALLFLOAT)]
        private float $z,
        #[ORM\Column(length: 40)]
        private string $zone,
    ) {
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getSeats(): int
    {
        return $this->seats;
    }

    /** @return array{id: int, seats: int, shape: string, x: float, z: float, zone: string} */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'seats' => $this->seats,
            'shape' => $this->shape,
            'x' => $this->x,
            'z' => $this->z,
            'zone' => $this->zone,
        ];
    }
}
