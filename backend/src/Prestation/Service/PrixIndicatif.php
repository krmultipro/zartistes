<?php

declare(strict_types=1);

namespace App\Prestation\Service;

final class PrixIndicatif
{
    /** @param list<string> $supplements Montants des champs renseignés, en euros. */
    public static function calculer(?string $prixBase, array $supplements): ?string
    {
        if ($prixBase === null) {
            return null;
        }

        $total = self::centimes($prixBase);
        foreach ($supplements as $supplement) {
            $total += self::centimes($supplement);
        }

        return sprintf('%d.%02d', intdiv($total, 100), $total % 100);
    }

    private static function centimes(string $montant): int
    {
        [$euros, $fraction] = array_pad(explode('.', $montant, 2), 2, '');

        return (int) $euros * 100 + (int) str_pad($fraction, 2, '0');
    }
}
