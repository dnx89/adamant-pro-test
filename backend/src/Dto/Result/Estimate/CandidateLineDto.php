<?php

declare(strict_types=1);

namespace App\Dto\Result\Estimate;

/**
 * An estimate line a question names as possible.
 */
final class CandidateLineDto
{
    public function __construct(
        public readonly int $id,
        public readonly int $number,
        public readonly string $name,
        public readonly string $unit,
    ) {
    }
}
