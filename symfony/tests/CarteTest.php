<?php

namespace App\Tests;

use App\Entity\MenuItem;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Parcours client : écran d'accueil animé avant la scène 3D, puis page
 * « Voir la carte » (onglets par catégorie, filtres rapides, bouton
 * « Réserver une table » toujours accessible). La carte est lue en base
 * (table menu_item) : le setUp insère la carte initiale depuis
 * data/menu.json, comme le fait la migration.
 */
final class CarteTest extends WebTestCase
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

        $json = file_get_contents(__DIR__.'/../data/menu.json');
        foreach (json_decode((string) $json, true, flags: \JSON_THROW_ON_ERROR)['items'] as $item) {
            $em->persist(new MenuItem(
                $item['name'],
                (float) $item['price'],
                $item['category'],
                $item['description'] ?? '',
                $item['tags'] ?? [],
                !empty($item['signature']),
            ));
        }
        $em->flush();
    }

    public function testWelcomeScreenBefore3d(): void
    {
        $crawler = $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();

        self::assertSelectorExists('[data-welcome]');
        self::assertSelectorTextContains('[data-welcome]', 'Bienvenue dans notre restaurant');
        self::assertSelectorExists('[data-welcome] [data-welcome-reserve]');
        self::assertSelectorExists('[data-welcome] a[href="/carte"]');
        self::assertSelectorExists('[data-welcome] [data-theme-toggle]');

        // La scène 3D reste vide au chargement : elle monte uniquement au clic.
        self::assertSelectorNotExists('#reservation .rv-panel');
    }

    public function testCartePageOrganisation(): void
    {
        $crawler = $this->client->request('GET', '/carte');
        self::assertResponseIsSuccessful();

        // Sélecteur de thème clair/sombre disponible sur la page.
        self::assertSelectorExists('.carte-top [data-theme-toggle]');

        // Onglets par catégorie : « éviter de scroller pendant 2 minutes ».
        self::assertCount(5, $crawler->filter('[role="tab"]'));
        foreach (['Entrées', 'Plats', 'Desserts', 'Boissons', 'Menus & Formules'] as $label) {
            self::assertSelectorTextContains('[role="tablist"]', $label);
        }

        // Filtres rapides : Végétarien, Sans gluten, Épicé, Nouveau.
        foreach (['Végétarien', 'Sans gluten', 'Épicé', 'Nouveau'] as $label) {
            self::assertSelectorTextContains('.carte-filters', $label);
        }

        // Plats : fiches avec données de filtrage, prix au format français,
        // et une photo pour chaque plat (image dédiée ou par catégorie).
        self::assertGreaterThanOrEqual(20, $crawler->filter('.dish')->count());
        self::assertSelectorExists('.dish[data-tags]');
        self::assertSelectorTextContains('body', 'Crème brûlée');
        self::assertSelectorTextContains('body', '32,00');

        $dishes = $crawler->filter('.dish');
        self::assertSame($dishes->count(), $crawler->filter('.dish img')->count());
        $photo = $crawler->filter('img[alt="Crème brûlée"]');
        self::assertCount(1, $photo);
        // Pas d'image dédiée en base ici : la photo par défaut de la catégorie s'applique.
        self::assertStringContainsString('cat-desserts.jpg', (string) $photo->attr('src'));
    }

    public function testReserveButtonAlwaysAccessible(): void
    {
        $crawler = $this->client->request('GET', '/carte');
        self::assertResponseIsSuccessful();

        // Exigence : « Réserver une table » toujours accessible — fixé dans
        // l'en-tête collant ET en bas de page, chaque lien menant à la 3D.
        self::assertGreaterThanOrEqual(2, $crawler->filter('a[href$="#reserver"]')->count());
        self::assertSelectorExists('.carte-top .carte-reserve');
        self::assertSelectorExists('.carte-cta .carte-primary');
    }

    public function testCarteReflectsDatabaseChanges(): void
    {
        // Un plat ajouté en base apparaît sur la page publique…
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist(new MenuItem('Vacherin glacé', 13.0, 'desserts', 'Meringue, glace vanille et fruits rouges.', ['nouveau']));
        $em->flush();

        $this->client->request('GET', '/carte');
        self::assertSelectorTextContains('body', 'Vacherin glacé');

        // … et disparaît après suppression.
        $item = $em->getRepository(MenuItem::class)->findOneBy(['name' => 'Vacherin glacé']);
        self::assertNotNull($item);
        $em->remove($item);
        $em->flush();

        $crawler = $this->client->request('GET', '/carte');
        self::assertSelectorTextNotContains('body', 'Vacherin glacé');
        self::assertSelectorTextContains('body', 'Crème brûlée');
    }
}
