<?php

namespace App\Tests;

use App\Entity\MenuItem;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * CRUD de la carte depuis l'espace employé (onglet « Carte ») : accès
 * protégé, validation (prix, catégorie, étiquettes), ajout, modification
 * et suppression d'un plat affiché sur /carte.
 */
final class MenuAdminTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $tool = new SchemaTool($em);
        $metadata = $em->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);
        $em->persist(new MenuItem('Crème brûlée', 9.0, 'desserts', 'Vanille de Madagascar.', ['sans_gluten'], true));
        $em->persist(new User('accueil', 'x'));
        $em->flush();
    }

    public function testAdminMenuRequiresLogin(): void
    {
        $this->client->request('GET', '/admin/menu');
        self::assertResponseRedirects();

        $crawler = $this->client->followRedirect();
        self::assertSelectorExists('input[name="_username"]');
    }

    public function testListGroupsByCategory(): void
    {
        $this->login();

        $this->client->request('GET', '/admin/menu');
        $menu = json_decode((string) $this->client->getResponse()->getContent(), true)['menu'];

        self::assertCount(5, $menu);
        self::assertSame(['entrees', 'plats', 'desserts', 'boissons', 'menus'], array_column($menu, 'id'));
        self::assertSame('Entrées', $menu[0]['label']);

        $desserts = $menu[2]['items'];
        self::assertCount(1, $desserts);
        self::assertSame('Crème brûlée', $desserts[0]['name']);
        self::assertSame(9.0, $desserts[0]['price']);
        self::assertSame(['sans_gluten'], $desserts[0]['tags']);
        self::assertTrue($desserts[0]['signature']);

        // L'API fournit l'URL d'image résolue par le gestionnaire d'assets
        // (photo de catégorie ici, le plat n'ayant pas d'image dédiée).
        self::assertStringContainsString('cat-desserts.jpg', (string) $desserts[0]['imageUrl']);
        self::assertStringContainsString('cat-desserts.jpg', (string) $desserts[0]['fallbackUrl']);
    }

    public function testCreateUpdateAndDelete(): void
    {
        $this->login();

        // Création : intitulé, prix et catégorie obligatoires ; image facultative.
        $this->client->jsonRequest('POST', '/admin/menu/items', [
            'name' => 'Vacherin glacé', 'price' => 13, 'category' => 'desserts',
            'description' => 'Meringue, glace vanille et fruits rouges.',
            'image' => 'https://exemple.fr/photos/vacherin.jpg',
            'tags' => ['vegetarien', 'nouveau'],
        ]);
        self::assertResponseStatusCodeSame(201);
        $item = json_decode((string) $this->client->getResponse()->getContent(), true)['item'];
        self::assertSame(13.0, $item['price']);
        self::assertSame('https://exemple.fr/photos/vacherin.jpg', $item['image']);
        self::assertSame(['vegetarien', 'nouveau'], $item['tags']);
        self::assertFalse($item['signature']);

        // Modification partielle : le nom est conservé, les tags remplacés,
        // l'image passe en chemin d'asset mapper.
        $this->client->jsonRequest('PATCH', '/admin/menu/items/'.$item['id'], [
            'price' => 14.5, 'tags' => ['sans_gluten'], 'signature' => true,
            'image' => 'images/menu/vacherin.jpg',
        ]);
        self::assertResponseStatusCodeSame(200);
        $updated = json_decode((string) $this->client->getResponse()->getContent(), true)['item'];
        self::assertSame('Vacherin glacé', $updated['name']);
        self::assertSame(14.5, $updated['price']);
        self::assertSame('images/menu/vacherin.jpg', $updated['image']);
        self::assertSame(['sans_gluten'], $updated['tags']);
        self::assertTrue($updated['signature']);

        // Image vidée (chaîne vide) : retour à la photo par défaut de la catégorie.
        $this->client->jsonRequest('PATCH', '/admin/menu/items/'.$item['id'], ['image' => '']);
        $updated = json_decode((string) $this->client->getResponse()->getContent(), true)['item'];
        self::assertNull($updated['image']);

        // Suppression : un plat ne porte aucune donnée liée.
        $this->client->jsonRequest('DELETE', '/admin/menu/items/'.$item['id']);
        self::assertResponseStatusCodeSame(204);

        $this->client->request('GET', '/admin/menu');
        $menu = json_decode((string) $this->client->getResponse()->getContent(), true)['menu'];
        self::assertCount(1, $menu[2]['items']);
        self::assertSame('Crème brûlée', $menu[2]['items'][0]['name']);
    }

    public function testValidationErrors(): void
    {
        $this->login();

        // Champs obligatoires à la création.
        $this->client->jsonRequest('POST', '/admin/menu/items', []);
        self::assertResponseStatusCodeSame(422);
        $errors = json_decode((string) $this->client->getResponse()->getContent(), true)['errors'];
        self::assertArrayHasKey('name', $errors);
        self::assertArrayHasKey('price', $errors);
        self::assertArrayHasKey('category', $errors);

        // Prix non numérique, négatif et hors bornes.
        $this->client->jsonRequest('POST', '/admin/menu/items', ['name' => 'X', 'price' => 'beaucoup', 'category' => 'plats']);
        self::assertArrayHasKey('price', $this->responseErrors());
        $this->client->jsonRequest('POST', '/admin/menu/items', ['name' => 'X', 'price' => 0, 'category' => 'plats']);
        self::assertArrayHasKey('price', $this->responseErrors());
        $this->client->jsonRequest('POST', '/admin/menu/items', ['name' => 'X', 'price' => 5000, 'category' => 'plats']);
        self::assertArrayHasKey('price', $this->responseErrors());

        // Catégorie et étiquettes hors liste.
        $this->client->jsonRequest('POST', '/admin/menu/items', ['name' => 'X', 'price' => 12, 'category' => 'apero']);
        self::assertArrayHasKey('category', $this->responseErrors());
        $this->client->jsonRequest('POST', '/admin/menu/items', ['name' => 'X', 'price' => 12, 'category' => 'plats', 'tags' => ['costaud']]);
        self::assertArrayHasKey('tags', $this->responseErrors());
        $this->client->jsonRequest('POST', '/admin/menu/items', ['name' => 'X', 'price' => 12, 'category' => 'plats', 'tags' => 'vegetarien']);
        self::assertArrayHasKey('tags', $this->responseErrors());

        // Intitulé vide à la création, image trop longue, corps non JSON, plat inconnu.
        $this->client->jsonRequest('POST', '/admin/menu/items', ['name' => '   ', 'price' => 12, 'category' => 'plats']);
        self::assertArrayHasKey('name', $this->responseErrors());

        $this->client->jsonRequest('POST', '/admin/menu/items', ['name' => 'X', 'price' => 12, 'category' => 'plats', 'image' => str_repeat('a', 256)]);
        self::assertArrayHasKey('image', $this->responseErrors());

        $this->client->request('POST', '/admin/menu/items', [], [], ['CONTENT_TYPE' => 'application/x-www-form-urlencoded']);
        self::assertResponseStatusCodeSame(415);

        $this->client->jsonRequest('PATCH', '/admin/menu/items/999', ['price' => 12]);
        self::assertResponseStatusCodeSame(404);
        $this->client->jsonRequest('DELETE', '/admin/menu/items/999');
        self::assertResponseStatusCodeSame(404);
    }

    public function testCartePageReflectsChanges(): void
    {
        $this->login();

        $this->client->jsonRequest('POST', '/admin/menu/items', [
            'name' => 'Vacherin glacé', 'price' => 13, 'category' => 'desserts',
            'image' => 'https://exemple.fr/photos/vacherin.jpg',
        ]);
        self::assertResponseStatusCodeSame(201);

        $crawler = $this->client->request('GET', '/carte');
        self::assertSelectorTextContains('body', 'Vacherin glacé');

        // L'image dédiée saisie dans l'admin est affichée sur la page publique…
        $photo = $crawler->filter('img[alt="Vacherin glacé"]');
        self::assertCount(1, $photo);
        self::assertSame('https://exemple.fr/photos/vacherin.jpg', (string) $photo->attr('src'));

        // …et « Crème brûlée », sans image dédiée, garde la photo de sa catégorie.
        $fallback = $crawler->filter('img[alt="Crème brûlée"]');
        self::assertCount(1, $fallback);
        self::assertStringContainsString('cat-desserts.jpg', (string) $fallback->attr('src'));
    }

    private function login(): void
    {
        $user = static::getContainer()->get(EntityManagerInterface::class)
            ->getRepository(User::class)->findOneBy(['identifiant' => 'accueil']);
        self::assertNotNull($user);
        $this->client->loginUser($user);
    }

    /** @return array<string, string> */
    private function responseErrors(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true)['errors'] ?? [];
    }
}
