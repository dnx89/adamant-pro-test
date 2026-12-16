<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ModelCallRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * One call of the language model during parsing: what was sent, what came back or why nothing did,
 * how many tokens it took and how long it lasted.
 */
#[ORM\Entity(repositoryClass: ModelCallRepository::class)]
#[ORM\Table(name: 'model_call')]
class ModelCall
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 32)]
    private string $run;

    #[ORM\Column(length: 64)]
    private string $model;

    #[ORM\Column(type: Types::TEXT)]
    private string $systemInstruction;

    #[ORM\Column(type: Types::TEXT)]
    private string $prompt;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $answer;

    #[ORM\Column(nullable: true)]
    private ?int $inputTokens;

    #[ORM\Column(nullable: true)]
    private ?int $outputTokens;

    #[ORM\Column]
    private int $durationMs;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $error;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        string $run,
        string $model,
        string $systemInstruction,
        string $prompt,
        ?string $answer,
        ?int $inputTokens,
        ?int $outputTokens,
        int $durationMs,
        ?string $error,
        \DateTimeImmutable $createdAt,
    ) {
        $this->run = $run;
        $this->model = $model;
        $this->systemInstruction = $systemInstruction;
        $this->prompt = $prompt;
        $this->answer = $answer;
        $this->inputTokens = $inputTokens;
        $this->outputTokens = $outputTokens;
        $this->durationMs = $durationMs;
        $this->error = $error;
        $this->createdAt = $createdAt;
    }

    public function getId(): int
    {
        return (int) $this->id;
    }
}
