<?php

declare(strict_types=1);

namespace App\Enum;

enum ProposalKind: string
{
    case Work = 'work';
    case Question = 'question';
    case AdditionalWork = 'additional_work';
    case Correction = 'correction';
    case Repeat = 'repeat';
}
