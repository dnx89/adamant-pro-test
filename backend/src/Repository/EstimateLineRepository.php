<?php

declare(strict_types=1);

namespace App\Repository;

use App\Dto\Result\Estimate\EstimateLineDto;
use App\Entity\EstimateLine;
use App\Enum\ActStatus;
use App\Enum\WorkStatus;
use Brick\Math\BigDecimal;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\LockMode;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<EstimateLine>
 */
final class EstimateLineRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, EstimateLine::class);
    }

    public function findForUpdate(int $id): ?EstimateLine
    {
        return $this->find($id, LockMode::PESSIMISTIC_WRITE);
    }

    /**
     * The number for a new line. Locks the table against other writes until the transaction ends,
     * so two lines added at the same time never get the same number.
     */
    public function nextNumber(): int
    {
        $connection = $this->getEntityManager()->getConnection();
        $connection->executeStatement('LOCK TABLE estimate_line IN SHARE ROW EXCLUSIVE MODE');

        return 1 + (int) $connection->fetchOne('SELECT COALESCE(MAX(number), 0) FROM estimate_line');
    }

    /**
     * All estimate lines that are not deleted, by number, each with its confirmed quantity, the
     * quantity acts holding volume took, the available quantity and the excess over the estimate.
     *
     * @return list<EstimateLineDto>
     */
    public function findEstimateDtoList(): array
    {
        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            'SELECT l.id, l.number, l.name, l.unit, l.price, l.estimate_quantity,
                    COALESCE((SELECT c.confirmed FROM (' . self::confirmedByLineSql() . ') c
                              WHERE c.estimate_line_id = l.id), 0)::numeric(12, 2) AS confirmed,
                    COALESCE((' . ActWorkRepository::takenFromLineSql('l.id') . '), 0)::numeric(12, 2) AS in_acts
             FROM estimate_line l
             WHERE l.deleted_at IS NULL
             ORDER BY l.number',
            ['holding' => ActStatus::holdingVolumeValues(), 'confirmed' => WorkStatus::Confirmed->value],
            ['holding' => ArrayParameterType::STRING],
        );

        return array_map(static function (array $row): EstimateLineDto {
            $confirmed = BigDecimal::of((string) $row['confirmed']);
            $inActs = BigDecimal::of((string) $row['in_acts']);
            $excess = $confirmed->minus((string) $row['estimate_quantity']);

            return new EstimateLineDto(
                (int) $row['id'],
                (int) $row['number'],
                (string) $row['name'],
                (string) $row['unit'],
                (string) $row['price'],
                (string) $row['estimate_quantity'],
                $confirmed->toString(),
                $inActs->toString(),
                $confirmed->minus($inActs)->toString(),
                $excess->isPositive() ? $excess->toString() : null,
            );
        }, $rows);
    }

    /**
     * Whether an act, a cancelled one included, holds a work of the line.
     */
    public function isInAnyAct(EstimateLine $line): bool
    {
        return $this->getEntityManager()->getConnection()->fetchOne(
            'SELECT 1 FROM act_work aw JOIN work w ON w.id = aw.work_id WHERE w.estimate_line_id = :line LIMIT 1',
            ['line' => $line->getId()],
        ) !== false;
    }

    /**
     * Whether the line has a work that is not rejected.
     */
    public function hasWorks(EstimateLine $line): bool
    {
        return $this->getEntityManager()->getConnection()->fetchOne(
            'SELECT 1 FROM work WHERE estimate_line_id = :line AND status <> :rejected LIMIT 1',
            ['line' => $line->getId(), 'rejected' => WorkStatus::Rejected->value],
        ) !== false;
    }

    /**
     * Locks the lines in id order and re-reads them.
     *
     * @param list<EstimateLine> $lines
     */
    public function lockAll(array $lines): void
    {
        usort($lines, static fn (EstimateLine $a, EstimateLine $b): int => $a->getId() <=> $b->getId());
        foreach ($lines as $line) {
            $this->getEntityManager()->refresh($line, LockMode::PESSIMISTIC_WRITE);
        }
    }

    /**
     * The sum of the quantities of the line's confirmed works, read from the database.
     */
    public function confirmedQuantity(EstimateLine $line): string
    {
        return (string) $this->getEntityManager()->getConnection()->fetchOne(
            'SELECT COALESCE(SUM(c.confirmed), 0) FROM (' . self::confirmedByLineSql() . ') c WHERE c.estimate_line_id = :line',
            ['line' => $line->getId(), 'confirmed' => WorkStatus::Confirmed->value],
        );
    }

    /**
     * A subquery giving, per estimate line, the sum of its confirmed works: rows
     * (estimate_line_id, confirmed). The caller binds :confirmed to WorkStatus::Confirmed->value.
     */
    private static function confirmedByLineSql(): string
    {
        return 'SELECT estimate_line_id, SUM(quantity) AS confirmed FROM work WHERE status = :confirmed GROUP BY estimate_line_id';
    }
}
