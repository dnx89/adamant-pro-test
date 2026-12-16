<?php

declare(strict_types=1);

namespace App\Service\Message;

use App\Dto\Request\Message\MessageFilterDto;
use App\Dto\Result\Estimate\CandidateLineDto;
use App\Dto\Result\Message\MessageDto;
use App\Dto\Result\Message\MessageWorkDto;
use App\Dto\Result\Message\ProposalDto;
use App\Entity\ChatMessage;
use App\Entity\EstimateLine;
use App\Entity\Proposal;
use App\Entity\TeamMember;
use App\Entity\Work;
use App\Enum\MessageStatus;
use App\Enum\ProposalKind;
use App\Repository\ChatMessageRepository;
use App\Repository\EstimateLineRepository;
use App\Repository\ProposalRepository;
use App\Repository\TeamMemberRepository;
use App\Repository\WorkRepository;
use App\ValueObject\Quantity;
use Brick\Math\BigDecimal;

/**
 * The stored chat messages, originals and duplicates alike, newest first, with the author's name when
 * the author is a team member, the upload that brought each, whether each is new or a duplicate, and
 * for an original where its parsing stands, what it proposed, the work confirmed from each proposal
 * and the works the engineer added from it by hand. A correction comes with the work confirmed from
 * the proposal it corrects.
 */
final class MessageService
{
    public function __construct(
        private readonly ChatMessageRepository $messages,
        private readonly TeamMemberRepository $teamMembers,
        private readonly EstimateLineRepository $lines,
        private readonly ProposalRepository $proposals,
        private readonly WorkRepository $works,
    ) {
    }

    /**
     * @return list<MessageDto>
     */
    public function list(MessageFilterDto $filter): array
    {
        $messages = $this->messages->findForList($filter);
        $authors = [];
        foreach ($this->teamMembers->findAll() as $member) {
            /** @var TeamMember $member */
            $authors[$member->getExternalId()] = $member;
        }
        $messageIds = array_map(static fn (ChatMessage $message): int => $message->getId(), $messages);
        $works = $this->works->findBySourceMessages($messageIds);
        $proposals = $this->proposalsByMessage($messageIds, $works);
        $addedWorks = self::addedWorksByMessage($works);

        return array_map(static function (ChatMessage $message) use ($authors, $proposals, $addedWorks): MessageDto {
            $author = $authors[$message->getAuthor()] ?? null;

            return new MessageDto(
                $message->getId(),
                $message->getChat(),
                $message->getExternalId(),
                $message->getSentAt()->format(\DateTimeInterface::ATOM),
                $message->getAuthor(),
                $author?->getName(),
                $author?->getRole(),
                $message->getText(),
                $message->getForwardedFromAuthor(),
                $message->getForwardedFromSentAt()?->format(\DateTimeInterface::ATOM),
                $message->getForwardOf()?->getExternalId(),
                $message->getAttachments(),
                $message->isDuplicate() ? null : $message->getParsingState()->value,
                $message->getFailureReason(),
                $message->isNoWork(),
                $message->getUpload()->getId(),
                $message->getUpload()->getUploadedAt()->format(\DateTimeInterface::ATOM),
                $message->getUpload()->getFileName(),
                self::status($message)->value,
                $proposals[$message->getId()] ?? [],
                $addedWorks[$message->getId()] ?? [],
            );
        }, $messages);
    }

    private static function status(ChatMessage $message): MessageStatus
    {
        if (!$message->isDuplicate()) {
            return MessageStatus::New;
        }

        return $message->differsFromOriginal() ? MessageStatus::DuplicateDiffers : MessageStatus::Duplicate;
    }

    /**
     * @param list<int>  $messageIds
     * @param list<Work> $works      the works that came from the messages
     * @return array<int, list<ProposalDto>> by message id, in the order made
     */
    private function proposalsByMessage(array $messageIds, array $works): array
    {
        if ($messageIds === []) {
            return [];
        }

        $workIds = [];
        foreach ($works as $work) {
            if ($work->getProposal() !== null) {
                $workIds[$work->getProposal()->getId()] = $work->getId();
            }
        }

        $lines = [];
        foreach ($this->lines->findAll() as $line) {
            /** @var EstimateLine $line */
            $lines[$line->getId()] = new CandidateLineDto($line->getId(), $line->getNumber(), $line->getName(), $line->getUnit()->value);
        }

        $proposals = $this->proposals->findByMessages($messageIds);
        $linkedMessageWorkIds = $this->linkedMessageWorkIds($proposals);

        $byMessage = [];
        foreach ($proposals as $proposal) {
            $lineId = $proposal->getEstimateLine()?->getId();
            $line = $lineId !== null ? $lines[$lineId] : null;
            $candidates = [];
            foreach ($proposal->getCandidateLineIds() as $id) {
                if (isset($lines[$id])) {
                    $candidates[] = $lines[$id];
                }
            }
            $byMessage[$proposal->getMessage()->getId()][] = new ProposalDto(
                $proposal->getId(),
                $proposal->getKind()->value,
                $proposal->getState()->value,
                $line?->id,
                $line?->number,
                $line?->name,
                $line?->unit,
                $proposal->getQuantity(),
                $proposal->isApproximate(),
                $proposal->getDescription(),
                $candidates,
                $proposal->getUnconfirmedNote(),
                $proposal->getAskingMessage()?->getExternalId(),
                $proposal->getLinkedMessage()?->getExternalId(),
                $proposal->getCorrectedQuantity(),
                $proposal->getCorrectingMessage()?->getExternalId(),
                self::isUnusuallyLarge($proposal->getCorrectedQuantity() ?? $proposal->getQuantity()),
                $workIds[$proposal->getId()] ?? null,
                $linkedMessageWorkIds[$proposal->getId()] ?? null,
            );
        }

        return $byMessage;
    }

    /**
     * For each correction, the work confirmed from the proposal of the corrected message on the same
     * estimate line.
     *
     * @param list<Proposal> $proposals
     * @return array<int, int> work id by correction id
     */
    private function linkedMessageWorkIds(array $proposals): array
    {
        $corrections = [];
        foreach ($proposals as $proposal) {
            if ($proposal->getKind() === ProposalKind::Correction && $proposal->getLinkedMessage() !== null && $proposal->getEstimateLine() !== null) {
                $corrections[] = $proposal;
            }
        }
        if ($corrections === []) {
            return [];
        }

        $linkedIds = array_values(array_unique(array_map(
            static fn (Proposal $correction): int => $correction->getLinkedMessage()->getId(),
            $corrections,
        )));
        $workIds = [];
        foreach ($this->works->findBySourceMessages($linkedIds) as $work) {
            if ($work->getProposal() !== null) {
                $workIds[$work->getProposal()->getId()] = $work->getId();
            }
        }
        $workByMessageAndLine = [];
        foreach ($this->proposals->findByMessages($linkedIds) as $proposal) {
            if (isset($workIds[$proposal->getId()]) && $proposal->getEstimateLine() !== null) {
                $workByMessageAndLine[$proposal->getMessage()->getId() . ':' . $proposal->getEstimateLine()->getId()] = $workIds[$proposal->getId()];
            }
        }

        $result = [];
        foreach ($corrections as $correction) {
            $key = $correction->getLinkedMessage()->getId() . ':' . $correction->getEstimateLine()->getId();
            if (isset($workByMessageAndLine[$key])) {
                $result[$correction->getId()] = $workByMessageAndLine[$key];
            }
        }

        return $result;
    }

    /**
     * @param list<Work> $works the works that came from the messages
     * @return array<int, list<MessageWorkDto>> by message id, in the order added
     */
    private static function addedWorksByMessage(array $works): array
    {
        $byMessage = [];
        foreach ($works as $work) {
            if ($work->getProposal() !== null) {
                continue;
            }
            $byMessage[(int) $work->getSourceMessage()?->getId()][] = new MessageWorkDto(
                $work->getId(),
                $work->getEstimateLine()?->getNumber(),
                $work->getSubject()->name,
                $work->getUnit()->value,
                $work->getQuantity()->toString(),
                $work->isRejected(),
            );
        }

        return $byMessage;
    }

    private static function isUnusuallyLarge(?string $quantity): bool
    {
        return $quantity !== null && BigDecimal::of($quantity)->isGreaterThan(Quantity::UNUSUALLY_LARGE);
    }
}
