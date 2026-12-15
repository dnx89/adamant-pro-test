<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ActWork;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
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
}
