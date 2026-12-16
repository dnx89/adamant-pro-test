<?php

declare(strict_types=1);

namespace App\Service\Parsing;

use App\Dto\Export\Parsing\ParsingPromptDto;
use App\Dto\Import\Parsing\MessageAnswerDto;
use App\Dto\Import\Parsing\ModelAnswerDto;
use App\Dto\Result\Parsing\ParsingSummaryDto;
use App\Entity\ChatMessage;
use App\Entity\EstimateLine;
use App\Entity\ModelCall;
use App\Entity\Proposal;
use App\Enum\ParsingState;
use App\Exception\BusinessRuleViolation;
use App\Exception\LanguageModelUnavailable;
use App\Exception\UnreadableAnswer;
use App\Repository\ChatMessageRepository;
use App\Repository\EstimateLineRepository;
use App\Repository\TeamMemberRepository;
use App\Service\Parsing\Model\AnswerDecoder;
use App\Service\Parsing\Model\LanguageModel;
use App\Service\Parsing\Model\PromptBuilder;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Parses the messages that are not parsed or whose parsing failed, all of them or those of one
 * upload. Forwarded copies of stored messages are marked as repeats without the model; the rest go
 * to the model one batch per call, each batch committed on its own, so a long run is split into
 * calls that each end quickly. The calls of one run share its id: a message whose parsing failed in
 * this run waits for the next one, so one run sends every message at most once. A message is
 * accepted only when its whole part of the answer passes the checks; a failed request or an
 * unreadable answer fails the batch.
 */
final class ParsingService
{
    public const FORWARD_DESCRIPTION = 'переслане повідомлення';

    public function __construct(
        private readonly LanguageModel $model,
        private readonly PromptBuilder $promptBuilder,
        private readonly AnswerDecoder $decoder,
        private readonly AnswerValidator $validator,
        private readonly OutcomeRecorder $recorder,
        private readonly ChatMessageRepository $messages,
        private readonly EstimateLineRepository $lines,
        private readonly TeamMemberRepository $team,
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
        #[Autowire('%env(int:PARSING_BATCH_SIZE)%')]
        private readonly int $batchSize,
        #[Autowire('%env(int:PARSING_CONTEXT_MESSAGES)%')]
        private readonly int $contextSize,
    ) {
    }

    public function isAvailable(): bool
    {
        return $this->model->isConfigured();
    }

    /**
     * Parses the next batch of the given run, or of a new run when none is given, from the messages
     * of one upload when it is given.
     */
    public function parse(?string $run = null, ?int $uploadId = null): ParsingSummaryDto
    {
        if (!$this->model->isConfigured()) {
            throw new BusinessRuleViolation('parsing_not_configured');
        }

        $run ??= bin2hex(random_bytes(16));
        $toParse = $this->messages->findToParse($run, $uploadId);
        $parsed = $this->markForwards(array_filter($toParse, static fn (ChatMessage $m): bool => $m->getForwardOf() !== null));
        $toSend = array_values(array_filter($toParse, static fn (ChatMessage $m): bool => $m->getForwardOf() === null));

        $failed = 0;
        $batches = 0;
        if ($toSend !== []) {
            [$batchParsed, $failed] = $this->parseBatch(array_slice($toSend, 0, max(1, $this->batchSize)), $run);
            $parsed += $batchParsed;
            $batches = 1;
        }

        return new ParsingSummaryDto($batches, $parsed, $failed, count($this->messages->findToParse($run, $uploadId)), $run);
    }

    /**
     * @param array<ChatMessage> $forwards
     */
    private function markForwards(array $forwards): int
    {
        return $this->entityManager->wrapInTransaction(function () use ($forwards): int {
            $count = 0;
            foreach ($forwards as $forward) {
                if (!$this->lockIfStillToParse($forward)) {
                    continue;
                }
                $this->entityManager->persist(Proposal::repeat($forward, $forward->getForwardOf() ?? throw new \LogicException(), self::FORWARD_DESCRIPTION));
                $forward->markParsed(false);
                ++$count;
            }

            return $count;
        });
    }

    /**
     * @param list<ChatMessage> $batch
     * @return array{int, int} parsed and failed message counts
     */
    private function parseBatch(array $batch, string $run): array
    {
        $lines = $this->lines->findBy(['deletedAt' => null], ['number' => 'ASC']);
        $last = $batch[count($batch) - 1];
        $context = $this->messages->findContext(
            $last->getSentAt(),
            array_map(static fn (ChatMessage $m): int => $m->getId(), $batch),
            $this->contextSize,
        );
        $prompt = $this->promptBuilder->build($batch, $context, $lines, $this->team->findAll());

        try {
            $modelAnswer = $this->callModel($prompt, $run);
            $answer = $this->decoder->decode($modelAnswer->text);
        } catch (LanguageModelUnavailable $exception) {
            return [0, $this->failAll($batch, $exception->failureReason(), $run)];
        } catch (UnreadableAnswer $exception) {
            return [0, $this->failAll($batch, $exception->getMessage(), $run)];
        }

        $answersById = [];
        foreach ($answer->messages as $messageAnswer) {
            $answersById[$messageAnswer->messageId][] = $messageAnswer;
        }
        $batchContext = new BatchContext($batch, $lines, $this->messages->findAllOriginals());

        return $this->entityManager->wrapInTransaction(function () use ($batch, $answersById, $batchContext, $run): array {
            $this->lines->lockAll($this->correctedLines($answersById, $batchContext));
            $parsed = 0;
            $failed = 0;
            foreach ($batch as $message) {
                if (!$this->lockIfStillToParse($message)) {
                    continue;
                }
                $answers = $answersById[$message->getExternalId()] ?? [];
                $reasons = match (count($answers)) {
                    0 => ['модель не дала відповіді на це повідомлення'],
                    1 => $this->validator->check($answers[0], $message, $batchContext),
                    default => ['модель відповіла на це повідомлення кілька разів'],
                };
                if ($reasons === []) {
                    $this->recorder->record($message, $answers[0], $batchContext);
                    ++$parsed;
                } else {
                    $message->markFailed(implode('; ', $reasons));
                    ++$failed;
                }
                $message->recordParsingAttempt($run);
                $this->entityManager->flush();
            }

            return [$parsed, $failed];
        });
    }

    /**
     * Sends the prompt to the model and writes down the call, whether an answer came or not.
     *
     * @throws LanguageModelUnavailable when no answer could be obtained
     */
    private function callModel(ParsingPromptDto $prompt, string $run): ModelAnswerDto
    {
        $startedAt = $this->clock->now();
        $started = hrtime(true);
        try {
            $answer = $this->model->complete($prompt);
        } catch (LanguageModelUnavailable $exception) {
            $this->recordCall($prompt, $run, null, $exception->failureReason(), $started, $startedAt);

            throw $exception;
        }
        $this->recordCall($prompt, $run, $answer, null, $started, $startedAt);

        return $answer;
    }

    private function recordCall(ParsingPromptDto $prompt, string $run, ?ModelAnswerDto $answer, ?string $error, int $started, \DateTimeImmutable $startedAt): void
    {
        $this->entityManager->persist(new ModelCall(
            $run,
            $this->model->name(),
            $prompt->systemInstruction,
            $prompt->payload,
            $answer?->rawResponse,
            $answer?->inputTokens,
            $answer?->outputTokens,
            intdiv(hrtime(true) - $started, 1_000_000),
            $error,
            $startedAt,
        ));
        $this->entityManager->flush();
    }

    /**
     * The estimate lines the batch's corrections name; parsing locks them before any proposal, in
     * the order every other writer takes its locks.
     *
     * @param array<string, list<MessageAnswerDto>> $answersById
     * @return list<EstimateLine>
     */
    private function correctedLines(array $answersById, BatchContext $context): array
    {
        $lines = [];
        foreach ($answersById as $answers) {
            foreach ($answers as $answer) {
                foreach ($answer->items as $item) {
                    $line = $item->kind === 'correction' ? $context->line($item->estimateLine) : null;
                    if ($line !== null) {
                        $lines[$line->getId()] = $line;
                    }
                }
            }
        }

        return array_values($lines);
    }

    /**
     * @param list<ChatMessage> $batch
     */
    private function failAll(array $batch, string $reason, string $run): int
    {
        return $this->entityManager->wrapInTransaction(function () use ($batch, $reason, $run): int {
            $count = 0;
            foreach ($batch as $message) {
                if ($this->lockIfStillToParse($message)) {
                    $message->markFailed($reason);
                    $message->recordParsingAttempt($run);
                    ++$count;
                }
            }

            return $count;
        });
    }

    /**
     * Locks the message and re-reads it, so a parse running at the same time cannot record it twice.
     */
    private function lockIfStillToParse(ChatMessage $message): bool
    {
        $this->messages->lock($message);

        return $message->getParsingState() !== ParsingState::Parsed;
    }
}
