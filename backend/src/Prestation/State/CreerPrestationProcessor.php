<?php

declare(strict_types=1);

namespace App\Prestation\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Authentification\Entity\Utilisateur;
use App\Prestation\Dto\CreerPrestationDto;
use App\Prestation\Dto\OptionChampDto;
use App\Prestation\Entity\ChampSupplementaire;
use App\Prestation\Entity\Prestation;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/** @implements ProcessorInterface<CreerPrestationDto, Prestation> */
final readonly class CreerPrestationProcessor implements ProcessorInterface
{
    public function __construct(
        private Security $security,
        #[Autowire(service: 'api_platform.doctrine.orm.state.persist_processor')]
        private ProcessorInterface $persistProcessor,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Prestation
    {
        \assert($data instanceof CreerPrestationDto);
        $artiste = $this->security->getUser();
        if (!$artiste instanceof Utilisateur) {
            throw new AccessDeniedHttpException();
        }

        $prestation = new Prestation(
            artiste: $artiste,
            titre: $data->titre,
            estActif: $data->estActif,
            description: $data->description,
            domaine: $data->domaine,
            conditions: $data->conditions,
            prixBase: $data->prixBase,
            liensImage: $data->liensImage,
            placesDisponible: $data->placesDisponible,
        );

        foreach ($data->champsSupplementaires as $champ) {
            // Le constructeur rattache le champ à la prestation et vérifie ses options.
            try {
                new ChampSupplementaire(
                    prestation: $prestation,
                    categorie: $champ->categorie,
                    type: $champ->type,
                    estObligatoire: $champ->estObligatoire,
                    description: $champ->description,
                    options: array_map(static fn (OptionChampDto $option): array => [
                        'code' => $option->code,
                        'libelle' => $option->libelle,
                    ], $champ->options),
                    prixSupplementaire: $champ->prixSupplementaire,
                );
            } catch (\InvalidArgumentException $exception) {
                throw new UnprocessableEntityHttpException(
                    sprintf('Champ « %s » : %s', $champ->categorie, $exception->getMessage()),
                    $exception,
                );
            }
        }

        return $this->persistProcessor->process($prestation, $operation, $uriVariables, $context);
    }
}
