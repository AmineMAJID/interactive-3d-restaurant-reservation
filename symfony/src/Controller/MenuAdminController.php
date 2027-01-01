<?php

namespace App\Controller;

use App\Dto\MenuRequest;
use App\Service\BookingException;
use App\Service\MenuAdminService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Asset\Packages;
use Symfony\Component\HttpFoundation\Exception\JsonException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * CRUD de la carte pour l'employé d'accueil (ajouter, modifier, supprimer
 * des plats affichés sur /carte). Sous /admin, donc réservé aux employés
 * connectés par la règle access_control de security.yaml.
 */
final class MenuAdminController extends AbstractController
{
    public function __construct(
        private readonly MenuAdminService $menu,
        private readonly Packages $assets,
    ) {
    }

    #[Route('/admin/menu', name: 'admin_menu_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $menu = $this->menu->list();

        // URL d'image résolue par le gestionnaire d'assets de Symfony (même
        // mécanisme que la page /carte : préfixe et version gérés) + URL de
        // repli (photo de catégorie) si la photo dédiée est introuvable.
        foreach ($menu as $index => $category) {
            $menu[$index]['items'] = array_map(
                function (array $item): array {
                    $item['fallbackUrl'] = $this->assets->getUrl('images/menu/cat-'.$item['category'].'.jpg');
                    $image = (string) ($item['image'] ?? '');
                    $item['imageUrl'] = '' === $image
                        ? $item['fallbackUrl']
                        : (str_starts_with($image, 'http') ? $image : $this->assets->getUrl($image));

                    return $item;
                },
                $category['items'],
            );
        }

        return $this->ok(['menu' => $menu]);
    }

    #[Route('/admin/menu/items', name: 'admin_menu_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $body = $this->parseBody($request);
        if ($body instanceof JsonResponse) {
            return $body;
        }

        try {
            $item = $this->menu->create(MenuRequest::fromArray($body));
        } catch (BookingException $e) {
            return $this->error($e->getMessage(), $e->status, $e->errors);
        }

        return $this->ok(['item' => $item->toArray()], 201);
    }

    #[Route('/admin/menu/items/{id}', name: 'admin_menu_update', methods: ['PATCH'], requirements: ['id' => '\d+'])]
    public function update(int $id, Request $request): JsonResponse
    {
        $body = $this->parseBody($request);
        if ($body instanceof JsonResponse) {
            return $body;
        }

        try {
            $item = $this->menu->update($id, MenuRequest::fromArray($body));
        } catch (BookingException $e) {
            return $this->error($e->getMessage(), $e->status, $e->errors);
        }

        return $this->ok(['item' => $item->toArray()]);
    }

    #[Route('/admin/menu/items/{id}', name: 'admin_menu_delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function delete(int $id): JsonResponse
    {
        try {
            $this->menu->delete($id);
        } catch (BookingException $e) {
            return $this->error($e->getMessage(), $e->status, $e->errors);
        }

        return $this->json(null, 204);
    }

    /** @return array<mixed>|JsonResponse corps JSON décodé, ou une erreur prête à renvoyer */
    private function parseBody(Request $request): array|JsonResponse
    {
        // Exiger du JSON empêche l'envoi par un formulaire d'un autre site (CSRF).
        if ('json' !== $request->getContentTypeFormat()) {
            return $this->error('Format JSON attendu.', 415);
        }

        try {
            return $request->toArray();
        } catch (JsonException) {
            return $this->error('Requête invalide.', 400);
        }
    }

    /**
     * Réponse JSON de la carte : JSON_PRESERVE_ZERO_FRACTION conserve le type
     * flottant des prix ronds (9.0 et non 9) pour les clients de l'API.
     *
     * @param array<string, mixed> $data
     */
    private function ok(array $data, int $status = 200): JsonResponse
    {
        // Les options doivent être posées avant l'encodage des données : les
        // modifier après coup ré-encoderait un 9.0 déjà devenu 9.
        $response = new JsonResponse();
        $response->setEncodingOptions(JsonResponse::DEFAULT_ENCODING_OPTIONS | \JSON_PRESERVE_ZERO_FRACTION);
        $response->setData($data);
        $response->setStatusCode($status);

        return $response;
    }

    /** @param array<string, string> $errors */
    private function error(string $message, int $status, array $errors = []): JsonResponse
    {
        return $this->json(['message' => $message, 'errors' => (object) $errors], $status);
    }
}
