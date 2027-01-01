<?php

namespace App\Tests;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * CRUD des tables pour l'employé (cahier des charges : « Gérer les tables :
 * numéro et capacité ») : accès protégé, validation, doublons, suppression
 * bloquée si des réservations sont liées.
 */
final class TableAdminTest extends WebTestCase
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
        $em->persist(new User('accueil', 'x'));
        $em->flush();
    }

    public function testAdminTablesRequireLogin(): void
    {
        $this->client->request('GET', '/admin/tables');
        self::assertResponseRedirects();

        $crawler = $this->client->followRedirect();
        self::assertSelectorExists('input[name="_username"]');
    }

    public function testCreateListUpdateAndDelete(): void
    {
        $this->login();

        // Création : id + capacité obligatoires, champs 3D facultatifs.
        $this->client->jsonRequest('POST', '/admin/tables', [
            'id' => 20, 'seats' => 6, 'shape' => 'rect', 'x' => 1.5, 'z' => 2.5, 'zone' => 'Terrasse',
        ]);
        self::assertResponseStatusCodeSame(201);
        self::assertSame(20, json_decode((string) $this->client->getResponse()->getContent(), true)['table']['id']);

        // Liste avec le nombre de réservations liées.
        $this->client->request('GET', '/admin/tables');
        $tables = json_decode((string) $this->client->getResponse()->getContent(), true)['tables'];
        self::assertCount(1, $tables);
        self::assertSame(20, $tables[0]['id']);
        self::assertSame(6, $tables[0]['seats']);
        self::assertSame('Terrasse', $tables[0]['zone']);
        self::assertSame(0, $tables[0]['reservations']);

        // Modification partielle : la forme est conservée.
        $this->client->jsonRequest('PATCH', '/admin/tables/20', ['seats' => 4, 'zone' => 'Salon privé']);
        self::assertResponseStatusCodeSame(200);
        $this->client->request('GET', '/admin/tables');
        $tables = json_decode((string) $this->client->getResponse()->getContent(), true)['tables'];
        self::assertSame(4, $tables[0]['seats']);
        self::assertSame('Salon privé', $tables[0]['zone']);
        self::assertSame('rect', $tables[0]['shape']);

        // Suppression d'une table sans réservation liée.
        $this->client->jsonRequest('DELETE', '/admin/tables/20');
        self::assertResponseStatusCodeSame(204);

        $this->client->request('GET', '/admin/tables');
        self::assertSame([], json_decode((string) $this->client->getResponse()->getContent(), true)['tables']);
    }

    public function testCreateValidationAndDuplicates(): void
    {
        $this->login();

        // Champs obligatoires absents.
        $this->client->jsonRequest('POST', '/admin/tables', []);
        self::assertResponseStatusCodeSame(422);
        $errors = json_decode((string) $this->client->getResponse()->getContent(), true)['errors'];
        self::assertArrayHasKey('id', $errors);
        self::assertArrayHasKey('seats', $errors);

        // Capacité et position hors limites.
        $this->client->jsonRequest('POST', '/admin/tables', ['id' => 1, 'seats' => 0, 'x' => 150]);
        self::assertResponseStatusCodeSame(422);
        $errors = json_decode((string) $this->client->getResponse()->getContent(), true)['errors'];
        self::assertArrayHasKey('seats', $errors);
        self::assertArrayHasKey('x', $errors);

        // Forme inconnue.
        $this->client->jsonRequest('POST', '/admin/tables', ['id' => 1, 'seats' => 4, 'shape' => 'ovale']);
        self::assertResponseStatusCodeSame(422);

        // Création puis doublon refusé.
        $this->client->jsonRequest('POST', '/admin/tables', ['id' => 1, 'seats' => 4]);
        self::assertResponseStatusCodeSame(201);
        $this->client->jsonRequest('POST', '/admin/tables', ['id' => 1, 'seats' => 2]);
        self::assertResponseStatusCodeSame(409);

        // Table inconnue en modification et en suppression.
        $this->client->jsonRequest('PATCH', '/admin/tables/99', ['seats' => 4]);
        self::assertResponseStatusCodeSame(404);
        $this->client->jsonRequest('DELETE', '/admin/tables/99');
        self::assertResponseStatusCodeSame(404);

        // Format non JSON.
        $this->client->request('POST', '/admin/tables');
        self::assertResponseStatusCodeSame(415);
    }

    public function testDeleteBlockedWithReservations(): void
    {
        $this->login();
        $this->createTable(30, 4);
        $this->book(30);
        $this->createTable(31, 2);

        // Réservations liées : suppression refusée.
        $this->client->jsonRequest('DELETE', '/admin/tables/30');
        self::assertResponseStatusCodeSame(409);
        self::assertStringContainsString(
            'Suppression impossible',
            json_decode((string) $this->client->getResponse()->getContent(), true)['message'],
        );

        // La table sans réservation est supprimable.
        $this->client->jsonRequest('DELETE', '/admin/tables/31');
        self::assertResponseStatusCodeSame(204);

        // Le compteur de la liste reflète la réservation liée.
        $this->client->request('GET', '/admin/tables');
        $tables = json_decode((string) $this->client->getResponse()->getContent(), true)['tables'];
        self::assertCount(1, $tables);
        self::assertSame(30, $tables[0]['id']);
        self::assertSame(1, $tables[0]['reservations']);
    }

    public function testPublicApiReflectsCrud(): void
    {
        $this->login();
        $this->createTable(40, 2);
        $this->createTable(41, 2);

        // Les nouvelles tables apparaissent dans les disponibilités publiques.
        $this->client->request('GET', '/api/availability', ['date' => $this->date, 'time' => '19:30']);
        $ids = array_column(json_decode((string) $this->client->getResponse()->getContent(), true)['tables'], 'id');
        self::assertContains(40, $ids);
        self::assertContains(41, $ids);

        // Réservée puis annulée : la suppression reste refusée — la réservation
        // annulée reste une donnée liée à la table (clé étrangère).
        $this->book(40);
        $this->cancelLastReservation();
        $this->client->jsonRequest('DELETE', '/admin/tables/40');
        self::assertResponseStatusCodeSame(409);
        $this->client->request('GET', '/api/availability', ['date' => $this->date, 'time' => '19:30']);
        $ids = array_column(json_decode((string) $this->client->getResponse()->getContent(), true)['tables'], 'id');
        self::assertContains(40, $ids);

        // Sans réservation liée : suppression OK et l'API publique la reflète.
        $this->client->jsonRequest('DELETE', '/admin/tables/41');
        self::assertResponseStatusCodeSame(204);
        $this->client->request('GET', '/api/availability', ['date' => $this->date, 'time' => '19:30']);
        $ids = array_column(json_decode((string) $this->client->getResponse()->getContent(), true)['tables'], 'id');
        self::assertNotContains(41, $ids);

        // La table supprimée n'est plus réservable.
        $this->book(41);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(
            'Table inconnue.',
            json_decode((string) $this->client->getResponse()->getContent(), true)['message'],
        );
    }

    private function login(): void
    {
        $user = static::getContainer()->get(EntityManagerInterface::class)
            ->getRepository(User::class)->findOneBy(['identifiant' => 'accueil']);
        self::assertNotNull($user);
        $this->client->loginUser($user);
    }

    private function createTable(int $id, int $seats): void
    {
        $this->client->jsonRequest('POST', '/admin/tables', ['id' => $id, 'seats' => $seats]);
        self::assertResponseStatusCodeSame(201);
    }

    /** @return string référence de la réservation (vide en cas d'échec) */
    private function book(int $tableId): string
    {
        $this->client->jsonRequest('POST', '/api/reservations', [
            'tableId' => $tableId, 'date' => $this->date, 'time' => '19:30', 'guests' => 2,
            'name' => 'Camille Martin', 'phone' => '06 12 34 56 78', 'email' => 'camille@example.com', 'notes' => '',
        ]);

        $data = json_decode((string) $this->client->getResponse()->getContent(), true);

        return \is_array($data) ? ($data['reference'] ?? '') : '';
    }

    private function cancelLastReservation(): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $reservation = $em->getRepository(\App\Entity\Reservation::class)->findOneBy([]);
        self::assertNotNull($reservation);
        $this->client->jsonRequest('PATCH', '/admin/reservations/'.$reservation->getReference().'/status', ['status' => 'annulee']);
        self::assertResponseStatusCodeSame(200);
    }
}
