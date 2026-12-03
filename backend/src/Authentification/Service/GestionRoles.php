<?php

declare(strict_types=1);

namespace App\Authentification\Service;

use App\Authentification\Entity\Utilisateur;

/**
 * Point d'entrée du module Authentification pour modifier les rôles d'un utilisateur
 * (architecture §5.5 : les autres modules appellent ce service au lieu de toucher aux rôles directement).
 * N'enregistre pas en base : c'est l'appelant qui fait le flush().
 */
final class GestionRoles
{
    public function ajouterRole(Utilisateur $utilisateur, string $role): void
    {
        // ROLE_USER n'est jamais stocké : getRoles() l'ajoute automatiquement (comme make:user).
        $rolesStockes = array_diff($utilisateur->getRoles(), ['ROLE_USER']);
        if (!\in_array($role, $rolesStockes, true)) {
            $rolesStockes[] = $role;
        }
        $utilisateur->setRoles(array_values($rolesStockes));
    }
}
