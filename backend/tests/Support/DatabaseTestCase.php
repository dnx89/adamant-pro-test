<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Dto\Result\Act\ActTotalsLine;
use App\Service\Act\ActTotalsCalculator;
use App\Service\Estimate\EstimateLoader;
use App\Service\Team\TeamLoader;
use Brick\Math\BigDecimal;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Starts every test on an empty test database with the estimate and the chat team loaded. Tables are
 * truncated rather than rolled back, so rows committed by other processes are cleared too. It also
 * sends JSON requests and chat files to the API,
 * finds an estimate line by its number, adds works, reads them back, creates acts from them and
 * saves act drafts with the sums the draft form would show.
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
        FakeLanguageModel::reset();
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
        $this->loadTeam();
    }

    protected function loadEstimate(): void
    {
        static::getContainer()->get(EstimateLoader::class)->load((string) file_get_contents('/data/koshtorys.json'));
        static::getContainer()->get('doctrine')->getManager()->clear();
    }

    protected function loadTeam(): void
    {
        static::getContainer()->get(TeamLoader::class)->load((string) file_get_contents('/data/komanda.json'));
        static::getContainer()->get('doctrine')->getManager()->clear();
    }

    /**
     * Uploads a copy of the file, so the original survives the upload moving it.
     *
     * @return array<mixed>
     */
    protected function uploadFile(string $path, ?string $fileName = null): array
    {
        $copy = (string) tempnam(sys_get_temp_dir(), 'upload');
        copy($path, $copy);
        $file = new UploadedFile($copy, $fileName ?? basename($path), 'application/json', null, true);
        $this->client->request('POST', '/api/uploads', [], ['file' => $file]);

        return $this->responseJson();
    }

    /**
     * @return array<mixed>
     */
    protected function uploadSampleMessages(): array
    {
        return $this->uploadFile('/data/povidomlennya.json');
    }

    protected function fixture(string $relativePath): string
    {
        return dirname(__DIR__) . '/Fixtures/' . $relativePath;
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

    /**
     * Sends, approves or cancels an act.
     *
     * @return array<mixed>
     */
    protected function actAction(int $actId, string $action): array
    {
        return $this->sendJson('POST', sprintf('/api/acts/%d/%s', $actId, $action));
    }

    /**
     * Saves the draft with these quantities and the sums the draft form would show for them.
     *
     * @param array<int, string> $quantities by work id
     * @return array<mixed>
     */
    protected function saveDraft(int $actId, array $quantities, ?string $periodFrom = null, ?string $periodTo = null): array
    {
        $act = $this->getJson(sprintf('/api/acts/%d', $actId));
        $items = [];
        foreach ($quantities as $workId => $quantity) {
            $items[] = ['workId' => $workId, 'quantity' => $quantity];
        }

        return $this->sendJson('PUT', sprintf('/api/acts/%d', $actId), [
            'periodFrom' => $periodFrom ?? $act['periodFrom'],
            'periodTo' => $periodTo ?? $act['periodTo'],
            'items' => $items,
            'totals' => $this->draftTotals($actId, $quantities),
        ]);
    }

    /**
     * The sums the draft form shows for these quantities: a work already in the act keeps the price
     * of its act line, a new one takes the current price of its estimate line, and an additional
     * work is a line of its own at its own price.
     *
     * @param array<int, string> $quantities by work id
     * @return array{lines: list<array<string, int|string>>, sumWithoutVat: string, vat: string, total: string}
     */
    protected function draftTotals(int $actId, array $quantities): array
    {
        $act = $this->getJson(sprintf('/api/acts/%d', $actId));
        $placed = [];
        foreach ($act['lines'] as $line) {
            foreach ($line['works'] as $work) {
                $placed[$work['workId']] = [$line['estimateLineId'], $line['price']];
            }
        }
        $prices = array_column($this->getJson('/api/estimate'), 'price', 'id');
        $works = array_column($this->getJson('/api/works'), null, 'id');

        $lines = [];
        foreach ($quantities as $workId => $quantity) {
            if (BigDecimal::of($quantity)->isZero()) {
                continue;
            }
            if ($works[$workId]['estimateLineId'] === null) {
                $lines['work ' . $workId] = ['additionalWorkId' => $workId, 'price' => $placed[$workId][1] ?? $works[$workId]['price'], 'quantity' => BigDecimal::of($quantity)];
                continue;
            }
            [$lineId, $price] = $placed[$workId] ?? [$works[$workId]['estimateLineId'], $prices[$works[$workId]['estimateLineId']]];
            $key = $lineId . '@' . $price;
            $lines[$key] ??= ['estimateLineId' => $lineId, 'price' => $price, 'quantity' => BigDecimal::zero()];
            $lines[$key]['quantity'] = $lines[$key]['quantity']->plus($quantity);
        }
        $totals = (new ActTotalsCalculator())->calculate(array_map(
            static fn (array $line): ActTotalsLine => new ActTotalsLine($line['quantity'], BigDecimal::of($line['price'])),
            array_values($lines),
        ));

        $shown = [];
        foreach (array_values($lines) as $index => $line) {
            $shown[] = [
                ...(isset($line['additionalWorkId']) ? ['additionalWorkId' => $line['additionalWorkId']] : ['estimateLineId' => $line['estimateLineId']]),
                'price' => $line['price'],
                'sum' => $totals->lineSums[$index]->toString(),
            ];
        }

        return [
            'lines' => $shown,
            'sumWithoutVat' => $totals->sumWithoutVat->toString(),
            'vat' => $totals->vat->toString(),
            'total' => $totals->total->toString(),
        ];
    }

    /**
     * Uploads the sample chat and parses it with the reference answer.
     *
     * @return array<mixed> the summary of the parse call
     */
    protected function parseSampleChat(): array
    {
        $this->uploadSampleMessages();
        FakeLanguageModel::queueFixture('sample-answer.json');

        return $this->sendJson('POST', '/api/parse');
    }

    /**
     * @return array<string, mixed>
     */
    protected function message(string $externalId): array
    {
        $found = $this->getJson('/api/messages?message=' . rawurlencode($externalId));
        self::assertCount(1, $found, sprintf('Message %s is not listed.', $externalId));

        return $found[0];
    }

    /**
     * The first proposal of the message of this kind, on this estimate line when one is given.
     *
     * @return array<string, mixed>
     */
    protected function proposal(string $externalId, string $kind = 'work', ?int $lineNumber = null): array
    {
        foreach ($this->message($externalId)['proposals'] as $proposal) {
            if ($proposal['kind'] === $kind && ($lineNumber === null || $proposal['estimateLineNumber'] === $lineNumber)) {
                return $proposal;
            }
        }
        self::fail(sprintf('Message %s has no %s proposal%s.', $externalId, $kind, $lineNumber !== null ? ' on line ' . $lineNumber : ''));
    }
}
