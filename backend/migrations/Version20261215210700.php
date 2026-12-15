<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261215210700 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Date and time of a work';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE work ADD performed_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL');
        $this->addSql('UPDATE work SET performed_at = created_at');
        $this->addSql('ALTER TABLE work ALTER performed_at SET NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE work DROP performed_at');
    }
}
