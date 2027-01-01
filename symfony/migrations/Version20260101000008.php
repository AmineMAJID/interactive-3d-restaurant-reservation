<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Carte initiale du restaurant (data/menu.json), insérée dans menu_item créée
 * par la migration 000007. Séparée comme le plan de salle (000000/000001) :
 * les requêtes addSql() s'exécutent avant le diff de schéma de leur migration.
 */
final class Version20260101000008 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Insertion de la carte initiale (data/menu.json)';
    }

    public function up(Schema $schema): void
    {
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
                    'signature' => !empty($item['signature']) ? 1 : 0,
                ],
            );
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DELETE FROM menu_item');
    }
}
