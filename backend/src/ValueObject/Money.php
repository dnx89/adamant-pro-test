<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Exception\BusinessRuleViolation;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;

/**
 * A price without VAT: above zero, at most four decimal places, within the limit.
 */
final class Money
{
    public const MAX_PRICE = '999999.9999';

    private function __construct(
        public readonly BigDecimal $value,
    ) {
    }

    public static function price(string $value): self
    {
        try {
            $decimal = BigDecimal::of(trim($value));
        } catch (MathException) {
            throw new BusinessRuleViolation('price_not_a_number', ['value' => $value]);
        }

        if (!$decimal->isPositive()) {
            throw new BusinessRuleViolation('price_not_positive', ['value' => $value]);
        }
        if ($decimal->strippedOfTrailingZeros()->getScale() > 4) {
            throw new BusinessRuleViolation('price_too_precise', ['value' => $value]);
        }
        if ($decimal->isGreaterThan(self::MAX_PRICE)) {
            throw new BusinessRuleViolation('price_too_large', ['value' => $value, 'max' => self::MAX_PRICE]);
        }

        return new self($decimal->toScale(4));
    }

    public function toString(): string
    {
        return $this->value->toString();
    }
}
