<?php

declare(strict_types=1);

namespace App\Dto\Request\Estimate;

use Symfony\Component\Validator\Constraints as Assert;

final class ChangePriceDto
{
    public function __construct(
        #[Assert\NotBlank(message: 'Вкажіть ціну.')]
        #[Assert\Regex(pattern: '/^-?\d+(\.\d+)?$/', message: 'Ціна має бути числом із крапкою.')]
        public readonly ?string $price = null,
    ) {
    }
}
