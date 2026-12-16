<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261216083444 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Works keep the proposal they were confirmed from';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE work ADD proposal_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE work ADD CONSTRAINT FK_534E6880F4792058 FOREIGN KEY (proposal_id) REFERENCES proposal (id) NOT DEFERRABLE');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_534E6880F4792058 ON work (proposal_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE work DROP CONSTRAINT FK_534E6880F4792058');
        $this->addSql('DROP INDEX UNIQ_534E6880F4792058');
        $this->addSql('ALTER TABLE work DROP proposal_id');
    }
}
