<?php

declare(strict_types=1);

namespace App\Dto\Request\Act;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * The sum of one act line the engineer saw: the line is named by its estimate line and price, or by
 * its additional work.
 */
final class DraftTotalsLineDto
{
    public function __construct(
        #[Assert\Positive(message: 'Оберіть рядок кошторису.')]
        public readonly ?int $estimateLineId = null,
        #[Assert\NotBlank(message: 'Вкажіть ціну.')]
        #[Assert\Regex(pattern: '/^\d+\.\d{2,4}$/', message: 'Ціна має бути числом із двома–чотирма знаками після крапки.')]
        public readonly ?string $price = null,
        #[Assert\NotBlank(message: 'Надішліть суму, показану на формі.')]
        #[Assert\Regex(pattern: '/^\d+\.\d{2}$/', message: 'Сума має бути числом із двома знаками після крапки.')]
        public readonly ?string $sum = null,
        #[Assert\Positive(message: 'Невідома додаткова робота.')]
        public readonly ?int $additionalWorkId = null,
    ) {
    }
}
