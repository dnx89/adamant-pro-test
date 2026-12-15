<?php

declare(strict_types=1);

namespace App\Dto\Request\Work;

use App\Enum\Unit;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The new line and quantity of a work, or for an additional work its new name, unit, price and
 * quantity.
 */
final class ChangeWorkDto
{
    public function __construct(
        #[Assert\Positive(message: 'Оберіть рядок кошторису.')]
        public readonly ?int $estimateLineId = null,
        #[Assert\NotBlank(message: 'Вкажіть кількість.')]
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
