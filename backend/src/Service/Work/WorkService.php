<?php

declare(strict_types=1);

namespace App\Service\Work;

use App\Dto\Request\Work\ChangeWorkDto;
use App\Dto\Request\Work\RestoreWorkDto;
use App\Dto\Request\Work\AddWorkDto;
use App\Dto\Result\Work\SelectableWorkDto;
use App\Dto\Result\Work\WorkDto;
use App\Dto\Result\Work\WorkSubjectDto;
use App\Entity\ChatMessage;
use App\Entity\EstimateLine;
use App\Entity\Proposal;
use App\Entity\Work;
use App\Enum\Unit;
use App\Exception\BusinessRuleViolation;
use App\Repository\ActWorkRepository;
use App\Repository\ChatMessageRepository;
use App\Repository\EstimateLineRepository;
use App\Repository\WorkRepository;
use App\ValueObject\Money;
use App\ValueObject\Quantity;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Works the engineer adds, by hand or from a proposal, changes, rejects or brings back; a rejected
 * work is kept and marked.
 * Each change runs in one transaction, locks the estimate line it adds quantity to before the work,
 * and raises a line above the estimate only with the excess confirmed. A work that acts holding
 * volume took from keeps its estimate line, name and unit, is not rejected and does not go below
 * what they took.
 */
final class WorkService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly EstimateLineRepository $lines,
        private readonly WorkRepository $works,
        private readonly ActWorkRepository $actWorks,
        private readonly ChatMessageRepository $messages,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @return list<WorkDto>
     */
    public function list(): array
    {
        return $this->works->findDtoList();
    }

    /**
     * Works that can still be added to an act, with the price each would enter it at.
     *
     * @return list<SelectableWorkDto>
     */
    public function listSelectable(): array
    {
        return $this->works->findSelectableDtoList();
    }

    public function addWork(AddWorkDto $input): int
    {
        return $this->entityManager->wrapInTransaction(function () use ($input): int {
            $subject = $this->subjectOf($input->estimateLineId, $input->name, $input->unit, $input->price)
                ?? throw new BusinessRuleViolation('estimate_line_required', [], 'estimateLineId');
            $sourceMessage = null;
            if ($input->sourceMessageId !== null) {
                $sourceMessage = $this->messages->find($input->sourceMessageId)
                    ?? throw new BusinessRuleViolation('message_not_found', ['messageId' => $input->sourceMessageId], 'sourceMessageId', 404);
            }

            if ($subject->line !== null) {
                $this->lines->lockAll([$subject->line]);
            }
            $comment = trim((string) $input->comment);
            $work = $this->create($subject, (string) $input->quantity, $input->overEstimateConfirmed, $comment === '' ? null : $comment, new \DateTimeImmutable((string) $input->performedAt), $sourceMessage);

            return $work->getId();
        });
    }

    /**
     * Stores a new work, raising its estimate line above the estimate only with the excess confirmed.
     * Called in the caller's transaction, after the estimate line of the work is locked.
     */
    public function create(
        WorkSubjectDto $subject,
        string $quantity,
        ?string $overEstimateConfirmed,
        ?string $comment,
        \DateTimeImmutable $performedAt,
        ?ChatMessage $sourceMessage,
        ?Proposal $proposal = null,
    ): Work {
        $checked = BusinessRuleViolation::inField('quantity', static fn (): Quantity => Quantity::of($quantity, $subject->unit));
        if ($subject->line !== null) {
            self::checkNotDeleted($subject->line);
            $this->checkOverEstimate($subject->line, $checked->value, $overEstimateConfirmed);
        }

        $work = new Work($subject, $checked, $comment, $performedAt, $this->clock->now(), $sourceMessage, $proposal);
        $this->entityManager->persist($work);
        $this->entityManager->flush();

        return $work;
    }

    public function changeWork(int $workId, ChangeWorkDto $input): void
    {
        $this->entityManager->wrapInTransaction(function () use ($workId, $input): void {
            $work = $this->work($workId);
            $subject = $this->subjectOf($input->estimateLineId, $input->name, $input->unit, $input->price)
                ?? throw new BusinessRuleViolation($work->isAdditional() ? 'name_required' : 'estimate_line_required', [], $work->isAdditional() ? 'name' : 'estimateLineId');
            if ($subject->isAdditional() !== $work->isAdditional()) {
                throw new BusinessRuleViolation('work_kind_unchanged', ['workId' => $work->getId()], $work->isAdditional() ? 'name' : 'estimateLineId');
            }

            // only the line the work moves to: the sum of the line it leaves goes down, which cannot put it over the estimate
            if ($subject->line !== null) {
                $this->lines->lockAll([$subject->line]);
            }
            $this->works->lockAll([$work]);
            if ($work->isRejected()) {
                throw new BusinessRuleViolation('work_rejected', ['workId' => $work->getId()]);
            }
            $quantity = BusinessRuleViolation::inField('quantity', static fn (): Quantity => Quantity::of((string) $input->quantity, $subject->unit));
            $this->checkActsKeepTheWork($work, $subject, $quantity);

            if ($subject->line !== null) {
                self::checkNotDeleted($subject->line);
                $increase = $subject->line === $work->getEstimateLine()
                    ? $quantity->value->minus($work->getQuantity()->value)
                    : $quantity->value;
                $this->checkOverEstimate($subject->line, $increase, $input->overEstimateConfirmed);
            }

            $work->change($subject, $quantity, new \DateTimeImmutable((string) $input->performedAt), $this->clock->now());
            $this->entityManager->flush();
        });
    }

    public function reject(int $workId): void
    {
        $this->entityManager->wrapInTransaction(function () use ($workId): void {
            $work = $this->work($workId);
            $this->works->lockAll([$work]);
            if ($work->isRejected()) {
                throw new BusinessRuleViolation('work_rejected', ['workId' => $work->getId()]);
            }
            $taken = $this->takenByActs($work);
            if ($taken->isPositive()) {
                throw new BusinessRuleViolation('work_rejection_taken', ['taken' => $taken->toScale(2)->toString(), 'unit' => $work->getUnit()->value]);
            }

            $work->reject($this->clock->now());
            $this->entityManager->flush();
        });
    }

    public function restore(int $workId, RestoreWorkDto $input): void
    {
        $this->entityManager->wrapInTransaction(function () use ($workId, $input): void {
            $work = $this->work($workId);
            $line = $work->getEstimateLine();
            if ($line !== null) {
                $this->lines->lockAll([$line]);
            }
            $this->works->lockAll([$work]);
            if (!$work->isRejected()) {
                throw new BusinessRuleViolation('work_not_rejected', ['workId' => $work->getId()]);
            }
            if ($line !== null) {
                self::checkNotDeleted($line);
                $this->checkOverEstimate($line, $work->getQuantity()->value, $input->overEstimateConfirmed);
            }

            $work->restore($this->clock->now());
            $this->entityManager->flush();
        });
    }

    private function work(int $id): Work
    {
        return $this->works->find($id) ?? throw new BusinessRuleViolation('work_not_found', ['workId' => $id], status: 404);
    }

    /**
     * Reads what a work is from a request: an estimate line by its id, or the name, unit and price of
     * an additional work. A request naming both is refused.
     *
     * @return WorkSubjectDto|null null when the request names neither
     */
    public function subjectOf(?int $estimateLineId, ?string $name, ?string $unit, ?string $price): ?WorkSubjectDto
    {
        $details = self::additionalDetails($name, $unit, $price);
        if ($estimateLineId === null) {
            return $details;
        }
        if ($details !== null) {
            throw new BusinessRuleViolation('line_or_additional_details', [], 'estimateLineId');
        }

        $line = $this->lines->find($estimateLineId)
            ?? throw new BusinessRuleViolation('estimate_line_not_found', ['estimateLineId' => $estimateLineId], 'estimateLineId', 404);

        return WorkSubjectDto::ofLine($line);
    }

    /**
     * Reads the name, unit and price of an additional work: null when none of them is given,
     * otherwise all three are required, and a missing or invalid value is refused on its own field.
     */
    private static function additionalDetails(?string $name, ?string $unit, ?string $price): ?WorkSubjectDto
    {
        $name = trim((string) $name);
        $unit = trim((string) $unit);
        $price = trim((string) $price);
        if ($name === '' && $unit === '' && $price === '') {
            return null;
        }

        if ($name === '') {
            throw new BusinessRuleViolation('name_required', [], 'name');
        }
        $knownUnit = Unit::tryFrom($unit) ?? throw new BusinessRuleViolation('unit_required', [], 'unit');
        if ($price === '') {
            throw new BusinessRuleViolation('price_required', [], 'price');
        }

        return new WorkSubjectDto(null, $name, $knownUnit, BusinessRuleViolation::inField('price', static fn (): Money => Money::price($price)));
    }

    /**
     * Refuses a deleted line as one that does not exist. Called after the line is locked, so a
     * deletion committed before the lock is seen.
     */
    private static function checkNotDeleted(EstimateLine $line): void
    {
        if ($line->isDeleted()) {
            throw new BusinessRuleViolation('estimate_line_not_found', ['estimateLineId' => $line->getId()], 'estimateLineId', 404);
        }
    }

    /**
     * Refuses an increase of a line's confirmed quantity that leaves it above the estimate quantity,
     * unless the request confirms exactly that excess. Called after the line is locked.
     */
    private function checkOverEstimate(EstimateLine $line, BigDecimal $increase, ?string $confirmedExcess): void
    {
        if (!$increase->isPositive()) {
            return;
        }

        $newConfirmed = BigDecimal::of($this->lines->confirmedQuantity($line))->plus($increase);
        $excess = $newConfirmed->minus($line->getEstimateQuantity());
        if (!$excess->isPositive()) {
            return;
        }

        if ($confirmedExcess !== null && self::sameExcess($confirmedExcess, $excess)) {
            return;
        }

        throw new BusinessRuleViolation('over_estimate_confirmation_required', [
            'excess' => $excess->toScale(2)->toString(),
            'unit' => $line->getUnit()->value,
            'lineNumber' => $line->getNumber(),
        ]);
    }

    private static function sameExcess(string $confirmed, BigDecimal $excess): bool
    {
        try {
            return BigDecimal::of(trim($confirmed))->isEqualTo($excess);
        } catch (MathException) {
            return false;
        }
    }

    /**
     * Refuses a change of a work that would alter what the acts holding it show: its estimate line,
     * the name or unit of an additional work, or a quantity below what they took. Called after the
     * work is locked.
     */
    private function checkActsKeepTheWork(Work $work, WorkSubjectDto $subject, Quantity $quantity): void
    {
        $taken = $this->takenByActs($work);
        if (!$taken->isPositive()) {
            return;
        }
        if ($subject->line !== $work->getEstimateLine()) {
            throw new BusinessRuleViolation('work_line_locked_by_act', [], 'estimateLineId');
        }
        $current = $work->getSubject();
        if ($subject->line === null && ($subject->name !== $current->name || $subject->unit !== $current->unit)) {
            throw new BusinessRuleViolation('work_details_locked_by_act', [], 'name');
        }
        if ($quantity->value->isLessThan($taken)) {
            throw new BusinessRuleViolation('work_below_taken', ['taken' => $taken->toScale(2)->toString(), 'unit' => $work->getUnit()->value], 'quantity');
        }
    }

    private function takenByActs(Work $work): BigDecimal
    {
        return $this->actWorks->takenByWorkIds([$work->getId()])[$work->getId()];
    }
}
