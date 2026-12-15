<?php

declare(strict_types=1);

namespace App\Dto\Result\Estimate;

/**
 * An estimate line with its four quantities; the excess over the estimate is null when there is none.
 */
final class EstimateLineDto
{
    public function __construct(
        public readonly int $id,
        public readonly int $number,
        public readonly string $name,
        public readonly string $unit,
        public readonly string $price,
        public readonly string $estimateQuantity,
        public readonly string $confirmed,
        public readonly string $inActs,
        public readonly string $available,
        public readonly ?string $overEstimate,
    ) {
    }
}
