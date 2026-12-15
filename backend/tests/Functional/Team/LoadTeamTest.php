<?php

declare(strict_types=1);

namespace App\Tests\Functional\Team;

use App\Service\Team\TeamLoader;
use App\Tests\Support\DatabaseTestCase;

final class LoadTeamTest extends DatabaseTestCase
{
    public function testTeamFromTheFileIsLoaded(): void
    {
        $petro = $this->connection()->fetchAssociative("SELECT name, role FROM team_member WHERE external_id = 'petro'");

        self::assertSame(4, (int) $this->connection()->fetchOne('SELECT count(*) FROM team_member'));
        self::assertSame(['name' => 'Петро Коваль', 'role' => 'бригадир'], $petro);
    }

    public function testSecondLoadChangesNothing(): void
    {
        $this->connection()->executeStatement("UPDATE team_member SET role = 'виконроб' WHERE external_id = 'petro'");

        $created = static::getContainer()->get(TeamLoader::class)->load((string) file_get_contents('/data/komanda.json'));

        self::assertFalse($created);
        self::assertSame('виконроб', $this->connection()->fetchOne("SELECT role FROM team_member WHERE external_id = 'petro'"));
    }
}
