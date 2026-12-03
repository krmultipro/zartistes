<?php

declare(strict_types=1);

namespace App\Moderation\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Données JSON attendues par POST /api/demandes-acces/{id}/traitement (admin).
 *
 *   { "decision": "ACCEPTEE", "message": "Bienvenue !", "domaine": "dessin" }
 *   { "decision": "REFUSEE",  "message": "Le portfolio ne contient pas de travaux personnels." }
 */
final class TraitementDemandeDto
{
    /**
     * Domaines artistiques attribuables (CDC : illustrateurs, graphistes, monteurs vidéo,
     * retoucheurs photo, compositeurs musicaux et autres créateurs).
     * ProfilArtiste::$domaine reste un texte libre dans le modèle : la liste est contrôlée ici.
     */
    public const DOMAINES = ['dessin', 'graphisme', 'video', 'photo', 'musique', 'autre'];

    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Choice(choices: ['ACCEPTEE', 'REFUSEE'], message: 'La décision doit être ACCEPTEE ou REFUSEE.')]
        public readonly string $decision = '',

        // Message envoyé à l'utilisateur : motif du refus, ou mot d'accueil en cas d'acceptation.
        #[Assert\NotBlank]
        #[Assert\Length(max: 2000)]
        public readonly string $message = '',

        // Obligatoire et contrôlé seulement si la demande est acceptée.
        #[Assert\When(
            expression: 'this.decision === "ACCEPTEE"',
            constraints: [
                new Assert\NotBlank(message: 'Choisissez un domaine pour accepter la demande.'),
                new Assert\Choice(choices: self::DOMAINES, message: 'Domaine inconnu. Valeurs possibles : dessin, graphisme, video, photo, musique, autre.'),
            ],
        )]
        public readonly ?string $domaine = null,
    ) {
    }
}
