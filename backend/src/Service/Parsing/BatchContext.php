<?php

declare(strict_types=1);

namespace App\Service\Parsing;

use App\Entity\ChatMessage;
use App\Entity\EstimateLine;

/**
 * What the answer for one batch is checked against: the messages of the batch, the estimate lines
 * by number, and every stored message that a link may name.
 */
final class BatchContext
{
    /** @var array<string, ChatMessage> */
    private array $batch = [];

    /** @var array<int, EstimateLine> */
    private array $lines = [];

    /**
     * @param list<ChatMessage>  $batch
     * @param list<EstimateLine> $lines
     * @param list<ChatMessage>  $storedMessages
     */
    public function __construct(array $batch, array $lines, private readonly array $storedMessages)
    {
        foreach ($batch as $message) {
            $this->batch[$message->getExternalId()] = $message;
        }
        foreach ($lines as $line) {
            $this->lines[$line->getNumber()] = $line;
        }
    }

    public function batchMessage(string $externalId): ?ChatMessage
    {
        return $this->batch[$externalId] ?? null;
    }

    public function line(?int $number): ?EstimateLine
    {
        return $number === null ? null : ($this->lines[$number] ?? null);
    }

    /**
     * A stored message named by a link, sent before the message that links to it; a message of the
     * same chat wins over one of another chat with the same id.
     */
    public function earlierMessage(?string $externalId, ChatMessage $linking): ?ChatMessage
    {
        if ($externalId === null) {
            return null;
        }

        $found = null;
        foreach ($this->storedMessages as $message) {
            if ($message->getExternalId() !== $externalId || $message->getSentAt() >= $linking->getSentAt()) {
                continue;
            }
            if ($message->getChat() === $linking->getChat()) {
                return $message;
            }
            $found ??= $message;
        }

        return $found;
    }
}
