<?php

declare(strict_types=1);

namespace App\Enum;

enum UnavailableReason: string
{
    case NoAnswer = 'no_answer';
    case LimitReached = 'limit_reached';
    case Timeout = 'timeout';
    case Refused = 'refused';
}
