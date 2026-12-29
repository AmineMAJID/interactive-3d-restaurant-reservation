<?php

namespace App\Tests;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use App\Entity\RestaurantTable;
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

    /** @param array<string, mixed> $override */
    private function book(array $override): void
    {
        $this->client->jsonRequest('POST', '/api/reservations', $override + [
            'tableId' => 1, 'date' => $this->date, 'time' => '19:30', 'guests' => 2,
            'name' => 'Camille Martin', 'phone' => '06 12 34 56 78', 'email' => 'camille@example.com', 'notes' => '',
        ]);
    }
}
