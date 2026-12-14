<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * A request whose body does not fit its DTO: a value has the wrong type or breaks a rule, or the
 * body names a field the DTO does not have. Carries the text for each such value by its path in
 * the request.
 */
final class InvalidRequest extends \RuntimeException
{
    /**
     * @param array<string, string> $fields
     */
    public function __construct(public readonly array $fields)
    {
        parent::__construct('The request does not fit its DTO.');
    }
}
