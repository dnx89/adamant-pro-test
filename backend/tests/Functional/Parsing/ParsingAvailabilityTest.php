<?php

declare(strict_types=1);

namespace App\Tests\Functional\Parsing;

use App\Enum\UnavailableReason;
use App\Exception\LanguageModelUnavailable;
use App\Tests\Support\DatabaseTestCase;
use App\Tests\Support\FakeLanguageModel;

final class ParsingAvailabilityTest extends DatabaseTestCase
{
    public function testWithoutKeyParsingIsUnavailableAndTheRestWorks(): void
    {
        FakeLanguageModel::setConfigured(false);

        self::assertSame(
            ['parsingAvailable' => false, 'parsingUnavailableReason' => 'ключ мовної моделі не налаштовано'],
            $this->getJson('/api/status'),
        );
        $this->uploadSampleMessages();
        self::assertResponseStatusCodeSame(201);

        $refusal = $this->sendJson('POST', '/api/parse');

        self::assertResponseStatusCodeSame(409);
        self::assertSame('parsing_not_configured', $refusal['error']['code']);
        $messages = $this->getJson('/api/messages');
        self::assertCount(20, $messages);
        self::assertSame(['not_parsed'], array_values(array_unique(array_column($messages, 'parsingState'))));
        self::assertSame([], FakeLanguageModel::prompts());
    }

    public function testWithKeyParsingIsAvailable(): void
    {
        self::assertSame(['parsingAvailable' => true, 'parsingUnavailableReason' => null], $this->getJson('/api/status'));
        self::assertSame([], FakeLanguageModel::prompts());
    }

    public function testReachedLimitFailsTheBatchAndTheNextParseSendsItAgain(): void
    {
        $this->uploadSampleMessages();
        FakeLanguageModel::queue(new LanguageModelUnavailable(UnavailableReason::LimitReached, 429));

        $summary = $this->sendJson('POST', '/api/parse');

        self::assertSame(['batches' => 1, 'parsed' => 1, 'failed' => 19, 'remaining' => 0], array_diff_key($summary, ['run' => true]));
        $m05 = $this->message('m05');
        self::assertSame('failed', $m05['parsingState']);
        self::assertSame('перевищено ліміт запитів до мовної моделі', $m05['failureReason']);
        self::assertSame([], $m05['proposals']);

        FakeLanguageModel::queueFixture('sample-answer.json');
        $this->sendJson('POST', '/api/parse');

        $prompts = FakeLanguageModel::prompts();
        self::assertCount(2, $prompts);
        self::assertSame($prompts[0]->batchMessageIds(), $prompts[1]->batchMessageIds());
        self::assertSame('parsed', $this->message('m05')['parsingState']);
    }

    public function testRefusedRequestNamesTheHttpStatus(): void
    {
        $this->uploadSampleMessages();
        FakeLanguageModel::queue(new LanguageModelUnavailable(UnavailableReason::Refused, 503));

        $this->sendJson('POST', '/api/parse');

        self::assertSame('мовна модель відмовила: HTTP 503', $this->message('m01')['failureReason']);
    }

    public function testTwentyFiveMessagesGoInTwoCallsAndTheSecondSeesTheFirstAsContext(): void
    {
        $this->uploadSampleMessages();
        $this->uploadFile($this->extraMessagesFile(5), 'more.json');
        FakeLanguageModel::queue('{"messages": []}', '{"messages": []}');

        $first = $this->sendJson('POST', '/api/parse');
        $second = $this->sendJson('POST', '/api/parse', ['run' => $first['run']]);

        self::assertSame([1, 1, 0], [$first['batches'], $second['batches'], $second['remaining']]);
        [$first, $second] = FakeLanguageModel::prompts();
        self::assertCount(20, $first->batchMessageIds());
        self::assertSame(['x02', 'x03', 'x04', 'x05'], $second->batchMessageIds());
        $context = array_column(json_decode($second->payload, true)['context_messages'], 'id');
        foreach ($first->batchMessageIds() as $id) {
            self::assertContains($id, $context);
        }
    }

    public function testParsedMessageIsNeverSentAgain(): void
    {
        $this->parseSampleChat();
        $this->uploadFile($this->extraMessagesFile(1), 'more.json');
        FakeLanguageModel::queue('{"messages": [{"message_id": "x01", "no_work": true, "items": []}]}');

        $this->sendJson('POST', '/api/parse');

        $prompts = FakeLanguageModel::prompts();
        self::assertCount(2, $prompts);
        self::assertSame(['x01'], $prompts[1]->batchMessageIds());
    }

    public function testAuthorsGoWithRoleAndNeverWithName(): void
    {
        $this->uploadSampleMessages();
        $this->uploadFile($this->fixture('uploads/unknown-author-taras.json'));
        FakeLanguageModel::queue('{"messages": []}');

        $this->sendJson('POST', '/api/parse');

        $payload = FakeLanguageModel::prompts()[0]->payload;
        self::assertStringNotContainsString('Петро Коваль', $payload);
        $messages = array_column(json_decode($payload, true)['messages'], null, 'id');
        self::assertSame('бригадир', $messages['m01']['role']);
        self::assertSame('роль невідома', $messages['m21']['role']);
    }

    private function extraMessagesFile(int $count): string
    {
        $messages = [];
        for ($i = 1; $i <= $count; ++$i) {
            $messages[] = [
                'id' => sprintf('x%02d', $i),
                'chat' => 'Вигадана 7 — монтаж',
                'sent_at' => sprintf('2026-12-08T09:%02d:00+02:00', $i),
                'author' => 'petro',
                'text' => 'Доброго ранку',
            ];
        }
        $path = (string) tempnam(sys_get_temp_dir(), 'extra');
        file_put_contents($path, json_encode($messages, JSON_UNESCAPED_UNICODE));

        return $path;
    }
}
