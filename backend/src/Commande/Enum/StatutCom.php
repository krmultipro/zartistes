<?php

declare(strict_types=1);

namespace App\Commande\Enum;

enum StatutCom: string
{
    case DEMANDE = 'DEMANDE';
    case PROPOSITION = 'PROPOSITION';
    case EN_FIL_ATTENTE = 'EN_FIL_ATTENTE';
    case EN_COURS = 'EN_COURS';
    case EXPIREE = 'EXPIREE';
    case ANNULEE = 'ANNULEE';
    case TERMINEE = 'TERMINEE';
}
