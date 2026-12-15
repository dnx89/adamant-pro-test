<?php

declare(strict_types=1);

namespace App\Tests\Functional\Estimate;

use App\Tests\Support\DatabaseTestCase;

final class EstimateTest extends DatabaseTestCase
{
    public function testFreshEstimateHasFifteenLinesWithNothingConfirmed(): void
    {
        $lines = $this->getJson('/api/estimate');

        self::assertCount(15, $lines);
        self::assertSame(
            [3, 'м', '160.00', '16.8700', '0.00', '0.00', '0.00', null],
            [$lines[2]['number'], $lines[2]['unit'], $lines[2]['estimateQuantity'], $lines[2]['price'], $lines[2]['confirmed'], $lines[2]['inActs'], $lines[2]['available'], $lines[2]['overEstimate']],
        );
    }

    public function testZeroPriceIsRefused(): void
    {
        $refusal = $this->sendJson('PATCH', sprintf('/api/estimate-lines/%d', $this->lineId(3)), ['price' => '0']);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('price_not_positive', $refusal['error']['code']);
        self::assertSame(['price' => ['message' => 'Ціна має бути більшою за 0.', 'code' => 'price_not_positive', 'value' => '0']], $refusal['error']['details']['fields']);
        self::assertSame('16.8700', $this->estimateLine(3)['price']);
    }

    public function testPriceWithFourDecimalsIsKept(): void
    {
        $this->sendJson('PATCH', sprintf('/api/estimate-lines/%d', $this->lineId(3)), ['price' => '18.0055']);

        self::assertResponseIsSuccessful();
        self::assertSame('18.0055', $this->estimateLine(3)['price']);
    }

    public function testPriceWithFiveDecimalsIsRefused(): void
    {
        $refusal = $this->sendJson('PATCH', sprintf('/api/estimate-lines/%d', $this->lineId(3)), ['price' => '18.00551']);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('Ціна може мати не більше чотирьох знаків після коми.', $refusal['error']['details']['fields']['price']['message'] ?? null);
    }

    public function testAddedLineTakesTheNextNumber(): void
    {
        $result = $this->sendJson('POST', '/api/estimate-lines', ['name' => 'Монтаж датчика руху', 'unit' => 'шт', 'estimateQuantity' => '3', 'price' => '150.00']);

        self::assertResponseStatusCodeSame(201);
        $line = $this->estimateLine(16);
        self::assertSame(
            [$result['estimateLineId'], 'Монтаж датчика руху', 'шт', '3.00', '150.0000', '0.00'],
            [$line['id'], $line['name'], $line['unit'], $line['estimateQuantity'], $line['price'], $line['confirmed']],
        );
    }

    public function testAddedLineWithAnUnknownUnitIsRefused(): void
    {
        $this->sendJson('POST', '/api/estimate-lines', ['name' => 'Щось', 'unit' => 'кг', 'estimateQuantity' => '3', 'price' => '150.00']);

        self::assertResponseStatusCodeSame(422);
        self::assertCount(15, $this->getJson('/api/estimate'));
    }

    public function testRenamedLineKeepsItsNumberAndPrice(): void
    {
        $this->sendJson('PATCH', sprintf('/api/estimate-lines/%d/name', $this->lineId(3)), ['name' => 'Прокладання кабелю UTP']);

        self::assertResponseIsSuccessful();
        $line = $this->estimateLine(3);
        self::assertSame(['Прокладання кабелю UTP', '16.8700'], [$line['name'], $line['price']]);
    }

    public function testBlankNameIsRefused(): void
    {
        $refusal = $this->sendJson('PATCH', sprintf('/api/estimate-lines/%d/name', $this->lineId(3)), ['name' => '']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('Вкажіть назву роботи.', $refusal['error']['details']['fields']['name']['message'] ?? null);
    }

    public function testDeletedLineLeavesTheEstimateAndItsNumberIsNotReused(): void
    {
        $this->sendJson('DELETE', sprintf('/api/estimate-lines/%d', $this->lineId(15)));
        self::assertResponseIsSuccessful();

        $this->sendJson('POST', '/api/estimate-lines', ['name' => 'Монтаж датчика руху', 'unit' => 'шт', 'estimateQuantity' => '3', 'price' => '150.00']);

        self::assertResponseStatusCodeSame(201);
        self::assertSame([...range(1, 14), 16], array_column($this->getJson('/api/estimate'), 'number'));
    }

    public function testDeletedLineIsNotChanged(): void
    {
        $lineId = $this->lineId(3);
        $this->sendJson('DELETE', sprintf('/api/estimate-lines/%d', $lineId));

        $this->sendJson('PATCH', sprintf('/api/estimate-lines/%d', $lineId), ['price' => '18.00']);
        self::assertResponseStatusCodeSame(404);
        $this->sendJson('PATCH', sprintf('/api/estimate-lines/%d/name', $lineId), ['name' => 'Інша назва']);
        self::assertResponseStatusCodeSame(404);
        $this->sendJson('DELETE', sprintf('/api/estimate-lines/%d', $lineId));
        self::assertResponseStatusCodeSame(404);
    }

    public function testLineWithAWorkIsNotDeleted(): void
    {
        $this->addWork(3, '10');

        $refusal = $this->sendJson('DELETE', sprintf('/api/estimate-lines/%d', $this->lineId(3)));

        self::assertResponseStatusCodeSame(409);
        self::assertSame('estimate_line_has_works', $refusal['error']['code']);
        self::assertCount(15, $this->getJson('/api/estimate'));
    }

    public function testWorkOnADeletedLineIsRefused(): void
    {
        $lineId = $this->lineId(15);
        $this->sendJson('DELETE', sprintf('/api/estimate-lines/%d', $lineId));

        $refusal = $this->sendJson('POST', '/api/works', ['estimateLineId' => $lineId, 'quantity' => '1', 'performedAt' => self::PERFORMED_AT]);

        self::assertResponseStatusCodeSame(404);
        self::assertSame('estimate_line_not_found', $refusal['error']['code']);
    }

    public function testLineInAnActIsNotRenamed(): void
    {
        $this->createAct([$this->addWork(3, '10')]);

        $refusal = $this->sendJson('PATCH', sprintf('/api/estimate-lines/%d/name', $this->lineId(3)), ['name' => 'Інша назва']);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('estimate_line_in_act', $refusal['error']['code']);
        self::assertSame('Рядок 3 уже є в акті, його назву змінити не можна.', $refusal['error']['details']['fields']['name']['message'] ?? null);
    }
}
