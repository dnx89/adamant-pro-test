<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ProposalKind;
use App\Enum\ProposalState;
use App\Repository\ProposalRepository;
use App\ValueObject\Quantity;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * What parsing proposed from a message: a work on an estimate line, a question for the engineer,
 * additional work outside the estimate, a correction of an earlier report, or a likely repeat. It
 * is kept after the engineer decides on it, as the trace of what the model proposed.
 */
#[ORM\Entity(repositoryClass: ProposalRepository::class)]
#[ORM\Table(name: 'proposal')]
class Proposal
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ChatMessage $message;

    #[ORM\Column(length: 16, enumType: ProposalKind::class)]
    private ProposalKind $kind;

    #[ORM\Column(length: 16, enumType: ProposalState::class)]
    private ProposalState $state = ProposalState::Waiting;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true)]
    private ?EstimateLine $estimateLine = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2, nullable: true)]
    private ?string $quantity = null;

    #[ORM\Column]
    private bool $approximate = false;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    /** @var list<int> */
    #[ORM\Column(type: Types::JSON)]
    private array $candidateLineIds = [];

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $unconfirmedNote = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true)]
    private ?ChatMessage $askingMessage = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true)]
    private ?ChatMessage $linkedMessage = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2, nullable: true)]
    private ?string $correctedQuantity = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true)]
    private ?ChatMessage $correctingMessage = null;

    private function __construct(ChatMessage $message, ProposalKind $kind)
    {
        $this->message = $message;
        $this->kind = $kind;
    }

    /**
     * Work on an estimate line. The unconfirmed note says what the chat asked about this work and
     * never answered, in the asking message.
     */
    public static function work(
        ChatMessage $message,
        EstimateLine $line,
        Quantity $quantity,
        bool $approximate,
        ?string $unconfirmedNote = null,
        ?ChatMessage $askingMessage = null,
    ): self {
        $proposal = new self($message, ProposalKind::Work);
        $proposal->estimateLine = $line;
        $proposal->quantity = $quantity->toString();
        $proposal->approximate = $approximate;
        $proposal->unconfirmedNote = $unconfirmedNote;
        $proposal->askingMessage = $askingMessage;

        return $proposal;
    }

    /**
     * A fact the engineer has to settle, such as which line or how much; it adds no quantity.
     *
     * @param list<int> $candidateLineIds
     */
    public static function question(ChatMessage $message, string $description, array $candidateLineIds = [], ?string $quantity = null): self
    {
        $proposal = new self($message, ProposalKind::Question);
        $proposal->description = $description;
        $proposal->candidateLineIds = $candidateLineIds;
        $proposal->quantity = $quantity;

        return $proposal;
    }

    public static function additionalWork(ChatMessage $message, string $description, ?string $quantity = null): self
    {
        $proposal = new self($message, ProposalKind::AdditionalWork);
        $proposal->description = $description;
        $proposal->quantity = $quantity;

        return $proposal;
    }

    /**
     * A mark that the message repeats an earlier one: a forwarded copy or the same fact from
     * another person. It is shown and never confirmed.
     */
    public static function repeat(ChatMessage $message, ChatMessage $repeated, string $description): self
    {
        $proposal = new self($message, ProposalKind::Repeat);
        $proposal->state = ProposalState::Information;
        $proposal->linkedMessage = $repeated;
        $proposal->description = $description;

        return $proposal;
    }

    /**
     * A correction of an earlier report, shown as information: the report's proposal now carries the
     * corrected quantity, or there was nothing left to correct.
     */
    public static function correctionNote(ChatMessage $message, ChatMessage $corrected, EstimateLine $line, Quantity $quantity): self
    {
        $proposal = new self($message, ProposalKind::Correction);
        $proposal->state = ProposalState::Information;
        $proposal->linkedMessage = $corrected;
        $proposal->estimateLine = $line;
        $proposal->quantity = $quantity->toString();

        return $proposal;
    }

    public function isWaiting(): bool
    {
        return $this->state === ProposalState::Waiting;
    }

    public function correctQuantity(Quantity $quantity, ChatMessage $correctingMessage): void
    {
        $this->correctedQuantity = $quantity->toString();
        $this->correctingMessage = $correctingMessage;
    }

    public function confirm(): void
    {
        $this->state = ProposalState::Confirmed;
    }

    public function reject(): void
    {
        $this->state = ProposalState::Rejected;
    }

    public function getId(): int
    {
        return (int) $this->id;
    }

    public function getMessage(): ChatMessage
    {
        return $this->message;
    }

    public function getKind(): ProposalKind
    {
        return $this->kind;
    }

    public function getState(): ProposalState
    {
        return $this->state;
    }

    public function getEstimateLine(): ?EstimateLine
    {
        return $this->estimateLine;
    }

    public function getQuantity(): ?string
    {
        return $this->quantity;
    }

    public function isApproximate(): bool
    {
        return $this->approximate;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    /**
     * @return list<int>
     */
    public function getCandidateLineIds(): array
    {
        return $this->candidateLineIds;
    }

    public function getUnconfirmedNote(): ?string
    {
        return $this->unconfirmedNote;
    }

    public function getAskingMessage(): ?ChatMessage
    {
        return $this->askingMessage;
    }

    public function getLinkedMessage(): ?ChatMessage
    {
        return $this->linkedMessage;
    }

    public function getCorrectedQuantity(): ?string
    {
        return $this->correctedQuantity;
    }

    public function getCorrectingMessage(): ?ChatMessage
    {
        return $this->correctingMessage;
    }
}
