<?php

declare(strict_types=1);

namespace App\Prestation\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Prestation\Dto\ModifierPrestationDto;
use App\Prestation\Entity\Prestation;
use App\Prestation\Service\FormulairePrestation;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/** @implements ProcessorInterface<ModifierPrestationDto, Prestation> */
final readonly class ModifierPrestationProcessor implements ProcessorInterface
{
    public function __construct(
        private EntityManagerInterface $em,
        private ModifierPrestationProvider $provider,
        private FormulairePrestation $formulaire,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Prestation
    {
        \assert($data instanceof ModifierPrestationDto);
        $champs = $data->champsFournis();

        return $this->em->wrapInTransaction(function () use ($champs, $uriVariables): Prestation {
            // Relire sous verrou pour valider l'état final même si deux PATCH arrivent ensemble.
            $prestation = $this->provider->chercher($uriVariables['id'] ?? null, verrouiller: true)
                ?? throw new NotFoundHttpException('Prestation introuvable.');

            if ($champs === []) {
                return $prestation;
            }

            $actif = $champs['estActif'] ?? $prestation->estActif();
            $description = array_key_exists('description', $champs) ? $champs['description'] : $prestation->getDescription();
            $conditions = array_key_exists('conditions', $champs) ? $champs['conditions'] : $prestation->getConditions();
            if ($actif && (trim($description ?? '') === '' || trim($conditions ?? '') === '')) {
                throw new UnprocessableEntityHttpException('Une prestation active requiert une description et des conditions.');
            }

            $definitions = $champs['champsSupplementaires'] ?? null;
            unset($champs['champsSupplementaires']);
            if ($champs !== []) {
                $update = $this->em->createQueryBuilder()->update(Prestation::class, 'p')
                    ->where('p.id = :id')->setParameter('id', $prestation->getId());
                foreach ($champs as $champ => $valeur) {
                    $update->set('p.'.$champ, ':'.$champ)
                        ->setParameter($champ, $valeur, $champ === 'liensImage' ? Types::JSONB : null);
                }
                $update->getQuery()->execute();
                $this->em->refresh($prestation);
            }
            if ($definitions !== null) {
                $this->formulaire->remplacer($prestation, $definitions);
            }

            return $prestation;
        });
    }
}
