<?php

declare(strict_types=1);

namespace App\Service\Act;

use App\Dto\Result\Act\ActTotalsDto;
use App\Dto\Result\Act\ActTotalsLine;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Computes the sums of an act: each line's quantity × price rounded half up to kopiykas, their total
 * without VAT, VAT computed once on that total and rounded the same way, and the total with VAT.
 */
final class ActTotalsCalculator
{
    public const VAT_RATE = '0.20';

    /**
     * @param list<ActTotalsLine> $lines
     */
    public function calculate(array $lines): ActTotalsDto
    {
        $lineSums = [];
        $sum = BigDecimal::zero()->toScale(2);
        foreach ($lines as $line) {
            $lineSum = $line->quantity->multipliedBy($line->price)->toScale(2, RoundingMode::HalfUp);
            $lineSums[] = $lineSum;
            $sum = $sum->plus($lineSum);
        }
        $vat = $sum->multipliedBy(self::VAT_RATE)->toScale(2, RoundingMode::HalfUp);

        return new ActTotalsDto($lineSums, $sum, $vat, $sum->plus($vat));
    }
}
