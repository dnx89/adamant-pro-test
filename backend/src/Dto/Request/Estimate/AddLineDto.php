<?php

declare(strict_types=1);

namespace App\Dto\Request\Estimate;

use App\Enum\Unit;
use Symfony\Component\Validator\Constraints as Assert;

final class AddLineDto
{
    public function __construct(
        #[Assert\NotBlank(message: 'Вкажіть назву роботи.')]
        #[Assert\Length(max: 255, maxMessage: 'Назва може мати не більше 255 символів.')]
        public readonly ?string $name = null,
        #[Assert\NotBlank(message: 'Оберіть одиницю.')]
        #[Assert\Choice(callback: [Unit::class, 'values'], message: 'Одиниця має бути однією з: м, шт, лінія.')]
        public readonly ?string $unit = null,
        #[Assert\NotBlank(message: 'Вкажіть кількість.')]
        #[Assert\Regex(pattern: '/^\d+(\.\d+)?$/', message: 'Кількість має бути числом із крапкою.')]
        public readonly ?string $estimateQuantity = null,
        #[Assert\NotBlank(message: 'Вкажіть ціну.')]
        #[Assert\Regex(pattern: '/^-?\d+(\.\d+)?$/', message: 'Ціна має бути числом із крапкою.')]
        public readonly ?string $price = null,
    ) {
    }
}
