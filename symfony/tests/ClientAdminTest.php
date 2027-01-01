<?php

namespace App\Tests;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * CRUD des fiches clients (cahier des charges : « Gérer les fiches clients »)
 * : accès protégé, recherche par nom/contact, validation, unicité de contact,
 * suppression bloquée si des réservations sont liées.
 */
final class ClientAdminTest extends WebTestCase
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

    public function testAdminClientsRequireLogin(): void
    {
        $this->client->request('GET', '/admin/clients');
        self::assertResponseRedirects();

        $crawler = $this->client->followRedirect();
        self::assertSelectorExists('input[name="_username"]');
    }

    public function testCreateShowUpdateAndDelete(): void
    {
        $this->login();

        $this->client->jsonRequest('POST', '/admin/clients', [
            'nom' => 'Nadia Berrada', 'email' => 'nadia@example.ma',
        ]);
        self::assertResponseStatusCodeSame(201);
        $created = json_decode((string) $this->client->getResponse()->getContent(), true)['client'];
        $id = $created['id'];
        self::assertIsInt($id);
        self::assertSame('Nadia Berrada', $created['nom']);
        self::assertNull($created['telephone']);

        // Liste avec compteur de réservations.
        $this->client->request('GET', '/admin/clients');
        $clients = json_decode((string) $this->client->getResponse()->getContent(), true)['clients'];
        self::assertCount(1, $clients);
        self::assertSame(0, $clients[0]['reservations']);

        // Consultation : la fiche et ses réservations (aucune ici).
        $this->client->request('GET', '/admin/clients/'.$id);
        $detail = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertSame('Nadia Berrada', $detail['client']['nom']);
        self::assertSame([], $detail['reservations']);

        // Modification partielle : l'e-mail est conservé.
        $this->client->jsonRequest('PATCH', '/admin/clients/'.$id, [
            'nom' => 'Nadia B.', 'telephone' => '06 11 22 33 44',
        ]);
        self::assertResponseStatusCodeSame(200);
        $this->client->request('GET', '/admin/clients/'.$id);
        $detail = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertSame('Nadia B.', $detail['client']['nom']);
        self::assertSame('06 11 22 33 44', $detail['client']['telephone']);
        self::assertSame('nadia@example.ma', $detail['client']['email']);

        // Suppression d'une fiche sans réservation.
        $this->client->jsonRequest('DELETE', '/admin/clients/'.$id);
        self::assertResponseStatusCodeSame(204);
        $this->client->request('GET', '/admin/clients/'.$id);
        self::assertResponseStatusCodeSame(404);
    }

    public function testSearchByNamePhoneAndEmail(): void
    {
        $this->login();
        $this->postClient('Nadia Berrada', '06 11 22 33 44', 'nadia@example.ma');
        $this->postClient('Omar Alami', '07 55 44 33 22', 'omar@example.ma');

        $this->search('berrada', 1);   // nom, insensible à la casse
        $this->search('NADIA', 1);     // prénom
        $this->search('omar@example', 1); // e-mail
        $this->search('07 55', 1);     // téléphone
        $this->search('example.ma', 2); // les deux
        $this->search('inconnu', 0);
    }

    public function testValidationAndDuplicates(): void
    {
        $this->login();

        // Champs obligatoires : nom + au moins un contact.
        $this->client->jsonRequest('POST', '/admin/clients', []);
        self::assertResponseStatusCodeSame(422);
        $errors = json_decode((string) $this->client->getResponse()->getContent(), true)['errors'];
        self::assertArrayHasKey('nom', $errors);
        self::assertArrayHasKey('contact', $errors);

        // Nom trop court, téléphone et e-mail invalides.
        $this->client->jsonRequest('POST', '/admin/clients', ['nom' => 'A', 'email' => 'x@example.ma']);
        self::assertResponseStatusCodeSame(422);
        $this->client->jsonRequest('POST', '/admin/clients', ['nom' => 'X Y', 'telephone' => 'abc']);
        self::assertResponseStatusCodeSame(422);
        $this->client->jsonRequest('POST', '/admin/clients', ['nom' => 'X Y', 'email' => 'nope']);
        self::assertResponseStatusCodeSame(422);

        // Fiche de référence puis doublon de contact refusé.
        $this->postClient('Nadia Berrada', '', 'nadia@example.ma');
        $this->client->jsonRequest('POST', '/admin/clients', ['nom' => 'Autre Nom', 'email' => 'NADIA@example.ma']);
        self::assertResponseStatusCodeSame(409);

        // Modification vers le contact d'une autre fiche : refusée.
        $this->postClient('Omar Alami', '', 'omar@example.ma');
        $this->client->jsonRequest('PATCH', '/admin/clients/2', ['email' => 'nadia@example.ma']);
        self::assertResponseStatusCodeSame(409);

        // Effacer le dernier contact restant : refusé.
        $this->client->jsonRequest('PATCH', '/admin/clients/1', ['email' => '']);
        self::assertResponseStatusCodeSame(422);

        // Fiche inconnue et format non JSON.
        $this->client->request('GET', '/admin/clients/99');
        self::assertResponseStatusCodeSame(404);
        $this->client->jsonRequest('PATCH', '/admin/clients/99', ['nom' => 'X Y']);
        self::assertResponseStatusCodeSame(404);
        $this->client->jsonRequest('DELETE', '/admin/clients/99');
        self::assertResponseStatusCodeSame(404);
        $this->client->request('POST', '/admin/clients');
        self::assertResponseStatusCodeSame(415);
    }

    public function testDeleteBlockedWithReservations(): void
    {
        $this->login();
        $this->createTable(30, 4);
        $this->book(30);

        // La réservation publique a créé une fiche client liée.
        $this->client->request('GET', '/admin/clients');
        $clients = json_decode((string) $this->client->getResponse()->getContent(), true)['clients'];
        self::assertCount(1, $clients);
        self::assertSame('Camille Martin', $clients[0]['nom']);
        self::assertSame(1, $clients[0]['reservations']);
        $id = $clients[0]['id'];

        // Suppression refusée : réservation liée.
        $this->client->jsonRequest('DELETE', '/admin/clients/'.$id);
        self::assertResponseStatusCodeSame(409);
        self::assertStringContainsString(
            'Suppression impossible',
            json_decode((string) $this->client->getResponse()->getContent(), true)['message'],
        );

        // La consultation montre la réservation, et la fiche reste modifiable.
        $this->client->request('GET', '/admin/clients/'.$id);
        $detail = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertCount(1, $detail['reservations']);
        self::assertSame('confirmee', $detail['reservations'][0]['status']);
        self::assertSame(30, $detail['reservations'][0]['tableId']);

        $this->client->jsonRequest('PATCH', '/admin/clients/'.$id, ['nom' => 'Camille M.']);
        self::assertResponseStatusCodeSame(200);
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

    private function postClient(string $nom, string $telephone, string $email): void
    {
        $payload = ['nom' => $nom, 'email' => $email];
        if ('' !== $telephone) {
            $payload['telephone'] = $telephone;
        }
        $this->client->jsonRequest('POST', '/admin/clients', $payload);
        self::assertResponseStatusCodeSame(201);
    }

    private function search(string $q, int $expected): void
    {
        $this->client->request('GET', '/admin/clients', ['q' => $q]);
        self::assertResponseIsSuccessful();
        $clients = json_decode((string) $this->client->getResponse()->getContent(), true)['clients'];
        self::assertCount($expected, $clients, sprintf('Recherche « %s »', $q));
    }

    private function book(int $tableId): void
    {
        $this->client->jsonRequest('POST', '/api/reservations', [
            'tableId' => $tableId, 'date' => $this->date, 'time' => '19:30', 'guests' => 2,
            'name' => 'Camille Martin', 'phone' => '06 12 34 56 78', 'email' => 'camille@example.com', 'notes' => '',
        ]);
        self::assertResponseStatusCodeSame(201);
    }
}
