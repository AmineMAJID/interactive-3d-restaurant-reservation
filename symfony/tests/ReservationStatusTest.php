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
 * Statuts de réservation (cahier des charges) : confirmée par défaut,
 * transitions confirmée → honorée / annulée, statuts définitifs, et
 * « une réservation annulée ne bloque plus la table ».
 */
final class ReservationStatusTest extends WebTestCase
{
    private const IDENTIFIANT = 'accueil';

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
        $em->persist(new User(self::IDENTIFIANT, 'x'));
        $em->flush();
    }

    public function testUnauthenticatedStatusChangeRequiresLogin(): void
    {
        $reference = $this->book();
        self::assertResponseStatusCodeSame(201);

        $this->client->jsonRequest('PATCH', '/admin/reservations/'.$reference.'/status', ['status' => 'annulee']);
        self::assertResponseRedirects();

        $crawler = $this->client->followRedirect();
        self::assertSelectorExists('input[name="_username"]');
    }

    public function testCancelFreesTheTable(): void
    {
        $this->loginAsEmployee();
        $reference = $this->book();
        self::assertResponseStatusCodeSame(201);

        // Statut par défaut : confirmée.
        self::assertSame(ReservationStatus::Confirmee, $this->findReservation($reference)->getStatus());
        self::assertTrue($this->tableReserved());

        $this->changeStatus($reference, 'annulee');
        self::assertResponseStatusCodeSame(200);

        // Cahier des charges : une réservation annulée ne bloque plus la table.
        self::assertFalse($this->tableReserved());

        // La table redevient réservable sur le même créneau.
        $this->book();
        self::assertResponseStatusCodeSame(201);
    }

    public function testHonoredStillBlocks(): void
    {
        $this->loginAsEmployee();
        $reference = $this->book();
        self::assertResponseStatusCodeSame(201);

        $this->changeStatus($reference, 'honoree');
        self::assertResponseStatusCodeSame(200);

        self::assertTrue($this->tableReserved());
        $this->book();
        self::assertResponseStatusCodeSame(409);
    }

    public function testInvalidTransitionsAndPayloads(): void
    {
        $this->loginAsEmployee();
        $reference = $this->book();
        self::assertResponseStatusCodeSame(201);

        // Une réservation confirmée ne peut pas rester « confirmée » via l'API.
        $this->changeStatus($reference, 'confirmee');
        self::assertResponseStatusCodeSame(422);

        // Annulée est définitive : pas de passage à « honoree ».
        $this->changeStatus($reference, 'annulee');
        self::assertResponseStatusCodeSame(200);
        $this->changeStatus($reference, 'honoree');
        self::assertResponseStatusCodeSame(422);

        // Statut inconnu, référence inconnue, format non JSON.
        $this->changeStatus($reference, 'peu-importe');
        self::assertResponseStatusCodeSame(422);
        $this->client->jsonRequest('PATCH', '/admin/reservations/INCONNU123/status', ['status' => 'annulee']);
        self::assertResponseStatusCodeSame(404);
        $this->client->request('PATCH', '/admin/reservations/'.$reference.'/status');
        self::assertResponseStatusCodeSame(415);
    }

    private function loginAsEmployee(): void
    {
        $user = static::getContainer()->get(EntityManagerInterface::class)
            ->getRepository(User::class)->findOneBy(['identifiant' => self::IDENTIFIANT]);
        self::assertNotNull($user);
        $this->client->loginUser($user);
    }

    /** @param array<string, mixed> $override */
    private function book(array $override = []): string
    {
        $this->client->jsonRequest('POST', '/api/reservations', $override + [
            'tableId' => 1, 'date' => $this->date, 'time' => '19:30', 'guests' => 2,
            'name' => 'Camille Martin', 'phone' => '06 12 34 56 78', 'email' => 'camille@example.com', 'notes' => '',
        ]);

        // Pas de clé « reference » en cas d'échec (ex. 409) : ?? évite le warning PHP.
        $data = json_decode((string) $this->client->getResponse()->getContent(), true);

        return \is_array($data) ? ($data['reference'] ?? '') : '';
    }

    private function changeStatus(string $reference, string $status): void
    {
        $this->client->jsonRequest('PATCH', '/admin/reservations/'.$reference.'/status', ['status' => $status]);
    }

    private function findReservation(string $reference): Reservation
    {
        $reservation = static::getContainer()->get(EntityManagerInterface::class)
            ->getRepository(Reservation::class)->findOneBy(['reference' => $reference]);
        self::assertNotNull($reservation);

        return $reservation;
    }

    private function tableReserved(): bool
    {
        $this->client->request('GET', '/api/availability', ['date' => $this->date, 'time' => '19:30']);
        self::assertResponseIsSuccessful();

        return (bool) json_decode((string) $this->client->getResponse()->getContent(), true)['tables'][0]['reserved'];
    }
}
