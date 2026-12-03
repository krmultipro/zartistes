<?php

declare(strict_types=1);

namespace App\Prestation\Service;

use App\Prestation\Dto\ChampPrestationDto;
use App\Prestation\Dto\OptionChampDto;
use App\Prestation\Entity\ChampSupplementaire;
use App\Prestation\Entity\Prestation;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

final class FormulairePrestation
{
    /** @param list<ChampPrestationDto> $definitions Liste complète des champs souhaités. */
    public function remplacer(Prestation $prestation, array $definitions): void
    {
        $restants = [];
        foreach ($prestation->getChampsSupplementaires() as $champ) {
            $restants[$champ->getId()] = $champ;
        }

        foreach ($definitions as $definition) {
            $options = array_map(static fn (OptionChampDto $option): array => [
                'code' => $option->code,
                'libelle' => $option->libelle,
            ], $definition->options);
            $id = $definition->id;
            try {
                if ($id === null) {
                    new ChampSupplementaire(
                        prestation: $prestation,
                        categorie: $definition->categorie,
                        type: $definition->type,
                        estObligatoire: $definition->estObligatoire,
                        description: $definition->description,
                        options: $options,
                        prixSupplementaire: $definition->prixSupplementaire,
                    );
                } else {
                    $champ = $restants[$id] ?? throw new UnprocessableEntityHttpException('Identifiant de champ inconnu ou répété sur cette prestation.');
                    $champ->configurer(
                        categorie: $definition->categorie,
                        description: $definition->description,
                        type: $definition->type,
                        estObligatoire: $definition->estObligatoire,
                        options: $options,
                        prixSupplementaire: $definition->prixSupplementaire,
                    );
                    unset($restants[$id]);
                }
            } catch (\InvalidArgumentException $exception) {
                throw new UnprocessableEntityHttpException(
                    sprintf('Champ « %s » : %s', $definition->categorie, $exception->getMessage()),
                    $exception,
                );
            }
        }

        foreach ($restants as $champ) {
            $prestation->retirerChampSupplementaire($champ);
        }
    }
}
