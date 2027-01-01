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
 * Planning journalier et filtres (cahier des charges : « Afficher le planning
 * journalier et filtrer les réservations par table ou statut »).
 */
final class PlanningTest extends WebTestCase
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
        $em->persist(new RestaurantTable(2, 2, 'round', 5, 0, 'Terrasse'));
        $em->persist(new User('accueil', 'x'));
        $em->flush();
    }

    public function testRequiresLogin(): void
    {
        $this->client->request('GET', '/admin/planning');
        self::assertResponseRedirects();

        $crawler = $this->client->followRedirect();
        self::assertSelectorExists('input[name="_username"]');
    }

    public function testAdminPageShowsPlanningUi(): void
    {
        $this->login();
        $crawler = $this->client->request('GET', '/admin');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#admin[data-slots]');
        self::assertSelectorTextContains('[data-tab="planning"]', 'Planning');
        self::assertSelectorExists('.admin-session [data-theme-toggle]');
    }

    public function testDailyPlanningSortedWithClients(): void
    {
        $this->login();
        $this->book(1, '19:30');
        $this->book(2, '12:00');
        $this->book(1, '12:00');

        $data = $this->planning(['date' => $this->date]);
        self::assertCount(3, $data['reservations']);
        self::assertSame(['12:00', '12:00', '19:30'], array_column($data['reservations'], 'time'));

        // Même créneau : tri par numéro de table.
        self::assertSame(1, $data['reservations'][0]['tableId']);
        self::assertSame(2, $data['reservations'][1]['tableId']);

        $first = $data['reservations'][0];
        self::assertSame('confirmee', $first['status']);
        self::assertSame('Confirmée', $first['label']);
        self::assertSame('Camille Martin', $first['client']['nom']);
        self::assertSame('camille@example.com', $first['client']['email']);
        self::assertArrayHasKey('createdAt', $first);
        self::assertSame('Salle', $first['tableZone']);
    }

    public function testFiltersByTableAndStatus(): void
    {
        $this->login();
        $this->book(1, '19:30');
        $this->book(2, '12:00');
        $cancelled = $this->book(1, '12:00');
        $this->cancel($cancelled);

        // Filtre par table (la table 1 a aussi la réservation annulée).
        self::assertCount(2, $this->planning(['date' => $this->date, 'tableId' => 1])['reservations']);
        self::assertCount(1, $this->planning(['date' => $this->date, 'tableId' => 2])['reservations']);

        // Filtre par statut.
        self::assertCount(1, $this->planning(['date' => $this->date, 'status' => 'annulee'])['reservations']);
        self::assertCount(2, $this->planning(['date' => $this->date, 'status' => 'confirmee'])['reservations']);

        // Filtres combinés.
        $combined = $this->planning(['date' => $this->date, 'tableId' => 1, 'status' => 'annulee']);
        self::assertCount(1, $combined['reservations']);
        self::assertSame('annulee', $combined['reservations'][0]['status']);
        self::assertSame(1, $combined['reservations'][0]['tableId']);
    }

    public function testSummaryIsIndependentOfFilters(): void
    {
        $this->login();
        $this->book(1, '19:30');
        $this->book(2, '12:00');
        $cancelled = $this->book(1, '12:00');
        $this->cancel($cancelled);

        $summary = $this->planning(['date' => $this->date, 'status' => 'annulee'])['summary'];
        self::assertSame(3, $summary['total']);
        self::assertSame(2, $summary['confirmee']);
        self::assertSame(0, $summary['honoree']);
        self::assertSame(1, $summary['annulee']);
    }

    public function testCurrentDayByDefaultAndPastDaysAllowed(): void
    {
        $this->login();

        // Sans date : le jour courant (aucune réservation ici).
        $data = $this->planning([]);
        self::assertSame(0, $data['summary']['total']);
        self::assertArrayHasKey('date', $data);

        // Le planning consulte aussi les jours passés (seule la forme de la date est exigée).
        $past = (new \DateTimeImmutable('-2 days'))->format('Y-m-d');
        $data = $this->planning(['date' => $past]);
        self::assertSame($past, $data['date']);
        self::assertSame(0, $data['summary']['total']);
    }

    public function testInvalidParameters(): void
    {
        $this->login();

        $this->client->request('GET', '/admin/planning', ['date' => $this->date, 'status' => 'peu-importe']);
        self::assertResponseStatusCodeSame(422);

        $this->client->request('GET', '/admin/planning', ['date' => '01/01/2026']);
        self::assertResponseStatusCodeSame(422);
        $errors = json_decode((string) $this->client->getResponse()->getContent(), true)['errors'];
        self::assertArrayHasKey('date', $errors);

        $this->client->request('GET', '/admin/planning', ['date' => $this->date, 'tableId' => 99]);
        self::assertResponseStatusCodeSame(404);
    }

    private function login(): void
    {
        $user = static::getContainer()->get(EntityManagerInterface::class)
            ->getRepository(User::class)->findOneBy(['identifiant' => 'accueil']);
        self::assertNotNull($user);
        $this->client->loginUser($user);
    }

    private function book(int $tableId, string $time): string
    {
        $this->client->jsonRequest('POST', '/api/reservations', [
            'tableId' => $tableId, 'date' => $this->date, 'time' => $time, 'guests' => 2,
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

    /** @param array<string, string|int> $params */
    private function planning(array $params): array
    {
        $this->client->request('GET', '/admin/planning', $params);
        self::assertResponseIsSuccessful();

        return json_decode((string) $this->client->getResponse()->getContent(), true);
    }
}
