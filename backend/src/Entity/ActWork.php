<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ActWorkRepository;
use App\ValueObject\Money;
use App\ValueObject\Quantity;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * How much an act took from one work, and the price per unit copied when the work entered the act.
 */
#[ORM\Entity(repositoryClass: ActWorkRepository::class)]
#[ORM\Table(name: 'act_work')]
#[ORM\UniqueConstraint(name: 'act_work_act_work', columns: ['act_id', 'work_id'])]
class ActWork
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Act $act;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Work $work;

    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2)]
    private string $quantity;

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 4)]
    private string $price;

    public function __construct(Act $act, Work $work, Quantity $quantity, Money $price)
    {
        $this->act = $act;
        $this->work = $work;
        $this->quantity = $quantity->toString();
        $this->price = $price->toString();
    }

    public function getId(): int
    {
        return (int) $this->id;
    }

    public function getAct(): Act
    {
        return $this->act;
    }

    public function getWork(): Work
    {
        return $this->work;
    }

    public function getQuantity(): Quantity
    {
        return Quantity::of($this->quantity, $this->work->getUnit());
    }

    public function getPrice(): Money
    {
        return Money::price($this->price);
    }

    public function changeQuantity(Quantity $quantity): void
    {
        $this->quantity = $quantity->toString();
    }
}
