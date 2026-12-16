<?php

declare(strict_types=1);

namespace App\Dto\Export\Parsing;

/**
 * One request to the language model: the instruction, the data as JSON, and the JSON Schema the
 * answer must follow.
 */
final class ParsingPromptDto
{
    /**
     * @param array<string, mixed> $responseSchema
     */
    public function __construct(
        public readonly string $systemInstruction,
        public readonly string $payload,
        public readonly array $responseSchema,
    ) {
    }

    /**
     * External ids of the messages the model has to answer for.
     *
     * @return list<string>
     */
    public function batchMessageIds(): array
    {
        $payload = json_decode($this->payload, true, 512, JSON_THROW_ON_ERROR);

        return array_column($payload['messages'], 'id');
    }
}
