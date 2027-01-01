<?php

namespace App\Entity;

use App\Repository\MenuItemRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Plat de la carte (page « Voir la carte », modifiable depuis l'espace
 * employé — onglet « Carte »). La carte initiale est insérée par la
 * migration depuis data/menu.json, comme le plan de salle depuis
 * data/tables.json.
 */
#[ORM\Entity(repositoryClass: MenuItemRepository::class)]
#[ORM\Table(name: 'menu_item')]
#[ORM\Index(name: 'menu_item_category_idx', columns: ['category'])]
class MenuItem
{
    /** Catégories affichées en onglets, dans l'ordre de la page Carte. */
    public const CATEGORIES = [
        'entrees' => ['Entrées', 'Pour commencer en douceur'],
        'plats' => ['Plats', 'Le cœur du repas'],
        'desserts' => ['Desserts', 'La touche sucrée finale'],
        'boissons' => ['Boissons', 'Vins et breuvages maison'],
        'menus' => ['Menus & Formules', 'L’expérience complète'],
    ];

    /** Étiquettes des filtres rapides de la page Carte. */
    public const TAGS = ['vegetarien', 'sans_gluten', 'epice', 'nouveau'];

    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 100)]
    private string $name;

    #[ORM\Column(length: 300, options: ['default' => ''])]
    private string $description = '';

    #[ORM\Column(type: Types::DECIMAL, precision: 8, scale: 2)]
    private string $price = '0.00';

    #[ORM\Column(length: 20)]
    private string $category;

    /** Chemin d'accès (asset mapper) ou URL de la photo du plat ; NULL = image par défaut de la catégorie. */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $image = null;

    #[ORM\Column(type: Types::JSON)]
    private array $tags = [];

    #[ORM\Column(options: ['default' => false])]
    private bool $signature = false;

    /** @param list<string> $tags */
    public function __construct(
        string $name,
        float $price,
        string $category,
        string $description = '',
        array $tags = [],
        bool $signature = false,
    ) {
        $this->name = $name;
        $this->setPrice($price);
        $this->category = $category;
        $this->description = $description;
        $this->tags = $tags;
        $this->signature = $signature;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function setDescription(string $description): void
    {
        $this->description = $description;
    }

    public function getPrice(): float
    {
        return (float) $this->price;
    }

    public function setPrice(float $price): void
    {
        $this->price = number_format($price, 2, '.', '');
    }

    public function getCategory(): string
    {
        return $this->category;
    }

    public function setCategory(string $category): void
    {
        $this->category = $category;
    }

    public function getImage(): ?string
    {
        return $this->image;
    }

    public function setImage(?string $image): void
    {
        $this->image = $image;
    }

    /** @return list<string> */
    public function getTags(): array
    {
        return $this->tags;
    }

    /** @param list<string> $tags */
    public function setTags(array $tags): void
    {
        $this->tags = $tags;
    }

    public function isSignature(): bool
    {
        return $this->signature;
    }

    public function setSignature(bool $signature): void
    {
        $this->signature = $signature;
    }

    /** @return array{id: int|null, name: string, description: string, price: float, category: string, image: string|null, tags: list<string>, signature: bool} */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'price' => $this->getPrice(),
            'category' => $this->category,
            'image' => $this->image,
            'tags' => $this->tags,
            'signature' => $this->signature,
        ];
    }
}
