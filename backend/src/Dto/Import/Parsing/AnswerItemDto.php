<?php

declare(strict_types=1);

namespace App\Dto\Import\Parsing;

use Symfony\Component\Serializer\Attribute\SerializedName;

/**
 * One item of the model's answer for a message, as the model wrote it, before any check.
 */
final class AnswerItemDto
{
    /**
     * @param list<int> $candidateLines
     */
    public function __construct(
        public readonly string $kind,
        #[SerializedName('estimate_line')]
        public readonly ?int $estimateLine = null,
        public readonly string|int|float|null $quantity = null,
        public readonly bool $approximate = false,
        public readonly ?string $description = null,
        #[SerializedName('candidate_lines')]
        public readonly array $candidateLines = [],
        public readonly ?UnconfirmedFactDto $unconfirmed = null,
        public readonly ?string $corrects = null,
        #[SerializedName('repeat_of')]
        public readonly ?string $repeatOf = null,
    ) {
    }

    /**
     * The quantity as a decimal string; null when the model gave none.
     */
    public function quantityString(): ?string
    {
        if ($this->quantity === null || $this->quantity === '') {
            return null;
        }
        if (is_float($this->quantity)) {
            return rtrim(rtrim(sprintf('%.6F', $this->quantity), '0'), '.');
        }

        return str_replace(',', '.', trim((string) $this->quantity));
    }
}
