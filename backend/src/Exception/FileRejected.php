<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * The uploaded file is not in the message format; the message is shown to the engineer as is.
 */
final class FileRejected extends \RuntimeException
{
}
