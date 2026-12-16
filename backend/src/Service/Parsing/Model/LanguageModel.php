<?php

declare(strict_types=1);

namespace App\Service\Parsing\Model;

use App\Dto\Export\Parsing\ParsingPromptDto;
use App\Dto\Import\Parsing\ModelAnswerDto;
use App\Exception\LanguageModelUnavailable;

/**
 * The language model that turns chat messages into proposals. It returns the raw text of its
 * answer with the tokens it took; nothing in the text is trusted before the answer checks.
 */
interface LanguageModel
{
    public function isConfigured(): bool;

    /** The model's id as its API names it. */
    public function name(): string;

    /**
     * @throws LanguageModelUnavailable when no answer could be obtained
     */
    public function complete(ParsingPromptDto $prompt): ModelAnswerDto;
}
