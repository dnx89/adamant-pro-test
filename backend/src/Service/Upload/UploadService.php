<?php

declare(strict_types=1);

namespace App\Service\Upload;

use App\Dto\Import\Message\MessageFileItemDto;
use App\Dto\Result\Upload\ImportResultDto;
use App\Dto\Result\Upload\UploadDto;
use App\Entity\ChatMessage;
use App\Entity\Upload;
use App\Exception\FileRejected;
use App\Exception\BusinessRuleViolation;
use App\Repository\ChatMessageRepository;
use App\Repository\UploadRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Serializer\Exception\ExceptionInterface as SerializerException;
use Symfony\Component\Serializer\Exception\PartialDenormalizationException;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Uploads of chat files. A file that is not in the format is rejected whole. Every message of an
 * accepted file is stored; one whose chat and id already have an original, stored earlier or earlier
 * in the same file, is stored as its duplicate and counted as one, and also as a conflict when its
 * content differs. Every upload is kept in the history, rejected ones with their reason.
 */
final class UploadService
{
    public const MAX_FILE_BYTES = 1_048_576;

    public function __construct(
        private readonly DenormalizerInterface $denormalizer,
        private readonly ValidatorInterface $validator,
        private readonly ChatMessageRepository $messages,
        private readonly UploadRepository $uploads,
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @return list<UploadDto> newest first, each with how many of its messages wait for parsing
     */
    public function list(): array
    {
        $uploads = $this->uploads->findNewestFirst();
        $toParse = $this->messages->countToParseByUpload(array_map(static fn (Upload $upload): int => $upload->getId(), $uploads));

        return array_map(static fn (Upload $upload): UploadDto => new UploadDto(
            $upload->getId(),
            $upload->getUploadedAt()->format(\DateTimeInterface::ATOM),
            $upload->getFileName(),
            $upload->getNewCount(),
            $upload->getDuplicateCount(),
            $upload->getConflictCount(),
            $upload->getConflictIds(),
            $upload->getRejectionReason(),
            $toParse[$upload->getId()] ?? 0,
        ), $uploads);
    }

    /**
     * @throws BusinessRuleViolation file_rejected, once the rejected upload is kept in the history
     */
    public function import(string $fileName, string $contents): ImportResultDto
    {
        $uploadedAt = $this->clock->now();

        try {
            $items = $this->parse($contents);
        } catch (FileRejected $rejection) {
            $this->reject($uploadedAt, $fileName, $rejection->getMessage());
            throw new BusinessRuleViolation('file_rejected', ['reason' => $rejection->getMessage()], 'file', 422);
        }

        return $this->entityManager->wrapInTransaction(function () use ($uploadedAt, $fileName, $items): ImportResultDto {
            $this->messages->lockForImport();

            $upload = new Upload($uploadedAt, $fileName);
            $this->entityManager->persist($upload);

            $newCount = 0;
            $duplicateCount = 0;
            $conflictIds = [];
            $originals = [];
            foreach ($items as $item) {
                $key = json_encode([$item->chat, $item->id], JSON_THROW_ON_ERROR);
                $original = $originals[$key] ?? $this->messages->findOriginal((string) $item->chat, (string) $item->id);
                $message = self::toMessage($upload, $item);
                if ($original === null) {
                    $originals[$key] = $message;
                    ++$newCount;
                } else {
                    $same = self::sameContent($original, $item);
                    $message->markAsDuplicateOf($original, !$same);
                    ++$duplicateCount;
                    if (!$same) {
                        $conflictIds[] = (string) $item->id;
                    }
                }
                $this->entityManager->persist($message);
            }
            $this->entityManager->flush();

            $this->linkForwards();

            $upload->accept($newCount, $duplicateCount, $conflictIds);
            $this->entityManager->flush();

            return new ImportResultDto($upload->getId(), $fileName, $uploadedAt, $newCount, $duplicateCount, $conflictIds);
        });
    }

    /**
     * @return list<MessageFileItemDto>
     */
    private function parse(string $contents): array
    {
        if (strlen($contents) > self::MAX_FILE_BYTES) {
            throw new FileRejected('файл більший за 1 МБ');
        }

        try {
            $decoded = json_decode($contents, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new FileRejected('файл не є коректним JSON');
        }
        if (!is_array($decoded) || !array_is_list($decoded)) {
            throw new FileRejected('файл має містити список повідомлень');
        }
        if ($decoded === []) {
            throw new FileRejected('у файлі немає жодного повідомлення');
        }

        $items = [];
        foreach ($decoded as $index => $raw) {
            $position = $index + 1;
            if (!is_array($raw) || ($raw !== [] && array_is_list($raw))) {
                throw new FileRejected(sprintf('повідомлення %d: не є об’єктом', $position));
            }

            try {
                $item = $this->denormalizer->denormalize($raw, MessageFileItemDto::class, null, [
                    DenormalizerInterface::COLLECT_DENORMALIZATION_ERRORS => true,
                ]);
            } catch (PartialDenormalizationException $exception) {
                $error = $exception->getErrors()[0] ?? null;
                throw new FileRejected(sprintf('повідомлення %d: поле %s має неправильний тип', $position, $error?->getPath() ?? '?'));
            } catch (SerializerException) {
                throw new FileRejected(sprintf('повідомлення %d: неправильна структура', $position));
            }

            $violations = $this->validator->validate($item);
            if (count($violations) > 0) {
                throw new FileRejected(sprintf('повідомлення %d: %s', $position, $violations[0]->getMessage()));
            }

            $items[] = $item;
        }

        return $items;
    }

    private function reject(\DateTimeImmutable $uploadedAt, string $fileName, string $reason): void
    {
        $upload = new Upload($uploadedAt, $fileName);
        $upload->reject($reason);
        $this->entityManager->persist($upload);
        $this->entityManager->flush();
    }

    private static function toMessage(Upload $upload, MessageFileItemDto $item): ChatMessage
    {
        return new ChatMessage(
            $upload,
            (string) $item->chat,
            (string) $item->id,
            new \DateTimeImmutable((string) $item->sentAt),
            (string) $item->author,
            (string) $item->text,
            $item->forwardedFrom?->author,
            $item->forwardedFrom !== null ? new \DateTimeImmutable((string) $item->forwardedFrom->sentAt) : null,
            array_values($item->attachments ?? []),
        );
    }

    /**
     * Links every forwarded message to its stored original, found by the original's author and
     * time; also those stored by earlier uploads whose original arrived only now.
     */
    private function linkForwards(): void
    {
        foreach ($this->messages->findUnlinkedForwards() as $forward) {
            $original = $this->messages->findForwardedOriginal(
                (string) $forward->getForwardedFromAuthor(),
                $forward->getForwardedFromSentAt() ?? $forward->getSentAt(),
                $forward,
            );
            if ($original !== null) {
                $forward->linkToOriginal($original);
            }
        }
    }

    /**
     * Times are compared as instants, so the same moment written with different offsets is equal.
     */
    private static function sameContent(ChatMessage $stored, MessageFileItemDto $item): bool
    {
        $forwardedFromSentAt = $item->forwardedFrom !== null ? new \DateTimeImmutable((string) $item->forwardedFrom->sentAt) : null;

        return $stored->getSentAt()->getTimestamp() === (new \DateTimeImmutable((string) $item->sentAt))->getTimestamp()
            && $stored->getAuthor() === $item->author
            && $stored->getText() === $item->text
            && $stored->getForwardedFromAuthor() === $item->forwardedFrom?->author
            && $stored->getForwardedFromSentAt()?->getTimestamp() === $forwardedFromSentAt?->getTimestamp()
            && $stored->getAttachments() === array_values($item->attachments ?? []);
    }
}
