<?php

declare(strict_types=1);

namespace App\Dto\Result\Act;

final class ActDto
{
    public function __construct(
        public readonly int $id,
        public readonly int $number,
        public readonly string $periodFrom,
        public readonly string $periodTo,
        public readonly string $status,
        public readonly string $sumWithoutVat,
        public readonly string $vat,
        public readonly string $total,
    ) {
    }
}
