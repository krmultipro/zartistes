<?php

declare(strict_types=1);

namespace App\Commande\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Authentification\Entity\Utilisateur;
use App\Commande\Dto\ProposerTarifDto;
use App\Commande\Entity\Commande;
use App\Notification\Service\NotifierProposition;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** @implements ProcessorInterface<ProposerTarifDto, Commande> */
final readonly class ProposerTarifProcessor implements ProcessorInterface
{
    public function __construct(
        private EntityManagerInterface $em,
        private Security $security,
        private NotifierProposition $notifier,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Commande
    {
        \assert($data instanceof ProposerTarifDto);
        $artiste = $this->security->getUser();
        if (!$artiste instanceof Utilisateur) {
            throw new AccessDeniedHttpException();
        }
        $id = (int) $uriVariables['id'];
        if ($id > 2147483647) {
            throw new NotFoundHttpException();
        }

        return $this->em->wrapInTransaction(function () use ($id, $artiste, $data): Commande {
            $commande = $this->em->createQuery(
                'SELECT c FROM App\Commande\Entity\Commande c JOIN c.prestation p
                 WHERE c.id = :id AND c.estExterne = false AND p.artiste = :artiste'
            )->setParameter('id', $id)->setParameter('artiste', $artiste)
                ->setLockMode(LockMode::PESSIMISTIC_WRITE)->setHint(Query::HINT_REFRESH, true)
                ->getOneOrNullResult() ?? throw new NotFoundHttpException('Commande introuvable.');
            try {
                $commande->proposerTarif($data->prixPropose, $data->messageProposition, new \DateTimeImmutable($data->dateLimite));
            } catch (\DomainException $exception) {
                throw new ConflictHttpException($exception->getMessage(), $exception);
            }
            $this->notifier->envoyer($commande);

            return $commande;
        });
    }
}
