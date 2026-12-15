<?php

declare(strict_types=1);

namespace App\Tests\Functional\Work;

use App\Tests\Support\DatabaseTestCase;

final class ChangeWorkTest extends DatabaseTestCase
{
    public function testQuantityIsChanged(): void
    {
        $workId = $this->addWork(3, '35');

        $this->sendJson('PATCH', sprintf('/api/works/%d', $workId), ['estimateLineId' => $this->lineId(3), 'quantity' => '40.5', 'performedAt' => self::PERFORMED_AT]);

        self::assertResponseIsSuccessful();
        self::assertSame('40.50', $this->work($workId)['quantity']);
        self::assertSame('40.50', $this->confirmedOnLine(3));
    }

    public function testIncreaseAboveTheEstimateAsksOnlyForTheIncrease(): void
    {
        $workId = $this->addWork(9, '1');

        $refusal = $this->sendJson('PATCH', sprintf('/api/works/%d', $workId), ['estimateLineId' => $this->lineId(9), 'quantity' => '2', 'performedAt' => self::PERFORMED_AT]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('1.00', $refusal['error']['details']['excess']);

        $this->sendJson('PATCH', sprintf('/api/works/%d', $workId), ['estimateLineId' => $this->lineId(9), 'quantity' => '2', 'performedAt' => self::PERFORMED_AT, 'overEstimateConfirmed' => '1.00']);

        self::assertResponseIsSuccessful();
        self::assertSame('2.00', $this->confirmedOnLine(9));
    }

    public function testDateIsChanged(): void
    {
        $workId = $this->addWork(3, '35');

        $this->sendJson('PATCH', sprintf('/api/works/%d', $workId), ['estimateLineId' => $this->lineId(3), 'quantity' => '35', 'performedAt' => '2026-11-03T16:30:00+02:00']);

        self::assertResponseIsSuccessful();
        self::assertSame('2026-11-03T14:30:00+00:00', $this->work($workId)['performedAt']);
    }

    public function testWorkMovedToAnotherLine(): void
    {
        $workId = $this->addWork(3, '35');

        $this->sendJson('PATCH', sprintf('/api/works/%d', $workId), ['estimateLineId' => $this->lineId(2), 'quantity' => '35', 'performedAt' => self::PERFORMED_AT]);

        self::assertResponseIsSuccessful();
        self::assertSame(['0.00', '35.00'], [$this->confirmedOnLine(3), $this->confirmedOnLine(2)]);
    }

    public function testAdditionalWorkDetailsAreChanged(): void
    {
        $workId = $this->addAdditionalWork('Монтаж датчика руху', 'шт', '150', '3');

        $this->sendJson('PATCH', sprintf('/api/works/%d', $workId), ['name' => 'Монтаж датчика руху стельового', 'unit' => 'шт', 'price' => '165.50', 'quantity' => '4', 'performedAt' => self::PERFORMED_AT]);

        self::assertResponseIsSuccessful();
        $work = $this->work($workId);
        self::assertSame(['Монтаж датчика руху стельового', '165.5000', '4.00'], [$work['name'], $work['price'], $work['quantity']]);
    }

    public function testKindOfWorkStaysAsItIs(): void
    {
        $workId = $this->addAdditionalWork('Монтаж датчика руху', 'шт', '150', '3');

        $refusal = $this->sendJson('PATCH', sprintf('/api/works/%d', $workId), ['estimateLineId' => $this->lineId(8), 'quantity' => '3', 'performedAt' => self::PERFORMED_AT]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('work_kind_unchanged', $refusal['error']['code']);
    }

    public function testRejectedWorkIsKeptAndNoLongerCounts(): void
    {
        $workId = $this->addWork(3, '35');

        $this->sendJson('POST', sprintf('/api/works/%d/reject', $workId));

        self::assertResponseIsSuccessful();
        self::assertTrue($this->work($workId)['rejected']);
        self::assertSame('0.00', $this->confirmedOnLine(3));

        $this->sendJson('POST', sprintf('/api/works/%d/reject', $workId));
        self::assertResponseStatusCodeSame(409);
        $refusal = $this->sendJson('PATCH', sprintf('/api/works/%d', $workId), ['estimateLineId' => $this->lineId(3), 'quantity' => '30', 'performedAt' => self::PERFORMED_AT]);
        self::assertSame('work_rejected', $refusal['error']['code']);
    }

    public function testRestoredWorkCountsAgain(): void
    {
        $workId = $this->addWork(3, '35');
        $this->sendJson('POST', sprintf('/api/works/%d/reject', $workId));

        $this->sendJson('POST', sprintf('/api/works/%d/restore', $workId), ['overEstimateConfirmed' => null]);

        self::assertResponseIsSuccessful();
        self::assertFalse($this->work($workId)['rejected']);
        self::assertSame('35.00', $this->confirmedOnLine(3));

        $refusal = $this->sendJson('POST', sprintf('/api/works/%d/restore', $workId), ['overEstimateConfirmed' => null]);
        self::assertSame('work_not_rejected', $refusal['error']['code']);
    }

    public function testRestoreAboveTheEstimateNeedsTheExcess(): void
    {
        $workId = $this->addWork(9, '1');
        $this->sendJson('POST', sprintf('/api/works/%d/reject', $workId));
        $this->addWork(9, '1');

        $refusal = $this->sendJson('POST', sprintf('/api/works/%d/restore', $workId), ['overEstimateConfirmed' => null]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame(['over_estimate_confirmation_required', '1.00'], [$refusal['error']['code'], $refusal['error']['details']['excess']]);

        $this->sendJson('POST', sprintf('/api/works/%d/restore', $workId), ['overEstimateConfirmed' => '1']);

        self::assertResponseIsSuccessful();
        self::assertSame('2.00', $this->confirmedOnLine(9));
    }
}
