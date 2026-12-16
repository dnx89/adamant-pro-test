<?php

declare(strict_types=1);

namespace App\Dto\Result\Message;

/**
 * A work the engineer added from a message by hand: its estimate line, or none for an additional
 * work, its quantity and whether it was rejected.
 */
final class MessageWorkDto
{
    public function __construct(
        public readonly int $workId,
        public readonly ?int $estimateLineNumber,
        public readonly string $name,
        public readonly string $unit,
        public readonly string $quantity,
        public readonly bool $rejected,
    ) {
    }
}
