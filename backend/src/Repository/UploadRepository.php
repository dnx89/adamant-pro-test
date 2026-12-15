<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Upload;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Upload>
 */
final class UploadRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Upload::class);
    }

    /**
     * @return list<Upload>
     */
    public function findNewestFirst(): array
    {
        return $this->findBy([], ['uploadedAt' => 'DESC', 'id' => 'DESC']);
    }
}
