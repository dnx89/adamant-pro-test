<?php

declare(strict_types=1);

namespace App\Formatter;

/**
 * The Ukrainian texts the engineer reads in the API's answers: a refused action's text by its violation
 * code, and the fixed texts for wrong request values and for an error the server did not expect.
 */
final class ViolationMessages
{
    /** The general text of a refusal whose details are shown under the fields of the form. */
    public const SEE_FIELDS = 'Дію не виконано — перевірте позначені поля.';

    /** The text under a field the request names but the DTO does not have. */
    public const UNKNOWN_FIELD = 'Невідоме поле.';

    /** The text under a value of the request that could not be read as the type of its field. */
    public const WRONG_TYPE = 'Неправильний тип значення.';

    /** The text of an error the server did not expect, whatever its cause. */
    public const SERVER_ERROR = 'Помилка сервера. Повторіть дію, а якщо помилка повториться — зверніться до адміністратора.';

    /** The text of a request to an address or with a method the API does not have. */
    public const UNKNOWN_ENDPOINT = 'Такої адреси або методу в API немає.';

    private const MESSAGES = [
        'quantity_not_a_number' => 'Кількість «{value}» не є числом.',
        'quantity_not_positive' => 'Кількість має бути більшою за 0.',
        'quantity_fraction_for_unit' => 'Кількість в одиницях «{unit}» має бути цілою.',
        'quantity_too_precise' => 'Кількість може мати не більше двох знаків після коми.',
        'quantity_too_large' => 'Кількість {value} більша за граничну 999 999,99.',
        'price_not_a_number' => 'Ціна «{value}» не є числом.',
        'price_not_positive' => 'Ціна має бути більшою за 0.',
        'price_too_precise' => 'Ціна може мати не більше чотирьох знаків після коми.',
        'price_too_large' => 'Ціна {value} більша за граничну 999 999,9999.',
        'estimate_line_not_found' => 'Рядок кошторису не знайдено.',
        'estimate_line_in_act' => 'Рядок {number} уже є в акті, його назву змінити не можна.',
        'estimate_line_has_works' => 'На рядку {number} є роботи, його не можна видалити.',
        'line_or_additional_details' => 'Оберіть рядок кошторису або опишіть додаткову роботу — не обидва.',
        'name_required' => 'Вкажіть назву роботи.',
        'unit_required' => 'Оберіть одиницю.',
        'price_required' => 'Вкажіть ціну.',
        'work_kind_unchanged' => 'Роботу з рядка кошторису не можна перетворити на додаткову чи навпаки — відхиліть її і внесіть заново.',
        'estimate_line_required' => 'Оберіть рядок кошторису.',
        'work_not_found' => 'Роботу не знайдено.',
        'works_not_found' => 'Роботи не знайдено (id {workIds}).',
        'work_rejected' => 'Роботу відхилено — її не можна змінити чи додати в акт.',
        'work_not_rejected' => 'Робота не відхилена — повертати нічого.',
        'message_not_found' => 'Повідомлення не знайдено.',
        'quantity_required' => 'Вкажіть кількість.',
        'proposal_not_found' => 'Пропозицію не знайдено.',
        'proposal_not_waiting' => 'Пропозицію вже розглянуто — підтвердити чи відхилити її вдруге не можна.',
        'act_not_found' => 'Акт не знайдено.',
        'taken_above_free' => 'Вільно лише {free} {unit} — більше взяти в акт не можна.',
        'act_not_editable' => 'Акт № {number} має статус «{statusLabel}» — змінювати його не можна.',
        'totals_price_changed' => 'Ціна рядка змінилась — оновіть сторінку.',
        'totals_sum_differs' => 'На сервері {sum} грн — оновіть сторінку.',
        'act_not_sent' => 'Узгодити можна лише відправлений акт; акт № {number} має статус «{statusLabel}».',
        'act_not_cancellable' => 'Акт № {number} має статус «{statusLabel}» — скасувати його не можна.',
        'work_line_locked_by_act' => 'Роботу вже взяли в акт — рядок кошторису змінити не можна.',
        'work_details_locked_by_act' => 'Роботу вже взяли в акт — назву й одиницю змінити не можна.',
        'work_below_taken' => 'Акти вже взяли {taken} {unit} — менше не можна.',
        'work_rejection_taken' => 'Акти вже взяли {taken} {unit} — роботу не можна відхилити.',
        'file_missing' => 'Файл не передано або він не завантажився.',
        'file_rejected' => 'Файл відхилено: {reason}.',
        'parsing_not_configured' => 'ключ мовної моделі не налаштовано',
        'over_estimate_confirmation_required' => 'Понад кошторис на {excess} {unit} (рядок {lineNumber}). Щоб зберегти, підтвердіть перевищення ще раз.',
    ];

    private const ACT_STATUSES = [
        'draft' => 'Чернетка',
        'sent' => 'Відправлено замовнику',
        'approved' => 'Узгоджено із замовником',
        'cancelled' => 'Скасовано',
    ];

    /**
     * @param array<string, mixed> $parameters
     */
    public static function message(string $code, array $parameters): string
    {
        $template = self::MESSAGES[$code] ?? 'Дію відхилено.';

        $replacements = [];
        if (is_string($parameters['status'] ?? null)) {
            $replacements['{statusLabel}'] = self::ACT_STATUSES[$parameters['status']] ?? $parameters['status'];
        }
        foreach ($parameters as $name => $value) {
            if (is_array($value)) {
                $replacements['{' . $name . '}'] = implode(', ', array_filter($value, 'is_scalar'));
            } elseif (is_scalar($value)) {
                $replacements['{' . $name . '}'] = self::scalar($name, $value);
            }
        }

        return strtr($template, $replacements);
    }

    /**
     * A parameter's value as the refusal text shows it: the excess, the free and the taken amount and
     * a sum with a decimal comma.
     */
    private static function scalar(string $name, string|int|float|bool $value): string
    {
        return in_array($name, ['excess', 'free', 'taken', 'sum'], true) ? self::decimal((string) $value) : (string) $value;
    }

    private static function decimal(string $value): string
    {
        return str_replace('.', ',', $value);
    }
}
