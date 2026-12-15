<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261215105731 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Deleted estimate lines';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE estimate_line ADD deleted_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE estimate_line DROP deleted_at');
    }
}
