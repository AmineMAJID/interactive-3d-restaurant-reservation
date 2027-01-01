<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Photo des plats de la carte : chemin (asset mapper) ou URL, NULL = image par défaut de la catégorie. */
final class Version20260101000009 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajout de la colonne image aux plats de la carte';
    }

    public function up(Schema $schema): void
    {
        $schema->getTable('menu_item')->addColumn('image', 'string', ['length' => 255, 'notnull' => false]);
    }

    public function down(Schema $schema): void
    {
        $schema->getTable('menu_item')->dropColumn('image');
    }
}
