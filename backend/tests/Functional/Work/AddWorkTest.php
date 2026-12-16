<?php

declare(strict_types=1);

namespace App\Tests\Functional\Work;

use App\Tests\Support\DatabaseTestCase;

final class AddWorkTest extends DatabaseTestCase
{
    public function testWorkOnAnEstimateLine(): void
    {
        $result = $this->sendJson('POST', '/api/works', ['estimateLineId' => $this->lineId(11), 'quantity' => '7', 'performedAt' => self::PERFORMED_AT, 'comment' => 'повідомили телефоном']);

        self::assertResponseStatusCodeSame(201);
        $work = $this->work($result['workId']);
        self::assertSame([11, 'шт', null, '7.00', 'повідомили телефоном', false], [$work['estimateLineNumber'], $work['unit'], $work['price'], $work['quantity'], $work['comment'], $work['rejected']]);
        self::assertSame('7.00', $this->estimateLine(11)['confirmed']);
    }

    public function testWorkAddedFromAMessageKeepsIt(): void
    {
        $this->uploadSampleMessages();
        $messageId = $this->message('m16')['id'];

        $result = $this->sendJson('POST', '/api/works', ['estimateLineId' => $this->lineId(11), 'quantity' => '7', 'performedAt' => self::PERFORMED_AT, 'sourceMessageId' => $messageId]);

        self::assertResponseStatusCodeSame(201);
        self::assertSame('m16', $this->work($result['workId'])['sourceMessageExternalId']);
        self::assertSame([[11, '7.00', false]], array_map(static fn (array $work): array => [$work['estimateLineNumber'], $work['quantity'], $work['rejected']], $this->message('m16')['works']));
    }

    public function testUnknownMessageIsRefused(): void
    {
        $refusal = $this->sendJson('POST', '/api/works', ['estimateLineId' => $this->lineId(11), 'quantity' => '7', 'performedAt' => self::PERFORMED_AT, 'sourceMessageId' => 999999]);

        self::assertResponseStatusCodeSame(404);
        self::assertSame(['message_not_found', ['sourceMessageId']], [$refusal['error']['code'], array_keys($refusal['error']['details']['fields'])]);
        self::assertSame('0.00', $this->confirmedOnLine(11));
    }

    public function testCommentIsOptional(): void
    {
        $workId = $this->addWork(8, '1');

        self::assertNull($this->work($workId)['comment']);
        self::assertSame('1.00', $this->confirmedOnLine(8));
    }

    public function testDateIsKeptAsTheSameMoment(): void
    {
        $workId = $this->addWork(8, '1');

        self::assertSame('2026-12-01T07:00:00+00:00', $this->work($workId)['performedAt']);
    }

    public function testWorkNeedsADateWithAnOffset(): void
    {
        $refusal = $this->sendJson('POST', '/api/works', ['estimateLineId' => $this->lineId(8), 'quantity' => '1', 'performedAt' => '2026-12-01T09:00']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['performedAt'], array_keys($refusal['error']['details']['fields']));

        $refusal = $this->sendJson('POST', '/api/works', ['estimateLineId' => $this->lineId(8), 'quantity' => '1']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('Вкажіть дату й час роботи.', $refusal['error']['details']['fields']['performedAt']['message'] ?? null);
        self::assertSame([], $this->getJson('/api/works'));
    }

    public function testAdditionalWork(): void
    {
        $workId = $this->addAdditionalWork('Монтаж датчика руху', 'шт', '150.125', '3');

        $work = $this->work($workId);
        self::assertSame([null, null, 'Монтаж датчика руху', 'шт', '150.1250', '3.00'], [$work['estimateLineId'], $work['estimateLineNumber'], $work['name'], $work['unit'], $work['price'], $work['quantity']]);
    }

    public function testAdditionalWorkNeedsItsPrice(): void
    {
        $refusal = $this->sendJson('POST', '/api/works', ['name' => 'Монтаж датчика руху', 'unit' => 'шт', 'quantity' => '3', 'performedAt' => self::PERFORMED_AT]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame(['price'], array_keys($refusal['error']['details']['fields']));
        self::assertSame([], $this->getJson('/api/works'));
    }

    public function testLineAndAdditionalDetailsTogetherAreRefused(): void
    {
        $refusal = $this->sendJson('POST', '/api/works', ['estimateLineId' => $this->lineId(8), 'name' => 'Щось', 'unit' => 'шт', 'price' => '10', 'quantity' => '1', 'performedAt' => self::PERFORMED_AT]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('line_or_additional_details', $refusal['error']['code']);
    }

    public function testFractionOfPiecesIsRefused(): void
    {
        $refusal = $this->sendJson('POST', '/api/works', ['estimateLineId' => $this->lineId(8), 'quantity' => '2.5', 'performedAt' => self::PERFORMED_AT]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('quantity_fraction_for_unit', $refusal['error']['code']);
    }

    public function testAboveTheEstimateNeedsTheExcess(): void
    {
        $refusal = $this->sendJson('POST', '/api/works', ['estimateLineId' => $this->lineId(9), 'quantity' => '2', 'performedAt' => self::PERFORMED_AT]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame(['over_estimate_confirmation_required', '1.00'], [$refusal['error']['code'], $refusal['error']['details']['excess']]);
        self::assertSame('0.00', $this->confirmedOnLine(9));

        $this->addWork(9, '2', '1');

        self::assertSame('2.00', $this->confirmedOnLine(9));
        self::assertSame('1.00', $this->estimateLine(9)['overEstimate']);
    }

    public function testAWrongExcessIsAskedAgain(): void
    {
        $refusal = $this->sendJson('POST', '/api/works', ['estimateLineId' => $this->lineId(9), 'quantity' => '3', 'performedAt' => self::PERFORMED_AT, 'overEstimateConfirmed' => '1']);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('2.00', $refusal['error']['details']['excess']);
    }
}
