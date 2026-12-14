<?php

declare(strict_types=1);

namespace App\Service\Estimate;

use App\Dto\Import\Estimate\EstimateFileDto;
use App\Entity\EstimateLine;
use App\Enum\Unit;
use App\Repository\EstimateLineRepository;
use App\ValueObject\Money;
use App\ValueObject\Quantity;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Serializer\SerializerInterface;

/**
 * Creates the estimate lines from the task's JSON file; a line of the file that breaks a rule is
 * skipped and logged. An estimate that already has lines is left as it is, so prices changed and
 * lines added by the engineer survive a restart.
 */
final class EstimateLoader
{
    public function __construct(
        private readonly SerializerInterface $serializer,
        private readonly EstimateLineRepository $lines,
        private readonly EntityManagerInterface $entityManager,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @return bool false when the estimate already had lines and nothing was loaded
     */
    public function load(string $estimateJson): bool
    {
        $estimate = $this->serializer->deserialize($estimateJson, EstimateFileDto::class, 'json');

        if ($this->lines->count([]) > 0) {
            return false;
        }

        foreach ($estimate->lines as $line) {
            try {
                $unit = Unit::from($line->unit);
                $this->entityManager->persist(new EstimateLine(
                    $line->id,
                    $line->name,
                    $unit,
                    Quantity::of((string) $line->qty, $unit)->toString(),
                    Money::price($line->price),
                ));
            } catch (\Throwable $error) {
                $this->logger->error(sprintf('Estimate line %d skipped: %s', $line->id, $error->getMessage()));
            }
        }

        $this->entityManager->flush();

        return true;
    }
}
