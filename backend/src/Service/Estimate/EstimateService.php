<?php

declare(strict_types=1);

namespace App\Service\Estimate;

use App\Dto\Request\Estimate\AddLineDto;
use App\Dto\Request\Estimate\ChangePriceDto;
use App\Dto\Request\Estimate\RenameLineDto;
use App\Dto\Result\Estimate\EstimateLineDto;
use App\Entity\EstimateLine;
use App\Enum\Unit;
use App\Exception\BusinessRuleViolation;
use App\Repository\EstimateLineRepository;
use App\ValueObject\Money;
use App\ValueObject\Quantity;
use Doctrine\ORM\EntityManagerInterface;

/**
 * The estimate as the engineer sees it, and the engineer's changes of it: a new price of a line, a new
 * line, a new name of a line no act holds yet, and the deletion of a line without works.
 */
final class EstimateService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly EstimateLineRepository $lines,
    ) {
    }

    /**
     * @return list<EstimateLineDto>
     */
    public function lines(): array
    {
        return $this->lines->findEstimateDtoList();
    }

    public function changePrice(int $lineId, ChangePriceDto $input): void
    {
        $price = BusinessRuleViolation::inField('price', static fn (): Money => Money::price((string) $input->price));

        $this->entityManager->wrapInTransaction(function () use ($lineId, $price): void {
            $line = $this->lineForUpdate($lineId);
            $line->changePrice($price);
            $this->entityManager->flush();
        });
    }

    public function rename(int $lineId, RenameLineDto $input): void
    {
        $this->entityManager->wrapInTransaction(function () use ($lineId, $input): void {
            $line = $this->lineForUpdate($lineId);
            if ($this->lines->isInAnyAct($line)) {
                throw new BusinessRuleViolation('estimate_line_in_act', ['number' => $line->getNumber()], 'name');
            }
            $line->rename(trim((string) $input->name));
            $this->entityManager->flush();
        });
    }

    public function delete(int $lineId): void
    {
        $this->entityManager->wrapInTransaction(function () use ($lineId): void {
            $line = $this->lineForUpdate($lineId);
            if ($this->lines->hasWorks($line)) {
                throw new BusinessRuleViolation('estimate_line_has_works', ['number' => $line->getNumber()]);
            }
            $line->delete(new \DateTimeImmutable());
            $this->entityManager->flush();
        });
    }

    public function addLine(AddLineDto $input): int
    {
        $unit = Unit::from((string) $input->unit);
        $quantity = BusinessRuleViolation::inField('estimateQuantity', static fn (): Quantity => Quantity::of((string) $input->estimateQuantity, $unit));
        $price = BusinessRuleViolation::inField('price', static fn (): Money => Money::price((string) $input->price));

        return $this->entityManager->wrapInTransaction(function () use ($input, $unit, $quantity, $price): int {
            $line = new EstimateLine(
                $this->lines->nextNumber(),
                trim((string) $input->name),
                $unit,
                $quantity->toString(),
                $price,
            );
            $this->entityManager->persist($line);
            $this->entityManager->flush();

            return $line->getId();
        });
    }

    /**
     * The line locked for a change; a deleted line is refused as one that does not exist.
     */
    private function lineForUpdate(int $lineId): EstimateLine
    {
        $line = $this->lines->findForUpdate($lineId);
        if ($line === null || $line->isDeleted()) {
            throw new BusinessRuleViolation('estimate_line_not_found', ['estimateLineId' => $lineId], status: 404);
        }

        return $line;
    }
}
