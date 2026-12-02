<?php

declare(strict_types=1);

namespace App\Transaction\Enum;

enum StatutRemb: string
{
    case PROPOSE = 'PROPOSE';
    case VALIDE = 'VALIDE';
    case EFFECTUE = 'EFFECTUE';
}
