<?php

declare(strict_types=1);

namespace App\Tests\Functional\Act;

use App\Tests\Support\DatabaseTestCase;
use Brick\Math\BigDecimal;

final class EditDraftTest extends DatabaseTestCase
{
    private int $work35;
    private int $work150;
    private int $actId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->work35 = $this->addWork(3, '35');
        $this->work150 = $this->addWork(3, '150', '25.00');
        $this->actId = $this->createAct([$this->work35, $this->work150]);
    }

    public function testPartOfAWorkLeavesTheRestFree(): void
    {
        $this->saveDraft($this->actId, [$this->work35 => '35', $this->work150 => '65']);

        self::assertResponseIsSuccessful();
        $act = $this->getJson(sprintf('/api/acts/%d', $this->actId));
        self::assertSame('100.00', $act['lines'][0]['quantity']);
        self::assertSame('85.00', $this->work($this->work150)['free']);
    }

    public function testWhatAnotherActTookIsNotFree(): void
    {
        $this->saveDraft($this->actId, [$this->work35 => '35', $this->work150 => '100']);
        $this->createAct([$this->work150]);

        self::assertSame('100.00', $this->getJson(sprintf('/api/acts/%d', $this->actId))['lines'][0]['works'][1]['maxQuantity']);
        $refusal = $this->saveDraft($this->actId, [$this->work35 => '35', $this->work150 => '120']);

        self::assertResponseStatusCodeSame(409);
        self::assertSame(['taken_above_free', '100.00'], [$refusal['error']['code'], $refusal['error']['details']['fields']['items[1].quantity']['free']]);
    }

    public function testSumsOffByAKopiykaAreRefusedAndNothingIsStored(): void
    {
        $quantities = [$this->work35 => '35', $this->work150 => '65'];
        $totals = $this->draftTotals($this->actId, $quantities);
        $totals['vat'] = BigDecimal::of($totals['vat'])->plus('0.01')->toString();
        $before = $this->getJson(sprintf('/api/acts/%d', $this->actId));

        $refusal = $this->putDraft($quantities, $totals);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('totals_sum_differs', $refusal['error']['code']);
        self::assertSame(['totals.vat'], array_keys($refusal['error']['details']['fields']));
        self::assertStringContainsString('оновіть сторінку', $refusal['error']['details']['fields']['totals.vat']['message']);
        self::assertSame($before, $this->getJson(sprintf('/api/acts/%d', $this->actId)));
    }

    public function testAPriceChangedWhileTheFormWasOpenIsRefusedNamingTheLine(): void
    {
        $work60 = $this->addWork(2, '60');
        $quantities = [$this->work35 => '35', $this->work150 => '150', $work60 => '60'];
        $totals = $this->draftTotals($this->actId, $quantities);
        $this->sendJson('PATCH', sprintf('/api/estimate-lines/%d', $this->lineId(2)), ['price' => '99.00']);

        $refusal = $this->putDraft($quantities, $totals);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('rules_violated', $refusal['error']['code']);
        $line2 = array_search($this->lineId(2), array_column($totals['lines'], 'estimateLineId'), true);
        $field = $refusal['error']['details']['fields'][sprintf('totals.lines[%d].sum', $line2)];
        self::assertSame(['totals_price_changed', 'Ціна рядка змінилась — оновіть сторінку.'], [$field['code'], $field['message']]);
        self::assertSame([], array_filter($this->getJson(sprintf('/api/acts/%d', $this->actId))['lines'], static fn (array $line): bool => $line['estimateLineNumber'] === 2));
    }

    public function testALineThePageDidNotShowIsRefusedUnderTheTotals(): void
    {
        $work60 = $this->addWork(2, '60');
        $totals = $this->draftTotals($this->actId, [$this->work35 => '35', $this->work150 => '150']);

        $refusal = $this->putDraft([$this->work35 => '35', $this->work150 => '150', $work60 => '60'], $totals);

        self::assertResponseStatusCodeSame(409);
        self::assertSame(['totals.sumWithoutVat', 'totals.vat', 'totals.total'], array_keys($refusal['error']['details']['fields']));
    }

    public function testADraftWithoutTheShownSumsIsRefused(): void
    {
        $this->sendJson('PUT', sprintf('/api/acts/%d', $this->actId), [
            'periodFrom' => '2026-11-30',
            'periodTo' => '2026-12-07',
            'items' => [['workId' => $this->work35, 'quantity' => '35']],
        ]);

        self::assertResponseStatusCodeSame(422);
    }

    public function testMoreThanFreeIsRefusedNamingWhatIsFree(): void
    {
        $refusal = $this->saveDraft($this->actId, [$this->work35 => '35', $this->work150 => '160']);

        self::assertResponseStatusCodeSame(409);
        self::assertSame(['taken_above_free', '150.00'], [$refusal['error']['code'], $refusal['error']['details']['fields']['items[1].quantity']['free']]);
        self::assertSame(['items[1].quantity'], array_keys($refusal['error']['details']['fields']));
        self::assertStringContainsString('Вільно лише 150,00 м', $refusal['error']['details']['fields']['items[1].quantity']['message']);
    }

    public function testEveryItemAboveFreeIsReportedInOneAnswer(): void
    {
        $refusal = $this->saveDraft($this->actId, [$this->work35 => '40', $this->work150 => '160']);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('rules_violated', $refusal['error']['code']);
        self::assertSame(['items[0].quantity', 'items[1].quantity'], array_keys($refusal['error']['details']['fields']));
    }

    public function testFractionOfAPieceIsRefused(): void
    {
        $boxes = $this->addWork(8, '2');
        $this->saveDraft($this->actId, [$this->work35 => '35', $this->work150 => '150', $boxes => '1']);
        self::assertResponseIsSuccessful();

        $refusal = $this->saveDraft($this->actId, [$this->work35 => '35', $this->work150 => '150', $boxes => '1.5']);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('quantity_fraction_for_unit', $refusal['error']['code']);
    }

    public function testReversedPeriodIsRefused(): void
    {
        $refusal = $this->saveDraft($this->actId, [$this->work35 => '35', $this->work150 => '150'], '2026-12-05', '2026-12-01');

        self::assertResponseStatusCodeSame(422);
        self::assertSame('validation_failed', $refusal['error']['code']);
        self::assertSame(['periodFrom'], array_keys($refusal['error']['details']['fields']));
    }

    public function testWorkNamedTwiceInTheDraftIsRefused(): void
    {
        $refusal = $this->sendJson('PUT', sprintf('/api/acts/%d', $this->actId), [
            'periodFrom' => '2026-11-30',
            'periodTo' => '2026-12-07',
            'items' => [['workId' => $this->work35, 'quantity' => '10'], ['workId' => $this->work35, 'quantity' => '5']],
            'totals' => $this->draftTotals($this->actId, [$this->work35 => '15']),
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['items' => ['message' => 'Одна робота вказана в акті двічі.']], $refusal['error']['details']['fields']);
    }

    public function testUnreadableQuantityIsRefusedUnderItsField(): void
    {
        $refusal = $this->putDraft([$this->work35 => 'abc'], $this->draftTotals($this->actId, [$this->work35 => '35']));

        self::assertResponseStatusCodeSame(422);
        self::assertSame('Кількість має бути числом із крапкою.', $refusal['error']['details']['fields']['items[0].quantity']['message']);
    }

    public function testPeriodMayChangeWithoutRestrictingWorks(): void
    {
        $this->saveDraft($this->actId, [$this->work35 => '35', $this->work150 => '150'], '2026-12-02', '2026-12-03');

        $act = $this->getJson(sprintf('/api/acts/%d', $this->actId));
        self::assertSame(['2026-12-02', '2026-12-03', '185.00'], [$act['periodFrom'], $act['periodTo'], $act['lines'][0]['quantity']]);
    }

    public function testAddedWorkOpensALineAtItsPrice(): void
    {
        $cable = $this->addWork(2, '45');

        $this->saveDraft($this->actId, [$this->work35 => '35', $this->work150 => '150', $cable => '45']);

        $lines = $this->getJson(sprintf('/api/acts/%d', $this->actId))['lines'];
        self::assertSame([[2, '14.3300', '45.00'], [3, '16.8700', '185.00']], array_map(static fn (array $l): array => [$l['estimateLineNumber'], $l['price'], $l['quantity']], $lines));
    }

    public function testPriceWithFourDecimalsGivesALineSumRoundedToTheKopiyka(): void
    {
        $this->sendJson('PATCH', sprintf('/api/estimate-lines/%d', $this->lineId(2)), ['price' => '14.3375']);
        $cable = $this->addWork(2, '45');

        // 45 × 14.3375 = 645.1875 → 645.19; 185 × 16.87 = 3120.95; VAT 20 % of 3766.14 = 753.228 → 753.23
        $this->putDraft([$this->work35 => '35', $this->work150 => '150', $cable => '45'], [
            'lines' => [
                ['estimateLineId' => $this->lineId(3), 'price' => '16.8700', 'sum' => '3120.95'],
                ['estimateLineId' => $this->lineId(2), 'price' => '14.3375', 'sum' => '645.19'],
            ],
            'sumWithoutVat' => '3766.14',
            'vat' => '753.23',
            'total' => '4519.37',
        ]);

        self::assertResponseIsSuccessful();
        $listed = array_column($this->getJson('/api/acts'), null, 'id')[$this->actId];
        self::assertSame(['3766.14', '753.23', '4519.37'], [$listed['sumWithoutVat'], $listed['vat'], $listed['total']]);
    }

    public function testPriceChangedBetweenAdditionsGivesTwoLines(): void
    {
        $this->saveDraft($this->actId, [$this->work35 => '35']);
        $this->sendJson('PATCH', sprintf('/api/estimate-lines/%d', $this->lineId(3)), ['price' => '18.00']);

        $this->saveDraft($this->actId, [$this->work35 => '35', $this->work150 => '150']);

        $lines = $this->getJson(sprintf('/api/acts/%d', $this->actId))['lines'];
        self::assertSame([[3, '16.8700', '35.00'], [3, '18.0000', '150.00']], array_map(static fn (array $l): array => [$l['estimateLineNumber'], $l['price'], $l['quantity']], $lines));
    }

    public function testZeroTakesTheWorkOutAndSavingTwiceGivesTheSameResult(): void
    {
        $this->saveDraft($this->actId, [$this->work35 => '0', $this->work150 => '100']);
        $this->saveDraft($this->actId, [$this->work35 => '0', $this->work150 => '100']);

        $act = $this->getJson(sprintf('/api/acts/%d', $this->actId));
        self::assertCount(1, $act['lines'][0]['works']);
        self::assertSame('100.00', $act['lines'][0]['quantity']);
        self::assertSame('35.00', $this->work($this->work35)['free']);
    }

    public function testDraftTakingNothingIsRefused(): void
    {
        $refusal = $this->saveDraft($this->actId, [$this->work35 => '0', $this->work150 => '0']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['message' => 'Оберіть хоча б одну роботу.'], $refusal['error']['details']['fields']['items']);
        self::assertCount(2, $this->getJson(sprintf('/api/acts/%d', $this->actId))['lines'][0]['works']);
    }

    /**
     * @param array<int, string> $quantities
     * @param array<string, mixed> $totals
     * @return array<mixed>
     */
    private function putDraft(array $quantities, array $totals): array
    {
        $items = [];
        foreach ($quantities as $workId => $quantity) {
            $items[] = ['workId' => $workId, 'quantity' => $quantity];
        }

        return $this->sendJson('PUT', sprintf('/api/acts/%d', $this->actId), [
            'periodFrom' => '2026-11-30',
            'periodTo' => '2026-12-07',
            'items' => $items,
            'totals' => $totals,
        ]);
    }
}
