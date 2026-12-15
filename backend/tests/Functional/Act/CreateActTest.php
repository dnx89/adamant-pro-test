<?php

declare(strict_types=1);

namespace App\Tests\Functional\Act;

use App\Tests\Support\DatabaseTestCase;

final class CreateActTest extends DatabaseTestCase
{
    public function testActTakesEverythingFreeAtTheLinePrice(): void
    {
        $first = $this->addWork(3, '35');
        $second = $this->addWork(3, '65');

        $actId = $this->createAct([$first, $second]);
        $act = $this->getJson(sprintf('/api/acts/%d', $actId));

        self::assertSame([1, 'draft', '2026-12-01', '2026-12-07'], [$act['number'], $act['status'], $act['periodFrom'], $act['periodTo']]);
        self::assertCount(1, $act['lines']);
        $line = $act['lines'][0];
        self::assertSame([3, 'м', '100.00', '16.8700'], [$line['estimateLineNumber'], $line['unit'], $line['quantity'], $line['price']]);
        self::assertSame(
            [[$first, '35.00', '2026-12-01T07:00:00+00:00'], [$second, '65.00', '2026-12-01T07:00:00+00:00']],
            array_map(static fn (array $work): array => [$work['workId'], $work['quantity'], $work['performedAt']], $line['works']),
        );
        $listed = array_column($this->getJson('/api/acts'), null, 'id')[$actId];
        self::assertSame(['1687.00', '337.40', '2024.40'], [$listed['sumWithoutVat'], $listed['vat'], $listed['total']]);

        self::assertSame(['35.00', '0.00'], [$this->work($first)['inActs'], $this->work($first)['free']]);
        $estimateLine = $this->estimateLine(3);
        self::assertSame(['100.00', '100.00', '0.00'], [$estimateLine['confirmed'], $estimateLine['inActs'], $estimateLine['available']]);
    }

    public function testActTakesPartOfAWork(): void
    {
        $workId = $this->addWork(3, '35');

        $result = $this->sendJson('POST', '/api/acts', ['periodFrom' => '2026-12-01', 'periodTo' => '2026-12-07', 'items' => [['workId' => $workId, 'quantity' => '20']]]);

        self::assertResponseStatusCodeSame(201);
        self::assertSame('20.00', $this->getJson(sprintf('/api/acts/%d', $result['actId']))['lines'][0]['quantity']);
        self::assertSame(['20.00', '15.00'], [$this->work($workId)['inActs'], $this->work($workId)['free']]);
    }

    public function testMoreThanFreeIsRefusedUnderItsField(): void
    {
        $workId = $this->addWork(3, '35');
        $this->createAct([$workId]);

        $refusal = $this->sendJson('POST', '/api/acts', ['periodFrom' => '2026-12-01', 'periodTo' => '2026-12-07', 'items' => [['workId' => $workId, 'quantity' => '1']]]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('taken_above_free', $refusal['error']['code']);
        self::assertSame(['items[0].quantity' => [
            'message' => 'Вільно лише 0,00 м — більше взяти в акт не можна.',
            'code' => 'taken_above_free',
            'workId' => $workId,
            'free' => '0.00',
            'unit' => 'м',
        ]], $refusal['error']['details']['fields']);
        self::assertCount(1, $this->getJson('/api/acts'));
    }

    public function testEveryQuantityAboveFreeIsRefusedAtOnce(): void
    {
        $items = [['workId' => $this->addWork(3, '35'), 'quantity' => '40'], ['workId' => $this->addWork(3, '65'), 'quantity' => '70']];

        $refusal = $this->sendJson('POST', '/api/acts', ['periodFrom' => '2026-12-01', 'periodTo' => '2026-12-07', 'items' => $items]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame(['rules_violated', ['fields']], [$refusal['error']['code'], array_keys($refusal['error']['details'])]);
        self::assertSame([
            'items[0].quantity' => ['message' => 'Вільно лише 35,00 м — більше взяти в акт не можна.', 'code' => 'taken_above_free', 'workId' => $items[0]['workId'], 'free' => '35.00', 'unit' => 'м'],
            'items[1].quantity' => ['message' => 'Вільно лише 65,00 м — більше взяти в акт не можна.', 'code' => 'taken_above_free', 'workId' => $items[1]['workId'], 'free' => '65.00', 'unit' => 'м'],
        ], $refusal['error']['details']['fields']);
        self::assertSame([], $this->getJson('/api/acts'));
    }

    public function testActTakingNothingIsRefused(): void
    {
        $refusal = $this->sendJson('POST', '/api/acts', ['periodFrom' => '2026-12-01', 'periodTo' => '2026-12-07', 'items' => [['workId' => $this->addWork(3, '35'), 'quantity' => '0']]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['items' => ['message' => 'Оберіть хоча б одну роботу.']], $refusal['error']['details']['fields']);
    }

    public function testNumbersFollowEachOther(): void
    {
        $this->createAct([$this->addWork(3, '35')]);
        $secondId = $this->createAct([$this->addWork(5, '12')]);

        self::assertSame(2, $this->getJson(sprintf('/api/acts/%d', $secondId))['number']);
        self::assertSame([1, 2], array_column($this->getJson('/api/acts'), 'number'));
    }

    public function testNextActTakesTheNewPrice(): void
    {
        $firstAct = $this->createAct([$this->addWork(3, '35')]);
        $this->sendJson('PATCH', sprintf('/api/estimate-lines/%d', $this->lineId(3)), ['price' => '18.00']);
        $secondAct = $this->createAct([$this->addWork(3, '10')]);

        $listed = array_column($this->getJson('/api/acts'), null, 'id');
        self::assertSame(['16.8700', '590.45'], [$this->getJson(sprintf('/api/acts/%d', $firstAct))['lines'][0]['price'], $listed[$firstAct]['sumWithoutVat']]);
        self::assertSame(['18.0000', '180.00'], [$this->getJson(sprintf('/api/acts/%d', $secondAct))['lines'][0]['price'], $listed[$secondAct]['sumWithoutVat']]);
    }

    public function testEachAdditionalWorkIsALineOfItsOwn(): void
    {
        $first = $this->addAdditionalWork('Монтаж датчика руху', 'шт', '150', '3');
        $second = $this->addAdditionalWork('Монтаж датчика руху', 'шт', '150', '2');

        $actId = $this->createAct([$first, $second]);
        $act = $this->getJson(sprintf('/api/acts/%d', $actId));

        self::assertSame(
            [[null, 'Монтаж датчика руху', 'шт', '3.00', '150.0000'], [null, 'Монтаж датчика руху', 'шт', '2.00', '150.0000']],
            array_map(static fn (array $line): array => [$line['estimateLineNumber'], $line['name'], $line['unit'], $line['quantity'], $line['price']], $act['lines']),
        );
        $listed = array_column($this->getJson('/api/acts'), null, 'id')[$actId];
        self::assertSame(['750.00', '150.00', '900.00'], [$listed['sumWithoutVat'], $listed['vat'], $listed['total']]);
    }

    public function testUnknownWorksAreRefusedTogether(): void
    {
        $items = [['workId' => $this->addWork(3, '35'), 'quantity' => '35'], ['workId' => 999, 'quantity' => '1'], ['workId' => 998, 'quantity' => '1']];

        $refusal = $this->sendJson('POST', '/api/acts', ['periodFrom' => '2026-12-01', 'periodTo' => '2026-12-07', 'items' => $items]);

        self::assertResponseStatusCodeSame(404);
        self::assertSame(['works_not_found', [999, 998]], [$refusal['error']['code'], $refusal['error']['details']['workIds']]);
        self::assertSame([], $this->getJson('/api/acts'));
    }

    public function testRejectedWorkIsRefused(): void
    {
        $workId = $this->addWork(3, '35');
        $this->sendJson('POST', sprintf('/api/works/%d/reject', $workId));

        $refusal = $this->sendJson('POST', '/api/acts', ['periodFrom' => '2026-12-01', 'periodTo' => '2026-12-07', 'items' => [['workId' => $workId, 'quantity' => '35']]]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('work_rejected', $refusal['error']['code']);
    }

    public function testPeriodEndingBeforeItStartsIsRefused(): void
    {
        $refusal = $this->sendJson('POST', '/api/acts', ['periodFrom' => '2026-12-07', 'periodTo' => '2026-12-01', 'items' => [['workId' => $this->addWork(3, '35'), 'quantity' => '35']]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['periodFrom' => ['message' => 'Початок періоду не може бути пізніше за кінець.']], $refusal['error']['details']['fields']);
    }

    public function testUnknownActIsNotFound(): void
    {
        $this->client->request('GET', '/api/acts/999');

        self::assertResponseStatusCodeSame(404);
    }
}
