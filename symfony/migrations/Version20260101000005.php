<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Réservation : client obligatoire, suppression des contacts dénormalisés. */
final class Version20260101000005 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Réservation : client obligatoire et nettoyage des anciennes colonnes';
    }

    public function up(Schema $schema): void
    {
        // Toutes les lignes ont été rattachées par la migration précédente.
        $reservation = $schema->getTable('reservation');
        $reservation->modifyColumn('client_id', ['notnull' => true]);
        $reservation->dropColumn('name');
        $reservation->dropColumn('phone');
        $reservation->dropColumn('email');
    }

    public function down(Schema $schema): void
    {
        // Colonnes recréées avec une valeur par défaut : les lignes existantes
        // sont vides jusqu'au rollback de la migration de données.
        $reservation = $schema->getTable('reservation');
        $reservation->addColumn('name', 'string', ['length' => 80, 'default' => '']);
        $reservation->addColumn('phone', 'string', ['length' => 20, 'default' => '']);
        $reservation->addColumn('email', 'string', ['length' => 120, 'default' => '']);
        $reservation->modifyColumn('client_id', ['notnull' => false]);
    }
}
