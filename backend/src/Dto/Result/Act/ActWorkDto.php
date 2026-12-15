<?php

declare(strict_types=1);

namespace App\Dto\Result\Act;

/**
 * What an act took from one work.
 */
final class ActWorkDto
{
    public function __construct(
        public readonly int $workId,
        public readonly string $quantity,
        public readonly ?string $comment,
        public readonly bool $workRejected,
    ) {
    }
}
