<?php

declare(strict_types=1);

namespace App\Dto\Import\Message;

use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Validator\Constraints as Assert;

final class ForwardedFromDto
{
    #[Assert\NotBlank(message: 'немає поля forwarded_from.author')]
    public ?string $author = null;

    #[Assert\NotBlank(message: 'немає поля forwarded_from.sent_at')]
    #[Assert\DateTime(format: \DateTimeInterface::ATOM, message: 'forwarded_from.sent_at не у форматі дати з часовим поясом')]
    #[SerializedName('sent_at')]
    public ?string $sentAt = null;
}
