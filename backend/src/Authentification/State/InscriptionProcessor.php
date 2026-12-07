<?php

declare(strict_types=1);

namespace App\Authentification\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Authentification\Dto\InscriptionDto;
use App\Authentification\Entity\Utilisateur;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;

/**
 * Transforme les données d'inscription (déjà validées par API Platform) en Utilisateur.
 *
 * @implements ProcessorInterface<InscriptionDto, Utilisateur>
 */
final class InscriptionProcessor implements ProcessorInterface
{
    public function __construct(
        // Processeur Doctrine fourni par API Platform : persist() + flush().
        #[Autowire(service: 'api_platform.doctrine.orm.state.persist_processor')]
        private readonly ProcessorInterface $persistProcessor,
        private readonly PasswordHasherFactoryInterface $hacheurs,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Utilisateur
    {
        \assert($data instanceof InscriptionDto);

        // L'entité exige un mot de passe déjà haché : on hache avant de la construire.
        $hache = $this->hacheurs->getPasswordHasher(Utilisateur::class)->hash($data->motDePasse);

        $utilisateur = new Utilisateur(
            email: $data->email,
            motDePasse: $hache,       
            pseudo: $data->pseudo,
            identifiant: $data->identifiant,
        );

        // TODO : envoyer le code de validation par email (service Mailer partagé).

        return $this->persistProcessor->process($utilisateur, $operation, $uriVariables, $context);
    }
}
