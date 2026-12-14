<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * A refusal the API answers as it is: the code names what was refused, the parameters carry the values
 * the text and the details are built from, the field names the request value it is about, and the
 * status is the HTTP status of the answer.
 */
abstract class ApiException extends \DomainException
{
    /**
     * @param array<string, mixed> $parameters
     */
    public function __construct(
        public readonly string $errorCode,
        public readonly array $parameters = [],
        public readonly ?string $field = null,
        public readonly int $status = 409,
    ) {
        parent::__construct($errorCode);
    }
}
