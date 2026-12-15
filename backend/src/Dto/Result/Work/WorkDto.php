<?php

declare(strict_types=1);

namespace App\Dto\Result\Work;

/**
 * A work for the works screen, with how much of it acts holding volume took and how much is free. A
 * rejected work has nothing free. An additional work has no estimate line and carries its own
 * price.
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
        public readonly bool $rejected,
    ) {
    }
}
