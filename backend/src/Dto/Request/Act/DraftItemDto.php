<?php

declare(strict_types=1);

namespace App\Dto\Request\Act;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * How much an act draft takes from one work; 0 takes nothing from it.
 */
final class DraftItemDto
{
    public function __construct(
        #[Assert\NotNull(message: 'Невідома робота.')]
        #[Assert\Positive(message: 'Невідома робота.')]
        public readonly ?int $workId = null,
        #[Assert\NotBlank(message: 'Вкажіть кількість.')]
        #[Assert\Regex(pattern: '/^\d+(\.\d+)?$/', message: 'Кількість має бути числом із крапкою.')]
        public readonly ?string $quantity = null,
    ) {
    }
}
