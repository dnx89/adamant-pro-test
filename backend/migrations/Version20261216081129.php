<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261216081129 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Works keep the message they came from';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE work ADD source_message_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE work ADD CONSTRAINT FK_534E68802FCE620D FOREIGN KEY (source_message_id) REFERENCES chat_message (id) NOT DEFERRABLE');
        $this->addSql('CREATE INDEX IDX_534E68802FCE620D ON work (source_message_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE work DROP CONSTRAINT FK_534E68802FCE620D');
        $this->addSql('DROP INDEX IDX_534E68802FCE620D');
        $this->addSql('ALTER TABLE work DROP source_message_id');
    }
}
