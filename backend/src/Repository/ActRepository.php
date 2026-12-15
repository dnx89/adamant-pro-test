<?php

declare(strict_types=1);

namespace App\Repository;

use App\Dto\Result\Act\ActTotalsLine;
use App\Entity\Act;
use App\Enum\ActStatus;
use Brick\Math\BigDecimal;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\LockMode;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Act>
 */
final class ActRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Act::class);
    }

    /**
     * The act, locked until the transaction ends; null when there is no such act.
     */
    public function findForUpdate(int $id): ?Act
    {
        return $this->find($id, LockMode::PESSIMISTIC_WRITE);
    }

    /**
     * The number for a new act: one above the highest used, cancelled acts included. Locks the table
     * against other writes until the transaction ends, so two acts created at the same time never get
     * the same number.
     */
    public function nextNumber(): int
    {
        $connection = $this->getEntityManager()->getConnection();
        $connection->executeStatement('LOCK TABLE act IN SHARE ROW EXCLUSIVE MODE');

        return 1 + (int) $connection->fetchOne('SELECT COALESCE(MAX(number), 0) FROM act');
    }

    /**
     * All acts by number, each with its lines as pairs of quantity and price.
     *
     * @return list<array{act: array<string, mixed>, lines: list<ActTotalsLine>}>
     */
    public function findListRows(): array
    {
        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            'SELECT a.id, a.number, a.period_from, a.period_to, a.status, aw.price, SUM(aw.quantity) AS quantity
             FROM act a
             LEFT JOIN act_work aw ON aw.act_id = a.id
             LEFT JOIN work w ON w.id = aw.work_id
             GROUP BY a.id, w.estimate_line_id, aw.price, CASE WHEN w.estimate_line_id IS NULL THEN w.id END
             ORDER BY a.number',
        );

        $acts = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $acts[$id] ??= ['act' => $row, 'lines' => []];
            if ($row['price'] !== null) {
                $acts[$id]['lines'][] = new ActTotalsLine(BigDecimal::of((string) $row['quantity']), BigDecimal::of((string) $row['price']));
            }
        }

        return array_values($acts);
    }

    /**
     * One act and every work it takes from, works of one line next to each other in the order of
     * the lines; null when there is no such act.
     *
     * @return array{act: array<string, mixed>, works: list<array<string, mixed>>}|null
     */
    public function findDetailsRows(int $id): ?array
    {
        $connection = $this->getEntityManager()->getConnection();
        $act = $connection->fetchAssociative('SELECT id, number, period_from, period_to, status FROM act WHERE id = ?', [$id]);
        if ($act === false) {
            return null;
        }

        $rows = $connection->fetchAllAssociative(
            'SELECT aw.work_id, aw.quantity, aw.price, w.estimate_line_id, e.number,
                    COALESCE(e.name, w.name) AS name, COALESCE(e.unit, w.unit) AS unit, w.comment, w.performed_at, w.status,
                    w.quantity AS work_quantity, COALESCE(o.taken, 0) AS taken_by_others
             FROM act_work aw
             JOIN work w ON w.id = aw.work_id
             LEFT JOIN estimate_line e ON e.id = w.estimate_line_id
             LEFT JOIN (' . ActWorkRepository::takenByWorkSql(true) . ') o ON o.work_id = aw.work_id
             WHERE aw.act_id = :act
             ORDER BY e.number NULLS LAST, name, aw.price, w.id',
            ['act' => $id, 'except' => $id, 'holding' => ActStatus::holdingVolumeValues()],
            ['holding' => ArrayParameterType::STRING],
        );

        return ['act' => $act, 'works' => $rows];
    }
}
