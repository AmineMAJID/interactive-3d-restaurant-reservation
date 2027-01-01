<?php

namespace App\Tests;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Modification et annulation d'une réservation par l'employé (cahier des
 * charges : « Modifier ou annuler une réservation ») : re-validation des
 * règles métier (capacité, chevauchement 2 h en s'excluant soi-même,
 * date/créneau valides), annulation logique via DELETE.
 */
final class ReservationUpdateTest extends WebTestCase
{
    private KernelBrowser $client;
    private string $date;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->date = (new \DateTimeImmutable('+3 days'))->format('Y-m-d');

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $tool = new SchemaTool($em);
        $metadata = $em->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);
        $em->persist(new \App\Entity\RestaurantTable(1, 4, 'round', 0, 0, 'Salle'));
        $em->persist(new \App\Entity\RestaurantTable(2, 2, 'round', 5, 0, 'Terrasse'));
        $em->persist(new User('accueil', 'x'));
        $em->flush();
    }

    public function testAccessRequiresLogin(): void
    {
        $this->client->request('GET', '/admin/reservations/ABC12345');
        self::assertResponseRedirects();
        $this->client->jsonRequest('PATCH', '/admin/reservations/ABC12345', ['guests' => 2]);
        self::assertResponseRedirects();
        $this->client->jsonRequest('DELETE', '/admin/reservations/ABC12345');
        self::assertResponseRedirects();
    }

    public function testShowAndPartialUpdate(): void
    {
        $this->login();
        $reference = $this->book(1, '19:30');

        // Consultation : champs et fiche client.
        $detail = $this->detail($reference);
        self::assertSame('confirmee', $detail['status']);
        self::assertSame($this->date, $detail['date']);
        self::assertSame('19:30', $detail['time']);
        self::assertSame(1, $detail['tableId']);
        self::assertSame(2, $detail['guests']);
        self::assertSame('Camille Martin', $detail['client']['nom']);

        // Déplacement de créneau (aucun autre réservation sur la table).
        $this->patch($reference, ['time' => '12:00']);
        self::assertSame('12:00', $this->detail($reference)['time']);

        // Modification des convives, des notes, puis de la table.
        $this->patch($reference, ['guests' => 4]);
        self::assertSame(4, $this->detail($reference)['guests']);
        $this->patch($reference, ['notes' => 'Anniversaire']);
        self::assertSame('Anniversaire', $this->detail($reference)['notes']);
        $this->patch($reference, ['tableId' => 2, 'guests' => 2]);
        $detail = $this->detail($reference);
        self::assertSame(2, $detail['tableId']);
        self::assertSame(2, $detail['guests']);

        // PATCH vide : aucun champ fourni, aucune modification nécessaire.
        $this->patch($reference, []);
        self::assertSame(2, $this->detail($reference)['guests']);
    }

    public function testChangeClient(): void
    {
        $this->login();
        $reference = $this->book(1, '19:30');

        // Nouvelle fiche client via le CRUD de l'étape 5.
        $this->client->jsonRequest('POST', '/admin/clients', ['nom' => 'Omar Alami', 'email' => 'omar@example.ma']);
        self::assertResponseStatusCodeSame(201);
        $clientId = json_decode((string) $this->client->getResponse()->getContent(), true)['client']['id'];

        $this->patch($reference, ['clientId' => $clientId]);
        $detail = $this->detail($reference);
        self::assertSame($clientId, $detail['client']['id']);
        self::assertSame('Omar Alami', $detail['client']['nom']);

        // Fiche client inconnue : 404.
        $this->client->jsonRequest('PATCH', '/admin/reservations/'.$reference, ['clientId' => 9999]);
        self::assertResponseStatusCodeSame(404);
    }

    public function testConflictRejectedAndSelfExcluded(): void
    {
        $this->login();
        $a = $this->book(1, '19:30');
        $b = $this->book(1, '12:00');

        // Chevauchement avec A : refusé.
        $this->patch($b, ['time' => '20:00'], 409);

        // Déplacer A sur le créneau de B : refusé.
        $this->patch($a, ['time' => '12:30'], 409);

        // Ré-envoyer la même heure à B : pas de conflit avec lui-même.
        $this->patch($b, ['time' => '12:00'], 200);
        self::assertSame('12:00', $this->detail($b)['time']);

        // Changer seulement les convives : pas de contrôle de conflit nécessaire.
        $this->patch($b, ['guests' => 2], 200);
        self::assertSame('12:00', $this->detail($b)['time']);
    }

    public function testValidationErrors(): void
    {
        $this->login();
        $reference = $this->book(1, '19:30');

        // Capacité dépassée, convives nuls, date passée, créneau hors service.
        $this->patch($reference, ['guests' => 5], 422);
        $this->patch($reference, ['guests' => 0], 422);
        $this->patch($reference, ['date' => '2000-01-01'], 422);
        $this->patch($reference, ['time' => '23:00'], 422);

        // Capacité de la nouvelle table dépassée.
        $this->patch($reference, ['tableId' => 2, 'guests' => 4], 422);

        // Type invalide, table et réservation inconnues, format non JSON.
        $this->patch($reference, ['guests' => 'deux'], 422);
        $this->patch($reference, ['tableId' => 99], 404);
        $this->client->jsonRequest('PATCH', '/admin/reservations/INCONNU123', ['guests' => 2]);
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/admin/reservations/INCONNU123');
        self::assertResponseStatusCodeSame(404);
        $this->client->request('PATCH', '/admin/reservations/'.$reference);
        self::assertResponseStatusCodeSame(415);
    }

    public function testDeleteCancelsLogically(): void
    {
        $this->login();
        $reference = $this->book(1, '19:30');

        // DELETE = annulation logique, pas de suppression physique.
        $this->client->jsonRequest('DELETE', '/admin/reservations/'.$reference);
        self::assertResponseStatusCodeSame(204);

        $detail = $this->detail($reference);
        self::assertSame('annulee', $detail['status']);

        // Une réservation annulée est définitive : plus de modification.
        $this->patch($reference, ['guests' => 3], 422);

        // Le créneau est de nouveau libre et réservable.
        $this->client->request('GET', '/api/availability', ['date' => $this->date, 'time' => '19:30']);
        self::assertFalse(json_decode((string) $this->client->getResponse()->getContent(), true)['tables'][0]['reserved']);
        $this->book(1, '19:30');

        // DELETE idempotent sur une réservation déjà annulée.
        $this->client->jsonRequest('DELETE', '/admin/reservations/'.$reference);
        self::assertResponseStatusCodeSame(204);

        // Réservation inconnue : 404.
        $this->client->jsonRequest('DELETE', '/admin/reservations/INCONNU123');
        self::assertResponseStatusCodeSame(404);
    }

    private function login(): void
    {
        $user = static::getContainer()->get(EntityManagerInterface::class)
            ->getRepository(User::class)->findOneBy(['identifiant' => 'accueil']);
        self::assertNotNull($user);
        $this->client->loginUser($user);
    }

    /** @param array<string, mixed> $override */
    private function book(int $tableId, string $time, array $override = []): string
    {
        $this->client->jsonRequest('POST', '/api/reservations', $override + [
            'tableId' => $tableId, 'date' => $this->date, 'time' => $time, 'guests' => 2,
            'name' => 'Camille Martin', 'phone' => '06 12 34 56 78', 'email' => 'camille@example.com', 'notes' => '',
        ]);
        self::assertResponseStatusCodeSame(201);

        $data = json_decode((string) $this->client->getResponse()->getContent(), true);

        return \is_array($data) ? ($data['reference'] ?? '') : '';
    }

    /** @param array<string, mixed> $payload */
    private function patch(string $reference, array $payload, int $expected = 200): void
    {
        $this->client->jsonRequest('PATCH', '/admin/reservations/'.$reference, $payload);
        self::assertResponseStatusCodeSame($expected, (string) $this->client->getResponse()->getContent());
    }

    /** @return array<string, mixed> */
    private function detail(string $reference): array
    {
        $this->client->request('GET', '/admin/reservations/'.$reference);
        self::assertResponseIsSuccessful();

        return json_decode((string) $this->client->getResponse()->getContent(), true)['reservation'];
    }
}
