<?php

declare(strict_types=1);

namespace App\Dto\Result\Act;

final class ActDetailsDto
{
    /**
     * @param list<ActLineDto> $lines
     */
    public function __construct(
        public readonly int $id,
        public readonly int $number,
        public readonly string $periodFrom,
        public readonly string $periodTo,
        public readonly string $status,
        public readonly string $vatRate,
        public readonly array $lines,
        public readonly string $sumWithoutVat,
        public readonly string $vat,
        public readonly string $total,
    ) {
    }
}
