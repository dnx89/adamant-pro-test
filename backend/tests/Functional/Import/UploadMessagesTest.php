<?php

declare(strict_types=1);

namespace App\Tests\Functional\Import;

use App\Tests\Support\DatabaseTestCase;
use App\Tests\Support\FakeLanguageModel;

final class UploadMessagesTest extends DatabaseTestCase
{
    public function testSampleFileStoresTwentyMessages(): void
    {
        $result = $this->uploadSampleMessages();

        self::assertResponseStatusCodeSame(201);
        self::assertSame([20, 0, 0, []], [$result['newCount'], $result['duplicateCount'], $result['conflictCount'], $result['conflictIds']]);
        self::assertSame(20, $this->messageRows());
        self::assertSame($result['uploadId'], $this->original('m01')['upload_id']);
    }

    public function testSameFileTwiceStoresEveryMessageAsADuplicate(): void
    {
        $first = $this->uploadSampleMessages();
        $second = $this->uploadSampleMessages();

        self::assertSame([0, 20, 0], [$second['newCount'], $second['duplicateCount'], $second['conflictCount']]);
        self::assertSame(40, $this->messageRows());
        self::assertSame($first['uploadId'], $this->original('m01')['upload_id']);
        self::assertSame([[$second['uploadId'], false]], array_map(static fn (array $d): array => [$d['upload_id'], $d['differs_from_original']], $this->duplicatesOf('m01')));
    }

    public function testRepeatInsideOneFileIsStoredAsADuplicate(): void
    {
        $messages = $this->sampleMessages();
        $messages[] = $messages[0];

        $result = $this->uploadFile($this->writeTemporary($messages), 'povidomlennya.json');

        self::assertResponseStatusCodeSame(201);
        self::assertSame([20, 1, 0], [$result['newCount'], $result['duplicateCount'], $result['conflictCount']]);
        self::assertSame(21, $this->messageRows());
        self::assertCount(1, $this->duplicatesOf('m01'));
    }

    public function testChangedMessageIsAConflictAndKeepsStoredText(): void
    {
        $this->uploadSampleMessages();

        $result = $this->uploadFile($this->fixture('uploads/m11-changed-text.json'));

        self::assertSame([0, 1, 1, ['m11']], [$result['newCount'], $result['duplicateCount'], $result['conflictCount'], $result['conflictIds']]);
        self::assertSame('Вчора писав 40 м 3х2,5, насправді 35, перемірив', $this->original('m11')['text']);
        $duplicate = $this->duplicatesOf('m11')[0];
        self::assertTrue($duplicate['differs_from_original']);
        self::assertSame('Вчора писав 40 м 3х2,5, насправді 30, перемірив', $duplicate['text']);
    }

    public function testSameInstantWithAnotherOffsetIsNotAConflict(): void
    {
        $this->uploadSampleMessages();
        $messages = $this->sampleMessages();
        $messages[0]['sent_at'] = '2026-11-30T06:12:00Z';

        $result = $this->uploadFile($this->writeTemporary($messages), 'povidomlennya.json');

        self::assertSame([0, 20, 0], [$result['newCount'], $result['duplicateCount'], $result['conflictCount']]);
    }

    public function testMessageWithoutTextRejectsTheWholeFile(): void
    {
        $result = $this->uploadFile($this->fixture('uploads/message-7-without-text.json'));

        self::assertResponseStatusCodeSame(422);
        self::assertSame('file_rejected', $result['error']['code']);
        self::assertSame([
            'message' => 'Файл відхилено: повідомлення 7: немає поля text.',
            'code' => 'file_rejected',
            'reason' => 'повідомлення 7: немає поля text',
        ], $result['error']['details']['fields']['file']);
        self::assertSame(0, $this->messageRows());

        $history = $this->getJson('/api/uploads');
        self::assertCount(1, $history);
        self::assertSame('повідомлення 7: немає поля text', $history[0]['rejectionReason']);
    }

    public function testFileThatIsNotJsonIsRejected(): void
    {
        $result = $this->uploadFile($this->fixture('uploads/not-json.json'));

        self::assertResponseStatusCodeSame(422);
        self::assertSame('файл не є коректним JSON', $result['error']['details']['fields']['file']['reason']);
        self::assertSame(0, $this->messageRows());
    }

    public function testFileLargerThanOneMegabyteIsRejected(): void
    {
        $messages = $this->sampleMessages();
        $messages[0]['text'] = str_repeat('а', 600_000);
        $path = $this->writeTemporary($messages);
        self::assertGreaterThan(1_048_576, filesize($path));

        $result = $this->uploadFile($path, 'povidomlennya.json');

        self::assertResponseStatusCodeSame(422);
        self::assertSame('файл більший за 1 МБ', $result['error']['details']['fields']['file']['reason']);
        self::assertSame(0, $this->messageRows());
    }

    public function testRequestWithoutAFileIsRefused(): void
    {
        $this->client->request('POST', '/api/uploads');

        self::assertResponseStatusCodeSame(422);
        self::assertSame('file_missing', $this->responseJson()['error']['code']);
        self::assertSame([], $this->getJson('/api/uploads'));
    }

    public function testAuthorNotInTeamIsStoredAsWritten(): void
    {
        $result = $this->uploadFile($this->fixture('uploads/unknown-author-taras.json'));

        self::assertSame(1, $result['newCount']);
        self::assertSame('taras', $this->original('m21')['author']);
        self::assertSame(4, (int) $this->connection()->fetchOne('SELECT count(*) FROM team_member'));
    }

    public function testUploadHistoryListsEveryUploadNewestFirst(): void
    {
        $first = $this->uploadSampleMessages();
        $second = $this->uploadSampleMessages();

        $history = $this->getJson('/api/uploads');

        self::assertSame([$second['uploadId'], $first['uploadId']], array_column($history, 'id'));
        self::assertSame(['povidomlennya.json', 0, 20, null], [$history[0]['fileName'], $history[0]['newCount'], $history[0]['duplicateCount'], $history[0]['rejectionReason']]);
    }

    public function testForwardedCopyIsLinkedToItsOriginal(): void
    {
        $this->uploadSampleMessages();

        self::assertSame('m05', $this->original('m15')['forward_of_external_id']);
    }

    public function testForwardUploadedBeforeItsOriginalIsLinkedWhenTheOriginalArrives(): void
    {
        $forward = array_values(array_filter($this->sampleMessages(), static fn (array $m): bool => $m['id'] === 'm15'));
        $this->uploadFile($this->writeTemporary($forward), 'forward.json');
        self::assertNull($this->original('m15')['forward_of_external_id']);

        $this->uploadSampleMessages();

        self::assertSame('m05', $this->original('m15')['forward_of_external_id']);
    }

    public function testDuplicatesAreNeverParsed(): void
    {
        $this->uploadSampleMessages();
        $this->uploadSampleMessages();
        FakeLanguageModel::queueFixture('sample-answer.json');

        $this->sendJson('POST', '/api/parse');

        self::assertSame(20, (int) $this->connection()->fetchOne("SELECT count(*) FROM chat_message WHERE parsing_state = 'parsed'"));
        self::assertSame(20, (int) $this->connection()->fetchOne("SELECT count(*) FROM chat_message WHERE duplicate_of_id IS NOT NULL AND parsing_state = 'not_parsed'"));
        $firstText = $this->sampleMessages()[0]['text'];
        self::assertSame(1, substr_count(implode('', array_map(static fn ($prompt): string => $prompt->payload, FakeLanguageModel::prompts())), json_encode($firstText, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)));
    }

    private function messageRows(): int
    {
        return (int) $this->connection()->fetchOne('SELECT count(*) FROM chat_message');
    }

    /**
     * The stored original of a message, with the file id of the message it forwards.
     *
     * @return array<string, mixed>
     */
    private function original(string $externalId): array
    {
        return $this->connection()->fetchAssociative(
            'SELECT m.*, f.external_id AS forward_of_external_id
             FROM chat_message m LEFT JOIN chat_message f ON f.id = m.forward_of_id
             WHERE m.external_id = ? AND m.duplicate_of_id IS NULL',
            [$externalId],
        ) ?: self::fail(sprintf('Message %s is not stored.', $externalId));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function duplicatesOf(string $externalId): array
    {
        return $this->connection()->fetchAllAssociative(
            'SELECT upload_id, text, differs_from_original FROM chat_message WHERE duplicate_of_id = ? ORDER BY id',
            [$this->original($externalId)['id']],
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function sampleMessages(): array
    {
        return json_decode((string) file_get_contents('/data/povidomlennya.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * @param list<array<string, mixed>> $messages
     */
    private function writeTemporary(array $messages): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'messages');
        file_put_contents($path, json_encode($messages, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        return $path;
    }
}
