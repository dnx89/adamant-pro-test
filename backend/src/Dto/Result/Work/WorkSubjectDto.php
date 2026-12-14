<?php

declare(strict_types=1);

namespace App\Dto\Result\Work;

use App\Entity\EstimateLine;
use App\Enum\Unit;
use App\ValueObject\Money;

/**
 * What a work is: an estimate line, or an additional work with no line and its own name, unit and
 * price. A work on an estimate line has no price of its own: the act takes the line's price.
 */
final class WorkSubjectDto
{
    public function __construct(
        public readonly ?EstimateLine $line,
        public readonly string $name,
        public readonly Unit $unit,
        public readonly ?Money $price,
    ) {
    }

    public static function ofLine(EstimateLine $line): self
    {
        return new self($line, $line->getName(), $line->getUnit(), null);
    }

    public function isAdditional(): bool
    {
        return $this->line === null;
    }
}
