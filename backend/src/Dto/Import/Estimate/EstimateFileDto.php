<?php

declare(strict_types=1);

namespace App\Dto\Import\Estimate;

final class EstimateFileDto
{
    /**
     * @param list<EstimateFileLineDto> $lines
     */
    public function __construct(
        public readonly array $lines,
    ) {
    }
}
