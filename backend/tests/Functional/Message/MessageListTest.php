<?php

declare(strict_types=1);

namespace App\Tests\Functional\Message;

use App\Tests\Support\DatabaseTestCase;

final class MessageListTest extends DatabaseTestCase
{
    public function testMessagesComeNewestFirstWithTheirAuthorAndUpload(): void
    {
        $upload = $this->uploadSampleMessages();

        $messages = $this->getJson('/api/messages');

        self::assertCount(20, $messages);
        self::assertSame(['m20', 'm01'], [$messages[0]['externalId'], $messages[19]['externalId']]);
        self::assertSame(['Петро Коваль', 'бригадир'], [$messages[19]['authorName'], $messages[19]['authorRole']]);
        self::assertSame([$upload['uploadId'], 'povidomlennya.json'], [$messages[19]['uploadId'], $messages[19]['uploadFileName']]);
        self::assertSame('2026-11-30T06:12:00+00:00', $messages[19]['sentAt']);
    }

    public function testAuthorNotInTeamIsShownAsWritten(): void
    {
        $this->uploadFile($this->fixture('uploads/unknown-author-taras.json'));

        $taras = $this->message('m21');

        self::assertSame(['taras', null], [$taras['author'], $taras['authorName']]);
    }

    public function testEveryStoredMessageIsItsOwnRowWithItsStatus(): void
    {
        $first = $this->uploadSampleMessages();
        $second = $this->uploadSampleMessages();

        $m01 = $this->getJson('/api/messages?message=m01');

        self::assertCount(40, $this->getJson('/api/messages'));
        self::assertSame(
            [[$second['uploadId'], 'duplicate'], [$first['uploadId'], 'new']],
            array_map(static fn (array $m): array => [$m['uploadId'], $m['status']], $m01),
        );
    }

    public function testDuplicateWithOtherTextShowsItsOwnText(): void
    {
        $this->uploadSampleMessages();
        $this->uploadFile($this->fixture('uploads/m11-changed-text.json'));

        $m11 = $this->getJson('/api/messages?message=m11');

        self::assertSame(
            [['Вчора писав 40 м 3х2,5, насправді 30, перемірив', 'duplicate_differs'], ['Вчора писав 40 м 3х2,5, насправді 35, перемірив', 'new']],
            array_map(static fn (array $m): array => [$m['text'], $m['status']], $m11),
        );
    }

    public function testForwardedCopyNamesItsOriginal(): void
    {
        $this->uploadSampleMessages();

        self::assertSame('m05', $this->message('m15')['forwardOfExternalId']);
    }

    public function testMessagesOfAnUploadAreThoseStoredFromIt(): void
    {
        $first = $this->uploadSampleMessages();
        $second = $this->uploadSampleMessages();

        $again = $this->getJson(sprintf('/api/messages?upload=%d', $second['uploadId']));

        self::assertCount(20, $this->getJson(sprintf('/api/messages?upload=%d', $first['uploadId'])));
        self::assertCount(20, $again);
        self::assertSame([$second['uploadId']], array_values(array_unique(array_column($again, 'uploadId'))));
        self::assertSame(['duplicate'], array_values(array_unique(array_column($again, 'status'))));
    }

    public function testOneMessageByItsIdFromTheChatFile(): void
    {
        $this->uploadSampleMessages();

        self::assertSame(['m05'], array_column($this->getJson('/api/messages?message=m05'), 'externalId'));
    }

    public function testMessagesInTheGivenStatus(): void
    {
        $this->uploadSampleMessages();
        $this->uploadSampleMessages();
        $this->uploadFile($this->fixture('uploads/m11-changed-text.json'));

        $statuses = static fn (array $messages): array => array_values(array_unique(array_column($messages, 'status')));

        $new = $this->getJson('/api/messages?status=new');
        $duplicates = $this->getJson('/api/messages?status=duplicate');
        $differing = $this->getJson('/api/messages?status=duplicate_differs');

        self::assertSame([20, ['new']], [count($new), $statuses($new)]);
        self::assertSame([20, ['duplicate']], [count($duplicates), $statuses($duplicates)]);
        self::assertSame([['m11'], ['duplicate_differs']], [array_column($differing, 'externalId'), $statuses($differing)]);
    }

    public function testUnknownStatusIsRefused(): void
    {
        $this->client->request('GET', '/api/messages?status=old');

        self::assertResponseStatusCodeSame(422);
        self::assertSame('Невідомий статус.', $this->responseJson()['error']['details']['fields']['status']['message']);
    }

    public function testUploadThatIsNotAPositiveNumberIsRefused(): void
    {
        $this->client->request('GET', '/api/messages?upload=0');

        self::assertResponseStatusCodeSame(422);
        self::assertSame('Невідоме завантаження.', $this->responseJson()['error']['details']['fields']['upload']['message']);
    }

    /**
     * @return array<string, mixed>
     */
    private function message(string $externalId): array
    {
        $found = $this->getJson('/api/messages?message=' . rawurlencode($externalId));
        self::assertCount(1, $found, sprintf('Message %s is not listed.', $externalId));

        return $found[0];
    }
}
