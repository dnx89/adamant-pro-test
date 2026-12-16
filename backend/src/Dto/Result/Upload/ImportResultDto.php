<?php

declare(strict_types=1);

namespace App\Dto\Result\Upload;

/**
 * What an accepted upload did: how its messages compared with the stored ones.
 */
final class ImportResultDto
{
    /**
     * @param list<string> $conflictIds
     */
    public function __construct(
        public readonly int $uploadId,
        public readonly string $fileName,
        public readonly \DateTimeImmutable $uploadedAt,
        public readonly int $newCount,
        public readonly int $duplicateCount,
        public readonly array $conflictIds,
    ) {
    }
}
