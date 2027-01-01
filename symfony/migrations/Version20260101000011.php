<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Conversion des prix de la carte initiale en dirhams (×10) : les montants
 * étaient saisis en euros. Seuls les plats initiaux (reconnus par leur nom,
 * prix relus dans data/menu.json déjà converti) sont mis à jour — les plats
 * ajoutés ensuite par l'employé ne sont pas touchés. Migration de données
 * seule : les requêtes addSql() s'exécutent avant le diff de schéma
 * (cf. 000007/000008).
 */
final class Version20260101000011 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Conversion des prix de la carte initiale en dirhams (×10)';
    }

    public function up(Schema $schema): void
    {
        $json = file_get_contents(__DIR__.'/../data/menu.json');
        foreach (json_decode($json, true, flags: \JSON_THROW_ON_ERROR)['items'] as $item) {
            $this->addSql(
                'UPDATE menu_item SET price = :price WHERE name = :name AND category = :category',
                [
                    'price' => number_format((float) $item['price'], 2, '.', ''),
                    'name' => $item['name'],
                    'category' => $item['category'],
                ],
            );
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('UPDATE menu_item SET price = price / 10');
    }
}
