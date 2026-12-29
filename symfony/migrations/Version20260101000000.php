<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Écrite avec l'API Schema : fonctionne avec SQLite, MySQL/MariaDB et PostgreSQL. */
final class Version20260101000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Création des tables du restaurant et des réservations';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->createTable('restaurant_table');
        $table->addColumn('id', 'integer');
        $table->addColumn('seats', 'integer');
        $table->addColumn('shape', 'string', ['length' => 10]);
        $table->addColumn('x', 'smallfloat');
        $table->addColumn('z', 'smallfloat');
        $table->addColumn('zone', 'string', ['length' => 40]);
        $table->setPrimaryKey(['id']);

        $reservation = $schema->createTable('reservation');
        $reservation->addColumn('id', 'integer', ['autoincrement' => true]);
        $reservation->addColumn('table_id', 'integer');
        $reservation->addColumn('reference', 'string', ['length' => 12]);
        $reservation->addColumn('created_at', 'datetime_immutable');
        $reservation->addColumn('reservation_date', 'date_immutable');
        $reservation->addColumn('start_minutes', 'integer');
        $reservation->addColumn('guests', 'integer');
        $reservation->addColumn('name', 'string', ['length' => 80]);
        $reservation->addColumn('phone', 'string', ['length' => 20]);
        $reservation->addColumn('email', 'string', ['length' => 120]);
        $reservation->addColumn('notes', 'text', ['notnull' => false]);
        $reservation->setPrimaryKey(['id']);
        $reservation->addUniqueIndex(['reference'], 'reservation_reference_uniq');
        $reservation->addIndex(['reservation_date', 'table_id'], 'reservation_slot_idx');
        $reservation->addForeignKeyConstraint('restaurant_table', ['table_id'], ['id']);
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('reservation');
        $schema->dropTable('restaurant_table');
    }
}
