<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Service\Estimate\EstimateLoader;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Starts every test on an empty test database. Tables are truncated rather than rolled back, so
 * rows committed by other processes are cleared too. It also sends JSON requests to the API
 * and finds an estimate line by its number.
 */
abstract class DatabaseTestCase extends WebTestCase
{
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
}
