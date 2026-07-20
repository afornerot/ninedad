<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Modèle B : chaque utilisateur ninedad renseigne son id de compte Belenios,
 * utilisé comme propriétaire des élections qu'il crée.
 */
final class Version20260715150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajout de belenios_account_id sur user';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE `user` ADD belenios_account_id INT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE `user` DROP belenios_account_id');
    }
}
