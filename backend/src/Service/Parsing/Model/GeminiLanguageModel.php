<?php

declare(strict_types=1);

namespace App\Service\Parsing\Model;

use App\Dto\Export\Parsing\ParsingPromptDto;
use App\Dto\Import\Parsing\ModelAnswerDto;
use App\Enum\UnavailableReason;
use App\Exception\LanguageModelUnavailable;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\DecodingExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TimeoutExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The language model on the Gemini API (generateContent with a JSON response schema). The key goes
 * only into the request header, never into an exception.
 */
final class GeminiLanguageModel implements LanguageModel
{
    private const ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent';
    private const TIMEOUT_SECONDS = 50;

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        #[Autowire('%env(GEMINI_API_KEY)%')]
        private readonly string $apiKey,
        #[Autowire('%env(GEMINI_MODEL)%')]
        private readonly string $model,
    ) {
    }

    public function isConfigured(): bool
    {
        return trim($this->apiKey) !== '';
    }

    public function name(): string
    {
        return $this->model;
    }

    public function complete(ParsingPromptDto $prompt): ModelAnswerDto
    {
        try {
            $response = $this->httpClient->request('POST', sprintf(self::ENDPOINT, rawurlencode($this->model)), [
                'headers' => ['x-goog-api-key' => $this->apiKey],
                'json' => [
                    'systemInstruction' => ['parts' => [['text' => $prompt->systemInstruction]]],
                    'contents' => [['role' => 'user', 'parts' => [['text' => $prompt->payload]]]],
                    'generationConfig' => [
                        'temperature' => 0,
                        'responseMimeType' => 'application/json',
                        'responseJsonSchema' => $prompt->responseSchema,
                    ],
                ],
                'timeout' => self::TIMEOUT_SECONDS,
                'max_duration' => self::TIMEOUT_SECONDS,
            ]);
            $status = $response->getStatusCode();
            if ($status === 429) {
                throw new LanguageModelUnavailable(UnavailableReason::LimitReached, $status);
            }
            if ($status >= 400) {
                throw new LanguageModelUnavailable(UnavailableReason::Refused, $status);
            }
            $rawResponse = $response->getContent(false);
            $body = $response->toArray(false);
        } catch (TimeoutExceptionInterface $exception) {
            throw new LanguageModelUnavailable(UnavailableReason::Timeout, null, $exception);
        } catch (TransportExceptionInterface $exception) {
            throw new LanguageModelUnavailable(
                str_contains(strtolower($exception->getMessage()), 'timeout') ? UnavailableReason::Timeout : UnavailableReason::NoAnswer,
                null,
            );
        } catch (\JsonException|DecodingExceptionInterface) {
            throw new LanguageModelUnavailable(UnavailableReason::NoAnswer);
        }

        $usage = $body['usageMetadata'] ?? [];
        $output = isset($usage['candidatesTokenCount']) || isset($usage['thoughtsTokenCount'])
            ? (int) ($usage['candidatesTokenCount'] ?? 0) + (int) ($usage['thoughtsTokenCount'] ?? 0)
            : null;

        return new ModelAnswerDto(
            self::answerText($body),
            $rawResponse,
            isset($usage['promptTokenCount']) ? (int) $usage['promptTokenCount'] : null,
            $output,
        );
    }

    /**
     * The text parts of the first candidate, thoughts left out. An answer cut off by the token limit
     * is returned as it is; the answer checks refuse it.
     *
     * @param array<string, mixed> $body
     */
    private static function answerText(array $body): string
    {
        $parts = $body['candidates'][0]['content']['parts'] ?? null;
        if (!is_array($parts)) {
            throw new LanguageModelUnavailable(UnavailableReason::NoAnswer);
        }

        $text = '';
        foreach ($parts as $part) {
            if (is_array($part) && !($part['thought'] ?? false) && isset($part['text']) && is_string($part['text'])) {
                $text .= $part['text'];
            }
        }

        return $text;
    }
}
