<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * A refused action and the broken rules it carries. Each rule is a code naming it and the parameters
 * the engineer needs to understand it; the text shown to the engineer is chosen from the code. A rule
 * broken by one value of the request names that value's path in the request body, so the refusal can
 * be shown next to that value. The API answers it with 409, or with 404 when the thing it names does
 * not exist.
 */
final class BusinessRuleViolation extends \DomainException
{
    /** @var list<array{code: string, parameters: array<string, mixed>, field: ?string}> */
    private array $errors;

    /**
     * One broken rule.
     *
     * @param array<string, mixed> $parameters
     */
    public function __construct(string $code, array $parameters = [], ?string $field = null, public readonly int $status = 409)
    {
        parent::__construct($code);
        $this->errors = [['code' => $code, 'parameters' => $parameters, 'field' => $field]];
    }

    /**
     * One refusal with every rule the given refusals broke, in their order. Refusals of different
     * statuses are answered with 409.
     *
     * @param non-empty-list<self> $violations
     */
    public static function together(array $violations): self
    {
        $status = $violations[0]->status;
        $errors = [];
        foreach ($violations as $violation) {
            if ($violation->status !== $status) {
                $status = 409;
            }
            $errors = [...$errors, ...$violation->errors];
        }

        return self::ofErrors($errors, $status);
    }

    /**
     * Runs $check and returns what it returns. If $check throws a BusinessRuleViolation, throws it
     * again with $path as the field of every broken rule that has no field yet, so the error is shown
     * next to that request value.
     */
    public static function inField(string $path, callable $check): mixed
    {
        try {
            return $check();
        } catch (BusinessRuleViolation $violation) {
            throw self::ofErrors(
                array_map(static fn (array $error): array => ['field' => $error['field'] ?? $path] + $error, $violation->errors),
                $violation->status,
            );
        }
    }

    /**
     * @return list<array{code: string, parameters: array<string, mixed>, field: ?string}>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    /**
     * @param list<array{code: string, parameters: array<string, mixed>, field: ?string}> $errors
     */
    private static function ofErrors(array $errors, int $status): self
    {
        // The constructor takes one rule; the list replaces it.
        $violation = new self($errors[0]['code'], [], null, $status);
        $violation->errors = $errors;

        return $violation;
    }
}
