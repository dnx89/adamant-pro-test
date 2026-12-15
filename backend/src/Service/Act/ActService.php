<?php

declare(strict_types=1);

namespace App\Service\Act;

use App\Dto\Request\Act\CreateActDto;
use App\Dto\Request\Act\DraftItemDto;
use App\Dto\Request\Act\DraftTotalsDto;
use App\Dto\Request\Act\SaveDraftDto;
use App\Dto\Result\Act\ActDetailsDto;
use App\Dto\Result\Act\ActDto;
use App\Dto\Result\Act\ActLineDto;
use App\Dto\Result\Act\ActTotalsLine;
use App\Dto\Result\Act\ActWorkDto;
use App\Entity\Act;
use App\Entity\ActWork;
use App\Entity\Work;
use App\Enum\ActStatus;
use App\Enum\WorkStatus;
use App\Exception\BusinessRuleViolation;
use App\Repository\ActRepository;
use App\Repository\ActWorkRepository;
use App\Repository\EstimateLineRepository;
use App\Repository\WorkRepository;
use App\ValueObject\Money;
use App\ValueObject\Quantity;
use Brick\Math\BigDecimal;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Acts of completed works. Creating an act locks the works in id order and only then reads what
 * other acts hold, so the same volume never gets into two acts; the act numbers are locked last.
 * Saving a draft locks the act first and then its works in the same order. A work enters an act at
 * its estimate line's current price, or at its own price for an additional work.
 */
final class ActService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ActRepository $acts,
        private readonly ActWorkRepository $actWorks,
        private readonly EstimateLineRepository $lines,
        private readonly WorkRepository $works,
        private readonly ClockInterface $clock,
        private readonly ActTotalsCalculator $totals,
    ) {
    }

    /**
     * All acts by number, with their sums.
     *
     * @return list<ActDto>
     */
    public function list(): array
    {
        return array_map(function (array $row): ActDto {
            $act = $row['act'];
            $totals = $this->totals->calculate($row['lines']);

            return new ActDto(
                (int) $act['id'],
                (int) $act['number'],
                (string) $act['period_from'],
                (string) $act['period_to'],
                (string) $act['status'],
                $totals->sumWithoutVat->toString(),
                $totals->vat->toString(),
                $totals->total->toString(),
            );
        }, $this->acts->findListRows());
    }

    /**
     * One act for its page: its lines with the works each takes from; null when there is no such act.
     */
    public function details(int $id): ?ActDetailsDto
    {
        $found = $this->acts->findDetailsRows($id);
        if ($found === null) {
            return null;
        }
        $act = $found['act'];

        $groups = [];
        foreach ($found['works'] as $row) {
            $key = $row['estimate_line_id'] !== null ? $row['estimate_line_id'] . '@' . $row['price'] : 'work ' . $row['work_id'];
            $groups[$key]['row'] ??= $row;
            $groups[$key]['quantity'] = ($groups[$key]['quantity'] ?? BigDecimal::zero())->plus((string) $row['quantity']);
            $groups[$key]['works'][] = new ActWorkDto(
                (int) $row['work_id'],
                (string) $row['quantity'],
                BigDecimal::of((string) $row['work_quantity'])->minus((string) $row['taken_by_others'])->toScale(2)->toString(),
                $row['comment'],
                (new \DateTimeImmutable((string) $row['performed_at']))->format(\DateTimeInterface::ATOM),
                $row['status'] === WorkStatus::Rejected->value,
            );
        }

        $lines = [];
        foreach ($groups as $group) {
            $row = $group['row'];
            $lines[] = new ActLineDto(
                $row['estimate_line_id'] !== null ? (int) $row['estimate_line_id'] : null,
                $row['number'] !== null ? (int) $row['number'] : null,
                (string) $row['name'],
                (string) $row['unit'],
                $group['quantity']->toScale(2)->toString(),
                (string) $row['price'],
                $group['works'],
            );
        }

        return new ActDetailsDto(
            (int) $act['id'],
            (int) $act['number'],
            (string) $act['period_from'],
            (string) $act['period_to'],
            (string) $act['status'],
            ActTotalsCalculator::VAT_RATE,
            $lines,
        );
    }

    /**
     * Creates a numbered draft taking the given quantity from each work; 0 takes nothing from it.
     */
    public function create(CreateActDto $input): int
    {
        return $this->entityManager->wrapInTransaction(function () use ($input): int {
            $works = $this->findAndLockWorks(array_map(static fn (DraftItemDto $item): int => (int) $item->workId, $input->items));
            $taken = $this->actWorks->takenByWorkIds(array_keys($works));

            $quantities = [];
            $refused = [];
            foreach ($input->items as $index => $item) {
                if (BigDecimal::of((string) $item->quantity)->isZero()) {
                    continue;
                }
                $work = $works[(int) $item->workId];
                try {
                    $quantities[$work->getId()] = BusinessRuleViolation::inField(
                        sprintf('items[%d].quantity', $index),
                        static fn (): Quantity => self::draftQuantity($work, (string) $item->quantity, $taken[$work->getId()]),
                    );
                } catch (BusinessRuleViolation $violation) {
                    $refused[] = $violation;
                }
            }
            if ($refused !== []) {
                throw BusinessRuleViolation::together($refused);
            }

            $act = new Act(
                $this->acts->nextNumber(),
                new \DateTimeImmutable((string) $input->periodFrom),
                new \DateTimeImmutable((string) $input->periodTo),
                $this->clock->now(),
            );
            $this->entityManager->persist($act);
            foreach ($quantities as $workId => $quantity) {
                $this->entityManager->persist(new ActWork($act, $works[$workId], $quantity, self::priceOf($works[$workId])));
            }
            $this->entityManager->flush();

            return $act->getId();
        });
    }

    /**
     * Saves the draft form: the period and what the act takes from each work, never more than is
     * free in a work outside this act. A work already in the act keeps its price, a work added takes
     * its current price, and a work left out or given 0 leaves the act. The draft is stored only when
     * the sums the engineer saw are the sums of the act being saved.
     */
    public function saveDraft(int $actId, SaveDraftDto $input): void
    {
        $this->entityManager->wrapInTransaction(function () use ($actId, $input): void {
            $act = $this->lockedAct($actId);
            if ($act->getStatus() !== ActStatus::Draft) {
                throw new BusinessRuleViolation('act_not_editable', ['number' => $act->getNumber(), 'status' => $act->getStatus()->value]);
            }

            $rows = [];
            foreach ($this->actWorks->findByAct($act) as $row) {
                $rows[$row->getWork()->getId()] = $row;
            }
            $itemIds = array_map(static fn (DraftItemDto $item): int => (int) $item->workId, $input->items);
            $works = $this->findAndLockWorks(array_values(array_unique([...$itemIds, ...array_keys($rows)])));
            $takenByOthers = $this->actWorks->takenByWorkIds(array_keys($works), $act->getId());

            $kept = [];
            $groups = [];
            $refused = [];
            foreach ($input->items as $index => $item) {
                if (BigDecimal::of((string) $item->quantity)->isZero()) {
                    continue;
                }
                $work = $works[(int) $item->workId];
                try {
                    $quantity = BusinessRuleViolation::inField(
                        sprintf('items[%d].quantity', $index),
                        static fn (): Quantity => self::draftQuantity($work, (string) $item->quantity, $takenByOthers[$work->getId()]),
                    );
                } catch (BusinessRuleViolation $violation) {
                    $refused[] = $violation;
                    continue;
                }

                $row = $rows[$work->getId()] ?? null;
                if ($row !== null) {
                    $row->changeQuantity($quantity);
                } else {
                    $row = new ActWork($act, $work, $quantity, self::priceOf($work));
                    $this->entityManager->persist($row);
                }
                $kept[$work->getId()] = true;

                // works of one estimate line at one price form one line of the act, as on the page
                $price = $row->getPrice()->value;
                $line = $work->getEstimateLine();
                $key = $line !== null ? self::lineKey($line->getId(), $price) : self::additionalKey($work->getId());
                if (array_key_exists($key, $groups)) {
                    $groups[$key] = new ActTotalsLine($groups[$key]->quantity->plus($quantity->value), $price);
                } else {
                    $groups[$key] = new ActTotalsLine($quantity->value, $price);
                }
            }
            if ($refused !== []) {
                throw BusinessRuleViolation::together($refused);
            }
            $this->assertTotalsMatch($groups, $input->totals ?? throw new \LogicException('The input was not validated.'));

            $act->changePeriod(new \DateTimeImmutable((string) $input->periodFrom), new \DateTimeImmutable((string) $input->periodTo));

            foreach ($rows as $workId => $row) {
                if (!isset($kept[$workId])) {
                    $this->entityManager->remove($row);
                }
            }
            $this->entityManager->flush();
        });
    }

    /**
     * Sends a draft to the customer; only the status changes.
     */
    public function send(int $actId): void
    {
        $this->entityManager->wrapInTransaction(function () use ($actId): void {
            $act = $this->lockedAct($actId);
            if ($act->getStatus() !== ActStatus::Draft) {
                throw new BusinessRuleViolation('act_not_editable', ['number' => $act->getNumber(), 'status' => $act->getStatus()->value]);
            }
            $act->send();
            $this->entityManager->flush();
        });
    }

    /**
     * Records that the customer approved a sent act; an approved act never changes again.
     */
    public function approve(int $actId): void
    {
        $this->entityManager->wrapInTransaction(function () use ($actId): void {
            $act = $this->lockedAct($actId);
            if ($act->getStatus() !== ActStatus::Sent) {
                throw new BusinessRuleViolation('act_not_sent', ['number' => $act->getNumber(), 'status' => $act->getStatus()->value]);
            }
            $act->approve();
            $this->entityManager->flush();
        });
    }

    /**
     * Cancels a draft or a sent act; its volume is free again once the status changes.
     */
    public function cancel(int $actId): void
    {
        $this->entityManager->wrapInTransaction(function () use ($actId): void {
            $act = $this->lockedAct($actId);
            if ($act->getStatus() !== ActStatus::Draft && $act->getStatus() !== ActStatus::Sent) {
                throw new BusinessRuleViolation('act_not_cancellable', ['number' => $act->getNumber(), 'status' => $act->getStatus()->value]);
            }
            $act->cancel();
            $this->entityManager->flush();
        });
    }

    private function lockedAct(int $actId): Act
    {
        return $this->acts->findForUpdate($actId)
            ?? throw new BusinessRuleViolation('act_not_found', ['actId' => $actId], status: 404);
    }

    /**
     * The quantity a draft takes from a work: the work is not rejected, the quantity suits its unit
     * and is not above what other acts left free.
     */
    private static function draftQuantity(Work $work, string $value, BigDecimal $takenByOthers): Quantity
    {
        if ($work->isRejected()) {
            throw new BusinessRuleViolation('work_rejected', ['workId' => $work->getId()]);
        }
        $quantity = Quantity::of($value, $work->getUnit());
        $free = $work->getQuantity()->value->minus($takenByOthers);
        if ($quantity->value->isGreaterThan($free)) {
            throw new BusinessRuleViolation('taken_above_free', [
                'workId' => $work->getId(),
                'free' => $free->toScale(2)->toString(),
                'unit' => $work->getUnit()->value,
            ]);
        }

        return $quantity;
    }

    /**
     * Compares the sums the engineer saw with the sums of the act being saved, to the kopiyka, and
     * refuses the save with every difference under the sum it concerns. A line of the page with no
     * line of the same estimate line at the same price had its price changed while the form was open.
     *
     * @param array<string, ActTotalsLine> $groups the lines of the act being saved, by line key
     */
    private function assertTotalsMatch(array $groups, DraftTotalsDto $shown): void
    {
        $totals = $this->totals->calculate(array_values($groups));
        $lineSums = array_combine(array_keys($groups), $totals->lineSums);

        $refused = [];
        foreach ($shown->lines as $index => $line) {
            $key = $line->additionalWorkId !== null
                ? self::additionalKey($line->additionalWorkId)
                : self::lineKey((int) $line->estimateLineId, BigDecimal::of((string) $line->price));
            $field = sprintf('totals.lines[%d].sum', $index);
            if (!isset($lineSums[$key])) {
                $refused[] = new BusinessRuleViolation('totals_price_changed', [], $field);
            } elseif (!$lineSums[$key]->isEqualTo((string) $line->sum)) {
                $refused[] = new BusinessRuleViolation('totals_sum_differs', ['sum' => $lineSums[$key]->toString()], $field);
            }
        }
        foreach (['sumWithoutVat' => $totals->sumWithoutVat, 'vat' => $totals->vat, 'total' => $totals->total] as $name => $sum) {
            if (!$sum->isEqualTo((string) $shown->{$name})) {
                $refused[] = new BusinessRuleViolation('totals_sum_differs', ['sum' => $sum->toString()], 'totals.' . $name);
            }
        }
        if ($refused !== []) {
            throw BusinessRuleViolation::together($refused);
        }
    }

    private static function lineKey(int $estimateLineId, BigDecimal $price): string
    {
        return $estimateLineId . '@' . $price->toScale(4)->toString();
    }

    private static function additionalKey(int $workId): string
    {
        return 'work ' . $workId;
    }

    /**
     * The price a work enters an act at: its estimate line's current price, or its own.
     */
    private static function priceOf(Work $work): Money
    {
        $subject = $work->getSubject();

        return $subject->line?->getPrice() ?? $subject->price ?? throw new \LogicException('An additional work has a price.');
    }

    /**
     * The works with the given ids, locked, with their estimate lines read; every id no work has goes
     * into one refusal.
     *
     * @param list<int> $ids
     * @return array<int, Work> by id
     */
    private function findAndLockWorks(array $ids): array
    {
        $works = $this->works->findAndLockByIds($ids);
        $missing = array_values(array_diff($ids, array_keys($works)));
        if ($missing !== []) {
            throw new BusinessRuleViolation('works_not_found', ['workIds' => $missing], status: 404);
        }

        // one query for the lines of all works, instead of one per line when a work's unit is first read
        $lineIds = [];
        foreach ($works as $work) {
            $line = $work->getEstimateLine();
            if ($line !== null) {
                $lineIds[$line->getId()] = $line->getId();
            }
        }
        if ($lineIds !== []) {
            $this->lines->findBy(['id' => array_values($lineIds)]);
        }

        return $works;
    }
}
