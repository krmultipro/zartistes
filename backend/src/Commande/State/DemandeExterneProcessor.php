<?php

declare(strict_types=1);

namespace App\Commande\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Commande\Dto\DemandeExterneDto;
use App\Commande\Entity\Commande;
use App\Prestation\Entity\Prestation;
use App\Prestation\Service\PrixIndicatif;
use App\Prestation\Service\ValiderReponsesPrestation;
use App\Profil\Entity\ProfilArtiste;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/** @implements ProcessorInterface<DemandeExterneDto, Commande> */
final readonly class DemandeExterneProcessor implements ProcessorInterface
{
    public function __construct(private EntityManagerInterface $em, private ValiderReponsesPrestation $formulaire)
    {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Commande
    {
        return $this->em->wrapInTransaction(function () use ($data): Commande {
            $fiche = $this->em->find(Prestation::class, $data->prestationId, LockMode::PESSIMISTIC_READ);
            if (!$fiche || !$fiche->estActif()) {
                throw new NotFoundHttpException('Prestation introuvable.');
            }
            $profil = $this->em->getRepository(ProfilArtiste::class)->findOneBy(['utilisateur' => $fiche->getArtiste()]);
            if (!$profil?->getAccepteCommandeExterne()) {
                throw new AccessDeniedHttpException('Cet artiste refuse les demandes externes.');
            }
            if ($fiche->getPlacesDisponible() === 0) {
                throw new UnprocessableEntityHttpException('Cette prestation est complète.');
            }
            try {
                $supplements = $this->formulaire->valider($fiche, $data->reponsesForm);
                $nom = trim($data->nomClientExterne ?? '');
                $commande = new Commande($fiche, null, $data->descriptionDemande, estExterne: true,
                    emailClientExterne: $data->emailClientExterne, nomClientExterne: $nom === '' ? null : $nom, reference: $data->reference,
                    reponsesForm: $data->reponsesForm, prixIndicatif: PrixIndicatif::calculer($fiche->getPrixBase(), $supplements));
            } catch (\InvalidArgumentException $exception) {
                throw new UnprocessableEntityHttpException($exception->getMessage(), $exception);
            }
            $this->em->persist($commande);

            return $commande;
        });
    }
}
