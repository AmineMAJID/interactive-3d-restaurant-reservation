<?php

namespace App\Tests;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use App\Entity\Reservation;
use App\Entity\RestaurantTable;
use App\Repository\ClientRepository;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ReservationTest extends WebTestCase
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
        $em->persist(new RestaurantTable(1, 4, 'round', 0, 0, 'Salle'));
        $em->flush();
    }

    public function testPageLoads(): void
    {
        $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#reservation');
    }

    public function testBookingThenConflict(): void
    {
        $this->book([]);
        self::assertResponseStatusCodeSame(201);

        // Créneau qui chevauche (moins de 2 h) : refusé.
        $this->book(['time' => '20:30']);
        self::assertResponseStatusCodeSame(409);

        $this->client->request('GET', '/api/availability', ['date' => $this->date, 'time' => '19:00']);
        $data = json_decode($this->client->getResponse()->getContent(), true);
        self::assertTrue($data['tables'][0]['reserved']);

        // Deux heures plus tôt : de nouveau libre.
        $this->book(['time' => '12:00']);
        self::assertResponseStatusCodeSame(201);
    }

    public function testInvalidInputIsRejected(): void
    {
        $this->book(['name' => '', 'email' => 'nope', 'phone' => 'abc', 'guests' => 9, 'date' => '2000-01-01']);
        self::assertResponseStatusCodeSame(422);
        $errors = json_decode($this->client->getResponse()->getContent(), true)['errors'];
        foreach (['name', 'email', 'phone', 'guests', 'date'] as $field) {
            self::assertArrayHasKey($field, $errors);
        }
    }

    public function testBookingCreatesAndReusesClient(): void
    {
        $this->book([]);
        self::assertResponseStatusCodeSame(201);

        /** @var ClientRepository $clients */
        $clients = static::getContainer()->get(ClientRepository::class);
        $all = $clients->findAll();
        self::assertCount(1, $all);
        $client = $all[0];
        self::assertSame('Camille Martin', $client->getNom());
        self::assertSame('06 12 34 56 78', $client->getTelephone());
        self::assertSame('camille@example.com', $client->getEmail());

        // La réservation est bien rattachée à la fiche client.
        $reservations = static::getContainer()->get(EntityManagerInterface::class)
            ->getRepository(Reservation::class)->findAll();
        self::assertCount(1, $reservations);
        self::assertSame($client->getId(), $reservations[0]->getClient()->getId());
        self::assertSame('Camille Martin', $reservations[0]->toRow()[5]);

        // Même contact (casse différente) : la fiche est réutilisée, pas dupliquée.
        $this->book(['time' => '12:00', 'name' => 'camille martin', 'email' => 'Camille@Example.com']);
        self::assertResponseStatusCodeSame(201);
        self::assertCount(1, $clients->findAll());

        // Contact inédit : une nouvelle fiche est créée.
        $this->book(['time' => '14:00', 'name' => 'Nouvelle Personne', 'phone' => '07 98 76 54 32', 'email' => 'autre@example.com']);
        self::assertResponseStatusCodeSame(201);
        self::assertCount(2, $clients->findAll());
    }

    /** @param array<string, mixed> $override */
    private function book(array $override): void
    {
        $this->client->jsonRequest('POST', '/api/reservations', $override + [
            'tableId' => 1, 'date' => $this->date, 'time' => '19:30', 'guests' => 2,
            'name' => 'Camille Martin', 'phone' => '06 12 34 56 78', 'email' => 'camille@example.com', 'notes' => '',
        ]);
    }
}
