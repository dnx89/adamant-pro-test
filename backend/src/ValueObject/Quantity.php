<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Enum\Unit;
use App\Exception\BusinessRuleViolation;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;

/**
 * A quantity of work in the unit of its estimate line: above zero, at most two decimal places,
 * whole for every unit but metres, and within the limit.
 */
final class Quantity
{
    public const MAX = '999999.99';

    /** Above this a quantity the model proposed is marked for the engineer to check. */
    public const UNUSUALLY_LARGE = '200000';

    private function __construct(
        public readonly BigDecimal $value,
        public readonly Unit $unit,
    ) {
    }

    public static function of(string $value, Unit $unit): self
    {
        try {
            $decimal = BigDecimal::of(trim($value));
        } catch (MathException) {
            throw new BusinessRuleViolation('quantity_not_a_number', ['value' => $value]);
        }

        if (!$decimal->isPositive()) {
            throw new BusinessRuleViolation('quantity_not_positive', ['value' => $value]);
        }
        $decimalPlaces = $decimal->strippedOfTrailingZeros()->getScale();
        if ($decimalPlaces > 0 && !$unit->allowsFraction()) {
            throw new BusinessRuleViolation('quantity_fraction_for_unit', ['value' => $value, 'unit' => $unit->value]);
        }
        if ($decimalPlaces > 2) {
            throw new BusinessRuleViolation('quantity_too_precise', ['value' => $value]);
        }
        if ($decimal->isGreaterThan(self::MAX)) {
            throw new BusinessRuleViolation('quantity_too_large', ['value' => $value, 'max' => self::MAX]);
        }

        return new self($decimal->toScale(2), $unit);
    }

    public function toString(): string
    {
        return $this->value->toString();
    }
}
