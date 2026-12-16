<?php

declare(strict_types=1);

namespace App\Dto\Result\Upload;

/**
 * One row of the upload history.
 */
final class UploadDto
{
    /**
     * @param list<string> $conflictIds
     */
    public function __construct(
        public readonly int $id,
        public readonly string $uploadedAt,
        public readonly string $fileName,
        public readonly int $newCount,
        public readonly int $duplicateCount,
        public readonly int $conflictCount,
        public readonly array $conflictIds,
        public readonly ?string $rejectionReason,
        public readonly int $toParse,
    ) {
    }
}
