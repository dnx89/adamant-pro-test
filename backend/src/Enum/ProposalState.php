<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Where a proposal stands for the engineer. `Information` is shown but never confirmed, such as a
 * repeat mark.
 */
enum ProposalState: string
{
    case Waiting = 'waiting';
    case Confirmed = 'confirmed';
    case Rejected = 'rejected';
    case Information = 'information';
}
