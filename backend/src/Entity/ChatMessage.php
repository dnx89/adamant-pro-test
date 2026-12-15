<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ChatMessageRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A message of the object's chat as the file gave it. Every received message is kept. The first one
 * with a chat and an id in the file is the original; a later one with the same chat and id is a
 * duplicate of it, marked when its content differs. An original is never overwritten.
 */
#[ORM\Entity(repositoryClass: ChatMessageRepository::class)]
#[ORM\Table(name: 'chat_message')]
#[ORM\UniqueConstraint(name: 'chat_message_chat_external_id', columns: ['chat', 'external_id'], options: ['where' => '(duplicate_of_id IS NULL)'])]
class ChatMessage
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Upload $upload;

    #[ORM\Column(length: 255)]
    private string $chat;

    #[ORM\Column(length: 64)]
    private string $externalId;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $sentAt;

    #[ORM\Column(length: 64)]
    private string $author;

    #[ORM\Column(type: Types::TEXT)]
    private string $text;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $forwardedFromAuthor;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $forwardedFromSentAt;

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $attachments;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?ChatMessage $forwardOf = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true)]
    private ?ChatMessage $duplicateOf = null;

    #[ORM\Column]
    private bool $differsFromOriginal = false;

    /**
     * @param list<string> $attachments
     */
    public function __construct(
        Upload $upload,
        string $chat,
        string $externalId,
        \DateTimeImmutable $sentAt,
        string $author,
        string $text,
        ?string $forwardedFromAuthor = null,
        ?\DateTimeImmutable $forwardedFromSentAt = null,
        array $attachments = [],
    ) {
        $this->upload = $upload;
        $this->chat = $chat;
        $this->externalId = $externalId;
        $this->sentAt = $sentAt;
        $this->author = $author;
        $this->text = $text;
        $this->forwardedFromAuthor = $forwardedFromAuthor;
        $this->forwardedFromSentAt = $forwardedFromSentAt;
        $this->attachments = $attachments;
    }

    public function getId(): int
    {
        return (int) $this->id;
    }

    public function getUpload(): Upload
    {
        return $this->upload;
    }

    public function getChat(): string
    {
        return $this->chat;
    }

    public function getExternalId(): string
    {
        return $this->externalId;
    }

    public function getSentAt(): \DateTimeImmutable
    {
        return $this->sentAt;
    }

    public function getAuthor(): string
    {
        return $this->author;
    }

    public function getText(): string
    {
        return $this->text;
    }

    public function getForwardedFromAuthor(): ?string
    {
        return $this->forwardedFromAuthor;
    }

    public function getForwardedFromSentAt(): ?\DateTimeImmutable
    {
        return $this->forwardedFromSentAt;
    }

    /**
     * @return list<string>
     */
    public function getAttachments(): array
    {
        return $this->attachments;
    }

    public function getForwardOf(): ?ChatMessage
    {
        return $this->forwardOf;
    }

    public function linkToOriginal(ChatMessage $original): void
    {
        $this->forwardOf = $original;
    }

    public function getDuplicateOf(): ?ChatMessage
    {
        return $this->duplicateOf;
    }

    public function markAsDuplicateOf(ChatMessage $original, bool $differsFromOriginal): void
    {
        $this->duplicateOf = $original;
        $this->differsFromOriginal = $differsFromOriginal;
    }

    public function isDuplicate(): bool
    {
        return $this->duplicateOf !== null;
    }

    public function differsFromOriginal(): bool
    {
        return $this->differsFromOriginal;
    }
}
