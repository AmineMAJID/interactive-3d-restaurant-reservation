<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Statut des réservations : confirmée, honorée, annulée. */
final class Version20260101000006 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Statut des réservations (confirmée, honorée, annulée)';
    }

    public function up(Schema $schema): void
    {
        $reservation = $schema->getTable('reservation');
        // Les réservations existantes prennent « confirmée » via la valeur par défaut.
        $reservation->addColumn('status', 'string', ['length' => 12, 'default' => 'confirmee']);
    }

    public function down(Schema $schema): void
    {
        $schema->getTable('reservation')->dropColumn('status');
    }
}
