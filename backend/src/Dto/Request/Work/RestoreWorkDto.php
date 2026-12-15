<?php

declare(strict_types=1);

namespace App\Dto\Request\Work;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * The excess the engineer confirms when bringing a rejected work back raises its line above the
 * estimate.
 */
final class RestoreWorkDto
{
    public function __construct(
        #[Assert\Regex(pattern: '/^\d+(\.\d+)?$/', message: 'Перевищення має бути числом із крапкою.')]
        public readonly ?string $overEstimateConfirmed = null,
    ) {
    }
}
