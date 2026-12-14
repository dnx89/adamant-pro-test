<?php

declare(strict_types=1);

namespace App\Tests\Functional\Estimate;

use App\Tests\Support\DatabaseTestCase;

/**
 * The estimate is loaded from dani/ at start, and a second start changes nothing the engineer did.
 */
final class LoadEstimateTest extends DatabaseTestCase
{
    public function testFirstStartLoadsTheEstimate(): void
    {
        $connection = $this->connection();

        self::assertSame(15, (int) $connection->fetchOne('SELECT count(*) FROM estimate_line'));
        self::assertSame(
            ['unit' => 'м', 'estimate_quantity' => '160.00', 'price' => '16.8700'],
            $connection->fetchAssociative('SELECT unit, estimate_quantity, price FROM estimate_line WHERE number = 3'),
        );
    }

    public function testSecondStartKeepsChangedPrice(): void
    {
        $connection = $this->connection();
        $connection->executeStatement("UPDATE estimate_line SET price = '18.00' WHERE number = 3");

        $this->loadEstimate();

        self::assertSame(15, (int) $connection->fetchOne('SELECT count(*) FROM estimate_line'));
        self::assertSame('18.0000', $connection->fetchOne('SELECT price FROM estimate_line WHERE number = 3'));
    }
}
