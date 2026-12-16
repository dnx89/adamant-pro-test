<?php

declare(strict_types=1);

namespace App\Dto\Import\Parsing;

use Symfony\Component\Serializer\Attribute\SerializedName;

final class MessageAnswerDto
{
    /**
     * @param list<AnswerItemDto> $items
     */
    public function __construct(
        #[SerializedName('message_id')]
        public readonly string $messageId,
        #[SerializedName('no_work')]
        public readonly bool $noWork = false,
        public readonly array $items = [],
    ) {
    }
}
