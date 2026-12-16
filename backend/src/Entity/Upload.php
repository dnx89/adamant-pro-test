<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\UploadRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * One upload of a message file: when, which file, and either how its messages compared with the
 * stored ones or why the whole file was rejected.
 */
#[ORM\Entity(repositoryClass: UploadRepository::class)]
#[ORM\Table(name: 'upload')]
class Upload
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $uploadedAt;

    #[ORM\Column(length: 255)]
    private string $fileName;

    #[ORM\Column]
    private int $newCount = 0;

    #[ORM\Column]
    private int $duplicateCount = 0;

    #[ORM\Column]
    private int $conflictCount = 0;

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $conflictIds = [];

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $rejectionReason = null;

    public function __construct(\DateTimeImmutable $uploadedAt, string $fileName)
    {
        $this->uploadedAt = $uploadedAt;
        $this->fileName = $fileName;
    }

    /**
     * @param list<string> $conflictIds
     */
    public function accept(int $newCount, int $duplicateCount, array $conflictIds): void
    {
        $this->newCount = $newCount;
        $this->duplicateCount = $duplicateCount;
        $this->conflictCount = count($conflictIds);
        $this->conflictIds = $conflictIds;
    }

    public function reject(string $reason): void
    {
        $this->rejectionReason = $reason;
    }

    public function getId(): int
    {
        return (int) $this->id;
    }

    public function getUploadedAt(): \DateTimeImmutable
    {
        return $this->uploadedAt;
    }

    public function getFileName(): string
    {
        return $this->fileName;
    }

    public function getNewCount(): int
    {
        return $this->newCount;
    }

    public function getDuplicateCount(): int
    {
        return $this->duplicateCount;
    }

    public function getConflictCount(): int
    {
        return $this->conflictCount;
    }

    /**
     * @return list<string>
     */
    public function getConflictIds(): array
    {
        return $this->conflictIds;
    }

    public function getRejectionReason(): ?string
    {
        return $this->rejectionReason;
    }
}
