<?php

declare(strict_types=1);

namespace App\Tests\Functional\Work;

use App\Tests\Support\DatabaseTestCase;

final class SelectableWorksTest extends DatabaseTestCase
{
    public function testOnlyWorksWithFreeVolumeAreListedWithWhatIsFree(): void
    {
        $taken = $this->addWork(3, '35');
        $partly = $this->addWork(3, '65');
        $rejected = $this->addWork(2, '10');
        $this->sendJson('POST', sprintf('/api/works/%d/reject', $rejected));
        $result = $this->sendJson('POST', '/api/acts', ['periodFrom' => '2026-12-01', 'periodTo' => '2026-12-07', 'items' => [
            ['workId' => $taken, 'quantity' => '35'],
            ['workId' => $partly, 'quantity' => '15'],
        ]]);
        self::assertResponseStatusCodeSame(201);

        $works = $this->getJson('/api/works/selectable');

        self::assertSame([[$partly, '50.00']], array_map(static fn (array $work): array => [$work['id'], $work['free']], $works));
    }

    public function testPriceIsTheOneTheWorkWouldEnterAnActAt(): void
    {
        $this->addWork(3, '35');
        $this->addAdditionalWork('Монтаж датчика руху', 'шт', '150', '3');
        $this->sendJson('PATCH', sprintf('/api/estimate-lines/%d', $this->lineId(3)), ['price' => '18.00']);

        $works = $this->getJson('/api/works/selectable');

        self::assertSame(
            [[3, 'Прокладання кабелю 3×2,5 у штробі', '18.0000', '2026-12-01T07:00:00+00:00'], [null, 'Монтаж датчика руху', '150.0000', '2026-12-01T07:00:00+00:00']],
            array_map(static fn (array $work): array => [$work['estimateLineNumber'], $work['name'], $work['price'], $work['performedAt']], $works),
        );
    }
}
