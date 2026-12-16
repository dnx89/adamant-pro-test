<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261216073738 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Duplicates of an upload counted with the changed ones';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE upload RENAME COLUMN known_count TO duplicate_count');
        $this->addSql('UPDATE upload SET duplicate_count = duplicate_count + conflict_count');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('UPDATE upload SET duplicate_count = duplicate_count - conflict_count');
        $this->addSql('ALTER TABLE upload RENAME COLUMN duplicate_count TO known_count');
    }
}
