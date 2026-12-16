<?php

declare(strict_types=1);

namespace App\Tests\Functional\Parsing;

use App\Tests\Support\DatabaseTestCase;

/**
 * The sample chat parsed with the reference answer: what each message becomes.
 */
final class SampleChatParsingTest extends DatabaseTestCase
{
    public function testEveryMessageOfTheSampleChatGetsItsOutcome(): void
    {
        $summary = $this->parseSampleChat();

        self::assertSame(['batches' => 1, 'parsed' => 20, 'failed' => 0, 'remaining' => 0], array_diff_key($summary, ['run' => true]));
        $messages = array_column($this->getJson('/api/messages'), null, 'externalId');
        ksort($messages, SORT_NATURAL);
        self::assertSame(['parsed'], array_values(array_unique(array_column($messages, 'parsingState'))));

        $works = [];
        foreach ($messages as $id => $message) {
            foreach ($message['proposals'] as $proposal) {
                if ($proposal['kind'] === 'work') {
                    $works[] = [$id, $proposal['estimateLineNumber'], $proposal['quantity'], $proposal['approximate']];
                }
            }
        }
        self::assertSame([
            ['m02', 15, '140.00', true],
            ['m03', 1, '35.00', false],
            ['m05', 3, '40.00', false],
            ['m05', 2, '60.00', false],
            ['m05', 5, '12.00', false],
            ['m06', 8, '2.00', false],
            ['m09', 6, '6.00', false],
            ['m12', 9, '1.00', false],
            ['m14', 3, '150.00', false],
            ['m16', 11, '7.00', false],
            ['m16', 13, '30.00', true],
            ['m19', 7, '16.00', false],
            ['m20', 10, '22.00', false],
            ['m20', 14, '6.00', false],
        ], $works);
        self::assertSame(['m01', 'm04', 'm07', 'm10', 'm17'], array_keys(array_filter($messages, static fn (array $m): bool => $m['noWork'])));
        self::assertSame(0, (int) $this->connection()->fetchOne('SELECT count(*) FROM work'));
    }

    public function testShortReportBecomesAProposalWithItsSource(): void
    {
        $this->parseSampleChat();

        $proposal = $this->message('m03')['proposals'][0];

        self::assertSame(['work', 'waiting', 1, 'Штроблення стін під кабель (цегла)', 'м', '35.00'], [
            $proposal['kind'], $proposal['state'], $proposal['estimateLineNumber'], $proposal['estimateLineName'], $proposal['unit'], $proposal['quantity'],
        ]);
    }

    public function testMissingCableTypeBecomesAQuestionWithCandidateLines(): void
    {
        $this->parseSampleChat();

        $proposals = $this->message('m08')['proposals'];

        self::assertCount(1, $proposals);
        self::assertSame('question', $proposals[0]['kind']);
        self::assertSame('45.00', $proposals[0]['quantity']);
        self::assertSame([2, 3, 4], array_column($proposals[0]['candidateLines'], 'number'));
        self::assertNull($proposals[0]['estimateLineId']);
    }

    public function testVagueQuantityBecomesAQuestionWithoutANumber(): void
    {
        $this->parseSampleChat();

        $proposals = $this->message('m19')['proposals'];

        self::assertSame(['work', 'question'], array_column($proposals, 'kind'));
        self::assertNull($proposals[1]['quantity']);
        self::assertSame([6], array_column($proposals[1]['candidateLines'], 'number'));
    }

    public function testWorkWithoutEstimateLineIsAdditionalWork(): void
    {
        $this->parseSampleChat();

        $additional = [];
        foreach ($this->getJson('/api/messages') as $message) {
            foreach ($message['proposals'] as $proposal) {
                if ($proposal['kind'] === 'additional_work') {
                    $additional[] = [$message['externalId'], $proposal['estimateLineId'], $proposal['quantity']];
                }
            }
        }

        self::assertSame([['m18', null, '3.00'], ['m13', null, '4.00'], ['m09', null, '2.00']], $additional);
    }

    public function testUnansweredQuestionAboutTheShieldIsNotedOnTheProposal(): void
    {
        $this->parseSampleChat();

        $proposal = $this->message('m12')['proposals'][0];

        self::assertSame(9, $proposal['estimateLineNumber']);
        self::assertSame('1.00', $proposal['quantity']);
        self::assertSame('m04', $proposal['askingMessageExternalId']);
        self::assertNotEmpty($proposal['unconfirmedNote']);
    }
}
