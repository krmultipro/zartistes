<?php

declare(strict_types=1);

namespace App\Tests\Commande;

use App\Commande\Entity\Commande;
use App\Commande\Enum\StatutCom;
use App\Notification\Entity\Notification;
use App\Transaction\Entity\Paiement;
use App\Transaction\Enum\StatutRemb;
use PHPUnit\Framework\Attributes\DataProvider;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;

final class PaiementCheckoutTest extends CommandeApiTestCase
{
    public function testCheckoutUtiliseLePrixServeurEtConfirmeLePaiementUneSeuleFois(): void
    {
        $client = $this->connecterCompte('ROLE_USER');
        $artiste = $this->connecterCompte('ROLE_ARTISTE');
        $id = $this->commander($client, $artiste);
        $url = '/api/commandes/'.$id;
        $this->requete($artiste, 'POST', $url.'/proposition', $this->proposition());
        self::assertResponseStatusCodeSame(200);

        $session = 'cs_test_'.$id;
        $adresse = 'https://checkout.stripe.test/'.$session;
        $http = $this->createMock(ClientInterface::class);
        $http->expects(self::exactly(2))->method('request')->willReturnCallback(
            static function ($method, $urlStripe, $headers, $params) use ($id, $session, $adresse): array {
                if ($method === 'post') {
                    self::assertStringEndsWith('/v1/checkout/sessions', $urlStripe);
                    self::assertSame((string) $id, $params['client_reference_id']);
                    self::assertSame(15000, $params['line_items'][0]['price_data']['unit_amount']);
                } else {
                    self::assertSame('get', $method);
                    self::assertStringEndsWith('/'.$session, $urlStripe);
                }

                return [json_encode(['object' => 'checkout.session', 'id' => $session, 'status' => 'open', 'url' => $adresse]), 200, []];
            }
        );
        $origine = ApiRequestor::httpClient();
        ApiRequestor::setHttpClient($http);
        try {
            for ($i = 0; $i < 2; ++$i) {
                $this->requete($client, 'POST', $url.'/paiement');
                self::assertResponseStatusCodeSame(200);
                self::assertSame($adresse, $this->lireJson()['url']);
            }
        } finally {
            ApiRequestor::setHttpClient($origine);
        }

        $evenement = [
            'id' => 'evt_'.$id, 'object' => 'event', 'type' => 'checkout.session.completed', 'livemode' => false, 'created' => time(),
            'data' => ['object' => ['id' => $session, 'object' => 'checkout.session', 'mode' => 'payment',
                'payment_status' => 'paid', 'payment_intent' => 'pi_'.$id, 'currency' => 'eur', 'amount_total' => 15000]],
        ];
        $this->webhook($evenement, 'secret-incorrect');
        self::assertResponseStatusCodeSame(400);
        $montantIncorrect = $evenement;
        $montantIncorrect['data']['object']['amount_total'] = 1;
        $this->webhook($montantIncorrect, $_ENV['STRIPE_WEBHOOK_SECRET']);
        self::assertResponseStatusCodeSame(409);
        $this->em->clear();
        self::assertSame(StatutCom::PROPOSITION, $this->em->find(Commande::class, $id)->getStatut());
        $avis = $this->em->getRepository(Notification::class);
        $avant = $avis->count(['commande' => $id]);
        for ($i = 0; $i < 2; ++$i) {
            $this->webhook($evenement, $_ENV['STRIPE_WEBHOOK_SECRET']);
            self::assertResponseStatusCodeSame(204);
        }
        $this->em->clear();
        self::assertSame(StatutCom::EN_FIL_ATTENTE, $this->em->find(Commande::class, $id)->getStatut());
        self::assertSame('150.00', $this->em->getRepository(Paiement::class)->findOneBy(['commande' => $id])->getMontantPaye());
        self::assertSame($avant + 1, $avis->count(['commande' => $id]));
    }

    public static function datesDeConfirmation(): array
    {
        return [
            'payée avant expiration, confirmée par un webhook retardé' => ['+6 days', false],
            'payée après expiration, remboursée une seule fois' => ['+8 days', true],
        ];
    }

    #[DataProvider('datesDeConfirmation')]
    public function testLaDateDuPaiementDetermineLeSortDuWebhookRetarde(string $delai, bool $tardif): void
    {
        $client = $this->connecterCompte('ROLE_USER');
        $artiste = $this->connecterCompte('ROLE_ARTISTE');
        $id = $this->commander($client, $artiste);
        $this->requete($artiste, 'POST', '/api/commandes/'.$id.'/proposition', $this->proposition());
        self::assertResponseStatusCodeSame(200);

        // Le traitement périodique a déjà enregistré l’expiration de la proposition.
        $origine = new \DateTimeImmutable('-10 days');
        $this->em->getConnection()->update('commande', [
            'statut' => 'EXPIREE', 'expire_le' => $origine->modify('+7 days')->format('Y-m-d H:i:s'),
        ], ['id' => $id]);
        $intent = 'pi_recette_'.$id;
        $this->em->getConnection()->update('paiement', ['stripe_intent_id' => $intent], ['commande_id' => $id]);
        $event = [
            'id' => 'evt_retard_'.$id, 'object' => 'event', 'type' => 'payment_intent.succeeded',
            'livemode' => false, 'created' => $origine->modify($delai)->getTimestamp(),
            'data' => ['object' => ['id' => $intent, 'object' => 'payment_intent', 'status' => 'succeeded',
                'currency' => 'eur', 'amount_received' => 15000]],
        ];
        $http = $this->createMock(ClientInterface::class);
        $http->expects(self::exactly($tardif ? 1 : 0))->method('request')->willReturnCallback(
            static function ($method, $url, $headers, $params) use ($intent): array {
                self::assertSame('post', $method);
                self::assertStringEndsWith('/v1/refunds', $url);
                self::assertSame($intent, $params['payment_intent']);

                return ['{"object":"refund","id":"re_test","status":"succeeded"}', 200, []];
            }
        );
        $transport = ApiRequestor::httpClient();
        ApiRequestor::setHttpClient($http);
        try {
            for ($i = 0; $i < 2; ++$i) {
                $this->webhook($event, $_ENV['STRIPE_WEBHOOK_SECRET']);
                self::assertResponseStatusCodeSame(204);
            }
        } finally {
            ApiRequestor::setHttpClient($transport);
        }
        $this->em->clear();
        $paiement = $this->em->getRepository(Paiement::class)->findOneBy(['commande' => $id]);
        self::assertSame($tardif ? StatutCom::EXPIREE : StatutCom::EN_FIL_ATTENTE, $paiement->getCommande()->getStatut());
        self::assertSame($tardif ? StatutRemb::EFFECTUE : null, $paiement->getStatutRemboursement());
        self::assertSame($tardif ? '150.00' : '0.00', $paiement->getMontantRembourse());
    }

    private function webhook(array $evenement, string $secret): void
    {
        $corps = json_encode($evenement, JSON_THROW_ON_ERROR);
        $temps = time();
        $signature = hash_hmac('sha256', $temps.'.'.$corps, $secret);
        $this->navigateur->request('POST', '/api/stripe/webhook', server: [
            'CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => "t=$temps,v1=$signature",
        ], content: $corps);
    }
}
