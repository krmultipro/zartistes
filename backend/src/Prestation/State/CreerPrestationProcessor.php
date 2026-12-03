<?php

declare(strict_types=1);

namespace App\Prestation\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Authentification\Entity\Utilisateur;
use App\Prestation\Dto\CreerPrestationDto;
use App\Prestation\Service\FormulairePrestation;
use App\Prestation\Entity\Prestation;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/** @implements ProcessorInterface<CreerPrestationDto, Prestation> */
final readonly class CreerPrestationProcessor implements ProcessorInterface
{
    public function __construct(
        private Security $security,
        private FormulairePrestation $formulaire,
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

        $this->formulaire->remplacer($prestation, $data->champsSupplementaires);

        return $this->persistProcessor->process($prestation, $operation, $uriVariables, $context);
    }
}
