<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Enum\Unit;
use App\Exception\BusinessRuleViolation;
use App\ValueObject\Quantity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class QuantityTest extends TestCase
{
    public function testMetresMayHaveAFraction(): void
    {
        self::assertSame('35.50', Quantity::of('35.5', Unit::Metre)->toString());
    }

    /**
     * @return iterable<string, array{string, Unit, string}>
     */
    public static function refusedQuantities(): iterable
    {
        yield 'pieces are whole' => ['2.5', Unit::Piece, 'quantity_fraction_for_unit'];
        yield 'lines are whole' => ['1.5', Unit::Line, 'quantity_fraction_for_unit'];
        yield 'zero is not a quantity' => ['0', Unit::Metre, 'quantity_not_positive'];
        yield 'negative is not a quantity' => ['-3', Unit::Metre, 'quantity_not_positive'];
        yield 'metres have at most two decimals' => ['1.234', Unit::Metre, 'quantity_too_precise'];
        yield 'text is not a quantity' => ['багато', Unit::Metre, 'quantity_not_a_number'];
        yield 'above the limit' => ['1000000', Unit::Metre, 'quantity_too_large'];
    }

    #[DataProvider('refusedQuantities')]
    public function testRefusedQuantity(string $value, Unit $unit, string $code): void
    {
        try {
            Quantity::of($value, $unit);
            self::fail('The quantity was accepted.');
        } catch (BusinessRuleViolation $violation) {
            self::assertSame($code, $violation->errors()[0]['code']);
        }
    }

    public function testTheLimitItselfIsAccepted(): void
    {
        self::assertSame('999999.99', Quantity::of('999999.99', Unit::Metre)->toString());
    }

    public function testWholePiecesWrittenWithZeroDecimalsAreAccepted(): void
    {
        self::assertSame('3.00', Quantity::of('3.00', Unit::Piece)->toString());
    }
}
