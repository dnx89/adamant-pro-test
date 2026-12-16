<?php

declare(strict_types=1);

namespace App\Tests\Functional\Parsing;

use App\Tests\Support\DatabaseTestCase;
use App\Tests\Support\FakeLanguageModel;

final class RepeatsAndCorrectionsTest extends DatabaseTestCase
{
    public function testForwardedReportIsMarkedAsCopyWithoutTheModel(): void
    {
        $this->parseSampleChat();

        self::assertNotContains('m15', FakeLanguageModel::prompts()[0]->batchMessageIds());
        $m15 = $this->message('m15');
        self::assertSame('parsed', $m15['parsingState']);
        self::assertCount(1, $m15['proposals']);
        self::assertSame(['repeat', 'information', 'm05'], [$m15['proposals'][0]['kind'], $m15['proposals'][0]['state'], $m15['proposals'][0]['linkedMessageExternalId']]);
    }

    public function testSameFactFromAnotherPersonIsALikelyRepeat(): void
    {
        $this->parseSampleChat();

        $proposals = $this->message('m13')['proposals'];

        self::assertSame(['repeat', 'additional_work'], array_column($proposals, 'kind'));
        self::assertSame('m12', $proposals[0]['linkedMessageExternalId']);
        self::assertSame('information', $proposals[0]['state']);
    }

    public function testCorrectionIsLinkedToTheReportByContent(): void
    {
        $this->parseSampleChat();

        $m11 = $this->message('m11')['proposals'];
        self::assertSame(['correction', 'information', 'm05', 3, '35.00'], [
            $m11[0]['kind'], $m11[0]['state'], $m11[0]['linkedMessageExternalId'], $m11[0]['estimateLineNumber'], $m11[0]['quantity'],
        ]);
        $line3 = $this->message('m05')['proposals'][0];
        self::assertSame([3, '40.00', '35.00', 'm11'], [$line3['estimateLineNumber'], $line3['quantity'], $line3['correctedQuantity'], $line3['correctingMessageExternalId']]);
        self::assertNull($this->message('m08')['proposals'][0]['correctedQuantity']);
    }

    public function testCorrectionWithNothingToCorrectBecomesAQuestion(): void
    {
        $this->uploadSampleMessages();
        $answer = json_decode((string) file_get_contents($this->fixture('llm/sample-answer.json')), true);
        foreach ($answer['messages'] as &$message) {
            if ($message['message_id'] === 'm11') {
                $message['items'][0]['estimate_line'] = 4;
            }
        }
        unset($message);
        FakeLanguageModel::queue(json_encode($answer, JSON_UNESCAPED_UNICODE));

        $this->sendJson('POST', '/api/parse');

        $proposals = $this->message('m11')['proposals'];
        self::assertSame('question', $proposals[0]['kind']);
        self::assertSame([4], array_column($proposals[0]['candidateLines'], 'number'));
        self::assertNull($this->message('m05')['proposals'][0]['correctedQuantity']);
    }
}
