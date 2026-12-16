<?php

declare(strict_types=1);

namespace App\Dto\Result\Work;

/**
 * A work for the works screen, with how much of it acts holding volume took and how much is free. A
 * rejected work has nothing free. An additional work has no estimate line and carries its own
 * price. The date and time it was done is in ISO 8601 with an offset; the message it came from is
 * named by its id in the chat file.
 */
final class WorkDto
{
    public function __construct(
        public readonly int $id,
        public readonly ?int $estimateLineId,
        public readonly ?int $estimateLineNumber,
        public readonly string $name,
        public readonly string $unit,
        public readonly ?string $price,
        public readonly string $quantity,
        public readonly string $inActs,
        public readonly string $free,
        public readonly ?string $comment,
        public readonly string $performedAt,
        public readonly ?string $sourceMessageExternalId,
        public readonly bool $rejected,
    ) {
    }
}
