<?php

declare(strict_types=1);

namespace App\Dto\Request\Act;

use Brick\Math\BigDecimal;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * The whole draft form: its period, every work it takes from and the sums shown. Works left out
 * are taken out of the act.
 */
final class SaveDraftDto
{
    /**
     * @param list<DraftItemDto> $items
     */
    public function __construct(
        #[Assert\NotBlank(message: 'Вкажіть дату.')]
        #[Assert\Date(message: 'Дата має бути у форматі РРРР-ММ-ДД.')]
        public readonly ?string $periodFrom = null,
        #[Assert\NotBlank(message: 'Вкажіть дату.')]
        #[Assert\Date(message: 'Дата має бути у форматі РРРР-ММ-ДД.')]
        public readonly ?string $periodTo = null,
        #[Assert\Valid]
        public readonly array $items = [],
        #[Assert\NotNull(message: 'Надішліть суми, показані на формі.')]
        #[Assert\Valid]
        public readonly ?DraftTotalsDto $totals = null,
    ) {
    }

    /**
     * The period may not start after it ends; dates the field rules refuse are left to them.
     */
    #[Assert\Callback]
    public function validatePeriod(ExecutionContextInterface $context): void
    {
        $from = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $this->periodFrom);
        $to = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $this->periodTo);
        if ($from !== false && $to !== false && $from > $to) {
            $context->buildViolation('Початок періоду не може бути пізніше за кінець.')->atPath('periodFrom')->addViolation();
        }
    }

    /**
     * A work may appear only once, and at least one work gives the act more than 0.
     */
    #[Assert\Callback]
    public function validateItems(ExecutionContextInterface $context): void
    {
        $workIds = [];
        $takesSomething = false;
        foreach ($this->items as $item) {
            if (!$item instanceof DraftItemDto) {
                continue;
            }
            if ($item->workId !== null) {
                $workIds[] = $item->workId;
            }
            if ($item->quantity !== null && preg_match('/^\d+(\.\d+)?$/', $item->quantity) === 1 && BigDecimal::of($item->quantity)->isPositive()) {
                $takesSomething = true;
            }
        }
        if (count($workIds) !== count(array_unique($workIds))) {
            $context->buildViolation('Одна робота вказана в акті двічі.')->atPath('items')->addViolation();
        }
        if (!$takesSomething) {
            $context->buildViolation('Оберіть хоча б одну роботу.')->atPath('items')->addViolation();
        }
    }
}
