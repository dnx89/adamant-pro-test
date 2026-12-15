<?php

declare(strict_types=1);

namespace App\Dto\Import\Message;

use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * One message of an uploaded file, in the format of povidomlennya.json.
 */
final class MessageFileItemDto
{
    #[Assert\NotBlank(message: 'немає поля id')]
    public ?string $id = null;

    #[Assert\NotBlank(message: 'немає поля chat')]
    public ?string $chat = null;

    #[Assert\NotBlank(message: 'немає поля sent_at')]
    #[Assert\DateTime(format: \DateTimeInterface::ATOM, message: 'sent_at не у форматі дати з часовим поясом')]
    #[SerializedName('sent_at')]
    public ?string $sentAt = null;

    #[Assert\NotBlank(message: 'немає поля author')]
    public ?string $author = null;

    #[Assert\NotNull(message: 'немає поля text')]
    public ?string $text = null;

    #[Assert\Valid]
    #[SerializedName('forwarded_from')]
    public ?ForwardedFromDto $forwardedFrom = null;

    /** @var list<string>|null */
    #[Assert\All([new Assert\Type('string', message: 'attachments має бути списком рядків')])]
    public ?array $attachments = null;
}
