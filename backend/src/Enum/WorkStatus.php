<?php

declare(strict_types=1);

namespace App\Enum;

enum WorkStatus: string
{
    case Confirmed = 'confirmed';
    case Rejected = 'rejected';
}
