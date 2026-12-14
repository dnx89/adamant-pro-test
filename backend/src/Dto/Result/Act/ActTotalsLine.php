<?php

declare(strict_types=1);

namespace App\Dto\Result\Act;

use Brick\Math\BigDecimal;

final class ActTotalsLine
{
    public function __construct(
        public readonly BigDecimal $quantity,
        public readonly BigDecimal $price,
    ) {
    }
}
