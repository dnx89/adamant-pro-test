<?php

declare(strict_types=1);

namespace App\Dto\Request\Act;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * The sums the engineer saw on the draft form when saving it; the draft is stored only when the
 * server computes the same.
 */
final class DraftTotalsDto
{
    /**
     * @param list<DraftTotalsLineDto> $lines
     */
    public function __construct(
        #[Assert\Valid]
        public readonly array $lines = [],
        #[Assert\NotBlank(message: 'Надішліть суму, показану на формі.')]
        #[Assert\Regex(pattern: '/^\d+\.\d{2}$/', message: 'Сума має бути числом із двома знаками після крапки.')]
        public readonly ?string $sumWithoutVat = null,
        #[Assert\NotBlank(message: 'Надішліть суму, показану на формі.')]
        #[Assert\Regex(pattern: '/^\d+\.\d{2}$/', message: 'Сума має бути числом із двома знаками після крапки.')]
        public readonly ?string $vat = null,
        #[Assert\NotBlank(message: 'Надішліть суму, показану на формі.')]
        #[Assert\Regex(pattern: '/^\d+\.\d{2}$/', message: 'Сума має бути числом із двома знаками після крапки.')]
        public readonly ?string $total = null,
    ) {
    }
}
