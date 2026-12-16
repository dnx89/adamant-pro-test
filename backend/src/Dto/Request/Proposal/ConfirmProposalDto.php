<?php

declare(strict_types=1);

namespace App\Dto\Request\Proposal;

use App\Enum\Unit;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * What the engineer changes when confirming a proposal; empty fields keep the proposal's estimate
 * line and quantity. Name, unit and price confirm it as an additional work. The excess, when given,
 * confirms a result above the estimate quantity.
 */
final class ConfirmProposalDto
{
    public function __construct(
        #[Assert\Positive(message: 'Оберіть рядок кошторису.')]
        public readonly ?int $estimateLineId = null,
        #[Assert\Regex(pattern: '/^\d+(\.\d+)?$/', message: 'Кількість має бути числом із крапкою.')]
        public readonly ?string $quantity = null,
        #[Assert\Regex(pattern: '/^\d+(\.\d+)?$/', message: 'Перевищення має бути числом із крапкою.')]
        public readonly ?string $overEstimateConfirmed = null,
        #[Assert\Length(max: 255, maxMessage: 'Назва може мати не більше 255 символів.')]
        public readonly ?string $name = null,
        #[Assert\Choice(callback: [Unit::class, 'values'], message: 'Одиниця має бути однією з: м, шт, лінія.')]
        public readonly ?string $unit = null,
        #[Assert\Regex(pattern: '/^-?\d+(\.\d+)?$/', message: 'Ціна має бути числом із крапкою.')]
        public readonly ?string $price = null,
    ) {
    }
}
