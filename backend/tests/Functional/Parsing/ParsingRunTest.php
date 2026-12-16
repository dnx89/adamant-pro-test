<?php

declare(strict_types=1);

namespace App\Tests\Functional\Parsing;

use App\Tests\Support\DatabaseTestCase;
use App\Tests\Support\FakeLanguageModel;

/**
 * A run of parsing split into calls of one batch each, with a batch of 20 messages. Of the 25
 * messages one is a forwarded copy, marked without the model, so the first batch is the other
 * 19 of the sample chat and m21, and m22 to m25 are left for the second. A run of one upload sends
 * only the messages stored from it.
 */
final class ParsingRunTest extends DatabaseTestCase
{
    public function testTwentyFiveMessagesTakeTwoCalls(): void
    {
        $this->uploadTwentyFiveMessages();
        $sample = json_decode((string) file_get_contents($this->fixture('llm/sample-answer.json')), true);
        $sample['messages'] = [...$sample['messages'], ...$this->noWorkAnswer(21, 21)['messages']];
        FakeLanguageModel::queue(json_encode($sample, JSON_UNESCAPED_UNICODE), json_encode($this->noWorkAnswer(22, 25), JSON_THROW_ON_ERROR));

        $first = $this->sendJson('POST', '/api/parse');
        self::assertSame([1, 21, 0, 4], [$first['batches'], $first['parsed'], $first['failed'], $first['remaining']]);

        $second = $this->sendJson('POST', '/api/parse', ['run' => $first['run']]);
        self::assertSame([1, 4, 0, 0], [$second['batches'], $second['parsed'], $second['failed'], $second['remaining']]);
        self::assertSame($first['run'], $second['run']);
    }

    public function testAMessageFailedInARunIsSentAgainOnlyByTheNextRun(): void
    {
        $this->uploadTwentyFiveMessages();
        FakeLanguageModel::queue('не JSON', json_encode($this->noWorkAnswer(22, 25), JSON_THROW_ON_ERROR), 'не JSON');

        $first = $this->sendJson('POST', '/api/parse');
        self::assertSame([1, 20, 4], [$first['parsed'], $first['failed'], $first['remaining']]);

        $second = $this->sendJson('POST', '/api/parse', ['run' => $first['run']]);
        self::assertSame([4, 0], [$second['parsed'], $second['remaining']]);

        $third = $this->sendJson('POST', '/api/parse', ['run' => $first['run']]);
        self::assertSame([0, 0, 0], [$third['batches'], $third['parsed'], $third['remaining']]);
        self::assertCount(2, FakeLanguageModel::prompts());

        $next = $this->sendJson('POST', '/api/parse');
        self::assertNotSame($first['run'], $next['run']);
        self::assertSame(1, $next['batches']);
        self::assertCount(3, FakeLanguageModel::prompts());
    }

    public function testAnUnknownRunIsRefused(): void
    {
        $this->sendJson('POST', '/api/parse', ['run' => 'not-a-run']);

        self::assertResponseStatusCodeSame(422);
    }

    public function testParsingOneUploadSendsOnlyItsMessages(): void
    {
        $this->uploadTwentyFiveMessages();
        [$extra, $sample] = $this->getJson('/api/uploads');
        self::assertSame([5, 20], [$extra['toParse'], $sample['toParse']]);
        FakeLanguageModel::queue(json_encode($this->noWorkAnswer(21, 25), JSON_THROW_ON_ERROR));

        $summary = $this->sendJson('POST', '/api/parse', ['uploadId' => $extra['id']]);

        self::assertSame([5, 0, 0], [$summary['parsed'], $summary['failed'], $summary['remaining']]);
        [$extra, $sample] = $this->getJson('/api/uploads');
        self::assertSame([0, 20], [$extra['toParse'], $sample['toParse']]);
    }

    /**
     * The sample chat and five later messages without work.
     */
    private function uploadTwentyFiveMessages(): void
    {
        $this->uploadSampleMessages();
        $extra = [];
        for ($n = 21; $n <= 25; ++$n) {
            $extra[] = [
                'id' => 'm' . $n,
                'chat' => 'Вигадана 7 — монтаж',
                'sent_at' => sprintf('2026-12-08T09:%02d:00+02:00', $n),
                'author' => 'petro',
                'text' => 'Добрий ранок ' . $n,
            ];
        }
        $path = (string) tempnam(sys_get_temp_dir(), 'extra');
        file_put_contents($path, json_encode($extra, JSON_UNESCAPED_UNICODE));
        $this->uploadFile($path, 'extra.json');
    }

    /**
     * @return array{messages: list<array<string, mixed>>}
     */
    private function noWorkAnswer(int $from, int $to): array
    {
        $messages = [];
        for ($n = $from; $n <= $to; ++$n) {
            $messages[] = ['message_id' => 'm' . $n, 'no_work' => true, 'items' => []];
        }

        return ['messages' => $messages];
    }
}
