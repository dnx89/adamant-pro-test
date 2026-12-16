<?php

declare(strict_types=1);

namespace App\Enum;

enum ParsingState: string
{
    case NotParsed = 'not_parsed';
    case Parsed = 'parsed';
    case Failed = 'failed';
}
