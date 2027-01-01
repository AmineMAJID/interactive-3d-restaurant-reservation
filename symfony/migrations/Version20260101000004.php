<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Rattachement des réservations existantes à une fiche client. */
final class Version20260101000004 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Migration des contacts dénormalisés vers les fiches clients';
    }

    public function up(Schema $schema): void
    {
        // Chaque tuple distinct (nom, téléphone, e-mail) devient une fiche client.
        $this->addSql('INSERT INTO client (nom, telephone, email)
            SELECT DISTINCT name, phone, email FROM reservation');

        // MAX() : garantit un résultat scalaire même si la collation de la base
        // rapproche plusieurs fiches quasi identiques (majuscules/minuscules).
        $this->addSql('UPDATE reservation SET client_id = (
            SELECT MAX(c.id) FROM client c
            WHERE c.nom = reservation.name AND c.telephone = reservation.phone AND c.email = reservation.email
        )');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('UPDATE reservation SET
            name = (SELECT c.nom FROM client c WHERE c.id = reservation.client_id),
            phone = (SELECT c.telephone FROM client c WHERE c.id = reservation.client_id),
            email = (SELECT c.email FROM client c WHERE c.id = reservation.client_id)');
        $this->addSql('DELETE FROM client WHERE id IN (SELECT client_id FROM reservation)');
    }
}
