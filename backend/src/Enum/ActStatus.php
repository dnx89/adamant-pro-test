<?php

declare(strict_types=1);

namespace App\Enum;

enum ActStatus: string
{
    case Draft = 'draft';
    case Sent = 'sent';
    case Approved = 'approved';
    case Cancelled = 'cancelled';

    /**
     * Whether volume taken by an act in this status counts as taken from its works.
     */
    public function holdsVolume(): bool
    {
        return $this !== self::Cancelled;
    }

    /**
     * @return list<string>
     */
    public static function holdingVolumeValues(): array
    {
        $values = [];
        foreach (self::cases() as $status) {
            if ($status->holdsVolume()) {
                $values[] = $status->value;
            }
        }

        return $values;
    }
}
