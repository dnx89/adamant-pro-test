<?php

declare(strict_types=1);

namespace App\Service\Parsing;

use App\Dto\Import\Parsing\AnswerItemDto;
use App\Dto\Import\Parsing\MessageAnswerDto;
use App\Entity\ChatMessage;
use App\Entity\EstimateLine;
use App\Exception\BusinessRuleViolation;
use App\ValueObject\Quantity;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;

/**
 * Checks the model's answer for one message. Every item must name existing estimate lines,
 * quantities valid for their unit and earlier stored messages; additional work must not name a
 * line. The reasons are what the engineer reads on a message whose parsing failed.
 */
final class AnswerValidator
{
    /**
     * @return list<string> the reasons the answer is refused; empty when it is accepted
     */
    public function check(MessageAnswerDto $answer, ChatMessage $message, BatchContext $context): array
    {
        $reasons = [];
        if ($answer->noWork !== ($answer->items === [])) {
            $reasons[] = $answer->noWork
                ? 'модель позначила повідомлення як «без роботи», але дала пропозиції'
                : 'модель не дала жодної пропозиції і не позначила повідомлення як «без роботи»';
        }
        foreach ($answer->items as $item) {
            array_push($reasons, ...$this->checkItem($item, $message, $context));
        }

        return array_values(array_unique($reasons));
    }

    /**
     * @return list<string>
     */
    private function checkItem(AnswerItemDto $item, ChatMessage $message, BatchContext $context): array
    {
        $reasons = [];
        if ($item->unconfirmed !== null) {
            if (trim((string) $item->unconfirmed->what) === '') {
                $reasons[] = 'модель не пояснила, що не підтверджено в чаті';
            }
            $reasons = [...$reasons, ...$this->checkLink($item->unconfirmed->askedIn, $message, $context)];
        }

        return match ($item->kind) {
            'work' => [
                ...$reasons,
                ...$this->checkLineAndQuantity($item, $context),
                ...$this->mustBeEmpty($item->corrects, 'corrects', $item->kind),
                ...$this->mustBeEmpty($item->repeatOf, 'repeat_of', $item->kind),
            ],
            'question' => [
                ...$reasons,
                ...$this->checkDescription($item),
                ...$this->checkCandidateLines($item, $context),
                ...$this->checkOptionalQuantity($item),
            ],
            'additional_work' => [
                ...$reasons,
                ...$this->checkDescription($item),
                ...($item->estimateLine !== null ? [sprintf('додаткову роботу модель прив\'язала до рядка %d', $item->estimateLine)] : []),
                ...$this->checkOptionalQuantity($item),
            ],
            'correction' => [
                ...$reasons,
                ...$this->checkLink($item->corrects, $message, $context, 'corrects'),
                ...$this->checkLineAndQuantity($item, $context),
            ],
            'repeat' => [
                ...$reasons,
                ...$this->checkLink($item->repeatOf, $message, $context, 'repeat_of'),
                ...$this->checkDescription($item),
            ],
            default => [...$reasons, sprintf('модель дала невідомий вид пропозиції «%s»', $item->kind)],
        };
    }

    /**
     * @return list<string>
     */
    private function checkLineAndQuantity(AnswerItemDto $item, BatchContext $context): array
    {
        $line = $context->line($item->estimateLine);
        if ($line === null) {
            return [$item->estimateLine === null
                ? 'модель не назвала рядок кошторису'
                : sprintf('модель назвала рядок %d, якого немає в кошторисі', $item->estimateLine)];
        }

        $quantity = $item->quantityString();
        if ($quantity === null) {
            return [sprintf('модель не назвала кількість для рядка %d', $line->getNumber())];
        }

        try {
            Quantity::of($quantity, $line->getUnit());
        } catch (BusinessRuleViolation $violation) {
            return [sprintf('модель назвала кількість %s для рядка %d — %s', $quantity, $line->getNumber(), self::quantityRule($violation, $line))];
        }

        return [];
    }

    /**
     * @return list<string>
     */
    private function checkOptionalQuantity(AnswerItemDto $item): array
    {
        $quantity = $item->quantityString();
        if ($quantity === null) {
            return [];
        }

        try {
            $decimal = BigDecimal::of($quantity);
        } catch (MathException) {
            return [sprintf('модель назвала кількість «%s», яка не є числом', $quantity)];
        }
        if (!$decimal->isPositive()) {
            return [sprintf('модель назвала кількість %s — вона має бути більшою за 0', $quantity)];
        }
        if ($decimal->strippedOfTrailingZeros()->getScale() > 2) {
            return [sprintf('модель назвала кількість %s — більше двох знаків після коми', $quantity)];
        }
        if ($decimal->isGreaterThan(Quantity::MAX)) {
            return [sprintf('модель назвала кількість %s — більше за граничну 999 999,99', $quantity)];
        }

        return [];
    }

    /**
     * The rule a quantity named by the model broke, in the words of the failure reason.
     */
    private static function quantityRule(BusinessRuleViolation $violation, EstimateLine $line): string
    {
        return match ($violation->errors()[0]['code']) {
            'quantity_not_a_number' => 'це не число',
            'quantity_not_positive' => 'вона має бути більшою за 0',
            'quantity_fraction_for_unit' => sprintf('дробова для одиниць «%s»', $line->getUnit()->value),
            'quantity_too_precise' => 'більше двох знаків після коми',
            'quantity_too_large' => 'більше за граничну 999 999,99',
            default => 'неприпустима',
        };
    }

    /**
     * @return list<string>
     */
    private function checkDescription(AnswerItemDto $item): array
    {
        return trim((string) $item->description) === '' ? ['модель не дала опису'] : [];
    }

    /**
     * @return list<string>
     */
    private function checkCandidateLines(AnswerItemDto $item, BatchContext $context): array
    {
        $reasons = [];
        foreach ($item->candidateLines as $number) {
            if ($context->line($number) === null) {
                $reasons[] = sprintf('модель назвала рядок %d, якого немає в кошторисі', $number);
            }
        }

        return $reasons;
    }

    /**
     * @return list<string>
     */
    private function checkLink(?string $externalId, ChatMessage $message, BatchContext $context, string $field = 'asked_in'): array
    {
        if ($externalId === null || trim($externalId) === '') {
            return [sprintf('модель не назвала повідомлення в полі %s', $field)];
        }
        if ($context->earlierMessage($externalId, $message) === null) {
            return [sprintf('модель послалася на повідомлення %s, якого немає серед попередніх', $externalId)];
        }

        return [];
    }

    /**
     * @return list<string>
     */
    private function mustBeEmpty(?string $value, string $field, string $kind): array
    {
        return $value !== null && $value !== '' ? [sprintf('модель заповнила %s у пропозиції виду %s', $field, $kind)] : [];
    }
}
