<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Service\Estimate\EstimateLoader;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Starts every test on an empty test database. Tables are truncated rather than rolled back, so
 * rows committed by other processes are cleared too. It also sends JSON requests to the API,
 * finds an estimate line by its number, adds works, reads them back and creates acts from them.
 */
abstract class DatabaseTestCase extends WebTestCase
{
    /**
     * The date and time every test work is done at, with the Kyiv winter offset.
     */
    protected const PERFORMED_AT = '2026-12-01T09:00:00+02:00';

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = static::createClient();

        $connection = $this->connection();
        $databaseName = (string) $connection->getDatabase();
        if (!str_ends_with($databaseName, '_test')) {
            self::fail(sprintf('Tests must run on a database whose name ends in "_test", got "%s".', $databaseName));
        }

        $tables = $connection->fetchFirstColumn(
            "SELECT tablename FROM pg_tables WHERE schemaname = 'public' AND tablename <> 'doctrine_migration_versions'"
        );
        if ($tables !== []) {
            $connection->executeStatement(sprintf(
                'TRUNCATE %s RESTART IDENTITY CASCADE',
                implode(', ', array_map(static fn (string $table): string => '"' . $table . '"', $tables))
            ));
        }

        $this->loadEstimate();
    }

    protected function loadEstimate(): void
    {
        static::getContainer()->get(EstimateLoader::class)->load((string) file_get_contents('/data/koshtorys.json'));
        static::getContainer()->get('doctrine')->getManager()->clear();
    }

    protected function connection(): Connection
    {
        return static::getContainer()->get(Connection::class);
    }

    /**
     * @return array<mixed>
     */
    protected function getJson(string $uri): array
    {
        $this->client->request('GET', $uri);
        self::assertResponseIsSuccessful();

        return $this->responseJson();
    }

    /**
     * @param array<string, mixed> $body
     * @return array<mixed>
     */
    protected function sendJson(string $method, string $uri, array $body = []): array
    {
        $this->client->request($method, $uri, [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($body, JSON_THROW_ON_ERROR));

        return $this->responseJson();
    }

    /**
     * @return array<mixed>
     */
    protected function responseJson(): array
    {
        $content = (string) $this->client->getResponse()->getContent();

        return $content === '' ? [] : json_decode($content, true, 512, JSON_THROW_ON_ERROR);
    }

    protected function lineId(int $number): int
    {
        return (int) $this->connection()->fetchOne('SELECT id FROM estimate_line WHERE number = ?', [$number]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function estimateLine(int $number): array
    {
        foreach ($this->getJson('/api/estimate') as $line) {
            if ($line['number'] === $number) {
                return $line;
            }
        }
        self::fail(sprintf('Estimate line %d is not listed.', $number));
    }

    /**
     * @return array<string, mixed>
     */
    protected function work(int $workId): array
    {
        foreach ($this->getJson('/api/works') as $work) {
            if ($work['id'] === $workId) {
                return $work;
            }
        }
        self::fail(sprintf('Work %d is not listed.', $workId));
    }

    /**
     * The confirmed quantity of an estimate line: the sum of its confirmed works.
     */
    protected function confirmedOnLine(int $number): string
    {
        return (string) $this->connection()->fetchOne(
            'SELECT COALESCE(SUM(w.quantity), 0.00) FROM work w JOIN estimate_line l ON l.id = w.estimate_line_id WHERE l.number = ? AND w.status = ?',
            [$number, 'confirmed'],
        );
    }

    /**
     * Adds a work on an estimate line and returns its id.
     */
    protected function addWork(int $lineNumber, string $quantity, ?string $excess = null): int
    {
        $body = ['estimateLineId' => $this->lineId($lineNumber), 'quantity' => $quantity, 'performedAt' => self::PERFORMED_AT];
        if ($excess !== null) {
            $body['overEstimateConfirmed'] = $excess;
        }
        $result = $this->sendJson('POST', '/api/works', $body);
        self::assertResponseStatusCodeSame(201);

        return $result['workId'];
    }

    /**
     * Adds an additional work and returns its id.
     */
    protected function addAdditionalWork(string $name, string $unit, string $price, string $quantity): int
    {
        $result = $this->sendJson('POST', '/api/works', ['name' => $name, 'unit' => $unit, 'price' => $price, 'quantity' => $quantity, 'performedAt' => self::PERFORMED_AT]);
        self::assertResponseStatusCodeSame(201);

        return $result['workId'];
    }

    /**
     * Creates an act for the first week of December taking everything free in the given works and
     * returns its id.
     *
     * @param list<int> $workIds
     */
    protected function createAct(array $workIds): int
    {
        $items = array_map(fn (int $workId): array => ['workId' => $workId, 'quantity' => $this->work($workId)['free']], $workIds);
        $result = $this->sendJson('POST', '/api/acts', ['periodFrom' => '2026-12-01', 'periodTo' => '2026-12-07', 'items' => $items]);
        self::assertResponseStatusCodeSame(201);

        return $result['actId'];
    }
}
