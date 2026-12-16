<?php

declare(strict_types=1);

namespace App\Dto\Result\Parsing;

/**
 * What one parse call did: how many batches it sent, how many messages it parsed and failed, how
 * many still wait in this run, and the run's id.
 */
final class ParsingSummaryDto
{
    public function __construct(
        public readonly int $batches,
        public readonly int $parsed,
        public readonly int $failed,
        public readonly int $remaining,
        public readonly string $run,
    ) {
    }
}
