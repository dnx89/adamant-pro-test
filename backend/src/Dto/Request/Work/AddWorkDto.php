<?php

declare(strict_types=1);

namespace App\Dto\Request\Work;

use App\Enum\Unit;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A work the engineer adds: an estimate line, or the name, unit and price of an additional work,
 * when it was done, with the offset of the engineer's time zone, and the message it was added from,
 * when there is one.
 */
final class AddWorkDto
{
    public function __construct(
        #[Assert\Positive(message: 'Оберіть рядок кошторису.')]
        public readonly ?int $estimateLineId = null,
        #[Assert\NotBlank(message: 'Вкажіть кількість.')]
        #[Assert\Regex(pattern: '/^\d+(\.\d+)?$/', message: 'Кількість має бути числом із крапкою.')]
        public readonly ?string $quantity = null,
        public readonly ?string $comment = null,
        #[Assert\NotBlank(message: 'Вкажіть дату й час роботи.')]
        #[Assert\DateTime(format: \DateTimeInterface::ATOM, message: 'Дата й час мають бути у форматі РРРР-ММ-ДДTгг:хх:сс+гг:хх.')]
        public readonly ?string $performedAt = null,
        #[Assert\Regex(pattern: '/^\d+(\.\d+)?$/', message: 'Перевищення має бути числом із крапкою.')]
        public readonly ?string $overEstimateConfirmed = null,
        #[Assert\Length(max: 255, maxMessage: 'Назва може мати не більше 255 символів.')]
        public readonly ?string $name = null,
        #[Assert\Choice(callback: [Unit::class, 'values'], message: 'Одиниця має бути однією з: м, шт, лінія.')]
        public readonly ?string $unit = null,
        #[Assert\Regex(pattern: '/^-?\d+(\.\d+)?$/', message: 'Ціна має бути числом із крапкою.')]
        public readonly ?string $price = null,
        #[Assert\Positive(message: 'Невідоме повідомлення.')]
        public readonly ?int $sourceMessageId = null,
    ) {
    }
}
