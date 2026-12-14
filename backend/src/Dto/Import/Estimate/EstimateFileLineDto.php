<?php

declare(strict_types=1);

namespace App\Dto\Import\Estimate;

final class EstimateFileLineDto
{
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly string $unit,
        public readonly int|float $qty,
        public readonly string $price,
    ) {
    }
}
