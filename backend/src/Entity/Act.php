<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ActStatus;
use App\Repository\ActRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * An act of completed works: its number, the period in its header and its status. Its lines and
 * sums are derived from what it took from works.
 */
#[ORM\Entity(repositoryClass: ActRepository::class)]
#[ORM\Table(name: 'act')]
#[ORM\UniqueConstraint(name: 'act_number', columns: ['number'])]
class Act
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private int $number;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $periodFrom;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $periodTo;

    #[ORM\Column(length: 16, enumType: ActStatus::class)]
    private ActStatus $status = ActStatus::Draft;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        int $number,
        \DateTimeImmutable $periodFrom,
        \DateTimeImmutable $periodTo,
        \DateTimeImmutable $createdAt,
    ) {
        $this->number = $number;
        $this->periodFrom = $periodFrom;
        $this->periodTo = $periodTo;
        $this->createdAt = $createdAt;
    }

    public function changePeriod(\DateTimeImmutable $from, \DateTimeImmutable $to): void
    {
        $this->periodFrom = $from;
        $this->periodTo = $to;
    }

    public function send(): void
    {
        $this->status = ActStatus::Sent;
    }

    public function approve(): void
    {
        $this->status = ActStatus::Approved;
    }

    /**
     * Cancels the act; the volume it took stops counting as taken.
     */
    public function cancel(): void
    {
        $this->status = ActStatus::Cancelled;
    }

    public function getId(): int
    {
        return (int) $this->id;
    }

    public function getNumber(): int
    {
        return $this->number;
    }

    public function getStatus(): ActStatus
    {
        return $this->status;
    }

    public function getPeriodFrom(): \DateTimeImmutable
    {
        return $this->periodFrom;
    }

    public function getPeriodTo(): \DateTimeImmutable
    {
        return $this->periodTo;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
