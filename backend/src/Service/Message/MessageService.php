<?php

declare(strict_types=1);

namespace App\Service\Message;

use App\Dto\Request\Message\MessageFilterDto;
use App\Dto\Result\Estimate\CandidateLineDto;
use App\Dto\Result\Message\MessageDto;
use App\Dto\Result\Message\ProposalDto;
use App\Entity\ChatMessage;
use App\Entity\EstimateLine;
use App\Entity\TeamMember;
use App\Enum\MessageStatus;
use App\Repository\ChatMessageRepository;
use App\Repository\EstimateLineRepository;
use App\Repository\ProposalRepository;
use App\Repository\TeamMemberRepository;
use App\ValueObject\Quantity;
use Brick\Math\BigDecimal;

/**
 * The stored chat messages, originals and duplicates alike, newest first, with the author's name when
 * the author is a team member, the upload that brought each, whether each is new or a duplicate, and
 * for an original where its parsing stands and what it proposed.
 */
final class MessageService
{
    public function __construct(
        private readonly ChatMessageRepository $messages,
        private readonly TeamMemberRepository $teamMembers,
        private readonly EstimateLineRepository $lines,
        private readonly ProposalRepository $proposals,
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
        $proposals = $this->proposalsByMessage(array_map(static fn (ChatMessage $message): int => $message->getId(), $messages));

        return array_map(static function (ChatMessage $message) use ($authors, $proposals): MessageDto {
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
     * @param list<int> $messageIds
     * @return array<int, list<ProposalDto>> by message id, in the order made
     */
    private function proposalsByMessage(array $messageIds): array
    {
        if ($messageIds === []) {
            return [];
        }

        $lines = [];
        foreach ($this->lines->findAll() as $line) {
            /** @var EstimateLine $line */
            $lines[$line->getId()] = new CandidateLineDto($line->getId(), $line->getNumber(), $line->getName(), $line->getUnit()->value);
        }

        $byMessage = [];
        foreach ($this->proposals->findByMessages($messageIds) as $proposal) {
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
            );
        }

        return $byMessage;
    }

    private static function isUnusuallyLarge(?string $quantity): bool
    {
        return $quantity !== null && BigDecimal::of($quantity)->isGreaterThan(Quantity::UNUSUALLY_LARGE);
    }
}
