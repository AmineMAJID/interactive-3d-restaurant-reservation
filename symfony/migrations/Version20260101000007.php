<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Carte du restaurant : table menu_item (administrable depuis l'espace
 * employé) et insertion de la carte initiale (data/menu.json), comme le
 * plan de salle est inséré depuis data/tables.json.
 */
final class Version20260101000007 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Création de la carte (menu_item) et insertion de la carte initiale';
    }

    public function up(Schema $schema): void
    {
        $menu = $schema->createTable('menu_item');
        $menu->addColumn('id', 'integer', ['autoincrement' => true]);
        $menu->addColumn('name', 'string', ['length' => 100]);
        $menu->addColumn('description', 'string', ['length' => 300, 'default' => '']);
        $menu->addColumn('price', 'decimal', ['precision' => 8, 'scale' => 2]);
        $menu->addColumn('category', 'string', ['length' => 20]);
        $menu->addColumn('tags', 'json');
        $menu->addColumn('signature', 'boolean', ['default' => false]);
        $menu->setPrimaryKey(['id']);
        $menu->addIndex(['category'], 'menu_item_category_idx');

        // Écrite avec l'API Schema : fonctionne avec SQLite, MySQL/MariaDB et PostgreSQL.
        $json = file_get_contents(__DIR__.'/../data/menu.json');
        foreach (json_decode($json, true, flags: \JSON_THROW_ON_ERROR)['items'] as $item) {
            $this->addSql(
                'INSERT INTO menu_item (name, description, price, category, tags, signature) VALUES (:name, :description, :price, :category, :tags, :signature)',
                [
                    'name' => $item['name'],
                    'description' => $item['description'] ?? '',
                    'price' => number_format((float) $item['price'], 2, '.', ''),
                    'category' => $item['category'],
                    'tags' => json_encode($item['tags'] ?? [], \JSON_THROW_ON_ERROR),
                    'signature' => !empty($item['signature']),
                ],
            );
        }
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('menu_item');
    }
}
