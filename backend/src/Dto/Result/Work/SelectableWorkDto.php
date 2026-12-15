<?php

declare(strict_types=1);

namespace App\Dto\Result\Work;

/**
 * A work that can still be added to an act: not rejected, and acts that hold volume have not taken
 * all of it. The price is the one it would enter an act at: its estimate line's current price, or its
 * own for an additional work. The date and time it was done is in ISO 8601 with an offset.
 */
final class SelectableWorkDto
{
    public function __construct(
        public readonly int $id,
        public readonly ?int $estimateLineId,
        public readonly ?int $estimateLineNumber,
        public readonly string $name,
        public readonly string $unit,
        public readonly string $price,
        public readonly string $free,
        public readonly ?string $comment,
        public readonly string $performedAt,
    ) {
    }
}
