<?php

declare(strict_types=1);

namespace App\Dto\Result\Api;

/**
 * The error body every endpoint answers with: a code for the client, a Ukrainian message for the
 * engineer and the values behind it. Encoded as `{"error": {"code", "message", "details"}}`;
 * `details` is an object, so an empty one is `{}`, not `[]`.
 */
final class ApiErrorDto
{
    /** @var array{code: string, message: string, details: object} */
    public readonly array $error;

    /**
     * @param array<string, mixed> $details
     */
    public function __construct(string $code, string $message, array $details = [])
    {
        $this->error = ['code' => $code, 'message' => $message, 'details' => (object) $details];
    }
}
