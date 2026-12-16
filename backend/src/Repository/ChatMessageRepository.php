<?php

declare(strict_types=1);

namespace App\Repository;

use App\Dto\Request\Message\MessageFilterDto;
use App\Entity\ChatMessage;
use App\Enum\MessageStatus;
use App\Enum\ParsingState;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ChatMessage>
 */
final class ChatMessageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ChatMessage::class);
    }

    /**
     * Makes uploads wait for each other, so two of them never both store the same chat and id as an
     * original; plain reads of the messages are not held up.
     */
    public function lockForImport(): void
    {
        $this->getEntityManager()->getConnection()->executeStatement('LOCK TABLE chat_message IN SHARE ROW EXCLUSIVE MODE');
    }

    public function findOriginal(string $chat, string $externalId): ?ChatMessage
    {
        return $this->findOneBy(['chat' => $chat, 'externalId' => $externalId, 'duplicateOf' => null]);
    }

    /**
     * Forwarded messages, duplicates left out, not yet linked to the message they forward.
     *
     * @return list<ChatMessage>
     */
    public function findUnlinkedForwards(): array
    {
        return $this
            ->createQueryBuilder('m')
            ->where('m.forwardedFromAuthor IS NOT NULL')
            ->andWhere('m.forwardOf IS NULL')
            ->andWhere('m.duplicateOf IS NULL')
            ->orderBy('m.id')
            ->getQuery()
            ->getResult();
    }

    /**
     * The earliest message by this author at this instant, other than the given one; duplicates left
     * out.
     */
    public function findForwardedOriginal(string $author, \DateTimeImmutable $sentAt, ChatMessage $except): ?ChatMessage
    {
        return $this
            ->createQueryBuilder('m')
            ->where('m.author = :author')
            ->andWhere('m.sentAt = :sentAt')
            ->andWhere('m <> :except')
            ->andWhere('m.duplicateOf IS NULL')
            ->setParameter('author', $author)
            ->setParameter('sentAt', $sentAt, Types::DATETIMETZ_IMMUTABLE)
            ->setParameter('except', $except)
            ->orderBy('m.id')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * The stored messages, originals and duplicates alike, that match the filter, newest first,
     * with their uploads and the originals they forward.
     *
     * @return list<ChatMessage>
     */
    public function findForList(MessageFilterDto $filter): array
    {
        $query = $this
            ->createQueryBuilder('m')
            ->addSelect('u', 'o')
            ->join('m.upload', 'u')
            ->leftJoin('m.forwardOf', 'o')
            ->orderBy('m.sentAt', 'DESC')
            ->addOrderBy('m.id', 'DESC');
        if ($filter->upload !== null) {
            $query
                ->andWhere('m.upload = :upload')
                ->setParameter('upload', $filter->upload);
        }
        if ($filter->message !== null) {
            $query
                ->andWhere('m.externalId = :message')
                ->setParameter('message', $filter->message);
        }
        if ($filter->status === MessageStatus::New->value) {
            $query->andWhere('m.duplicateOf IS NULL');
        }
        if ($filter->status === MessageStatus::Duplicate->value || $filter->status === MessageStatus::DuplicateDiffers->value) {
            $query
                ->andWhere('m.duplicateOf IS NOT NULL AND m.differsFromOriginal = :differs')
                ->setParameter('differs', $filter->status === MessageStatus::DuplicateDiffers->value);
        }

        return $query->getQuery()->getResult();
    }

    /**
     * Messages waiting for parsing in the given run, in the order they were sent: not parsed, or
     * failed in an earlier run; duplicates are never parsed. Only the messages stored from the given
     * upload, when one is given.
     *
     * @return list<ChatMessage>
     */
    public function findToParse(string $run, ?int $uploadId = null): array
    {
        $query = $this
            ->createQueryBuilder('m')
            ->where('m.parsingState = :notParsed OR (m.parsingState = :failed AND (m.parsingRun IS NULL OR m.parsingRun <> :run))')
            ->andWhere('m.duplicateOf IS NULL')
            ->setParameter('notParsed', ParsingState::NotParsed)
            ->setParameter('failed', ParsingState::Failed)
            ->setParameter('run', $run)
            ->orderBy('m.sentAt')
            ->addOrderBy('m.id');
        if ($uploadId !== null) {
            $query->andWhere('IDENTITY(m.upload) = :upload')->setParameter('upload', $uploadId);
        }

        return $query->getQuery()->getResult();
    }

    /**
     * Up to $limit messages, duplicates left out, sent before the given time and not among the
     * excluded ones, in the order they were sent.
     *
     * @param list<int> $excludedIds
     * @return list<ChatMessage>
     */
    public function findContext(\DateTimeImmutable $before, array $excludedIds, int $limit): array
    {
        if ($limit <= 0) {
            return [];
        }

        $query = $this
            ->createQueryBuilder('m')
            ->where('m.sentAt < :before')
            ->andWhere('m.duplicateOf IS NULL')
            ->setParameter('before', $before, Types::DATETIMETZ_IMMUTABLE)
            ->orderBy('m.sentAt', 'DESC')
            ->addOrderBy('m.id', 'DESC')
            ->setMaxResults($limit);
        if ($excludedIds !== []) {
            $query->andWhere('m.id NOT IN (:excluded)')->setParameter('excluded', $excludedIds);
        }

        return array_reverse($query->getQuery()->getResult());
    }

    /**
     * Every stored original, in the order sent.
     *
     * @return list<ChatMessage>
     */
    public function findAllOriginals(): array
    {
        return $this->findBy(['duplicateOf' => null], ['sentAt' => 'ASC', 'id' => 'ASC']);
    }

    /**
     * Locks the message's row for writing and reads it again, so a change made in between is seen.
     */
    public function lock(ChatMessage $message): void
    {
        $this->getEntityManager()->refresh($message, LockMode::PESSIMISTIC_WRITE);
    }

    /**
     * How many messages of each upload wait for parsing: not parsed or failed, duplicates left out.
     *
     * @param list<int> $uploadIds
     * @return array<int, int> by upload id; an upload with none is absent
     */
    public function countToParseByUpload(array $uploadIds): array
    {
        if ($uploadIds === []) {
            return [];
        }

        $rows = $this
            ->createQueryBuilder('m')
            ->select('IDENTITY(m.upload) AS upload', 'COUNT(m.id) AS toParse')
            ->where('IDENTITY(m.upload) IN (:uploads)')
            ->andWhere('m.duplicateOf IS NULL')
            ->andWhere('m.parsingState IN (:states)')
            ->setParameter('uploads', $uploadIds)
            ->setParameter('states', [ParsingState::NotParsed, ParsingState::Failed])
            ->groupBy('m.upload')
            ->getQuery()
            ->getArrayResult();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(int) $row['upload']] = (int) $row['toParse'];
        }

        return $counts;
    }
}
