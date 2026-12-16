<?php

declare(strict_types=1);

namespace App\Dto\Request\Parsing;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * The run a parse call continues, as the first call of the run answered it, or nothing to start a
 * run; and the upload whose messages are parsed, or nothing for all messages.
 */
final class ParseDto
{
    public function __construct(
        #[Assert\Regex(pattern: '/^[0-9a-f]{32}$/', message: 'Невідомий запуск розбору.')]
        public readonly ?string $run = null,
        #[Assert\Positive(message: 'Невідоме завантаження.')]
        public readonly ?int $uploadId = null,
    ) {
    }
}
