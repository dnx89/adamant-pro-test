<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\Unit;
use App\Repository\EstimateLineRepository;
use App\ValueObject\Money;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A line of the estimate: a kind of work, its unit, how much the estimate provides for and the
 * current price per unit without VAT. A deleted line keeps its row and its number, marked with the
 * time it was deleted.
 */
#[ORM\Entity(repositoryClass: EstimateLineRepository::class)]
#[ORM\Table(name: 'estimate_line')]
#[ORM\UniqueConstraint(name: 'estimate_line_number', columns: ['number'])]
class EstimateLine
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private int $number;

    #[ORM\Column(length: 255)]
    private string $name;

    #[ORM\Column(length: 16, enumType: Unit::class)]
    private Unit $unit;

    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2)]
    private string $estimateQuantity;

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 4)]
    private string $price;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $deletedAt = null;

    public function __construct(
        int $number,
        string $name,
        Unit $unit,
        string $estimateQuantity,
        Money $price,
    ) {
        $this->number = $number;
        $this->name = $name;
        $this->unit = $unit;
        $this->estimateQuantity = $estimateQuantity;
        $this->price = $price->toString();
    }

    public function getId(): int
    {
        return (int) $this->id;
    }

    public function getNumber(): int
    {
        return $this->number;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getUnit(): Unit
    {
        return $this->unit;
    }

    public function getEstimateQuantity(): string
    {
        return $this->estimateQuantity;
    }

    public function getPrice(): Money
    {
        return Money::price($this->price);
    }

    public function changePrice(Money $price): void
    {
        $this->price = $price->toString();
    }

    public function rename(string $name): void
    {
        $this->name = $name;
    }

    public function delete(\DateTimeImmutable $at): void
    {
        $this->deletedAt = $at;
    }

    public function isDeleted(): bool
    {
        return $this->deletedAt !== null;
    }
}
