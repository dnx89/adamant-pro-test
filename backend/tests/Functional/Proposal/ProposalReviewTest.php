<?php

declare(strict_types=1);

namespace App\Tests\Functional\Proposal;

use App\Tests\Support\DatabaseTestCase;

/**
 * The engineer confirms, corrects and confirms, or rejects what parsing proposed from the sample chat.
 */
final class ProposalReviewTest extends DatabaseTestCase
{
    public function testParsingAloneConfirmsNothing(): void
    {
        $this->parseSampleChat();

        self::assertSame([], $this->getJson('/api/works'));
    }

    public function testConfirmedProposalBecomesAWorkFromItsMessage(): void
    {
        $this->parseSampleChat();

        $result = $this->confirm($this->proposal('m03')['id']);

        self::assertResponseStatusCodeSame(201);
        $work = $this->work($result['workId']);
        self::assertSame([1, '35.00', 'm03'], [$work['estimateLineNumber'], $work['quantity'], $work['sourceMessageExternalId']]);
        self::assertSame(strtotime($this->message('m03')['sentAt']), strtotime($work['performedAt']));
        self::assertSame(['confirmed', $result['workId']], [$this->proposal('m03')['state'], $this->proposal('m03')['workId']]);
        self::assertSame([], $this->message('m03')['works']);
        self::assertSame('35.00', $this->confirmedOnLine(1));
    }

    public function testEngineerCorrectsTheQuantityBeforeConfirming(): void
    {
        $this->parseSampleChat();

        $result = $this->confirm($this->proposal('m02')['id'], ['quantity' => '135']);

        $work = $this->work($result['workId']);
        self::assertSame([15, '135.00', 'm02'], [$work['estimateLineNumber'], $work['quantity'], $work['sourceMessageExternalId']]);
    }

    public function testQuantityCorrectedByALaterMessageIsConfirmed(): void
    {
        $this->parseSampleChat();

        $result = $this->confirm($this->proposal('m05', 'work', 3)['id']);

        self::assertSame('35.00', $this->work($result['workId'])['quantity']);
    }

    public function testCorrectionLinksTheWorkConfirmedFromTheMessageItCorrects(): void
    {
        $this->parseSampleChat();
        self::assertNull($this->proposal('m11', 'correction')['linkedMessageWorkId']);

        $result = $this->confirm($this->proposal('m05', 'work', 3)['id']);

        self::assertSame($result['workId'], $this->proposal('m11', 'correction')['linkedMessageWorkId']);
    }

    public function testRejectedProposalAddsNothing(): void
    {
        $this->parseSampleChat();

        $this->sendJson('POST', sprintf('/api/proposals/%d/reject', $this->proposal('m03')['id']));

        self::assertResponseIsSuccessful();
        self::assertSame('rejected', $this->proposal('m03')['state']);
        self::assertSame('0.00', $this->confirmedOnLine(1));
    }

    public function testDecidedProposalCannotBeDecidedAgain(): void
    {
        $this->parseSampleChat();
        $proposalId = $this->proposal('m03')['id'];
        $this->confirm($proposalId);

        $again = $this->confirm($proposalId);
        self::assertResponseStatusCodeSame(409);
        self::assertSame('proposal_not_waiting', $again['error']['code']);

        $rejection = $this->sendJson('POST', sprintf('/api/proposals/%d/reject', $proposalId));
        self::assertResponseStatusCodeSame(409);
        self::assertSame('proposal_not_waiting', $rejection['error']['code']);

        self::assertSame('35.00', $this->confirmedOnLine(1));
    }

    public function testRepeatMarkCannotBeConfirmed(): void
    {
        $this->parseSampleChat();

        $refusal = $this->confirm($this->proposal('m13', 'repeat')['id']);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('proposal_not_waiting', $refusal['error']['code']);
    }

    public function testUnknownProposalIsNotFound(): void
    {
        $refusal = $this->confirm(999999);

        self::assertResponseStatusCodeSame(404);
        self::assertSame('proposal_not_found', $refusal['error']['code']);
    }

    public function testQuestionIsConfirmedOnTheLineTheEngineerChose(): void
    {
        $this->parseSampleChat();
        $proposalId = $this->proposal('m08', 'question')['id'];

        $refusal = $this->confirm($proposalId);
        self::assertResponseStatusCodeSame(409);
        self::assertSame(['estimate_line_required', ['estimateLineId']], [$refusal['error']['code'], array_keys($refusal['error']['details']['fields'])]);

        $result = $this->confirm($proposalId, ['estimateLineId' => $this->lineId(2)]);
        $work = $this->work($result['workId']);
        self::assertSame([2, '45.00', 'm08'], [$work['estimateLineNumber'], $work['quantity'], $work['sourceMessageExternalId']]);
    }

    public function testQuestionWithoutAQuantityNeedsTheEngineersQuantity(): void
    {
        $this->parseSampleChat();
        $proposalId = $this->proposal('m19', 'question')['id'];

        $refusal = $this->confirm($proposalId, ['estimateLineId' => $this->lineId(6)]);
        self::assertResponseStatusCodeSame(409);
        self::assertSame(['quantity_required', ['quantity']], [$refusal['error']['code'], array_keys($refusal['error']['details']['fields'])]);

        $result = $this->confirm($proposalId, ['estimateLineId' => $this->lineId(6), 'quantity' => '2']);
        self::assertSame([6, '2.00'], [$this->work($result['workId'])['estimateLineNumber'], $this->work($result['workId'])['quantity']]);
    }

    public function testAdditionalWorkIsConfirmedWithItsOwnNameUnitAndPrice(): void
    {
        $this->parseSampleChat();

        $result = $this->confirm($this->proposal('m18', 'additional_work')['id'], ['name' => 'Датчик руху', 'unit' => 'шт', 'price' => '350']);

        $work = $this->work($result['workId']);
        self::assertSame([null, 'Датчик руху', 'шт', '3.00', 'm18'], [$work['estimateLineNumber'], $work['name'], $work['unit'], $work['quantity'], $work['sourceMessageExternalId']]);
    }

    public function testGoingOverTheEstimateNeedsTheExcessConfirmed(): void
    {
        $this->parseSampleChat();
        $this->confirm($this->proposal('m05', 'work', 3)['id']);
        $proposalId = $this->proposal('m14')['id'];

        $refusal = $this->confirm($proposalId);
        self::assertResponseStatusCodeSame(409);
        self::assertSame(['over_estimate_confirmation_required', '25.00'], [$refusal['error']['code'], $refusal['error']['details']['excess']]);
        self::assertSame(['35.00', 'waiting'], [$this->confirmedOnLine(3), $this->proposal('m14')['state']]);

        $this->confirm($proposalId, ['overEstimateConfirmed' => '25']);
        self::assertResponseStatusCodeSame(201);
        self::assertSame(['185.00', 'confirmed'], [$this->confirmedOnLine(3), $this->proposal('m14')['state']]);
    }

    /**
     * @param array<string, mixed> $body
     * @return array<mixed>
     */
    private function confirm(int $proposalId, array $body = []): array
    {
        return $this->sendJson('POST', sprintf('/api/proposals/%d/confirm', $proposalId), $body);
    }
}
