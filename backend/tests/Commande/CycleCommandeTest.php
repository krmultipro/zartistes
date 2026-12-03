<?php

declare(strict_types=1);

namespace App\Tests\Commande;

use App\Commande\Entity\Commande;
use App\Commande\Enum\StatutCom;
use App\Transaction\Entity\Paiement;
use App\Transaction\Enum\StatutPaie;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class CycleCommandeTest extends CommandeApiTestCase
{
    use ClockSensitiveTrait;

    private string $client;
    private string $artiste;
    private const LIVRABLE = 'https://exemple.test/livrables/portrait.png';

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = $this->connecterCompte('ROLE_USER');
        $this->artiste = $this->connecterCompte('ROLE_ARTISTE');
    }

    private function demande(): int
    {
        return $this->commander($this->client, $this->artiste);
    }

    private function proposer(int $id, string $prix = '150.00'): void
    {
        $offre = $this->proposition();
        $offre['prixPropose'] = $prix;
        $offre['dateLimite'] = Clock::get()->now()->modify('+30 days')->format('Y-m-d');
        $this->action($this->artiste, $id, 'proposition', $offre);
    }

    private function offreEnAttente(): int
    {
        $id = $this->demande();
        $this->proposer($id);
        self::assertResponseStatusCodeSame(200);

        return $id;
    }

    private function action(string $jeton, int $id, string $action, array $donnees = []): void
    {
        $this->requete($jeton, 'POST', '/api/commandes/'.$id.'/'.$action, $donnees);
    }

    private function relire(int $id): Commande
    {
        $this->em->clear();

        return $this->em->find(Commande::class, $id);
    }

    private function paiement(int $id): Paiement
    {
        return $this->em->getRepository(Paiement::class)->findOneBy(['commande' => $id]);
    }

    // Précondition de recette uniquement. Chaque action sous test passe ensuite par HTTP.
    private function commandeFinancee(StatutCom $statut): int
    {
        $id = $this->offreEnAttente();
        $connexion = $this->em->getConnection();
        $connexion->update('paiement', [
            'statut' => 'NON_TRANSFERE', 'montant_paye' => '150.00', 'date_paiement' => date('Y-m-d H:i:s'),
        ], ['commande_id' => $id]);
        $connexion->update('commande', ['statut' => $statut->value], ['id' => $id]);
        $this->em->clear();

        return $id;
    }

    private function avantEvenement(): int
    {
        static::getContainer()->get('mailer.message_logger_listener')->reset();

        return (int) $this->em->getConnection()->fetchOne('SELECT COALESCE(MAX(id), 0) FROM notification');
    }

    private function verifierNotification(int $avant, int $id, string $jeton, string $email): void
    {
        // Capturer le mail de cette action avant la requête HTTP qui relit la boîte.
        $messages = self::getMailerMessages();
        $this->requete($jeton, 'GET', '/api/notifications');
        self::assertResponseStatusCodeSame(200);
        $nouveaux = array_filter($this->lireJson(), static fn (array $avis): bool =>
            $avis['id'] > $avant && $avis['commandeId'] === $id);
        $pourDestinataire = [];
        foreach ($messages as $message) {
            foreach ($message->getTo() as $adresse) {
                if ($adresse->getAddress() === $email) {
                    $pourDestinataire[] = $message;
                }
            }
        }
        self::assertSame(
            ['application' => 1, 'email' => 1],
            ['application' => count($nouveaux), 'email' => count($pourDestinataire)],
            'Vérifier les deux canaux pour le destinataire de cette transition.',
        );
        self::assertEmailTextBodyContains($pourDestinataire[0], (string) $id);
    }

    public function testCmd01Et16LaDemandeNotifieLArtiste(): void
    {
        $avant = $this->avantEvenement();
        $id = $this->demande();
        $commande = $this->relire($id);
        self::assertSame(StatutCom::DEMANDE, $commande->getStatut());
        $this->verifierNotification($avant, $id, $this->artiste, $commande->getPrestation()->getArtiste()->getEmail());
    }

    public function testCmd03Et16LeClientPeutNegocierPlusieursFois(): void
    {
        $id = $this->offreEnAttente();
        foreach (['140.00', '130.00'] as $nouveauPrix) {
            $avant = $this->avantEvenement();
            $this->action($this->client, $id, 'contre-demande', ['message' => 'Un format plus petit serait-il possible ?']);
            self::assertResponseIsSuccessful();
            $commande = $this->relire($id);
            self::assertSame(StatutCom::DEMANDE, $commande->getStatut());
            $this->verifierNotification($avant, $id, $this->artiste, $commande->getPrestation()->getArtiste()->getEmail());

            $avant = $this->avantEvenement();
            $this->proposer($id, $nouveauPrix);
            self::assertResponseStatusCodeSame(200);
            $commande = $this->relire($id);
            self::assertSame(StatutCom::PROPOSITION, $commande->getStatut());
            self::assertSame($nouveauPrix, $commande->getPrixPropose());
            $this->verifierNotification($avant, $id, $this->client, $commande->getClient()->getEmail());
        }
    }

    public function testCmd04Et16LaConfirmationDePaiementPlaceLaCommandeEnAttente(): void
    {
        $id = $this->offreEnAttente();
        $intent = 'pi_recette_'.$id;
        // La tentative a déjà été ouverte et rattachée au paiement côté serveur.
        $this->em->getConnection()->update('paiement', ['stripe_intent_id' => $intent], ['commande_id' => $id]);
        self::assertSame(StatutPaie::EN_ATTENTE, $this->paiement($id)->getStatut());
        $corps = json_encode([
            'id' => 'evt_recette_'.$id, 'object' => 'event', 'type' => 'payment_intent.succeeded',
            'livemode' => false, 'created' => time(),
            'data' => ['object' => [
                'id' => $intent, 'object' => 'payment_intent', 'status' => 'succeeded',
                'amount' => 15000, 'amount_received' => 15000, 'currency' => 'eur',
                'metadata' => ['commandeId' => (string) $id],
            ]],
        ], JSON_THROW_ON_ERROR);
        $temps = time();
        $signature = hash_hmac('sha256', $temps.'.'.$corps, $_ENV['STRIPE_WEBHOOK_SECRET']);
        $avant = $this->avantEvenement();
        $this->navigateur->request('POST', '/api/stripe/webhook', server: [
            'CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => "t=$temps,v1=$signature",
        ], content: $corps);
        self::assertResponseIsSuccessful();
        $commande = $this->relire($id);
        self::assertSame(StatutCom::EN_FIL_ATTENTE, $commande->getStatut());
        $paiement = $this->paiement($id);
        self::assertSame(StatutPaie::NON_TRANSFERE, $paiement->getStatut());
        self::assertSame('150.00', $paiement->getMontantPaye());
        self::assertNull($paiement->getStripeTransferId());
        $this->verifierNotification($avant, $id, $this->artiste, $commande->getPrestation()->getArtiste()->getEmail());
    }

    public function testCmd05Et16LArtisteDemarreUneCommandeFinancee(): void
    {
        $id = $this->commandeFinancee(StatutCom::EN_FIL_ATTENTE);
        $avant = $this->avantEvenement();
        $this->action($this->artiste, $id, 'demarrer');
        self::assertResponseIsSuccessful();
        $commande = $this->relire($id);
        self::assertSame(StatutCom::EN_COURS, $commande->getStatut());
        $this->verifierNotification($avant, $id, $this->client, $commande->getClient()->getEmail());
    }

    public function testCmd06Et16LeClientValideApresLaLivraisonDeLArtiste(): void
    {
        $id = $this->commandeFinancee(StatutCom::EN_COURS);
        $this->action($this->artiste, $id, 'livrer', ['livrables' => [self::LIVRABLE]]);
        self::assertResponseIsSuccessful();
        $commande = $this->relire($id);
        self::assertSame(StatutCom::EN_COURS, $commande->getStatut());
        self::assertNotNull($commande->getDateLivraison());
        self::assertNull($commande->getDateValidation());
        self::assertCount(1, $commande->getOeuvreFinale());
        self::assertSame(self::LIVRABLE, $commande->getOeuvreFinale()[0]->getLienFichier());

        $avant = $this->avantEvenement();
        $this->action($this->client, $id, 'valider');
        self::assertResponseIsSuccessful();
        $commande = $this->relire($id);
        self::assertSame(StatutCom::TERMINEE, $commande->getStatut());
        self::assertNotNull($commande->getDateValidation());
        self::assertGreaterThanOrEqual($commande->getDateLivraison(), $commande->getDateValidation());
        $this->verifierNotification($avant, $id, $this->artiste, $commande->getPrestation()->getArtiste()->getEmail());
    }

    public function testCmd07UneCommandeEnCoursNeRevientPasEnProposition(): void
    {
        $id = $this->commandeFinancee(StatutCom::EN_COURS);
        $this->proposer($id, '5.00');
        self::assertResponseStatusCodeSame(409);
        $commande = $this->relire($id);
        self::assertSame(StatutCom::EN_COURS, $commande->getStatut());
        self::assertSame('150.00', $commande->getPrixPropose());
    }

    public function testCmd08UneDemandeNePeutPasDemarrerSansPaiement(): void
    {
        $id = $this->demande();
        $this->action($this->artiste, $id, 'demarrer');
        self::assertResponseStatusCodeSame(409);
        self::assertSame(StatutCom::DEMANDE, $this->relire($id)->getStatut());
        self::assertSame(StatutPaie::EN_ATTENTE, $this->paiement($id)->getStatut());
    }

    private function verifierExpirationDansLesHistoriques(int $id): void
    {
        foreach ([[$this->client, '/api/commandes'], [$this->artiste, '/api/commandes?vue=recues']] as [$jeton, $url]) {
            $this->requete($jeton, 'GET', $url);
            self::assertResponseStatusCodeSame(200);
            $statuts = array_column($this->lireJson(), 'statut', 'id');
            self::assertArrayHasKey($id, $statuts);
            self::assertSame('EXPIREE', $statuts[$id]);
        }
    }

    public function testCmd09LaDemandeExpireApresSeptJours(): void
    {
        $horloge = self::mockTime();
        $encoreValide = $this->demande();
        $expiree = $this->demande();
        $horloge->sleep(7 * 86400 - 1);
        $this->proposer($encoreValide);
        self::assertResponseStatusCodeSame(200);

        $horloge->sleep(1);
        $this->proposer($expiree);
        self::assertResponseStatusCodeSame(409);
        self::assertNull($this->relire($expiree)->getPrixPropose());
        $this->verifierExpirationDansLesHistoriques($expiree);
    }

    public function testCmd10LaPropositionExpireSeptJoursApresSonEnvoi(): void
    {
        $horloge = self::mockTime();
        $id = $this->demande();
        $horloge->sleep(3 * 86400);
        $this->proposer($id);
        self::assertResponseStatusCodeSame(200);

        $horloge->sleep(7 * 86400);
        $this->action($this->client, $id, 'paiement');
        self::assertResponseStatusCodeSame(409);
        $this->relire($id);
        self::assertSame(StatutPaie::EN_ATTENTE, $this->paiement($id)->getStatut());
        self::assertNull($this->paiement($id)->getStripeIntentId());
        $this->verifierExpirationDansLesHistoriques($id);
    }

    public function testCmd11UnAutreClientNePeutPasPayerLaProposition(): void
    {
        $id = $this->offreEnAttente();
        $tiers = $this->connecterCompte('ROLE_USER');
        $this->action($tiers, $id, 'paiement');
        self::assertResponseStatusCodeSame(403);
        self::assertSame(StatutCom::PROPOSITION, $this->relire($id)->getStatut());
        self::assertNull($this->paiement($id)->getStripeIntentId());
        self::assertSame(StatutPaie::EN_ATTENTE, $this->paiement($id)->getStatut());
    }

    public function testCmd16UneAnnulationAvantPaiementNotifieLArtiste(): void
    {
        $id = $this->demande();
        $avant = $this->avantEvenement();
        $this->action($this->client, $id, 'annuler', ['motifAnnulation' => 'Projet annulé.']);
        self::assertResponseIsSuccessful();
        $commande = $this->relire($id);
        self::assertSame(StatutCom::ANNULEE, $commande->getStatut());
        $this->verifierNotification($avant, $id, $this->artiste, $commande->getPrestation()->getArtiste()->getEmail());
    }

    public function testCmd17LaFicheAfficheZeroPlaceEtLaNouvelleDemandeEstRefusee(): void
    {
        $url = $this->creerFiche($this->artiste, $this->ficheValide() + ['placesDisponible' => 0]);
        $this->consulterSansCompte($url);
        self::assertResponseStatusCodeSame(200);
        self::assertSame(0, $this->lireJson()['placesDisponible']);
        $id = (int) basename($url);
        $this->requete($this->client, 'POST', '/api/commandes', [
            'prestationId' => $id, 'descriptionDemande' => 'Un portrait.',
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->em->getRepository(Commande::class)->count(['prestation' => $id]));
    }
}
