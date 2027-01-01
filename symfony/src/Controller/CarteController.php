<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Page « Voir la carte » : menu organisé par catégories (onglets), filtres
 * rapides (végétarien, sans gluten, épicé, nouveau) et appel à l'action
 * « Réserver une table » toujours accessible.
 */
final class CarteController extends AbstractController
{
    #[Route('/carte', name: 'app_carte', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('carte/index.html.twig', [
            'categories' => $this->menu(),
        ]);
    }

    /**
     * Carte du restaurant : data/menu.json, catégories avec leurs plats groupés.
     *
     * @return list<array{id: string, label: string, tagline: string, items: list<array<string, mixed>>}>
     */
    private function menu(): array
    {
        $json = file_get_contents(__DIR__.'/../../data/menu.json');
        if (false === $json) {
            throw new \RuntimeException('data/menu.json est introuvable.');
        }

        $menu = json_decode($json, true, 512, \JSON_THROW_ON_ERROR);

        return array_map(
            static function (array $category) use ($menu): array {
                $category['items'] = array_values(array_filter(
                    $menu['items'],
                    static fn (array $item) => $item['category'] === $category['id'],
                ));

                return $category;
            },
            $menu['categories'],
        );
    }
}
