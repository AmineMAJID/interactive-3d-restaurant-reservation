<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Carte du restaurant : table menu_item (administrable depuis l'espace
 * employé). La carte initiale (data/menu.json) est insérée par la migration
 * suivante : les requêtes addSql() s'exécutent avant le diff de schéma, donc
 * la table doit déjà exister (même schéma que tables.json en 000000/000001).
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
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('menu_item');
    }
}
