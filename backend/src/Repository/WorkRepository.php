<?php

declare(strict_types=1);

namespace App\Repository;

use App\Dto\Result\Work\SelectableWorkDto;
use App\Dto\Result\Work\WorkDto;
use App\Entity\Work;
use App\Enum\ActStatus;
use App\Enum\WorkStatus;
use Brick\Math\BigDecimal;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\LockMode;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Work>
 */
final class WorkRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Work::class);
    }

    /**
     * Locks the works in id order and re-reads them.
     *
     * @param list<Work> $works
     */
    public function lockAll(array $works): void
    {
        usort($works, static fn (Work $a, Work $b): int => $a->getId() <=> $b->getId());
        foreach ($works as $work) {
            $this->getEntityManager()->refresh($work, LockMode::PESSIMISTIC_WRITE);
        }
    }

    /**
     * The works with the given ids, locked in id order; an id no work has is missing from the result.
     *
     * @param list<int> $ids
     * @return array<int, Work> by id
     */
    public function findAndLockByIds(array $ids): array
    {
        $works = $this->createQueryBuilder('w')
            ->where('w.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->orderBy('w.id')
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getResult();

        $byId = [];
        foreach ($works as $work) {
            $byId[$work->getId()] = $work;
        }

        return $byId;
    }

    /**
     * All works for the works screen, with what acts holding volume took from each, what is free and
     * the message each came from: by estimate line number, additional works after them by name,
     * rejected works last.
     *
     * @return list<WorkDto>
     */
    public function findDtoList(): array
    {
        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            'SELECT w.id, w.estimate_line_id, l.number, COALESCE(l.name, w.name) AS name, COALESCE(l.unit, w.unit) AS unit,
                    w.price, w.quantity, w.comment, w.performed_at, w.status, COALESCE(t.taken, 0)::numeric(12, 2) AS in_acts,
                    m.external_id AS source_message_external_id
             FROM work w
             LEFT JOIN estimate_line l ON l.id = w.estimate_line_id
             LEFT JOIN chat_message m ON m.id = w.source_message_id
             LEFT JOIN (' . ActWorkRepository::takenByWorkSql() . ') t ON t.work_id = w.id
             ORDER BY w.status = :rejected, l.number NULLS LAST, w.name, w.id',
            ['rejected' => WorkStatus::Rejected->value, 'holding' => ActStatus::holdingVolumeValues()],
            ['holding' => ArrayParameterType::STRING],
        );

        return array_map(static function (array $row): WorkDto {
            $rejected = $row['status'] === WorkStatus::Rejected->value;
            $free = $rejected ? BigDecimal::zero()->toScale(2) : BigDecimal::of((string) $row['quantity'])->minus((string) $row['in_acts']);

            return new WorkDto(
                (int) $row['id'],
                $row['estimate_line_id'] !== null ? (int) $row['estimate_line_id'] : null,
                $row['number'] !== null ? (int) $row['number'] : null,
                (string) $row['name'],
                (string) $row['unit'],
                $row['price'] !== null ? (string) $row['price'] : null,
                (string) $row['quantity'],
                (string) $row['in_acts'],
                $free->toString(),
                $row['comment'],
                (new \DateTimeImmutable((string) $row['performed_at']))->format(\DateTimeInterface::ATOM),
                $row['source_message_external_id'],
                $rejected,
            );
        }, $rows);
    }

    /**
     * The works that came from the given messages, with their estimate lines, in the order added.
     *
     * @param list<int> $messageIds
     * @return list<Work>
     */
    public function findBySourceMessages(array $messageIds): array
    {
        if ($messageIds === []) {
            return [];
        }

        return $this
            ->createQueryBuilder('w')
            ->addSelect('l')
            ->leftJoin('w.estimateLine', 'l')
            ->where('IDENTITY(w.sourceMessage) IN (:ids)')
            ->setParameter('ids', $messageIds)
            ->orderBy('w.id')
            ->getQuery()
            ->getResult();
    }

    /**
     * Works that can still be added to an act, by estimate line number, additional works after them
     * by name.
     *
     * @return list<SelectableWorkDto>
     */
    public function findSelectableDtoList(): array
    {
        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            'SELECT w.id, w.estimate_line_id, l.number, COALESCE(l.name, w.name) AS name, COALESCE(l.unit, w.unit) AS unit,
                    COALESCE(l.price, w.price) AS price, (w.quantity - COALESCE(t.taken, 0))::numeric(12, 2) AS free,
                    w.comment, w.performed_at
             FROM work w
             LEFT JOIN estimate_line l ON l.id = w.estimate_line_id
             LEFT JOIN (' . ActWorkRepository::takenByWorkSql() . ') t ON t.work_id = w.id
             WHERE w.status = :confirmed AND w.quantity > COALESCE(t.taken, 0)
             ORDER BY l.number NULLS LAST, name, w.id',
            ['confirmed' => WorkStatus::Confirmed->value, 'holding' => ActStatus::holdingVolumeValues()],
            ['holding' => ArrayParameterType::STRING],
        );

        return array_map(static fn (array $row): SelectableWorkDto => new SelectableWorkDto(
            (int) $row['id'],
            $row['estimate_line_id'] !== null ? (int) $row['estimate_line_id'] : null,
            $row['number'] !== null ? (int) $row['number'] : null,
            (string) $row['name'],
            (string) $row['unit'],
            (string) $row['price'],
            (string) $row['free'],
            $row['comment'],
            (new \DateTimeImmutable((string) $row['performed_at']))->format(\DateTimeInterface::ATOM),
        ), $rows);
    }
}
