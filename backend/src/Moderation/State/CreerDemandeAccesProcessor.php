<?php

declare(strict_types=1);

namespace App\Moderation\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Authentification\Entity\Utilisateur;
use App\Authentification\Security\UtilisateurChecker;
use App\Moderation\Dto\DemandeAccesDto;
use App\Moderation\Entity\DemandeAccesArtiste;
use App\Moderation\Repository\DemandeAccesArtisteRepository;
use App\Moderation\Repository\ModStatusRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * POST /api/demandes-acces : crée la demande de l'utilisateur connecté.
 * Les données (DemandeAccesDto) sont déjà validées par API Platform à ce stade.
 *
 * Accès simultanés : un double clic envoie deux requêtes au même moment. Sans protection, les deux
 * vérifient « pas de demande en attente » avant que l'une ait enregistré la sienne → deux demandes
 * en attente. Solution : verrou pessimiste sur la ligne de l'UTILISATEUR (SELECT … FOR UPDATE).
 * Les requêtes d'un même utilisateur passent donc l'une après l'autre ; celles d'utilisateurs
 * différents ne s'attendent pas (chacune verrouille sa propre ligne).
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
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): DemandeAccesArtiste
    {
        \assert($data instanceof DemandeAccesDto);
        $connecte = $this->security->getUser();
        \assert($connecte instanceof Utilisateur);

        $connexion = $this->em->getConnection();
        $connexion->beginTransaction();

        try {
            // Verrou posé AVANT les vérifications : une seconde requête du même utilisateur attend ici
            // jusqu'au COMMIT de la première, puis voit la demande qui vient d'être créée.
            $utilisateur = $this->em->find(Utilisateur::class, $connecte->getId(), LockMode::PESSIMISTIC_WRITE);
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
                    $fin === null ? '' : ' jusqu\'au '.UtilisateurChecker::formaterDate($fin),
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

            // persist() + flush() par API Platform, à l'intérieur de notre transaction.
            $demande = $this->persistProcessor->process($demande, $operation, $uriVariables, $context);
            $connexion->commit();   // libère le verrou
        } catch (\Throwable $erreur) {
            $connexion->rollBack(); // annule tout et libère le verrou
            throw $erreur;
        }

        return $demande;
    }
}
