<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * A refused action. The code names the broken rule and the parameters carry the values the
 * engineer needs to understand it; the text shown to the engineer is chosen from the code. A
 * refusal caused by one value of the request names that value's path in the request body, so the
 * refusal can be shown next to that value. The API answers it with 409, or with 404 when the thing
 * it names does not exist.
 */
final class BusinessRuleViolation extends ApiException
{
    /**
     * Runs $check and returns what it returns. If $check throws a BusinessRuleViolation without
     * a field, throws it again with $path as the field, so the error is shown next to that
     * request value. A violation that already has a field is thrown unchanged.
     */
    public static function inField(string $path, callable $check): mixed
    {
        try {
            return $check();
        } catch (BusinessRuleViolation $violation) {
            throw $violation->field === null ? new self($violation->errorCode, $violation->parameters, $path, $violation->status) : $violation;
        }
    }
}
