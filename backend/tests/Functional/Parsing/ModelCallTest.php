<?php

declare(strict_types=1);

namespace App\Tests\Functional\Parsing;

use App\Enum\UnavailableReason;
use App\Exception\LanguageModelUnavailable;
use App\Tests\Support\DatabaseTestCase;
use App\Tests\Support\FakeLanguageModel;

final class ModelCallTest extends DatabaseTestCase
{
    public function testEveryCallIsWrittenDownWithWhatWasSentAndWhatCameBack(): void
    {
        $summary = $this->parseSampleChat();

        $calls = $this->connection()->fetchAllAssociative('SELECT * FROM model_call');

        self::assertCount(1, $calls);
        self::assertSame([$summary['run'], 'fake', null], [$calls[0]['run'], $calls[0]['model'], $calls[0]['error']]);
        self::assertSame(FakeLanguageModel::prompts()[0]->payload, $calls[0]['prompt']);
        self::assertSame(file_get_contents($this->fixture('llm/sample-answer.json')), $calls[0]['answer']);
        self::assertGreaterThanOrEqual(0, $calls[0]['duration_ms']);
    }

    public function testCallWithoutAnAnswerIsWrittenDownWithItsReason(): void
    {
        $this->uploadSampleMessages();
        FakeLanguageModel::queue(new LanguageModelUnavailable(UnavailableReason::Refused, 503));

        $this->sendJson('POST', '/api/parse');

        $call = $this->connection()->fetchAssociative('SELECT answer, input_tokens, error FROM model_call');
        self::assertNotFalse($call);
        self::assertSame([null, null], [$call['answer'], $call['input_tokens']]);
        self::assertSame((new LanguageModelUnavailable(UnavailableReason::Refused, 503))->failureReason(), $call['error']);
    }
}
