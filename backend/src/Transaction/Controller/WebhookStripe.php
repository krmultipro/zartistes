<?php

declare(strict_types=1);

namespace App\Transaction\Controller;

use App\Commande\Enum\StatutCom;
use App\Notification\Service\NotifierCommande;
use App\Prestation\Service\PrixIndicatif;
use App\Transaction\Entity\Paiement;
use App\Transaction\Enum\StatutPaie;
use App\Transaction\Service\CheckoutStripe;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\Routing\Attribute\Route;

final readonly class WebhookStripe
{
    public function __construct(
        private EntityManagerInterface $em,
        private NotifierCommande $notifier,
        private CheckoutStripe $checkout,
        #[Autowire('%env(STRIPE_WEBHOOK_SECRET)%')] private string $secret,
    ) {
    }

    #[Route('/api/stripe/webhook', name: 'stripe_webhook', methods: ['POST'])]
    public function __invoke(Request $request): Response
    {
        if ($this->secret === '') {
            throw new ServiceUnavailableHttpException(null, 'Webhook non configuré.');
        }
        try {
            $event = Webhook::constructEvent($request->getContent(), $request->headers->get('Stripe-Signature', ''), $this->secret);
        } catch (SignatureVerificationException|\UnexpectedValueException $e) {
            throw new BadRequestHttpException('Événement Stripe invalide.', $e);
        }
        if ($event->livemode !== false) {
            throw new BadRequestHttpException('Cet endpoint accepte uniquement les événements de test.');
        }
        if (!in_array($event->type, ['checkout.session.completed', 'payment_intent.succeeded'], true)) {
            return new Response(status: 204);
        }
        $objet = $event->data->object;
        if ($event->type === 'checkout.session.completed' && $objet->mode === 'payment' && $objet->payment_status === 'paid') {
            $critere = ['sessionCheckout' => $objet->id];
            $intent = $objet->payment_intent;
            $montant = $objet->amount_total;
        } elseif ($event->type === 'payment_intent.succeeded' && $objet->status === 'succeeded') {
            $critere = ['stripeIntentId' => $objet->id];
            $intent = $objet->id;
            $montant = $objet->amount_received;
        } else {
            return new Response(status: 204);
        }
        if (!is_string($intent) || !is_string(reset($critere)) || !is_int($event->created) || !is_int($montant)) {
            throw new BadRequestHttpException('Référence de paiement incomplète.');
        }
        $date = (new \DateTimeImmutable())->setTimestamp($event->created);
        $this->em->wrapInTransaction(function () use ($critere, $intent, $montant, $objet, $date) {
            $paiement = $this->em->getRepository(Paiement::class)->findOneBy($critere);
            if (!$paiement) {
                // Une session Checkout est rapprochée par son identifiant serveur lors de sa confirmation.
                return;
            }
            $commande = $paiement->getCommande();
            $this->em->refresh($commande, LockMode::PESSIMISTIC_WRITE);
            $this->em->refresh($paiement);
            $reference = isset($critere['sessionCheckout']) ? $paiement->getSessionCheckout() : $paiement->getStripeIntentId();
            if ($reference !== reset($critere)) {
                return;
            }
            if ($paiement->getStatut() !== StatutPaie::EN_ATTENTE) {
                return;
            }
            $prix = $commande->getPrixPropose();
            if ($prix === null || $objet->currency !== 'eur' || $montant !== PrixIndicatif::centimes($prix)) {
                throw new ConflictHttpException('Montant ou devise incompatible avec la proposition.');
            }
            if ($commande->statutAu($date) === StatutCom::EXPIREE) {
                $this->checkout->rembourserPaiementTardif($intent);
                $paiement->confirmer($intent, $prix, $date);
                $paiement->enregistrerRemboursementTotal();
                return;
            }
            $commande->confirmerPaiement($date);
            $paiement->confirmer($intent, $prix, $date);
            $this->notifier->envoyer($commande, $commande->getPrestation()->getArtiste(), 'Votre commande a été financée et placée en file d’attente.');
        });

        return new Response(status: 204);
    }
}
