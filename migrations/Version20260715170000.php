<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Groupes par nature (électorat) + trustees volontaires par vote.
 */
final class Version20260715170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Électorats par nature, Project.trustees_locked et trustees volontaires';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE electorate (id INT AUTO_INCREMENT NOT NULL, nature VARCHAR(20) NOT NULL, trustee_count INT NOT NULL DEFAULT 3, quorum INT NOT NULL DEFAULT 2, UNIQUE INDEX UNIQ_ELECTORATE_NATURE (nature), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE electorate_user (electorate_id INT NOT NULL, user_id INT NOT NULL, INDEX IDX_EU_ELECTORATE (electorate_id), INDEX IDX_EU_USER (user_id), PRIMARY KEY(electorate_id, user_id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE electorate_user ADD CONSTRAINT FK_EU_ELECTORATE FOREIGN KEY (electorate_id) REFERENCES electorate (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE electorate_user ADD CONSTRAINT FK_EU_USER FOREIGN KEY (user_id) REFERENCES `user` (id) ON DELETE CASCADE');

        $this->addSql('ALTER TABLE project ADD trustees_locked TINYINT(1) NOT NULL DEFAULT 0');
        $this->addSql('CREATE TABLE project_trustee_volunteer (project_id INT NOT NULL, user_id INT NOT NULL, INDEX IDX_PTV_PROJECT (project_id), INDEX IDX_PTV_USER (user_id), PRIMARY KEY(project_id, user_id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE project_trustee_volunteer ADD CONSTRAINT FK_PTV_PROJECT FOREIGN KEY (project_id) REFERENCES project (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE project_trustee_volunteer ADD CONSTRAINT FK_PTV_USER FOREIGN KEY (user_id) REFERENCES `user` (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE project_trustee_volunteer');
        $this->addSql('ALTER TABLE project DROP trustees_locked');
        $this->addSql('DROP TABLE electorate_user');
        $this->addSql('DROP TABLE electorate');
    }
}
