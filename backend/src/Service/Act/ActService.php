<?php

declare(strict_types=1);

namespace App\Service\Act;

use App\Dto\Request\Act\CreateActDto;
use App\Dto\Request\Act\DraftItemDto;
use App\Dto\Result\Act\ActDetailsDto;
use App\Dto\Result\Act\ActDto;
use App\Dto\Result\Act\ActLineDto;
use App\Dto\Result\Act\ActTotalsLine;
use App\Dto\Result\Act\ActWorkDto;
use App\Entity\Act;
use App\Entity\ActWork;
use App\Entity\Work;
use App\Enum\WorkStatus;
use App\Exception\BusinessRuleViolation;
use App\Repository\ActRepository;
use App\Repository\ActWorkRepository;
use App\Repository\WorkRepository;
use App\ValueObject\Money;
use App\ValueObject\Quantity;
use Brick\Math\BigDecimal;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Acts of completed works. Creating an act locks the works in id order and only then reads what
 * other acts hold, so the same volume never gets into two acts; the act numbers are locked last. A
 * work enters an act at its estimate line's current price, or at its own price for an additional
 * work.
 */
final class ActService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ActRepository $acts,
        private readonly ActWorkRepository $actWorks,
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
     * One act for its page: its lines with the works each takes from, and its sums; null when there
     * is no such act.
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
                $row['comment'],
                (new \DateTimeImmutable((string) $row['performed_at']))->format(\DateTimeInterface::ATOM),
                $row['status'] === WorkStatus::Rejected->value,
            );
        }
        $groups = array_values($groups);

        $totals = $this->totals->calculate(array_map(
            static fn (array $group): ActTotalsLine => new ActTotalsLine($group['quantity'], BigDecimal::of((string) $group['row']['price'])),
            $groups,
        ));

        $lines = [];
        foreach ($groups as $index => $group) {
            $row = $group['row'];
            $lines[] = new ActLineDto(
                $row['estimate_line_id'] !== null ? (int) $row['estimate_line_id'] : null,
                $row['number'] !== null ? (int) $row['number'] : null,
                (string) $row['name'],
                (string) $row['unit'],
                $group['quantity']->toScale(2)->toString(),
                (string) $row['price'],
                $totals->lineSums[$index]->toString(),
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
            $totals->sumWithoutVat->toString(),
            $totals->vat->toString(),
            $totals->total->toString(),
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
     * The price a work enters an act at: its estimate line's current price, or its own.
     */
    private static function priceOf(Work $work): Money
    {
        $subject = $work->getSubject();

        return $subject->line?->getPrice() ?? $subject->price ?? throw new \LogicException('An additional work has a price.');
    }

    /**
     * The works with the given ids, locked; every id no work has goes into one refusal.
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

        return $works;
    }
}
