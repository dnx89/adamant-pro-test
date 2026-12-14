<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Dto\Result\Act\ActTotalsLine;
use App\Service\Act\ActTotalsCalculator;
use Brick\Math\BigDecimal;
use PHPUnit\Framework\TestCase;

final class ActTotalsCalculatorTest extends TestCase
{
    public function testSampleActSums(): void
    {
        $sample = json_decode((string) file_get_contents('/data/pryklad-aktu.json'), true);
        $lines = array_map(
            static fn (array $line): ActTotalsLine => new ActTotalsLine(BigDecimal::of((string) $line['qty']), BigDecimal::of($line['price'])),
            $sample['lines'],
        );

        $totals = (new ActTotalsCalculator())->calculate($lines);

        self::assertSame(array_column($sample['lines'], 'sum'), array_map(static fn (BigDecimal $sum): string => $sum->toString(), $totals->lineSums));
        self::assertSame([$sample['total_without_vat'], $sample['vat'], $sample['total_with_vat']], [$totals->sumWithoutVat->toString(), $totals->vat->toString(), $totals->total->toString()]);
    }

    public function testCableOnLineThree(): void
    {
        $totals = (new ActTotalsCalculator())->calculate([new ActTotalsLine(BigDecimal::of('100'), BigDecimal::of('16.87'))]);

        self::assertSame(['1687.00', '1687.00', '337.40', '2024.40'], [$totals->lineSums[0]->toString(), $totals->sumWithoutVat->toString(), $totals->vat->toString(), $totals->total->toString()]);
    }

    public function testHalfAKopiykaRoundsUp(): void
    {
        $totals = (new ActTotalsCalculator())->calculate([new ActTotalsLine(BigDecimal::of('1'), BigDecimal::of('0.125'))]);

        self::assertSame('0.13', $totals->lineSums[0]->toString());
    }

    public function testPriceWithFourDecimalsIsRoundedOnlyInTheLineSum(): void
    {
        $totals = (new ActTotalsCalculator())->calculate([new ActTotalsLine(BigDecimal::of('45'), BigDecimal::of('14.3375'))]);

        self::assertSame('645.19', $totals->lineSums[0]->toString());
    }

    public function testVatIsRoundedOnceOnTheTotal(): void
    {
        $totals = (new ActTotalsCalculator())->calculate([
            new ActTotalsLine(BigDecimal::of('1'), BigDecimal::of('0.02')),
            new ActTotalsLine(BigDecimal::of('1'), BigDecimal::of('0.02')),
        ]);

        self::assertSame('0.01', $totals->vat->toString());
    }

    public function testEmptyActSumsToZero(): void
    {
        $totals = (new ActTotalsCalculator())->calculate([]);

        self::assertSame(['0.00', '0.00', '0.00'], [$totals->sumWithoutVat->toString(), $totals->vat->toString(), $totals->total->toString()]);
    }
}
