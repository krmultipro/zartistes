<?php

declare(strict_types=1);

namespace App\Transaction\Service;

use App\Commande\Enum\StatutCom;
use App\Prestation\Service\PrixIndicatif;
use App\Transaction\Dto\SessionPaiement;
use App\Transaction\Entity\Paiement;
use Stripe\Exception\ApiErrorException;
use Stripe\StripeClient;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

final readonly class CheckoutStripe
{
    public function __construct(
        #[Autowire('%env(STRIPE_SECRET_KEY)%')] private string $cle,
        #[Autowire('%env(STRIPE_RETURN_URL)%')] private string $urlRetour,
    ) {
    }

    private function stripe(): StripeClient
    {
        if (!str_starts_with($this->cle, 'sk_test_') && !str_starts_with($this->cle, 'rk_test_')) {
            throw new ServiceUnavailableHttpException(null, 'Le paiement Stripe en mode test est indisponible.');
        }
        return new StripeClient($this->cle);
    }

    public function ouvrir(Paiement $paiement): SessionPaiement
    {
        $commande = $paiement->getCommande();
        $commande->exigerStatut(StatutCom::PROPOSITION);
        $sessions = $this->stripe()->checkout->sessions;
        try {
            if ($paiement->getSessionCheckout() !== null) {
                $session = $sessions->retrieve($paiement->getSessionCheckout());
                if ($session->status === 'open') {
                    return new SessionPaiement($session->url);
                }
                if ($session->status !== 'expired') {
                    throw new ConflictHttpException('Le paiement est en cours de confirmation.');
                }
                $paiement->renouvelerTentative();
            }

            $session = $sessions->create([
                'mode' => 'payment',
                'adaptive_pricing' => ['enabled' => false],
                'payment_method_types' => ['card'],
                'client_reference_id' => (string) $commande->getId(),
                'success_url' => $this->urlRetour,
                'cancel_url' => $this->urlRetour,
                'payment_intent_data' => ['transfer_group' => 'commande_'.$commande->getId()],
                'line_items' => [[
                    'quantity' => 1,
                    'price_data' => [
                        'currency' => 'eur',
                        'unit_amount' => PrixIndicatif::centimes($commande->getPrixPropose()),
                        'product_data' => ['name' => $commande->getPrestation()->getTitre()],
                    ],
                ]],
            ], ['idempotency_key' => $paiement->cleTentative()]);
            $paiement->ouvrirSession($session->id);

            return new SessionPaiement($session->url);
        } catch (ApiErrorException $e) {
            throw new ServiceUnavailableHttpException(null, 'Impossible de joindre le service de paiement.', $e);
        }
    }

    public function fermerAvantModification(Paiement $paiement): void
    {
        if ($id = $paiement->getSessionCheckout()) {
            $sessions = $this->stripe()->checkout->sessions;
            try {
                $session = $sessions->retrieve($id);
                if ($session->status === 'complete') {
                    throw new ConflictHttpException('Un paiement est en cours de confirmation.');
                }
                if ($session->status !== 'expired') {
                    $sessions->expire($id);
                }
            } catch (ApiErrorException $e) {
                throw new ServiceUnavailableHttpException(null, 'Impossible de clôturer la session de paiement.', $e);
            }
        }
        $paiement->renouvelerTentative();
    }

    public function rembourserPaiementTardif(string $intent): void
    {
        $remboursement = $this->stripe()->refunds->create(['payment_intent' => $intent], ['idempotency_key' => 'expiration-'.$intent]);
        if ($remboursement->status !== 'succeeded') {
            throw new ServiceUnavailableHttpException(null, 'Le remboursement du paiement tardif reste à confirmer.');
        }
    }
}
