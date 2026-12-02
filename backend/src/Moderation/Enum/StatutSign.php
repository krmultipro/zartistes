<?php

declare(strict_types=1);

namespace App\Moderation\Enum;

enum StatutSign: string
{
    case OUVERT = 'OUVERT';
    case EN_COURS = 'EN_COURS';
    case RESOLU = 'RESOLU';
}
