<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Photos dédiées supplémentaires de la carte initiale (assets/images/menu/) :
 * entrées qui partageaient la photo de catégorie, desserts signatures, plats
 * et menus. Les plats restants utilisent l'image par défaut de leur
 * catégorie. Migration de données seule (cf. 000007/000008).
 */
final class Version20260101000012 extends AbstractMigration
{
    private const IMAGES = [
        'Velouté de potimarron' => 'images/menu/veloute-potimarron.jpg',
        'Escargots de Bourgogne' => 'images/menu/escargots.jpg',
        'Chèvre chaud du moment' => 'images/menu/chevre-chaud.jpg',
        'Boulettes à la harissa' => 'images/menu/boulettes-harissa.jpg',
        'Crème brûlée' => 'images/menu/creme-brulee.jpg',
        'Fondant au chocolat' => 'images/menu/fondant-chocolat.jpg',
        'Tagliatelles aux fruits de mer' => 'images/menu/tagliatelles-fruits-de-mer.jpg',
        'Curry de légumes' => 'images/menu/curry-legumes.jpg',
        'Menu « Signature »' => 'images/menu/menu-signature.jpg',
        'Menu Découverte' => 'images/menu/menu-decouverte.jpg',
    ];

    public function getDescription(): string
    {
        return 'Photos dédiées supplémentaires de la carte initiale';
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
