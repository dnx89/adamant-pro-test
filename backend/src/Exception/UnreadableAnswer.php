<?php

declare(strict_types=1);

namespace App\Exception;

final class UnreadableAnswer extends \RuntimeException
{
    public const REASON = 'відповідь мовної моделі не вдалося прочитати';
}
