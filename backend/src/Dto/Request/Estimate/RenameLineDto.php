<?php

declare(strict_types=1);

namespace App\Dto\Request\Estimate;

use Symfony\Component\Validator\Constraints as Assert;

final class RenameLineDto
{
    public function __construct(
        #[Assert\NotBlank(message: 'Вкажіть назву роботи.')]
        #[Assert\Length(max: 255, maxMessage: 'Назва може мати не більше 255 символів.')]
        public readonly ?string $name = null,
    ) {
    }
}
