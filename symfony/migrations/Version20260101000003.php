<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Fiches clients : création de la table et lien réservation → client. */
final class Version20260101000003 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Création des fiches clients et lien réservation → client';
    }

    public function up(Schema $schema): void
    {
        $client = $schema->createTable('client');
        $client->addColumn('id', 'integer', ['autoincrement' => true]);
        $client->addColumn('nom', 'string', ['length' => 80]);
        $client->addColumn('telephone', 'string', ['length' => 20, 'notnull' => false]);
        $client->addColumn('email', 'string', ['length' => 120, 'notnull' => false]);
        $client->setPrimaryKey(['id']);
        $client->addIndex(['nom'], 'client_nom_idx');
        $client->addIndex(['email'], 'client_email_idx');
        $client->addIndex(['telephone'], 'client_telephone_idx');

        // Colonne d'abord annulable : le rattachement des réservations existantes
        // se fait dans la migration suivante, avant de rendre la colonne obligatoire.
        $reservation = $schema->getTable('reservation');
        $reservation->addColumn('client_id', 'integer', ['notnull' => false]);
        $reservation->addIndex(['client_id'], 'reservation_client_idx');
        $reservation->addForeignKeyConstraint('client', ['client_id'], ['id'], [], 'reservation_client_fk');
    }

    public function down(Schema $schema): void
    {
        $reservation = $schema->getTable('reservation');
        $reservation->dropForeignKey('reservation_client_fk');
        $reservation->dropIndex('reservation_client_idx');
        $reservation->dropColumn('client_id');
        $schema->dropTable('client');
    }
}
