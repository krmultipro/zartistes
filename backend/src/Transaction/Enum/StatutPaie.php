<?php

declare(strict_types=1);

namespace App\Transaction\Enum;

enum StatutPaie: string
{
    case EN_ATTENTE = 'EN_ATTENTE';
    case NON_TRANSFERE = 'NON_TRANSFERE';
    case TRANSFERE = 'TRANSFERE';
}
