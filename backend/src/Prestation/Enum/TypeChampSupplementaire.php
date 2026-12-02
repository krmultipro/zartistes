<?php

declare(strict_types=1);

namespace App\Prestation\Enum;

enum TypeChampSupplementaire: string
{
    case TEXTE = 'texte';
    case CHOIX_UNIQUE = 'choix_unique';
    case CHOIX_MULTIPLE = 'choix_multiple';
}
