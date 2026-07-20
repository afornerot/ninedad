<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Vote électronique anonyme (Belenios) : ajout des colonnes vote_duration,
 * belenios_uuid, belenios_url et migration du statut « A Voter » vers « Prêt ».
 */
final class Version20260715120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Belenios: vote_duration + belenios_uuid/url sur project, statut "A Voter" -> "Prêt"';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE project ADD vote_duration INT DEFAULT NULL, ADD belenios_uuid VARCHAR(255) DEFAULT NULL, ADD belenios_url VARCHAR(255) DEFAULT NULL');
        $this->addSql("UPDATE project SET status = 'Prêt' WHERE status = 'A Voter'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("UPDATE project SET status = 'A Voter' WHERE status IN ('Prêt', 'Vote en cours')");
        $this->addSql('ALTER TABLE project DROP vote_duration, DROP belenios_uuid, DROP belenios_url');
    }
}
