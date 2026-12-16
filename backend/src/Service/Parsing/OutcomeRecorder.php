<?php

declare(strict_types=1);

namespace App\Service\Parsing;

use App\Dto\Import\Parsing\AnswerItemDto;
use App\Dto\Import\Parsing\MessageAnswerDto;
use App\Entity\ChatMessage;
use App\Entity\Proposal;
use App\Repository\ProposalRepository;
use App\ValueObject\Quantity;
use Brick\Math\BigDecimal;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Stores what an accepted answer says about a message: proposals, questions, additional work,
 * repeat marks, corrections of earlier reports, or that the message holds no work. A correction
 * changes the earlier report's proposal while it waits and turns into a question when the report
 * has no proposal on that line.
 */
final class OutcomeRecorder
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ProposalRepository $proposals,
    ) {
    }

    public function record(ChatMessage $message, MessageAnswerDto $answer, BatchContext $context): void
    {
        foreach ($answer->items as $item) {
            $proposal = match ($item->kind) {
                'work' => $this->work($message, $item, $context),
                'question' => $this->question($message, $item, $context),
                'additional_work' => Proposal::additionalWork($message, (string) $item->description, self::optionalQuantity($item)),
                'repeat' => Proposal::repeat($message, $this->earlier($item->repeatOf, $message, $context), (string) $item->description),
                'correction' => $this->correction($message, $item, $context),
            };
            $this->entityManager->persist($proposal);
        }
        $message->markParsed($answer->items === []);
    }

    private function work(ChatMessage $message, AnswerItemDto $item, BatchContext $context): Proposal
    {
        $line = $context->line($item->estimateLine) ?? throw new \LogicException('The answer was not checked.');

        return Proposal::work(
            $message,
            $line,
            Quantity::of((string) $item->quantityString(), $line->getUnit()),
            $item->approximate,
            $item->unconfirmed?->what,
            $item->unconfirmed !== null ? $this->earlier($item->unconfirmed->askedIn, $message, $context) : null,
        );
    }

    private function question(ChatMessage $message, AnswerItemDto $item, BatchContext $context): Proposal
    {
        $candidateIds = [];
        foreach ($item->candidateLines as $number) {
            $line = $context->line($number);
            if ($line !== null) {
                $candidateIds[] = $line->getId();
            }
        }

        return Proposal::question($message, (string) $item->description, $candidateIds, self::optionalQuantity($item));
    }

    private function correction(ChatMessage $message, AnswerItemDto $item, BatchContext $context): Proposal
    {
        $corrected = $this->earlier($item->corrects, $message, $context);
        $line = $context->line($item->estimateLine) ?? throw new \LogicException('The answer was not checked.');
        $quantity = Quantity::of((string) $item->quantityString(), $line->getUnit());
        $report = $this->proposals->findWorkProposalOfMessageOnLineForUpdate($corrected, $line);

        if ($report === null) {
            return Proposal::question(
                $message,
                sprintf('виправлення до повідомлення %s не знайшло рядка %d', $corrected->getExternalId(), $line->getNumber()),
                [$line->getId()],
                $quantity->toString(),
            );
        }
        if ($report->isWaiting()) {
            $report->correctQuantity($quantity, $message);
        }

        return Proposal::correctionNote($message, $corrected, $line, $quantity);
    }

    private function earlier(?string $externalId, ChatMessage $message, BatchContext $context): ChatMessage
    {
        return $context->earlierMessage($externalId, $message) ?? throw new \LogicException('The answer was not checked.');
    }

    private static function optionalQuantity(AnswerItemDto $item): ?string
    {
        $quantity = $item->quantityString();

        return $quantity === null ? null : BigDecimal::of($quantity)->toScale(2)->toString();
    }
}
