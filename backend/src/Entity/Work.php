<?php

declare(strict_types=1);

namespace App\Entity;

use App\Dto\Result\Work\WorkSubjectDto;
use App\Enum\Unit;
use App\Enum\WorkStatus;
use App\Repository\WorkRepository;
use App\ValueObject\Money;
use App\ValueObject\Quantity;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Confirmed volume of an estimate line, or of an additional work that has no estimate line and
 * carries its own name, unit and price. It is added by the engineer or confirmed from a proposal, and
 * keeps the message it came from, when there is one, and the proposal; one proposal gives at most one
 * work. A rejected work stays with the status rejected, so that cancelled acts keep what they took
 * from it.
 */
#[ORM\Entity(repositoryClass: WorkRepository::class)]
#[ORM\Table(name: 'work')]
class Work
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true)]
    private ?EstimateLine $estimateLine = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $name = null;

    #[ORM\Column(length: 16, nullable: true, enumType: Unit::class)]
    private ?Unit $unit = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 4, nullable: true)]
    private ?string $price = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2)]
    private string $quantity;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $comment;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $performedAt;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true)]
    private ?ChatMessage $sourceMessage;

    #[ORM\OneToOne]
    #[ORM\JoinColumn(nullable: true, unique: true)]
    private ?Proposal $proposal;

    #[ORM\Column(length: 16, enumType: WorkStatus::class, options: ['default' => 'confirmed'])]
    private WorkStatus $status = WorkStatus::Confirmed;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $updatedAt;

    public function __construct(
        WorkSubjectDto $subject,
        Quantity $quantity,
        ?string $comment,
        \DateTimeImmutable $performedAt,
        \DateTimeImmutable $createdAt,
        ?ChatMessage $sourceMessage = null,
        ?Proposal $proposal = null,
    ) {
        $this->setSubject($subject);
        $this->quantity = $quantity->toString();
        $this->comment = $comment;
        $this->performedAt = $performedAt;
        $this->createdAt = $createdAt;
        $this->updatedAt = $createdAt;
        $this->sourceMessage = $sourceMessage;
        $this->proposal = $proposal;
    }

    public function getId(): int
    {
        return (int) $this->id;
    }

    /**
     * The estimate line of the work, or null for an additional work.
     */
    public function getEstimateLine(): ?EstimateLine
    {
        return $this->estimateLine;
    }

    /**
     * The estimate line of the work, or the name, unit and price of an additional work.
     */
    public function getSubject(): WorkSubjectDto
    {
        if ($this->estimateLine !== null) {
            return WorkSubjectDto::ofLine($this->estimateLine);
        }

        return new WorkSubjectDto(null, (string) $this->name, $this->unit ?? throw new \LogicException('An additional work has a unit.'), Money::price((string) $this->price));
    }

    public function isAdditional(): bool
    {
        return $this->estimateLine === null;
    }

    public function getUnit(): Unit
    {
        return $this->estimateLine?->getUnit() ?? $this->unit ?? throw new \LogicException('An additional work has a unit.');
    }

    public function getQuantity(): Quantity
    {
        return Quantity::of($this->quantity, $this->getUnit());
    }

    public function getComment(): ?string
    {
        return $this->comment;
    }

    public function getSourceMessage(): ?ChatMessage
    {
        return $this->sourceMessage;
    }

    /**
     * The proposal the work was confirmed from; null for a work added by hand.
     */
    public function getProposal(): ?Proposal
    {
        return $this->proposal;
    }

    public function getPerformedAt(): \DateTimeImmutable
    {
        return $this->performedAt;
    }

    public function getStatus(): WorkStatus
    {
        return $this->status;
    }

    public function isRejected(): bool
    {
        return $this->status === WorkStatus::Rejected;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * Sets the line, or the details of an additional work, the quantity the engineer settled on and
     * when the work was done; the checks against acts and the estimate are made by the caller under
     * the locks.
     */
    public function change(WorkSubjectDto $subject, Quantity $quantity, \DateTimeImmutable $performedAt, \DateTimeImmutable $at): void
    {
        $this->setSubject($subject);
        $this->quantity = $quantity->toString();
        $this->performedAt = $performedAt;
        $this->updatedAt = $at;
    }

    public function reject(\DateTimeImmutable $at): void
    {
        $this->status = WorkStatus::Rejected;
        $this->updatedAt = $at;
    }

    public function restore(\DateTimeImmutable $at): void
    {
        $this->status = WorkStatus::Confirmed;
        $this->updatedAt = $at;
    }

    private function setSubject(WorkSubjectDto $subject): void
    {
        $this->estimateLine = $subject->line;
        if ($subject->line !== null) {
            $this->name = null;
            $this->unit = null;
            $this->price = null;

            return;
        }
        $this->name = $subject->name;
        $this->unit = $subject->unit;
        $this->price = ($subject->price ?? throw new \LogicException('An additional work has a price.'))->toString();
    }
}
