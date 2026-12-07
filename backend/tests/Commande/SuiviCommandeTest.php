<?php

declare(strict_types=1);

namespace App\Tests\Commande;

use App\Commande\Entity\Commande;
use Symfony\Component\Mailer\Messenger\SendEmailMessage;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;

final class SuiviCommandeTest extends CommandeApiTestCase
{
    public function testCmd19HistoriquePersonnel(): void
    {
        $client = $this->connecterCompte('ROLE_USER');
        $artiste = $this->connecterCompte('ROLE_ARTISTE');
        $a = $this->commander($client, $artiste);
        $b = $this->commander($client, $artiste);
        $this->commander($this->connecterCompte('ROLE_USER'), $artiste);

        $this->requete($client, 'GET', '/api/commandes');
        self::assertResponseStatusCodeSame(200);
        self::assertSame([$b, $a], array_column($this->lireJson(), 'id'));
        self::assertSame(['DEMANDE', 'DEMANDE'], array_column($this->lireJson(), 'statut'));
    }

    public function testCmd19CommandesRecuesEtAchatsDeLArtiste(): void
    {
        $artiste = $this->connecterCompte('ROLE_ARTISTE');
        $autreArtiste = $this->connecterCompte('ROLE_ARTISTE');
        $client = $this->connecterCompte('ROLE_USER');
        $recue = $this->commander($client, $artiste);
        $achat = $this->commander($artiste, $autreArtiste);
        $this->commander($client, $autreArtiste);

        $this->requete($artiste, 'GET', '/api/commandes?vue=recues');
        self::assertResponseStatusCodeSame(200);
        self::assertSame([$recue], array_column($this->lireJson(), 'id'));
        $this->requete($artiste, 'GET', '/api/commandes');
        self::assertResponseStatusCodeSame(200);
        self::assertSame([$achat], array_column($this->lireJson(), 'id'));
    }

    public function testCmd19LeVisiteurDoitSeConnecter(): void
    {
        $this->consulterSansCompte('/api/commandes');
        self::assertResponseStatusCodeSame(401);
    }

    public function testArtisteVoitSeulementSesCommandesRecuesEnCours(): void
    {
        $artiste = $this->connecterCompte('ROLE_ARTISTE');
        $client = $this->connecterCompte('ROLE_USER');
        $demande = $this->commander($client, $artiste);
        $expiree = $this->commander($client, $artiste);
        $annulee = $this->commander($client, $artiste);
        $achat = $this->commander($artiste, $this->connecterCompte('ROLE_ARTISTE'));
        $sql = $this->em->getConnection();
        $sql->executeStatement("UPDATE commande SET expire_le = NOW() - INTERVAL '1 day' WHERE id = ?", [$expiree]);
        $sql->executeStatement("UPDATE commande SET statut = 'ANNULEE' WHERE id = ?", [$annulee]);
        $sql->executeStatement("UPDATE commande SET statut = 'EN_COURS' WHERE id = ?", [$achat]);
        $this->em->clear();

        $url = '/api/commandes?vue=recues_en_cours';
        $this->requete($artiste, 'GET', $url);
        self::assertResponseStatusCodeSame(200);
        self::assertSame([$demande], array_column($this->lireJson(), 'id'));
        self::assertSame($this->em->find(Commande::class, $demande)->getPrestation()->getTitre(), $this->lireJson()[0]['titrePrestation']);
        $this->requete($client, 'GET', $url);
        self::assertResponseStatusCodeSame(403);
    }

    public function testCmd02PropositionRelueEtClientNotifieSurLesDeuxCanaux(): void
    {
        $artiste = $this->connecterCompte('ROLE_ARTISTE');
        $client = $this->connecterCompte('ROLE_USER');
        $id = $this->commander($client, $artiste);
        $this->requete($artiste, 'GET', '/api/notifications');
        self::assertResponseStatusCodeSame(200);
        $avisArtisteAvant = $this->lireJson();
        $file = static::getContainer()->get('messenger.transport.emails');
        $emailsAvant = $file->getMessageCount();
        $emailClient = $this->em->find(Commande::class, $id)->getClient()->getEmail();
        $offre = $this->proposition();
        $url = '/api/commandes/'.$id;
        $this->requete($artiste, 'POST', $url.'/proposition', $offre);
        self::assertResponseStatusCodeSame(200);
        $this->em->clear();
        $this->requete($client, 'GET', $url);
        self::assertResponseStatusCodeSame(200);
        $commande = $this->lireJson();
        self::assertSame('PROPOSITION', $commande['statut']);
        self::assertSame('150.00', $commande['prixPropose']);
        self::assertSame($offre['messageProposition'], $commande['messageProposition']);
        self::assertSame($offre['dateLimite'], (new \DateTimeImmutable($commande['dateLimite']))->format('Y-m-d'));

        $this->requete($artiste, 'POST', $url.'/proposition', $offre);
        self::assertResponseStatusCodeSame(409);
        $this->requete($client, 'GET', '/api/notifications');
        self::assertResponseStatusCodeSame(200);
        self::assertSame([$id], array_column($this->lireJson(), 'commandeId'));
        self::assertStringContainsString('150.00', $this->lireJson()[0]['message']);
        $this->requete($artiste, 'GET', '/api/notifications');
        self::assertResponseStatusCodeSame(200);
        self::assertSame($avisArtisteAvant, $this->lireJson());

        // Reproduire le traitement du worker avec le transport mail de recette.
        $total = $file->getMessageCount();
        self::assertSame($emailsAvant + 1, $total);
        for ($i = 0; $i < $total; ++$i) {
            $enveloppes = iterator_to_array($file->get(), false);
            self::assertCount(1, $enveloppes);
            $enveloppe = $enveloppes[0];
            self::assertInstanceOf(SendEmailMessage::class, $enveloppe->getMessage());
            static::getContainer()->get('messenger.default_bus')->dispatch($enveloppe->with(new ReceivedStamp('emails')));
            $file->ack($enveloppe);
        }
        self::assertEmailCount($total);
        $emailsClient = array_filter(self::getMailerEvents(), static fn ($evenement): bool =>
            !$evenement->isQueued() && in_array($emailClient, array_map(
                static fn ($adresse): string => $adresse->getAddress(),
                $evenement->getMessage()->getTo(),
            ), true));
        self::assertCount(1, $emailsClient);
        $email = reset($emailsClient)->getMessage();
        self::assertEmailTextBodyContains($email, '150.00');
        self::assertEmailTextBodyContains($email, (string) $id);
    }

    public function testCmd02UnAutreArtisteNePeutPasProposer(): void
    {
        $client = $this->connecterCompte('ROLE_USER');
        $id = $this->commander($client, $this->connecterCompte('ROLE_ARTISTE'));
        $emailsAvant = static::getContainer()->get('messenger.transport.emails')->getMessageCount();
        $this->requete($this->connecterCompte('ROLE_ARTISTE'), 'POST', '/api/commandes/'.$id.'/proposition', $this->proposition());
        self::assertResponseStatusCodeSame(404);
        $this->verifierDemandeIntacte($id, $client, $emailsAvant);
    }

    public function testCmd02UnePropositionIncompleteEstRefusee(): void
    {
        $artiste = $this->connecterCompte('ROLE_ARTISTE');
        $client = $this->connecterCompte('ROLE_USER');
        $id = $this->commander($client, $artiste);
        $emailsAvant = static::getContainer()->get('messenger.transport.emails')->getMessageCount();
        foreach (array_keys($this->proposition()) as $champ) {
            $offre = $this->proposition();
            unset($offre[$champ]);
            $this->requete($artiste, 'POST', '/api/commandes/'.$id.'/proposition', $offre);
            self::assertResponseStatusCodeSame(422);
            self::assertContains($champ, array_column($this->lireJson()['violations'], 'propertyPath'));
        }
        $this->verifierDemandeIntacte($id, $client, $emailsAvant);
    }

    private function verifierDemandeIntacte(int $id, string $client, int $emailsAvant): void
    {
        $this->em->clear();
        $this->requete($client, 'GET', '/api/commandes/'.$id);
        self::assertResponseStatusCodeSame(200);
        self::assertSame('DEMANDE', $this->lireJson()['statut']);
        self::assertNull($this->em->find(Commande::class, $id)->getPrixPropose());
        $this->requete($client, 'GET', '/api/notifications');
        self::assertResponseStatusCodeSame(200);
        self::assertSame([], $this->lireJson());
        self::assertSame($emailsAvant, static::getContainer()->get('messenger.transport.emails')->getMessageCount());
    }
}
