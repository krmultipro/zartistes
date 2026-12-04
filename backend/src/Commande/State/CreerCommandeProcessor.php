<?php

declare(strict_types=1);

namespace App\Commande\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Authentification\Entity\Utilisateur;
use App\Commande\Dto\CreerCommandeDto;
use App\Commande\Entity\Commande;
use App\Commande\Service\CreerCommandeInterne;
use App\Prestation\Entity\Prestation;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/** @implements ProcessorInterface<CreerCommandeDto, Commande> */
final readonly class CreerCommandeProcessor implements ProcessorInterface
{
    public function __construct(
        private EntityManagerInterface $em,
        private Security $security,
        private CreerCommandeInterne $creation,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Commande
    {
        \assert($data instanceof CreerCommandeDto);
        $client = $this->security->getUser();
        if (!$client instanceof Utilisateur) {
            throw new AccessDeniedHttpException();
        }
        $prestation = $this->em->getRepository(Prestation::class)->findOneBy(['id' => $data->prestationId, 'estActif' => true]);
        if ($prestation === null) {
            throw new NotFoundHttpException('Prestation introuvable.');
        }

        try {
            return $this->creation->creer($prestation, $client, $data->descriptionDemande, $data->reference, $data->reponsesForm);
        } catch (\InvalidArgumentException $exception) {
            throw new UnprocessableEntityHttpException($exception->getMessage(), $exception);
        }
    }
}
