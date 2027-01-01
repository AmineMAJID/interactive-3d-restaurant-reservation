<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Comptes employés : identifiant + mot de passe haché (authentification). */
final class Version20260101000002 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Création des comptes employés (app_user)';
    }

    public function up(Schema $schema): void
    {
        $user = $schema->createTable('app_user');
        $user->addColumn('id', 'integer', ['autoincrement' => true]);
        $user->addColumn('identifiant', 'string', ['length' => 60]);
        $user->addColumn('password', 'string', ['length' => 255]);
        $user->addColumn('roles', 'json');
        $user->setPrimaryKey(['id']);
        $user->addUniqueIndex(['identifiant'], 'app_user_identifiant_uniq');
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('app_user');
    }
}
