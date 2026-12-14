<?php

declare(strict_types=1);

namespace App\Dto\Result\Act;

use Brick\Math\BigDecimal;

final class ActTotalsDto
{
    /**
     * @param list<BigDecimal> $lineSums in the order of the lines given
     */
    public function __construct(
        public readonly array $lineSums,
        public readonly BigDecimal $sumWithoutVat,
        public readonly BigDecimal $vat,
        public readonly BigDecimal $total,
    ) {
    }
}
