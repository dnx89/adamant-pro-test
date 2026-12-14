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
    ];

    /**
     * @param array<string, mixed> $parameters
     */
    public static function message(string $code, array $parameters): string
    {
        $template = self::MESSAGES[$code] ?? 'Дію відхилено.';

        $replacements = [];
        foreach ($parameters as $name => $value) {
            if (is_array($value)) {
                $replacements['{' . $name . '}'] = implode(', ', array_filter($value, 'is_scalar'));
            } elseif (is_scalar($value)) {
                $replacements['{' . $name . '}'] = (string) $value;
            }
        }

        return strtr($template, $replacements);
    }

    /**
     * The text of the refusal under the field it names, by the path of the field in the request.
     *
     * @param array<string, mixed> $parameters
     *
     * @return array<string, string>
     */
    public static function fields(string $code, array $parameters, ?string $field): array
    {
        return $field === null ? [] : [$field => self::message($code, $parameters)];
    }
}
