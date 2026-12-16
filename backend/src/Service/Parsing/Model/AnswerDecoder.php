<?php

declare(strict_types=1);

namespace App\Service\Parsing\Model;

use App\Dto\Import\Parsing\ParsedAnswerDto;
use App\Exception\UnreadableAnswer;
use Symfony\Component\Serializer\Exception\ExceptionInterface as SerializerException;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;

/**
 * Reads the raw text of the model's answer into answer DTOs, accepting one surrounding Markdown
 * code fence.
 */
final class AnswerDecoder
{
    public function __construct(
        private readonly DenormalizerInterface $denormalizer,
    ) {
    }

    /**
     * @throws UnreadableAnswer
     */
    public function decode(string $raw): ParsedAnswerDto
    {
        $text = trim($raw);
        if (preg_match('/^```(?:json)?\s*(.*?)\s*```$/s', $text, $matches) === 1) {
            $text = $matches[1];
        }

        try {
            $data = json_decode($text, true, 64, JSON_THROW_ON_ERROR);
            if (!is_array($data) || !isset($data['messages']) || !is_array($data['messages'])) {
                throw new UnreadableAnswer(UnreadableAnswer::REASON);
            }

            return $this->denormalizer->denormalize($data, ParsedAnswerDto::class);
        } catch (\JsonException|SerializerException|\TypeError $exception) {
            throw new UnreadableAnswer(UnreadableAnswer::REASON, 0, $exception);
        }
    }
}
