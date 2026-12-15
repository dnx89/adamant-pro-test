<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Act;
use App\Entity\ActWork;
use App\Enum\ActStatus;
use Brick\Math\BigDecimal;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ActWork>
 */
final class ActWorkRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ActWork::class);
    }

    /**
     * A subquery giving the quantity acts holding volume took from the works of one estimate line,
     * null when they took nothing. $lineId is the SQL expression of the line's id in the caller's
     * query, such as `l.id`; the caller binds :holding to ActStatus::holdingVolumeValues().
     */
    public static function takenFromLineSql(string $lineId): string
    {
        return 'SELECT SUM(aw.quantity)
                FROM act_work aw
                JOIN act a ON a.id = aw.act_id
                JOIN work w ON w.id = aw.work_id
                WHERE w.estimate_line_id = ' . $lineId . ' AND a.status IN (:holding)';
    }

    /**
     * @return list<ActWork>
     */
    public function findByAct(Act $act): array
    {
        return $this->findBy(['act' => $act], ['id' => 'ASC']);
    }

    /**
     * A subquery giving, per work, the quantity acts holding volume took from it: rows
     * (work_id, taken). The caller binds :holding to ActStatus::holdingVolumeValues(), and with
     * $exceptAct also :except to the id of the act left out.
     */
    public static function takenByWorkSql(bool $exceptAct = false): string
    {
        return 'SELECT aw.work_id, SUM(aw.quantity) AS taken
                FROM act_work aw JOIN act a ON a.id = aw.act_id
                WHERE a.status IN (:holding)' . ($exceptAct ? ' AND aw.act_id <> :except' : '') . '
                GROUP BY aw.work_id';
    }

    /**
     * How much acts that hold volume took from each work, leaving out one act when given.
     *
     * @param list<int> $workIds
     * @return array<int, BigDecimal> by work id, zero for works nothing took from
     */
    public function takenByWorkIds(array $workIds, ?int $exceptActId = null): array
    {
        $taken = array_fill_keys($workIds, BigDecimal::zero());
        if ($workIds === []) {
            return $taken;
        }

        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            'SELECT t.work_id, t.taken AS quantity FROM (' . self::takenByWorkSql(true) . ') t WHERE t.work_id IN (:works)',
            ['works' => $workIds, 'holding' => ActStatus::holdingVolumeValues(), 'except' => $exceptActId ?? 0],
            ['works' => ArrayParameterType::INTEGER, 'holding' => ArrayParameterType::STRING],
        );
        foreach ($rows as $row) {
            $taken[(int) $row['work_id']] = BigDecimal::of((string) $row['quantity']);
        }

        return $taken;
    }
}
