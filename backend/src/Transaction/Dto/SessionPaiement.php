<?php

declare(strict_types=1);

namespace App\Transaction\Dto;

final readonly class SessionPaiement
{
    public function __construct(public string $url)
    {
    }
}
