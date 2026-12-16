<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Dto\Export\Parsing\ParsingPromptDto;
use App\Dto\Import\Parsing\ModelAnswerDto;
use App\Service\Parsing\Model\LanguageModel;

/**
 * The language model of the test environment: answers from a queue of raw texts or exceptions and
 * records every prompt it got. The state is static because the test client boots a new kernel for
 * every request.
 */
final class FakeLanguageModel implements LanguageModel
{
    private static bool $configured = true;

    /** @var list<string|\Throwable> */
    private static array $answers = [];

    /** @var list<ParsingPromptDto> */
    private static array $prompts = [];

    public static function reset(): void
    {
        self::$configured = true;
        self::$answers = [];
        self::$prompts = [];
    }

    public static function setConfigured(bool $configured): void
    {
        self::$configured = $configured;
    }

    public static function queue(string|\Throwable ...$answers): void
    {
        array_push(self::$answers, ...$answers);
    }

    public static function queueFixture(string $name): void
    {
        self::queue((string) file_get_contents(dirname(__DIR__) . '/Fixtures/llm/' . $name));
    }

    /**
     * @return list<ParsingPromptDto>
     */
    public static function prompts(): array
    {
        return self::$prompts;
    }

    public function isConfigured(): bool
    {
        return self::$configured;
    }

    public function name(): string
    {
        return 'fake';
    }

    public function complete(ParsingPromptDto $prompt): ModelAnswerDto
    {
        self::$prompts[] = $prompt;
        $answer = array_shift(self::$answers) ?? throw new \LogicException('The fake language model has no answer queued.');
        if ($answer instanceof \Throwable) {
            throw $answer;
        }

        return new ModelAnswerDto($answer, $answer, null, null);
    }
}
