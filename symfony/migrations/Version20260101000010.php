<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Photos dédiées de la carte initiale (assets/images/menu/) : plats ayant une
 * photo générée spécifique. Les autres plats utilisent l'image par défaut de
 * leur catégorie (choisie dans la page Carte). Migration de données seule :
 * les requêtes addSql() s'exécutent avant le diff de schéma (cf. 000007/000008).
 */
final class Version20260101000010 extends AbstractMigration
{
    private const IMAGES = [
        'Foie gras mi-cuit' => 'images/menu/foie-gras.jpg',
        'Filet de bœuf bordelais' => 'images/menu/filet-boeuf.jpg',
        'Risotto aux champignons' => 'images/menu/risotto.jpg',
        'Magret de canard' => 'images/menu/magret-canard.jpg',
        'Tartare de dorade' => 'images/menu/tartare-dorade.jpg',
    ];

    public function getDescription(): string
    {
        return 'Photos dédiées des plats de la carte initiale';
    }

    public function up(Schema $schema): void
    {
        foreach (self::IMAGES as $name => $image) {
            $this->addSql('UPDATE menu_item SET image = :image WHERE name = :name', ['image' => $image, 'name' => $name]);
        }
    }

    public function down(Schema $schema): void
    {
        foreach (self::IMAGES as $image) {
            $this->addSql('UPDATE menu_item SET image = NULL WHERE image = :image', ['image' => $image]);
        }
    }
}
