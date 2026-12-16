<?php

declare(strict_types=1);

namespace App\Tests\Functional\Parsing;

use App\Tests\Support\DatabaseTestCase;
use App\Tests\Support\FakeLanguageModel;

/**
 * The model's answer is checked message by message: a wrong part fails its message only, an
 * unreadable answer fails the batch.
 */
final class AnswerCheckTest extends DatabaseTestCase
{
    public function testInventedLineFailsOnlyItsMessage(): void
    {
        $this->uploadSampleMessages();
        FakeLanguageModel::queueFixture('invented-line.json');

        $summary = $this->sendJson('POST', '/api/parse');

        self::assertSame(['batches' => 1, 'parsed' => 19, 'failed' => 1, 'remaining' => 0], array_diff_key($summary, ['run' => true]));
        $m05 = $this->message('m05');
        self::assertSame('failed', $m05['parsingState']);
        self::assertStringContainsString('модель назвала рядок 50, якого немає в кошторисі', (string) $m05['failureReason']);
        self::assertSame([], $m05['proposals']);
        self::assertSame('parsed', $this->message('m03')['parsingState']);
        self::assertCount(1, $this->message('m03')['proposals']);
    }

    public function testUnreadableAnswerFailsTheWholeBatch(): void
    {
        $this->uploadSampleMessages();
        FakeLanguageModel::queue('Вибачте, не можу');

        $this->sendJson('POST', '/api/parse');

        foreach ($this->getJson('/api/messages') as $message) {
            if ($message['externalId'] === 'm15') {
                continue;
            }
            self::assertSame('failed', $message['parsingState'], $message['externalId']);
            self::assertSame('відповідь мовної моделі не вдалося прочитати', $message['failureReason']);
        }
        self::assertSame(1, (int) $this->connection()->fetchOne('SELECT count(*) FROM proposal'));
    }

    public function testAnswerInACodeFenceIsRead(): void
    {
        $this->uploadSampleMessages();
        FakeLanguageModel::queue("```json\n" . file_get_contents($this->fixture('llm/sample-answer.json')) . "\n```");

        self::assertSame(20, $this->sendJson('POST', '/api/parse')['parsed']);
    }

    public function testAdditionalWorkAttachedToALineFailsItsMessage(): void
    {
        $this->uploadSampleMessages();
        $answer = $this->sampleAnswer();
        $answer['messages'][$this->index($answer, 'm13')]['items'][1]['estimate_line'] = 6;
        FakeLanguageModel::queue(json_encode($answer, JSON_UNESCAPED_UNICODE));

        $this->sendJson('POST', '/api/parse');

        $m13 = $this->message('m13');
        self::assertSame('failed', $m13['parsingState']);
        self::assertStringContainsString('додаткову роботу модель прив\'язала до рядка 6', (string) $m13['failureReason']);
        self::assertSame([], $m13['proposals']);
    }

    public function testMessageMissingFromTheAnswerFails(): void
    {
        $this->uploadSampleMessages();
        $answer = $this->sampleAnswer();
        array_splice($answer['messages'], $this->index($answer, 'm06'), 1);
        FakeLanguageModel::queue(json_encode($answer, JSON_UNESCAPED_UNICODE));

        $this->sendJson('POST', '/api/parse');

        self::assertSame('модель не дала відповіді на це повідомлення', $this->message('m06')['failureReason']);
    }

    public function testFractionOfPiecesFailsTheMessage(): void
    {
        $this->uploadSampleMessages();
        $answer = $this->sampleAnswer();
        $answer['messages'][$this->index($answer, 'm06')]['items'][0]['quantity'] = '2.5';
        FakeLanguageModel::queue(json_encode($answer, JSON_UNESCAPED_UNICODE));

        $this->sendJson('POST', '/api/parse');

        $m06 = $this->message('m06');
        self::assertSame('failed', $m06['parsingState']);
        self::assertStringContainsString('дробова для одиниць', (string) $m06['failureReason']);
    }

    public function testQuantityAboveTheLimitFailsOnlyItsMessageAndNamesTheLimit(): void
    {
        $this->uploadSampleMessages();
        $answer = $this->sampleAnswer();
        $answer['messages'][$this->index($answer, 'm05')]['items'][0]['quantity'] = '100000000000';
        FakeLanguageModel::queue(json_encode($answer, JSON_UNESCAPED_UNICODE));

        $this->sendJson('POST', '/api/parse');

        self::assertResponseIsSuccessful();
        $m05 = $this->message('m05');
        self::assertSame('failed', $m05['parsingState']);
        self::assertStringContainsString('100000000000', (string) $m05['failureReason']);
        self::assertStringContainsString('999 999,99', (string) $m05['failureReason']);
        self::assertSame('parsed', $this->message('m06')['parsingState']);
    }

    public function testUnusuallyLargeQuantityIsMarkedButStillProposed(): void
    {
        $this->uploadSampleMessages();
        $answer = $this->sampleAnswer();
        $answer['messages'][$this->index($answer, 'm05')]['items'][1]['quantity'] = '250000';
        FakeLanguageModel::queue(json_encode($answer, JSON_UNESCAPED_UNICODE));

        $this->sendJson('POST', '/api/parse');

        self::assertTrue($this->proposal('m05', 'work', 2)['unusualQuantity']);
        self::assertFalse($this->proposal('m05', 'work', 5)['unusualQuantity']);
        self::assertFalse($this->proposal('m06')['unusualQuantity']);
    }

    public function testLinkToALaterMessageFailsTheMessage(): void
    {
        $this->uploadSampleMessages();
        $answer = $this->sampleAnswer();
        $answer['messages'][$this->index($answer, 'm11')]['items'][0]['corrects'] = 'm14';
        FakeLanguageModel::queue(json_encode($answer, JSON_UNESCAPED_UNICODE));

        $this->sendJson('POST', '/api/parse');

        $m11 = $this->message('m11');
        self::assertSame('failed', $m11['parsingState']);
        self::assertStringContainsString('m14', (string) $m11['failureReason']);
    }

    /**
     * @return array<string, mixed>
     */
    private function sampleAnswer(): array
    {
        return json_decode((string) file_get_contents($this->fixture('llm/sample-answer.json')), true);
    }

    /**
     * @param array<string, mixed> $answer
     */
    private function index(array $answer, string $messageId): int
    {
        return (int) array_search($messageId, array_column($answer['messages'], 'message_id'), true);
    }
}
