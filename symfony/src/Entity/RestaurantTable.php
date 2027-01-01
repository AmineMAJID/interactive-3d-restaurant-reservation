<?php

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'restaurant_table')]
class RestaurantTable
{
    /** Formes reconnues par la scène 3D (assets/reservation/scene.js). */
    public const SHAPES = ['round', 'square', 'rect'];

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

    public function setSeats(int $seats): void
    {
        $this->seats = $seats;
    }

    public function getShape(): string
    {
        return $this->shape;
    }

    public function setShape(string $shape): void
    {
        $this->shape = $shape;
    }

    public function getX(): float
    {
        return $this->x;
    }

    public function setX(float $x): void
    {
        $this->x = $x;
    }

    public function getZ(): float
    {
        return $this->z;
    }

    public function setZ(float $z): void
    {
        $this->z = $z;
    }

    public function getZone(): string
    {
        return $this->zone;
    }

    public function setZone(string $zone): void
    {
        $this->zone = $zone;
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
