<?php

declare(strict_types=1);

namespace App\Repository;

use App\Dto\Result\Work\WorkDto;
use App\Entity\Work;
use App\Enum\WorkStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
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
     * All works for the works screen: by estimate line number, additional works after them by name,
     * rejected works last.
     *
     * @return list<WorkDto>
     */
    public function findDtoList(): array
    {
        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            'SELECT w.id, w.estimate_line_id, l.number, COALESCE(l.name, w.name) AS name, COALESCE(l.unit, w.unit) AS unit,
                    w.price, w.quantity, w.comment, w.status
             FROM work w
             LEFT JOIN estimate_line l ON l.id = w.estimate_line_id
             ORDER BY w.status = :rejected, l.number NULLS LAST, w.name, w.id',
            ['rejected' => WorkStatus::Rejected->value],
        );

        return array_map(static fn (array $row): WorkDto => new WorkDto(
            (int) $row['id'],
            $row['estimate_line_id'] !== null ? (int) $row['estimate_line_id'] : null,
            $row['number'] !== null ? (int) $row['number'] : null,
            (string) $row['name'],
            (string) $row['unit'],
            $row['price'] !== null ? (string) $row['price'] : null,
            (string) $row['quantity'],
            $row['comment'],
            $row['status'] === WorkStatus::Rejected->value,
        ), $rows);
    }
}
