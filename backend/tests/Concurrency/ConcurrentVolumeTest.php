<?php

declare(strict_types=1);

namespace App\Tests\Concurrency;

use App\Tests\Support\DatabaseTestCase;
use Symfony\Component\Process\Process;

/**
 * Two requests taking the same volume at the same moment, run as separate processes against the
 * real database: exactly one of them gets it and no work ever has more taken than its quantity.
 */
final class ConcurrentVolumeTest extends DatabaseTestCase
{
    private const ROUNDS = 3;

    private int $work35;
    private int $work2;
    private int $work150;

    protected function setUp(): void
    {
        parent::setUp();
        $this->work35 = $this->addWork(3, '35');
        $this->work2 = $this->addWork(8, '2');
        $this->work150 = $this->addWork(3, '150', '25.00');
    }

    public function testTwoNewActsWithTheSameWorkAtOnce(): void
    {
        for ($round = 1; $round <= self::ROUNDS; ++$round) {
            $create = ['periodFrom' => '2026-12-01', 'periodTo' => '2026-12-07', 'items' => [['workId' => $this->work150, 'quantity' => '150']]];

            $results = $this->race(['create-act', $create], ['create-act', $create]);

            sort($results);
            self::assertSame(['ok', 'taken_above_free'], $results, sprintf('round %d', $round));
            self::assertSame('150.00', $this->takenFrom($this->work150), sprintf('round %d', $round));
            $this->cancelOpenActs();
        }
    }

    public function testTwoDraftsTakingTheSameVolumeAtOnce(): void
    {
        for ($round = 1; $round <= self::ROUNDS; ++$round) {
            $actA = $this->createAct([$this->work35]);
            $actB = $this->createAct([$this->work2]);

            $results = $this->race(
                ['save-draft', $this->draftArguments($actA, [$this->work35 => '35', $this->work150 => '150'])],
                ['save-draft', $this->draftArguments($actB, [$this->work2 => '2', $this->work150 => '150'])],
            );

            sort($results);
            self::assertSame(['ok', 'taken_above_free'], $results, sprintf('round %d', $round));
            self::assertSame('150.00', $this->takenFrom($this->work150), sprintf('round %d', $round));
            $this->cancelOpenActs();
        }
    }

    /**
     * Starts both actions behind a barrier and releases them together.
     *
     * @param array{string, array<string, mixed>} $first
     * @param array{string, array<string, mixed>} $second
     * @return list<string>
     */
    private function race(array $first, array $second): array
    {
        $connection = $this->connection();
        $connection->executeQuery('SELECT pg_advisory_lock(4242)');

        $processes = [];
        foreach ([$first, $second] as [$action, $arguments]) {
            $process = new Process(
                ['php', 'tests/Concurrency/run_action.php', $action, json_encode($arguments, JSON_THROW_ON_ERROR)],
                dirname(__DIR__, 2),
                ['APP_ENV' => 'test', 'TEST_TOKEN' => getenv('TEST_TOKEN') ?: ''],
            );
            $process->start();
            $processes[] = $process;
        }

        // both processes reach the barrier while it is held, so they start their actions together
        usleep(1_000_000);
        $connection->executeQuery('SELECT pg_advisory_unlock(4242)');

        $results = [];
        foreach ($processes as $process) {
            $process->wait();
            self::assertTrue($process->isSuccessful(), $process->getErrorOutput() . $process->getOutput());
            $results[] = trim($process->getOutput());
        }

        return $results;
    }

    /**
     * @param array<int, string> $quantities
     * @return array<string, mixed>
     */
    private function draftArguments(int $actId, array $quantities): array
    {
        $items = [];
        foreach ($quantities as $workId => $quantity) {
            $items[] = ['workId' => $workId, 'quantity' => $quantity];
        }

        return ['actId' => $actId, 'periodFrom' => '2026-12-01', 'periodTo' => '2026-12-07', 'items' => $items, 'totals' => $this->draftTotals($actId, $quantities)];
    }

    private function takenFrom(int $workId): string
    {
        return (string) $this->connection()->fetchOne(
            "SELECT COALESCE(SUM(aw.quantity), 0.00) FROM act_work aw JOIN act a ON a.id = aw.act_id WHERE aw.work_id = ? AND a.status <> 'cancelled'",
            [$workId],
        );
    }

    private function cancelOpenActs(): void
    {
        foreach ($this->getJson('/api/acts') as $act) {
            if (in_array($act['status'], ['draft', 'sent'], true)) {
                $this->actAction($act['id'], 'cancel');
            }
        }
    }
}
