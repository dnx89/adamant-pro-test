<?php

declare(strict_types=1);

namespace App\Exception;

use App\Enum\UnavailableReason;

/**
 * The request to the language model gave no answer. The message never contains the API key.
 */
final class LanguageModelUnavailable extends \RuntimeException
{
    public function __construct(
        public readonly UnavailableReason $reason,
        public readonly ?int $httpStatus = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($reason->value . ($httpStatus !== null ? ' ' . $httpStatus : ''), 0, $previous);
    }

    /**
     * Why the messages of the batch were not parsed, as the engineer reads it.
     */
    public function failureReason(): string
    {
        return match ($this->reason) {
            UnavailableReason::LimitReached => 'перевищено ліміт запитів до мовної моделі',
            UnavailableReason::NoAnswer => 'мовна модель не відповіла',
            UnavailableReason::Timeout => 'час очікування відповіді вичерпано',
            UnavailableReason::Refused => sprintf('мовна модель відмовила: HTTP %d', (int) $this->httpStatus),
        };
    }
}
