<?php

declare(strict_types=1);

namespace App\Dto\Request\Message;

use App\Enum\MessageStatus;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Which messages to list: those received in the given upload, those with the given id from the chat
 * file, those in the given status; any of them together.
 */
final class MessageFilterDto
{
    public function __construct(
        #[Assert\Positive(message: 'Невідоме завантаження.')]
        public readonly ?int $upload = null,
        #[Assert\Length(max: 64, maxMessage: 'Невідоме повідомлення.')]
        public readonly ?string $message = null,
        #[Assert\Choice(callback: [MessageStatus::class, 'values'], message: 'Невідомий статус.')]
        public readonly ?string $status = null,
    ) {
    }
}
