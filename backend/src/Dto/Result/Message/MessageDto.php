<?php

declare(strict_types=1);

namespace App\Dto\Result\Message;

/**
 * A stored message as the list shows it.
 */
final class MessageDto
{
    /**
     * @param list<string> $attachments
     * @param string $status a MessageStatus value
     */
    public function __construct(
        public readonly int $id,
        public readonly string $chat,
        public readonly string $externalId,
        public readonly string $sentAt,
        public readonly string $author,
        public readonly ?string $authorName,
        public readonly ?string $authorRole,
        public readonly string $text,
        public readonly ?string $forwardedFromAuthor,
        public readonly ?string $forwardedFromSentAt,
        public readonly ?string $forwardOfExternalId,
        public readonly array $attachments,
        public readonly int $uploadId,
        public readonly string $uploadedAt,
        public readonly string $uploadFileName,
        public readonly string $status,
    ) {
    }
}
