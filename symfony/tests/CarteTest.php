<?php

namespace App\Tests;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Parcours client : écran d'accueil animé avant la scène 3D, puis page
 * « Voir la carte » (onglets par catégorie, filtres rapides, bouton
 * « Réserver une table » toujours accessible).
 */
final class CarteTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public function testWelcomeScreenBefore3d(): void
    {
        $crawler = $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();

        self::assertSelectorExists('[data-welcome]');
        self::assertSelectorTextContains('[data-welcome]', 'Bienvenue dans notre restaurant');
        self::assertSelectorExists('[data-welcome] [data-welcome-reserve]');
        self::assertSelectorExists('[data-welcome] a[href="/carte"]');

        // La scène 3D reste vide au chargement : elle monte uniquement au clic.
        self::assertSelectorNotExists('#reservation .rv-panel');
    }

    public function testCartePageOrganisation(): void
    {
        $crawler = $this->client->request('GET', '/carte');
        self::assertResponseIsSuccessful();

        // Onglets par catégorie : « éviter de scroller pendant 2 minutes ».
        self::assertCount(5, $crawler.filter('[role="tab"]'));
        foreach (['Entrées', 'Plats', 'Desserts', 'Boissons', 'Menus & Formules'] as $label) {
            self::assertSelectorTextContains('[role="tablist"]', $label);
        }

        // Filtres rapides : Végétarien, Sans gluten, Épicé, Nouveau.
        foreach (['Végétarien', 'Sans gluten', 'Épicé', 'Nouveau'] as $label) {
            self::assertSelectorTextContains('.carte-filters', $label);
        }

        // Plats : fiches avec données de filtrage et prix au format français.
        self::assertGreaterThanOrEqual(20, $crawler.filter('.dish')->count());
        self::assertSelectorExists('.dish[data-tags]');
        self::assertSelectorTextContains('body', 'Crème brûlée');
        self::assertSelectorTextContains('body', '32,00');
    }

    public function testReserveButtonAlwaysAccessible(): void
    {
        $crawler = $this->client->request('GET', '/carte');
        self::assertResponseIsSuccessful();

        // Exigence : « Réserver une table » toujours accessible — fixé dans
        // l'en-tête collant ET en bas de page, chaque lien menant à la 3D.
        self::assertGreaterThanOrEqual(2, $crawler.filter('a[href$="#reserver"]')->count());
        self::assertSelectorExists('.carte-top .carte-reserve');
        self::assertSelectorExists('.carte-cta .carte-primary');
    }
}
