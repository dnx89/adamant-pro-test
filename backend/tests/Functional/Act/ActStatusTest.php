<?php

declare(strict_types=1);

namespace App\Tests\Functional\Act;

use App\Tests\Support\DatabaseTestCase;

final class ActStatusTest extends DatabaseTestCase
{
    public function testSentActCannotBeEdited(): void
    {
        $work = $this->addWork(3, '100');
        $actId = $this->createAct([$work]);
        $this->actAction($actId, 'send');
        self::assertResponseIsSuccessful();

        $refusal = $this->saveDraft($actId, [$work => '50']);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('act_not_editable', $refusal['error']['code']);
        self::assertSame('100.00', $this->estimateLine(3)['inActs']);
    }

    public function testDraftCannotBeApproved(): void
    {
        $actId = $this->createAct([$this->addWork(3, '100')]);

        $refusal = $this->actAction($actId, 'approve');

        self::assertResponseStatusCodeSame(409);
        self::assertSame(['act_not_sent', 'Узгодити можна лише відправлений акт; акт № 1 має статус «Чернетка».'], [$refusal['error']['code'], $refusal['error']['message']]);
    }

    public function testApprovedActCannotBeCancelled(): void
    {
        $actId = $this->createAct([$this->addWork(3, '100')]);
        $this->actAction($actId, 'send');
        $this->actAction($actId, 'approve');

        $refusal = $this->actAction($actId, 'cancel');

        self::assertResponseStatusCodeSame(409);
        self::assertSame(['act_not_cancellable', 'Акт № 1 має статус «Узгоджено із замовником» — скасувати його не можна.'], [$refusal['error']['code'], $refusal['error']['message']]);
        self::assertSame('100.00', $this->estimateLine(3)['inActs']);
    }

    public function testCancelledActCannotBeCancelledAgain(): void
    {
        $actId = $this->createAct([$this->addWork(3, '100')]);
        $this->actAction($actId, 'cancel');

        $refusal = $this->actAction($actId, 'cancel');

        self::assertResponseStatusCodeSame(409);
        self::assertSame('act_not_cancellable', $refusal['error']['code']);
    }

    public function testSentActCanBeCancelled(): void
    {
        $actId = $this->createAct([$this->addWork(3, '100')]);
        $this->actAction($actId, 'send');

        $this->actAction($actId, 'cancel');

        self::assertResponseIsSuccessful();
        self::assertSame('0.00', $this->estimateLine(3)['inActs']);
        self::assertSame('cancelled', $this->getJson(sprintf('/api/acts/%d', $actId))['status']);
    }

    public function testCancelledActFreesItsVolumeAndItsNumberIsNotReused(): void
    {
        $work = $this->addWork(1, '120');
        $first = $this->createAct([$work]);
        $this->saveDraft($first, [$work => '100']);
        $this->actAction($first, 'send');
        $this->actAction($first, 'approve');
        self::assertSame('20.00', $this->estimateLine(1)['available']);

        $second = $this->createAct([$work]);
        $this->saveDraft($second, [$work => '15']);
        self::assertSame('5.00', $this->estimateLine(1)['available']);

        $this->actAction($second, 'cancel');

        self::assertResponseIsSuccessful();
        self::assertSame('20.00', $this->estimateLine(1)['available']);
        self::assertSame('100.00', $this->getJson(sprintf('/api/acts/%d', $first))['lines'][0]['quantity']);
        self::assertSame(3, $this->getJson(sprintf('/api/acts/%d', $this->createAct([$work])))['number']);
    }
}
