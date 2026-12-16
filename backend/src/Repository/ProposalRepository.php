<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ChatMessage;
use App\Entity\EstimateLine;
use App\Entity\Proposal;
use App\Enum\ProposalKind;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Proposal>
 */
final class ProposalRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Proposal::class);
    }

    /**
     * The work proposal a message made on an estimate line, locked for writing.
     */
    public function findWorkProposalOfMessageOnLineForUpdate(ChatMessage $message, EstimateLine $line): ?Proposal
    {
        return $this
            ->createQueryBuilder('p')
            ->where('p.message = :message')
            ->andWhere('p.estimateLine = :line')
            ->andWhere('p.kind = :kind')
            ->setParameter('message', $message)
            ->setParameter('line', $line)
            ->setParameter('kind', ProposalKind::Work)
            ->orderBy('p.id')
            ->setMaxResults(1)
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getOneOrNullResult();
    }

    /**
     * Locks the proposal's row for writing and reads it again, so a decision made in between is seen.
     */
    public function lock(Proposal $proposal): void
    {
        $this->getEntityManager()->refresh($proposal, LockMode::PESSIMISTIC_WRITE);
    }

    /**
     * The proposals of the given messages, with the messages they refer to, in the order made.
     *
     * @param list<int> $messageIds
     * @return list<Proposal>
     */
    public function findByMessages(array $messageIds): array
    {
        if ($messageIds === []) {
            return [];
        }

        return $this
            ->createQueryBuilder('p')
            ->addSelect('a', 'l', 'c')
            ->leftJoin('p.askingMessage', 'a')
            ->leftJoin('p.linkedMessage', 'l')
            ->leftJoin('p.correctingMessage', 'c')
            ->where('IDENTITY(p.message) IN (:ids)')
            ->setParameter('ids', $messageIds)
            ->orderBy('p.id')
            ->getQuery()
            ->getResult();
    }
}
