<?php

namespace App\Controller;

use App\Entity\MenuItem;
use App\Repository\MenuItemRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Page « Voir la carte » : menu organisé par catégories (onglets), filtres
 * rapides (végétarien, sans gluten, épicé, nouveau) et appel à l'action
 * « Réserver une table » toujours accessible.
 *
 * Le contenu est lu en base (table menu_item, administrable depuis l'espace
 * employé) ; la carte initiale est insérée par la migration depuis
 * data/menu.json, comme le plan de salle depuis data/tables.json.
 */
final class CarteController extends AbstractController
{
    public function __construct(private readonly MenuItemRepository $menuItems)
    {
    }

    #[Route('/carte', name: 'app_carte', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('carte/index.html.twig', [
            'categories' => $this->menu(),
        ]);
    }

    /**
     * Carte du restaurant : plats de la base groupés par catégorie.
     *
     * @return list<array{id: string, label: string, tagline: string, items: list<MenuItem>}>
     */
    private function menu(): array
    {
        $items = $this->menuItems->findBy([], ['id' => 'ASC']);

        $categories = [];
        foreach (MenuItem::CATEGORIES as $id => [$label, $tagline]) {
            $categories[] = [
                'id' => $id,
                'label' => $label,
                'tagline' => $tagline,
                'items' => array_values(array_filter(
                    $items,
                    static fn (MenuItem $item) => $item->getCategory() === $id,
                )),
            ];
        }

        return $categories;
    }
}
