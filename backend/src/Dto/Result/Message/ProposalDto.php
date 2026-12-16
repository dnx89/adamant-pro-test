<?php

declare(strict_types=1);

namespace App\Dto\Result\Message;

use App\Dto\Result\Estimate\CandidateLineDto;

/**
 * A proposal as the engineer reviews it, with links named by the external ids of messages, a mark
 * when its quantity is unusually large and the work confirmed from it. A correction also names the
 * work confirmed from the proposal it corrects, so the engineer can change that work.
 */
final class ProposalDto
{
    /**
     * @param list<CandidateLineDto> $candidateLines
     */
    public function __construct(
        public readonly int $id,
        public readonly string $kind,
        public readonly string $state,
        public readonly ?int $estimateLineId,
        public readonly ?int $estimateLineNumber,
        public readonly ?string $estimateLineName,
        public readonly ?string $unit,
        public readonly ?string $quantity,
        public readonly bool $approximate,
        public readonly ?string $description,
        public readonly array $candidateLines,
        public readonly ?string $unconfirmedNote,
        public readonly ?string $askingMessageExternalId,
        public readonly ?string $linkedMessageExternalId,
        public readonly ?string $correctedQuantity,
        public readonly ?string $correctingMessageExternalId,
        public readonly bool $unusualQuantity,
        public readonly ?int $workId,
        public readonly ?int $linkedMessageWorkId,
    ) {
    }
}
