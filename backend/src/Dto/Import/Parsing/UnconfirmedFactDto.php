<?php

declare(strict_types=1);

namespace App\Dto\Import\Parsing;

use Symfony\Component\Serializer\Attribute\SerializedName;

/**
 * What an earlier message asked about a work and nobody answered.
 */
final class UnconfirmedFactDto
{
    public function __construct(
        public readonly ?string $what = null,
        #[SerializedName('asked_in')]
        public readonly ?string $askedIn = null,
    ) {
    }
}
