<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ParsingState;
use App\Repository\ChatMessageRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A message of the object's chat as the file gave it, with where its parsing stands. Every received
 * message is kept. The first one with a chat and an id in the file is the original; a later one
 * with the same chat and id is a duplicate of it, marked when its content differs, and is never
 * parsed. An original is never overwritten.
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

    #[ORM\Column(length: 16, enumType: ParsingState::class)]
    private ParsingState $parsingState = ParsingState::NotParsed;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $failureReason = null;

    #[ORM\Column]
    private bool $noWork = false;

    #[ORM\Column(length: 32, nullable: true)]
    private ?string $parsingRun = null;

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

    public function getParsingState(): ParsingState
    {
        return $this->parsingState;
    }

    public function getFailureReason(): ?string
    {
        return $this->failureReason;
    }

    public function isNoWork(): bool
    {
        return $this->noWork;
    }

    public function markParsed(bool $noWork): void
    {
        $this->parsingState = ParsingState::Parsed;
        $this->failureReason = null;
        $this->noWork = $noWork;
    }

    public function markFailed(string $reason): void
    {
        $this->parsingState = ParsingState::Failed;
        $this->failureReason = $reason;
        $this->noWork = false;
    }

    /**
     * Notes the run of parsing that last sent the message to the model.
     */
    public function recordParsingAttempt(string $run): void
    {
        $this->parsingRun = $run;
    }
}
