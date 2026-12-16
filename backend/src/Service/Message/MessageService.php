<?php

declare(strict_types=1);

namespace App\Service\Message;

use App\Dto\Request\Message\MessageFilterDto;
use App\Dto\Result\Message\MessageDto;
use App\Entity\ChatMessage;
use App\Entity\TeamMember;
use App\Enum\MessageStatus;
use App\Repository\ChatMessageRepository;
use App\Repository\TeamMemberRepository;

/**
 * The stored chat messages, originals and duplicates alike, newest first, with the author's name when
 * the author is a team member, the upload that brought each and whether each is new or a duplicate.
 */
final class MessageService
{
    public function __construct(
        private readonly ChatMessageRepository $messages,
        private readonly TeamMemberRepository $teamMembers,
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

        return array_map(static function (ChatMessage $message) use ($authors): MessageDto {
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
                $message->getUpload()->getId(),
                $message->getUpload()->getUploadedAt()->format(\DateTimeInterface::ATOM),
                $message->getUpload()->getFileName(),
                self::status($message)->value,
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
}
