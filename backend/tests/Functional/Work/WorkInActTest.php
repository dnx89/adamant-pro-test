<?php

declare(strict_types=1);

namespace App\Tests\Functional\Work;

use App\Tests\Support\DatabaseTestCase;

final class WorkInActTest extends DatabaseTestCase
{
    private int $workId;
    private int $actId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->workId = $this->addWork(3, '100');
        $this->actId = $this->createAct([$this->workId]);
        $this->saveDraft($this->actId, [$this->workId => '60']);
    }

    public function testWorkCannotBeChangedBelowWhatActsTook(): void
    {
        $refusal = $this->changeWork($this->workId, ['estimateLineId' => $this->lineId(3), 'quantity' => '50']);

        self::assertResponseStatusCodeSame(409);
        $field = $refusal['error']['details']['fields']['quantity'];
        self::assertSame(['work_below_taken', 'Акти вже взяли 60,00 м — менше не можна.'], [$field['code'], $field['message']]);
        self::assertSame('100.00', $this->work($this->workId)['quantity']);
    }

    public function testWorkMayBeChangedDownToWhatActsTook(): void
    {
        $this->changeWork($this->workId, ['estimateLineId' => $this->lineId(3), 'quantity' => '60']);

        self::assertResponseIsSuccessful();
        self::assertSame(['60.00', '0.00'], [$this->work($this->workId)['quantity'], $this->work($this->workId)['free']]);
    }

    public function testWorkInAnActCannotMoveToAnotherLine(): void
    {
        $refusal = $this->changeWork($this->workId, ['estimateLineId' => $this->lineId(2), 'quantity' => '100']);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('work_line_locked_by_act', $refusal['error']['details']['fields']['estimateLineId']['code']);
        self::assertSame(3, $this->work($this->workId)['estimateLineNumber']);
    }

    public function testAdditionalWorkInAnActKeepsItsNameAndUnitButNotItsPrice(): void
    {
        $extra = $this->addAdditionalWork('Демонтаж старої проводки', 'м', '12.50', '30');
        $this->createAct([$extra]);

        $refusal = $this->changeWork($extra, ['name' => 'Демонтаж проводки', 'unit' => 'м', 'price' => '12.50', 'quantity' => '30']);
        self::assertResponseStatusCodeSame(409);
        self::assertSame('work_details_locked_by_act', $refusal['error']['details']['fields']['name']['code']);

        $this->changeWork($extra, ['name' => 'Демонтаж старої проводки', 'unit' => 'м', 'price' => '15.00', 'quantity' => '40']);
        self::assertResponseIsSuccessful();
        self::assertSame('10.00', $this->work($extra)['free']);
    }

    public function testWorkInAnActCannotBeRejected(): void
    {
        $refusal = $this->sendJson('POST', sprintf('/api/works/%d/reject', $this->workId));

        self::assertResponseStatusCodeSame(409);
        self::assertSame(['work_rejection_taken', 'Акти вже взяли 60,00 м — роботу не можна відхилити.'], [$refusal['error']['code'], $refusal['error']['message']]);
        self::assertFalse($this->work($this->workId)['rejected']);
    }

    public function testCancelledActDoesNotHoldTheWork(): void
    {
        $this->actAction($this->actId, 'cancel');

        $this->sendJson('POST', sprintf('/api/works/%d/reject', $this->workId));

        self::assertResponseIsSuccessful();
        self::assertTrue($this->work($this->workId)['rejected']);
    }

    /**
     * @param array<string, string|int> $body
     * @return array<mixed>
     */
    private function changeWork(int $workId, array $body): array
    {
        return $this->sendJson('PATCH', sprintf('/api/works/%d', $workId), $body + ['performedAt' => self::PERFORMED_AT]);
    }
}
