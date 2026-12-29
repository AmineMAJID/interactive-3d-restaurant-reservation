<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Plan de salle initial (data/tables.json). */
final class Version20260101000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Insertion du plan de salle';
    }

    public function up(Schema $schema): void
    {
        $json = file_get_contents(__DIR__.'/../data/tables.json');
        foreach (json_decode($json, true, flags: \JSON_THROW_ON_ERROR) as $table) {
            $this->addSql(
                'INSERT INTO restaurant_table (id, seats, shape, x, z, zone) VALUES (:id, :seats, :shape, :x, :z, :zone)',
                $table,
            );
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DELETE FROM restaurant_table');
    }
}
