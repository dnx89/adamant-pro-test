<?php

declare(strict_types=1);

namespace App\Dto\Result\Act;

/**
 * A line of an act: the act's works on one estimate line at one price, or one additional work.
 */
final class ActLineDto
{
    /**
     * @param list<ActWorkDto> $works
     */
    public function __construct(
        public readonly ?int $estimateLineId,
        public readonly ?int $estimateLineNumber,
        public readonly string $name,
        public readonly string $unit,
        public readonly string $quantity,
        public readonly string $price,
        public readonly string $sum,
        public readonly array $works,
    ) {
    }
}
