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

    public function valider(Prestation $prestation, array $reponses): void
    {
        foreach ($this->champs->findBy(['prestation' => $prestation]) as $champ) {
            $id = $champ->getId();
            if (array_key_exists($id, $reponses)) {
                $champ->verifierReponse($reponses[$id]);
                unset($reponses[$id]);
            } elseif ($champ->estObligatoire()) {
                throw new InvalidArgumentException("Le champ « {$champ->getCategorie()} » est obligatoire.");
            }
        }

        if ($reponses !== []) {
            throw new InvalidArgumentException('Un champ envoyé est inconnu pour cette prestation.');
        }
    }
}
