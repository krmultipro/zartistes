<?php

declare(strict_types=1);

namespace App\Authentification\Command;

use App\Authentification\Dto\InscriptionDto;
use App\Authentification\Entity\Utilisateur;
use App\Authentification\Repository\UtilisateurRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Seul moyen d'obtenir ROLE_ADMIN : l'API ne permet jamais de choisir son rôle.
 *
 *   docker compose exec php php bin/console app:creer-admin admin@zartist.re admin
 *   (le mot de passe est demandé de façon masquée)
 *
 * Si l'email existe déjà, le compte existant est promu administrateur (mot de passe inchangé).
 */
#[AsCommand(name: 'app:creer-admin', description: 'Crée un compte administrateur, ou promeut un compte existant.')]
final class CreerAdminCommand extends Command
{
    public function __construct(
        private readonly UtilisateurRepository $utilisateurs,
        private readonly EntityManagerInterface $em,
        private readonly PasswordHasherFactoryInterface $hacheurs,
        private readonly ValidatorInterface $validator,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED, 'Email du compte administrateur')
            ->addArgument('identifiant', InputArgument::OPTIONAL, 'Identifiant unique (obligatoire pour un nouveau compte)')
            ->addOption('pseudo', null, InputOption::VALUE_REQUIRED, 'Pseudo facultatif')
            ->addOption(
                'mot-de-passe',
                null,
                InputOption::VALUE_REQUIRED,
                'Mot de passe (à éviter : il reste dans l\'historique du terminal ; sans cette option il est demandé de façon masquée)',
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $email = (string) $input->getArgument('email');

        // Compte existant : on le promeut.
        $existant = $this->utilisateurs->findOneBy(['email' => $email]);
        if ($existant instanceof Utilisateur) {
            if (\in_array('ROLE_ADMIN', $existant->getRoles(), true)) {
                $io->note(sprintf('%s est déjà administrateur.', $email));

                return Command::SUCCESS;
            }
            // ROLE_USER n'est jamais stocké : getRoles() l'ajoute automatiquement (comme make:user).
            $rolesStockes = array_diff($existant->getRoles(), ['ROLE_USER']);
            $existant->setRoles(array_values(array_unique([...$rolesStockes, 'ROLE_ADMIN'])));
            $this->em->flush();
            $io->success(sprintf('Le compte existant %s (« %s ») est maintenant administrateur.', $email, $existant->getIdentifiant()));

            return Command::SUCCESS;
        }

        // Nouveau compte : mêmes règles qu'une inscription normale.
        $identifiant = $input->getArgument('identifiant');
        if ($identifiant === null) {
            $io->error('Pour créer un nouveau compte, indiquez aussi un identifiant : app:creer-admin <email> <identifiant>');

            return Command::INVALID;
        }

        $motDePasse = $input->getOption('mot-de-passe');
        if ($motDePasse === null) {
            $motDePasse = (string) $io->askHidden('Mot de passe (robuste : 12 caractères ou plus, mélangeant majuscules, minuscules, chiffres et symboles)');
            if ($motDePasse !== (string) $io->askHidden('Confirmez le mot de passe')) {
                $io->error('Les deux mots de passe ne correspondent pas.');

                return Command::FAILURE;
            }
        }

        $donnees = new InscriptionDto(
            email: $email,
            motDePasse: (string) $motDePasse,
            identifiant: (string) $identifiant,
            pseudo: $input->getOption('pseudo'),
        );
        $erreurs = $this->validator->validate($donnees);
        if (\count($erreurs) > 0) {
            foreach ($erreurs as $erreur) {
                $io->error(sprintf('%s : %s', $erreur->getPropertyPath(), $erreur->getMessage()));
            }

            return Command::FAILURE;
        }

        $admin = new Utilisateur(
            email: $donnees->email,
            motDePasse: $this->hacheurs->getPasswordHasher(Utilisateur::class)->hash($donnees->motDePasse),
            pseudo: $donnees->pseudo,
            identifiant: $donnees->identifiant,
            roles: ['ROLE_ADMIN'],
        );
        $this->em->persist($admin);
        $this->em->flush();

        $io->success(sprintf('Administrateur créé : %s (« %s »).', $admin->getEmail(), $admin->getIdentifiant()));

        return Command::SUCCESS;
    }
}
