<?php

declare(strict_types=1);

namespace App\Tests\Unit\Parsing;

use App\Dto\Import\Parsing\AnswerItemDto;
use App\Dto\Import\Parsing\MessageAnswerDto;
use App\Dto\Import\Parsing\UnconfirmedFactDto;
use App\Entity\ChatMessage;
use App\Entity\EstimateLine;
use App\Entity\Upload;
use App\Enum\Unit;
use App\Service\Parsing\AnswerValidator;
use App\Service\Parsing\BatchContext;
use App\ValueObject\Money;
use PHPUnit\Framework\TestCase;

final class AnswerValidatorTest extends TestCase
{
    private ChatMessage $m05;
    private ChatMessage $m11;
    private BatchContext $context;

    protected function setUp(): void
    {
        $upload = new Upload(new \DateTimeImmutable(), 'povidomlennya.json');
        $message = static fn (string $id, string $sentAt): ChatMessage => new ChatMessage($upload, 'chat', $id, new \DateTimeImmutable($sentAt), 'petro', 'text');
        $m04 = $message('m04', '2026-12-01T12:05:00+02:00');
        $this->m05 = $message('m05', '2026-12-01T18:10:00+02:00');
        $this->m11 = $message('m11', '2026-12-03T10:15:00+02:00');
        $lines = [
            new EstimateLine(3, 'Прокладання кабелю 3×2,5 у штробі', Unit::Metre, '160.00', Money::price('16.87')),
            new EstimateLine(5, 'Монтаж підрозетника', Unit::Piece, '40.00', Money::price('42.00')),
        ];
        $this->context = new BatchContext([$this->m05, $this->m11], $lines, [$m04, $this->m05, $this->m11]);
    }

    public function testWorkOnAnExistingLineWithAValidQuantityIsAccepted(): void
    {
        $answer = new MessageAnswerDto('m05', false, [new AnswerItemDto('work', 3, '40', unconfirmed: new UnconfirmedFactDto('тип', 'm04'))]);

        self::assertSame([], (new AnswerValidator())->check($answer, $this->m05, $this->context));
    }

    public function testNumberQuantityIsAccepted(): void
    {
        $answer = new MessageAnswerDto('m05', false, [new AnswerItemDto('work', 3, 35.5)]);

        self::assertSame([], (new AnswerValidator())->check($answer, $this->m05, $this->context));
    }

    public function testFractionOfPiecesIsRefused(): void
    {
        $answer = new MessageAnswerDto('m05', false, [new AnswerItemDto('work', 5, '2.5')]);

        self::assertSame(['модель назвала кількість 2.5 для рядка 5 — дробова для одиниць «шт»'], (new AnswerValidator())->check($answer, $this->m05, $this->context));
    }

    public function testNoWorkWithItemsIsRefused(): void
    {
        $answer = new MessageAnswerDto('m05', true, [new AnswerItemDto('work', 3, '40')]);

        self::assertCount(1, (new AnswerValidator())->check($answer, $this->m05, $this->context));
    }

    public function testCorrectionOfALaterMessageIsRefused(): void
    {
        $answer = new MessageAnswerDto('m05', false, [new AnswerItemDto('correction', 3, '35', corrects: 'm11')]);

        self::assertSame(['модель послалася на повідомлення m11, якого немає серед попередніх'], (new AnswerValidator())->check($answer, $this->m05, $this->context));
    }

    public function testRepeatWithoutDescriptionIsRefused(): void
    {
        $answer = new MessageAnswerDto('m11', false, [new AnswerItemDto('repeat', repeatOf: 'm05')]);

        self::assertSame(['модель не дала опису'], (new AnswerValidator())->check($answer, $this->m11, $this->context));
    }

    public function testQuestionWithUnknownCandidateLineIsRefused(): void
    {
        $answer = new MessageAnswerDto('m05', false, [new AnswerItemDto('question', description: 'Який кабель?', candidateLines: [3, 99])]);

        self::assertSame(['модель назвала рядок 99, якого немає в кошторисі'], (new AnswerValidator())->check($answer, $this->m05, $this->context));
    }
}
