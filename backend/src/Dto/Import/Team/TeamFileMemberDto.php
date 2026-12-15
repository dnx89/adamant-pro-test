<?php

declare(strict_types=1);

namespace App\Dto\Import\Team;

/**
 * A person of the team file.
 */
final class TeamFileMemberDto
{
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly string $role,
    ) {
    }
}
