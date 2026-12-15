<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ChatMessage;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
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
}
