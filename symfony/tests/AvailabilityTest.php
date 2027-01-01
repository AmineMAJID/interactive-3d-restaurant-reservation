<?php

namespace App\Tests;

use App\Entity\Reservation;
use App\Entity\ReservationStatus;
use App\Entity\RestaurantTable;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Recherche de tables disponibles par nombre de personnes (cahier des
 * charges : « Rechercher les tables disponibles pour une date, un créneau
 * et un nombre de personnes ») : sans guests, toutes les tables avec leur
 * état (vue 3D) ; avec guests, seules les tables libres de capacité
 * suffisante. Public : ne requiert pas d'employé connecté.
 */
final class AvailabilityTest extends WebTestCase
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
        $em->persist(new RestaurantTable(1, 2, 'round', 0, 0, 'Fenêtre'));
        $em->persist(new RestaurantTable(2, 4, 'square', 5, 0, 'Salle'));
        $em->persist(new RestaurantTable(3, 8, 'rect', 9, 0, 'Honneur'));
        $em->persist(new User('accueil', 'x'));
        $em->flush();
    }

    public function testAllTablesWithStatusWhenNoGuests(): void
    {
        $this->book(2);

        $tables = $this->availability();
        self::assertSame([1, 2, 3], array_column($tables, 'id'));
        self::assertSame([false, true, false], array_column($tables, 'reserved'));
    }

    public function testGuestsFiltersCapacityAndReserved(): void
    {
        $this->book(2); // table 4 places, réservée sur le créneau

        // Capacité suffisante mais réservée : exclue de la recherche.
        self::assertSame([3], array_column($this->availability(['guests' => 4]), 'id'));

        // Seules les tables de 8 places et libres.
        self::assertSame([3], array_column($this->availability(['guests' => 8]), 'id'));

        // La table de 2 places convient aussi pour 2 personnes.
        self::assertSame([1, 3], array_column($this->availability(['guests' => 2]), 'id'));

        // Personne seule : toutes les tables libres, quelle que soit la capacité.
        self::assertSame([1, 3], array_column($this->availability(['guests' => 1]), 'id'));
    }

    public function testCancelledReservationFreesTableInSearch(): void
    {
        $reference = $this->book(1);
        $this->cancel($reference);

        // Cahier des charges : une réservation annulée ne bloque plus la table.
        self::assertSame([1, 2, 3], array_column($this->availability(['guests' => 1]), 'id'));
        self::assertSame([1, 2, 3], array_column($this->availability(['guests' => 2]), 'id'));
    }

    public function testInvalidGuestsAndInvalidSlot(): void
    {
        $this->availabilityError(['guests' => 0], 'guests');
        $this->availabilityError(['guests' => 31], 'guests');
        $this->availabilityError(['guests' => 'abc'], 'guests');
        // Date invalide : erreur de créneau prioritaire sur le filtre.
        $this->availabilityError(['guests' => 4, 'date' => '01/01/2026'], 'date');
        $this->availabilityError(['guests' => 4, 'time' => '23:00'], 'time');
    }

    private function book(int $tableId): string
    {
        $this->client->jsonRequest('POST', '/api/reservations', [
            'tableId' => $tableId, 'date' => $this->date, 'time' => '19:30', 'guests' => 2,
            'name' => 'Camille Martin', 'phone' => '06 12 34 56 78', 'email' => 'camille@example.com', 'notes' => '',
        ]);
        self::assertResponseStatusCodeSame(201);

        return json_decode((string) $this->client->getResponse()->getContent(), true)['reference'];
    }

    private function cancel(string $reference): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $reservation = $em->getRepository(Reservation::class)->findOneBy(['reference' => $reference]);
        self::assertNotNull($reservation);
        $reservation->setStatus(ReservationStatus::Annulee);
        $em->flush();
    }

    /** @return list<array<string, mixed>> */
    private function availability(array $params = []): array
    {
        $this->client->request('GET', '/api/availability', $params + ['date' => $this->date, 'time' => '19:30']);
        self::assertResponseIsSuccessful();

        return json_decode((string) $this->client->getResponse()->getContent(), true)['tables'];
    }

    private function availabilityError(array $params, string $field): void
    {
        $this->client->request('GET', '/api/availability', $params + ['date' => $this->date, 'time' => '19:30']);
        self::assertResponseStatusCodeSame(422);
        $errors = json_decode((string) $this->client->getResponse()->getContent(), true)['errors'];
        self::assertArrayHasKey($field, $errors, sprintf('Paramètres : %s', json_encode($params)));
    }
}
