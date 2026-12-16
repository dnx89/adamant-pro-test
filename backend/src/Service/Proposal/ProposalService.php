<?php

declare(strict_types=1);

namespace App\Service\Proposal;

use App\Dto\Request\Proposal\ConfirmProposalDto;
use App\Dto\Result\Work\WorkSubjectDto;
use App\Entity\Proposal;
use App\Enum\ProposalKind;
use App\Exception\BusinessRuleViolation;
use App\Repository\EstimateLineRepository;
use App\Repository\ProposalRepository;
use App\Service\Work\WorkService;
use Doctrine\ORM\EntityManagerInterface;

/**
 * The engineer's decision on a proposal waiting for it. Confirming a work, a question or additional
 * work creates a work from the proposal's message, done at the time the message was sent, on the
 * proposal's estimate line and quantity or on those the engineer chose; a question and additional
 * work have no estimate line, so the engineer chooses one or describes an additional work. A rejected
 * proposal adds nothing.
 */
final class ProposalService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ProposalRepository $proposals,
        private readonly EstimateLineRepository $lines,
        private readonly WorkService $works,
    ) {
    }

    /**
     * @return int the id of the created work
     */
    public function confirm(int $proposalId, ConfirmProposalDto $input): int
    {
        return $this->entityManager->wrapInTransaction(function () use ($proposalId, $input): int {
            $proposal = $this->proposal($proposalId);
            self::checkWaiting($proposal);
            $subject = $this->subject($proposal, $input);

            if ($subject->line !== null) {
                $this->lines->lockAll([$subject->line]);
            }
            // again under the lock: another request may have decided on the proposal meanwhile
            $this->proposals->lock($proposal);
            self::checkWaiting($proposal);

            $message = $proposal->getMessage();
            $work = $this->works->create($subject, self::quantity($proposal, $input), $input->overEstimateConfirmed, null, $message->getSentAt(), $message, $proposal);
            $proposal->confirm();
            $this->entityManager->flush();

            return $work->getId();
        });
    }

    public function reject(int $proposalId): void
    {
        $this->entityManager->wrapInTransaction(function () use ($proposalId): void {
            $proposal = $this->proposal($proposalId);
            $this->proposals->lock($proposal);
            self::checkWaiting($proposal);
            $proposal->reject();
            $this->entityManager->flush();
        });
    }

    /**
     * The estimate line or additional work the engineer chose, else the proposal's estimate line.
     */
    private function subject(Proposal $proposal, ConfirmProposalDto $input): WorkSubjectDto
    {
        $chosen = $this->works->subjectOf($input->estimateLineId, $input->name, $input->unit, $input->price);

        return match ($proposal->getKind()) {
            ProposalKind::Work => $chosen ?? WorkSubjectDto::ofLine($proposal->getEstimateLine() ?? throw new \LogicException('A work proposal has an estimate line.')),
            ProposalKind::Question, ProposalKind::AdditionalWork => $chosen ?? throw new BusinessRuleViolation('estimate_line_required', [], 'estimateLineId'),
            default => throw new \LogicException('Only a work, a question or additional work waits for a decision.'),
        };
    }

    /**
     * The quantity the engineer gave, else the one a later message corrected it to, else the proposed one.
     */
    private static function quantity(Proposal $proposal, ConfirmProposalDto $input): string
    {
        return $input->quantity
            ?? $proposal->getCorrectedQuantity()
            ?? $proposal->getQuantity()
            ?? throw new BusinessRuleViolation('quantity_required', [], 'quantity');
    }

    private static function checkWaiting(Proposal $proposal): void
    {
        if (!$proposal->isWaiting()) {
            throw new BusinessRuleViolation('proposal_not_waiting', ['proposalId' => $proposal->getId()]);
        }
    }

    private function proposal(int $id): Proposal
    {
        return $this->proposals->find($id) ?? throw new BusinessRuleViolation('proposal_not_found', ['proposalId' => $id], status: 404);
    }
}
