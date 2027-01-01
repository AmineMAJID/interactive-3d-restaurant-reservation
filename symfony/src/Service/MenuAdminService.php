<?php

namespace App\Service;

use App\Dto\MenuRequest;
use App\Entity\MenuItem;
use Doctrine\ORM\EntityManagerInterface;

/**
 * CRUD de la carte pour l'espace employé (onglet « Carte » de /admin) :
 * ajouter, modifier et supprimer des plats affichés sur /carte.
 *
 * Contrairement aux tables et aux clients, un plat ne porte aucune donnée
 * liée : la suppression est toujours autorisée.
 */
final class MenuAdminService
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /**
     * Carte complète, groupée par catégorie (même structure que la page Carte).
     *
     * @return list<array{id: string, label: string, tagline: string, items: list<array<string, mixed>>}>
     */
    public function list(): array
    {
        $items = $this->em->getRepository(MenuItem::class)->findBy([], ['id' => 'ASC']);

        $menu = [];
        foreach (MenuItem::CATEGORIES as $id => [$label, $tagline]) {
            $menu[] = [
                'id' => $id,
                'label' => $label,
                'tagline' => $tagline,
                'items' => array_values(array_map(
                    static fn (MenuItem $item) => $item->toArray(),
                    array_filter($items, static fn (MenuItem $item) => $item->getCategory() === $id),
                )),
            ];
        }

        return $menu;
    }

    public function create(MenuRequest $request): MenuItem
    {
        $errors = $this->validate($request, isNew: true);
        if ($errors) {
            throw new BookingException('Vérifiez les informations du plat.', 422, $errors);
        }

        $item = new MenuItem(
            $request->name,
            (float) $request->price,
            $request->category,
            $request->description ?? '',
            $request->tags ?? [],
            $request->signature ?? false,
        );
        $item->setImage($request->image ?: null);

        $this->em->persist($item);
        $this->em->flush();

        return $item;
    }

    public function update(int $id, MenuRequest $request): MenuItem
    {
        $item = $this->em->find(MenuItem::class, $id)
            ?? throw new BookingException('Plat inconnu.', 404);

        $errors = $this->validate($request, isNew: false);
        if ($errors) {
            throw new BookingException('Vérifiez les informations du plat.', 422, $errors);
        }

        // Modification partielle : seuls les champs fournis sont appliqués.
        if (null !== $request->name) {
            $item->setName($request->name);
        }
        if (null !== $request->description) {
            $item->setDescription($request->description);
        }
        if (null !== $request->price) {
            $item->setPrice((float) $request->price);
        }
        if (null !== $request->category) {
            $item->setCategory($request->category);
        }
        if (null !== $request->image) {
            // Chaîne vide = effacer la photo (retour à l'image de catégorie).
            $item->setImage('' === $request->image ? null : $request->image);
        }
        if (null !== $request->tags) {
            $item->setTags($request->tags);
        }
        if (null !== $request->signature) {
            $item->setSignature($request->signature);
        }

        $this->em->flush();

        return $item;
    }

    public function delete(int $id): void
    {
        $item = $this->em->find(MenuItem::class, $id)
            ?? throw new BookingException('Plat inconnu.', 404);

        $this->em->remove($item);
        $this->em->flush();
    }

    /** @return array<string, string> erreurs par champ fautif */
    private function validate(MenuRequest $request, bool $isNew): array
    {
        $errors = [];

        if (($isNew && null === $request->name) || '' === $request->name) {
            $errors['name'] = 'Intitulé du plat obligatoire.';
        } elseif (null !== $request->name && \mb_strlen($request->name) > 100) {
            $errors['name'] = 'Intitulé invalide (100 caractères maximum).';
        }

        if (null !== $request->description && \mb_strlen($request->description) > 300) {
            $errors['description'] = 'Description invalide (300 caractères maximum).';
        }

        if (null !== $request->image && \mb_strlen($request->image) > 255) {
            $errors['image'] = 'Image invalide (255 caractères maximum).';
        }

        if ($isNew && null === $request->price) {
            $errors['price'] = 'Prix obligatoire.';
        } elseif (null !== $request->price && !\is_numeric($request->price)) {
            $errors['price'] = 'Prix invalide (nombre attendu).';
        } elseif (null !== $request->price && ((float) $request->price <= 0 || (float) $request->price > 1000)) {
            $errors['price'] = 'Prix invalide (entre 0,01 et 1000 DH).';
        }

        if ($isNew && null === $request->category) {
            $errors['category'] = 'Catégorie obligatoire.';
        } elseif (null !== $request->category && !\array_key_exists($request->category, MenuItem::CATEGORIES)) {
            $errors['category'] = 'Catégorie invalide.';
        }

        if (null !== $request->tags) {
            $invalid = !\is_array($request->tags)
                || array_values($request->tags) !== $request->tags
                || \in_array(false, array_map(static fn ($tag) => \is_string($tag) && \in_array($tag, MenuItem::TAGS, true), $request->tags), true);
            if ($invalid) {
                $errors['tags'] = 'Étiquettes invalides (végétarien, sans gluten, épicé, nouveau).';
            }
        }

        return $errors;
    }
}
