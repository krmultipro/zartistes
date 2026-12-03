<?php

declare(strict_types=1);

namespace App\Moderation\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Données JSON attendues par POST /api/demandes-acces.
 *
 * CDC §4 : un portfolio + un SIRET ou un justificatif prouvant le lien avec La Réunion.
 * Pour l'instant portfolio et justificatif sont des liens https:// ; le téléversement de PDF
 * (15 MB) viendra avec le service de stockage partagé.
 */
#[Assert\Expression(
    'this.siret !== null or this.justificatif !== null',
    message: 'Fournissez un SIRET ou un justificatif de votre lien avec La Réunion.',
)]
final class DemandeAccesDto
{
    public function __construct(
        // Présentation de l'artiste et de sa pratique.
        #[Assert\NotBlank]
        #[Assert\Length(min: 20, max: 2000)]
        public readonly string $message = '',

        #[Assert\NotBlank]
        #[Assert\Url(protocols: ['https'], requireTld: true, message: 'Lien invalide : une adresse https:// est attendue.')]
        #[Assert\Length(max: 2048)]
        public readonly string $portfolio = '',

        // 14 chiffres, clé de contrôle Luhn (comme tout SIRET). La vérification via l'API officielle viendra plus tard.
        #[Assert\Regex(pattern: '/^\d{14}$/', message: 'Le SIRET doit contenir exactement 14 chiffres.')]
        #[Assert\Luhn(message: 'Ce numéro SIRET n\'est pas valide.')]
        public readonly ?string $siret = null,

        // Justificatif de domicile, certificat de scolarité, attestation… (CDC §4, tableau des justificatifs).
        #[Assert\Url(protocols: ['https'], requireTld: true, message: 'Lien invalide : une adresse https:// est attendue.')]
        #[Assert\Length(max: 2048)]
        public readonly ?string $justificatif = null,
    ) {
    }
}
