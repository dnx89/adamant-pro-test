<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Unit of an estimate line. Pieces and lines are counted in whole numbers, metres may have
 * fractions.
 */
enum Unit: string
{
    case Metre = 'м';
    case Piece = 'шт';
    case Line = 'лінія';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $unit): string => $unit->value, self::cases());
    }

    public function allowsFraction(): bool
    {
        return $this === self::Metre;
    }
}
