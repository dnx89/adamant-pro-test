<?php

declare(strict_types=1);

namespace App\Dto\Import\Parsing;

/**
 * What the language model returned for one prompt: the text of its answer, the whole response as
 * received, and the tokens it counted. Output tokens include the tokens of the model's thoughts,
 * which are paid as output.
 */
final class ModelAnswerDto
{
    public function __construct(
        public readonly string $text,
        public readonly string $rawResponse,
        public readonly ?int $inputTokens,
        public readonly ?int $outputTokens,
    ) {
    }
}
