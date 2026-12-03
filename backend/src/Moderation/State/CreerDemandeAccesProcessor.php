<?php

declare(strict_types=1);

namespace App\Moderation\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Authentification\Entity\Utilisateur;
use App\Moderation\Dto\DemandeAccesDto;
use App\Moderation\Entity\DemandeAccesArtiste;
use App\Moderation\Repository\DemandeAccesArtisteRepository;
use App\Moderation\Repository\ModStatusRepository;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * POST /api/demandes-acces : crée la demande de l'utilisateur connecté.
 * Les données (DemandeAccesDto) sont déjà validées par API Platform à ce stade.
 *
 * @implements ProcessorInterface<DemandeAccesDto, DemandeAccesArtiste>
 */
final class CreerDemandeAccesProcessor implements ProcessorInterface
{
    public function __construct(
        #[Autowire(service: 'api_platform.doctrine.orm.state.persist_processor')]
        private readonly ProcessorInterface $persistProcessor,
        private readonly Security $security,
        private readonly DemandeAccesArtisteRepository $demandes,
        private readonly ModStatusRepository $sanctions,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): DemandeAccesArtiste
    {
        \assert($data instanceof DemandeAccesDto);
        $utilisateur = $this->security->getUser();
        \assert($utilisateur instanceof Utilisateur);

        // isGranted tient compte de la hiérarchie : un admin a déjà les droits artiste.
        if ($this->security->isGranted('ROLE_ARTISTE')) {
            throw new ConflictHttpException('Vous avez déjà le rôle artiste.');
        }

        if ($this->demandes->aUneDemandeEnAttente($utilisateur)) {
            throw new ConflictHttpException('Vous avez déjà une demande en attente de traitement.');
        }

        // CDC §4 : après des refus répétés, la modération peut suspendre temporairement les demandes.
        $suspension = $this->sanctions->trouverSanctionActive($utilisateur, 'SUSPENSION_DEMANDES');
        if ($suspension !== null) {
            $fin = $suspension->getFinSanction();
            throw new AccessDeniedHttpException(sprintf(
                'Vos demandes d\'accès artiste sont suspendues%s. Motif : %s',
                $fin === null ? '' : ' jusqu\'au '.$fin->format('d/m/Y à H:i'),
                $suspension->getMessageModeration(),
            ));
        }

        $demande = new DemandeAccesArtiste(
            utilisateur: $utilisateur,
            message: $data->message,
            portfolio: $data->portfolio,
            siret: $data->siret,
            justificatif: $data->justificatif,
        );

        return $this->persistProcessor->process($demande, $operation, $uriVariables, $context);
    }
}
