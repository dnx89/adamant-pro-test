<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Status of a stored chat message: an original, a duplicate with the same content, or a duplicate
 * whose content differs from the original.
 */
enum MessageStatus: string
{
    case New = 'new';
    case Duplicate = 'duplicate';
    case DuplicateDiffers = 'duplicate_differs';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $status): string => $status->value, self::cases());
    }
}
