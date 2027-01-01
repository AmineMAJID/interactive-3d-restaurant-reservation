<?php

namespace App\Controller;

use App\Dto\ClientRequest;
use App\Service\BookingException;
use App\Service\ClientAdminService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Exception\JsonException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * CRUD des fiches clients pour l'employé d'accueil. Sous /admin, donc réservé
 * aux employés connectés par la règle access_control de security.yaml.
 */
final class ClientAdminController extends AbstractController
{
    public function __construct(private readonly ClientAdminService $clients)
    {
    }

    /** Recherche par nom, téléphone ou e-mail via ?q=… */
    #[Route('/admin/clients', name: 'admin_clients_list', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        return $this->json(['clients' => $this->clients->list($request->query->getString('q'))]);
    }

    #[Route('/admin/clients', name: 'admin_clients_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $body = $this->parseBody($request);
        if ($body instanceof JsonResponse) {
            return $body;
        }

        try {
            $client = $this->clients->create(ClientRequest::fromArray($body));
        } catch (BookingException $e) {
            return $this->error($e->getMessage(), $e->status, $e->errors);
        }

        return $this->json(['client' => $client->toArray()], 201);
    }

    #[Route('/admin/clients/{id}', name: 'admin_clients_show', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function show(int $id): JsonResponse
    {
        try {
            return $this->json($this->clients->get($id));
        } catch (BookingException $e) {
            return $this->error($e->getMessage(), $e->status);
        }
    }

    #[Route('/admin/clients/{id}', name: 'admin_clients_update', methods: ['PATCH'], requirements: ['id' => '\d+'])]
    public function update(int $id, Request $request): JsonResponse
    {
        $body = $this->parseBody($request);
        if ($body instanceof JsonResponse) {
            return $body;
        }

        try {
            $client = $this->clients->update($id, ClientRequest::fromArray($body));
        } catch (BookingException $e) {
            return $this->error($e->getMessage(), $e->status, $e->errors);
        }

        return $this->json(['client' => $client->toArray()]);
    }

    #[Route('/admin/clients/{id}', name: 'admin_clients_delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function delete(int $id): JsonResponse
    {
        try {
            $this->clients->delete($id);
        } catch (BookingException $e) {
            return $this->error($e->getMessage(), $e->status);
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
