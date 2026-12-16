<?php

declare(strict_types=1);

namespace App\Dto\Import\Parsing;

final class ParsedAnswerDto
{
    /**
     * @param list<MessageAnswerDto> $messages
     */
    public function __construct(
        public readonly array $messages,
    ) {
    }
}
