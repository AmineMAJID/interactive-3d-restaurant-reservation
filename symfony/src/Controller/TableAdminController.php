<?php

namespace App\Controller;

use App\Dto\TableRequest;
use App\Service\BookingException;
use App\Service\TableAdminService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Exception\JsonException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * CRUD des tables pour l'employé d'accueil. Sous /admin, donc réservé aux
 * employés connectés par la règle access_control de security.yaml.
 */
final class TableAdminController extends AbstractController
{
    public function __construct(private readonly TableAdminService $tables)
    {
    }

    #[Route('/admin/tables', name: 'admin_tables_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        return $this->json(['tables' => $this->tables->list()]);
    }

    #[Route('/admin/tables', name: 'admin_tables_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $body = $this->parseBody($request);
        if ($body instanceof JsonResponse) {
            return $body;
        }

        try {
            $table = $this->tables->create(TableRequest::fromArray($body));
        } catch (BookingException $e) {
            return $this->error($e->getMessage(), $e->status, $e->errors);
        }

        return $this->json(['table' => $table->toArray()], 201);
    }

    #[Route('/admin/tables/{id}', name: 'admin_tables_update', methods: ['PATCH'], requirements: ['id' => '\d+'])]
    public function update(int $id, Request $request): JsonResponse
    {
        $body = $this->parseBody($request);
        if ($body instanceof JsonResponse) {
            return $body;
        }

        try {
            $table = $this->tables->update($id, TableRequest::fromArray($body));
        } catch (BookingException $e) {
            return $this->error($e->getMessage(), $e->status, $e->errors);
        }

        return $this->json(['table' => $table->toArray()]);
    }

    #[Route('/admin/tables/{id}', name: 'admin_tables_delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function delete(int $id): JsonResponse
    {
        try {
            $this->tables->delete($id);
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

    /** @param array<string, string> $errors */
    private function error(string $message, int $status, array $errors = []): JsonResponse
    {
        return $this->json(['message' => $message, 'errors' => (object) $errors], $status);
    }
}
