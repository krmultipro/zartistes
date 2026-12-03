<?php

declare(strict_types=1);

namespace App\Prestation\Service;

use App\Prestation\Entity\Prestation;
use App\Prestation\Repository\ChampSupplementaireRepository;
use InvalidArgumentException;

final class ValiderReponsesPrestation
{
    public function __construct(private ChampSupplementaireRepository $champs)
    {
    }

    /** @return list<string> Suppléments des champs effectivement renseignés. */
    public function valider(Prestation $prestation, array $reponses): array
    {
        $supplements = [];
        foreach ($this->champs->findBy(['prestation' => $prestation]) as $champ) {
            $id = $champ->getId();
            if (array_key_exists($id, $reponses)) {
                $reponse = $reponses[$id];
                $champ->verifierReponse($reponse);
                if (is_array($reponse) ? $reponse !== [] : trim($reponse) !== '') {
                    $supplements[] = $champ->getPrixSupplementaire();
                }
                unset($reponses[$id]);
            } elseif ($champ->estObligatoire()) {
                throw new InvalidArgumentException("Le champ « {$champ->getCategorie()} » est obligatoire.");
            }
        }

        if ($reponses !== []) {
            throw new InvalidArgumentException('Un champ envoyé est inconnu pour cette prestation.');
        }

        return $supplements;
    }
}
