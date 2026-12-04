<?php

declare(strict_types=1);

namespace App\Tests\Authentification;

use App\Moderation\Entity\DemandeAccesArtiste;
use App\Profil\Entity\ProfilArtiste;
use App\Tests\ZartistApiTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gestion de son compte : changement de mot de passe et suppression (RGPD).
 */
final class GestionCompteTest extends ZartistApiTestCase
{
    private const NOUVEAU_MOT_DE_PASSE = 'Nouveau-MotDePasse-974';

    public function testChangerSonMotDePasseExigeLAncienEtUnNouveauRobuste(): void
    {
        $compte = $this->creerCompte();
        $jeton = $this->connecter($compte);

        // Mauvais mot de passe actuel + nouveau trop faible : les deux champs sont en erreur.
        $reponse = $this->requete('POST', '/api/moi/mot-de-passe', [
            'ancienMotDePasse' => 'pas-le-bon',
            'nouveauMotDePasse' => 'motdepasse123',
        ], $jeton);
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertEqualsCanonicalizing(['ancienMotDePasse', 'nouveauMotDePasse'], $this->champsEnErreur($reponse));

        // Le nouveau doit être différent de l'actuel.
        $reponse = $this->requete('POST', '/api/moi/mot-de-passe', [
            'ancienMotDePasse' => self::MOT_DE_PASSE,
            'nouveauMotDePasse' => self::MOT_DE_PASSE,
        ], $jeton);
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame(['nouveauMotDePasse'], $this->champsEnErreur($reponse));

        $jetonAutreAppareil = $this->connecter($compte);

        $reponse = $this->requete('POST', '/api/moi/mot-de-passe', [
            'ancienMotDePasse' => self::MOT_DE_PASSE,
            'nouveauMotDePasse' => self::NOUVEAU_MOT_DE_PASSE,
        ], $jeton);
        self::assertResponseIsSuccessful();
        $nouveauJeton = $reponse['token'];

        // Toutes les sessions ouvertes avant le changement sont coupées…
        $this->requete('GET', '/api/moi', jeton: $jeton);
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->requete('GET', '/api/moi', jeton: $jetonAutreAppareil);
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        // … sauf avec le nouveau jeton renvoyé par le changement.
        $this->requete('GET', '/api/moi', jeton: $nouveauJeton);
        self::assertResponseIsSuccessful();

        // L'ancien mot de passe ne fonctionne plus, le nouveau oui.
        $this->tenterConnexion((string) $compte->getEmail(), self::MOT_DE_PASSE);
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $reponse = $this->tenterConnexion((string) $compte->getEmail(), self::NOUVEAU_MOT_DE_PASSE);
        self::assertResponseIsSuccessful();
        self::assertArrayHasKey('token', $reponse);
    }

    public function testSansJetonOnNePeutNiChangerLeMotDePasseNiSupprimerUnCompte(): void
    {
        $this->requete('POST', '/api/moi/mot-de-passe', [
            'ancienMotDePasse' => self::MOT_DE_PASSE,
            'nouveauMotDePasse' => self::NOUVEAU_MOT_DE_PASSE,
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        $this->requete('POST', '/api/moi/suppression', ['motDePasse' => self::MOT_DE_PASSE]);
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }

    public function testLesEssaisDeMotDePasseSontLimitesACinqPar15Minutes(): void
    {
        $compte = $this->creerCompte();
        $jeton = $this->connecter($compte);

        for ($essai = 1; $essai <= 5; ++$essai) {
            $this->requete('POST', '/api/moi/suppression', ['motDePasse' => 'essai-'.$essai], $jeton);
            self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // 6e essai, même avec le BON mot de passe (sur l'autre route) : refusé avant toute vérification.
        $reponse = $this->requete('POST', '/api/moi/mot-de-passe', [
            'ancienMotDePasse' => self::MOT_DE_PASSE,
            'nouveauMotDePasse' => self::NOUVEAU_MOT_DE_PASSE,
        ], $jeton);
        self::assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);
        self::assertStringContainsString('Trop de tentatives', $reponse['detail']);
        self::assertTrue($this->navigateur->getResponse()->headers->has('Retry-After'));
        self::assertTrue(password_verify(self::MOT_DE_PASSE, (string) $this->relire($compte)->getPassword()));

        // Le compteur est propre à chaque utilisateur : un autre compte n'est pas bloqué.
        $this->requete('POST', '/api/moi/suppression', ['motDePasse' => 'essai'], $this->connecter($this->creerCompte()));
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function testLaSuppressionExigeLeMotDePasse(): void
    {
        $compte = $this->creerCompte();
        $jeton = $this->connecter($compte);

        $reponse = $this->requete('POST', '/api/moi/suppression', ['motDePasse' => 'pas-le-bon'], $jeton);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame(['motDePasse'], $this->champsEnErreur($reponse));
        self::assertSame($compte->getEmail(), $this->relire($compte)->getEmail());
    }

    public function testLaSuppressionAnonymiseLeCompteEtCoupeLesSessions(): void
    {
        // Un artiste avec un profil, une demande d'accès, un abonnement et un abonné.
        $artiste = $this->creerCompte(['ROLE_ARTISTE']);
        $autre = $this->creerCompte();
        $emailInitial = (string) $artiste->getEmail();
        $artiste->setDescription('Ma biographie')->setStatut('En vacances');
        $artiste->suivre($autre);
        $autre->suivre($artiste);
        $profil = new ProfilArtiste($artiste, 'dessin');
        $profil->setAccepteCommandeExterne(true)->setDisponibilite('Commandes ouvertes');
        $this->em->persist($profil);
        $this->em->persist(new DemandeAccesArtiste(
            utilisateur: $artiste,
            message: 'Ancienne demande',
            portfolio: 'https://portfolio.exemple.re',
            siret: '73282932000074',
        ));
        $this->em->flush();
        $id = $artiste->getId();
        $jeton = $this->connecter($artiste);

        $this->requete('POST', '/api/moi/suppression', ['motDePasse' => self::MOT_DE_PASSE], $jeton);
        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);

        // Les sessions sont coupées : le jeton ne correspond plus à aucun compte, la connexion échoue.
        $this->requete('GET', '/api/moi', jeton: $jeton);
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->tenterConnexion($emailInitial, self::MOT_DE_PASSE);
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        // Plus aucune donnée personnelle dans la ligne conservée.
        $enBase = $this->relire($artiste);
        self::assertSame('supprimé-'.$id.'@zartist.invalid', $enBase->getEmail());
        self::assertSame('supprimé-'.$id, $enBase->getIdentifiant());
        self::assertSame('Compte supprimé', $enBase->getPseudo());
        self::assertNull($enBase->getDescription());
        self::assertNull($enBase->getStatut());
        self::assertSame(['ROLE_USER'], $enBase->getRoles());
        self::assertFalse(password_verify(self::MOT_DE_PASSE, (string) $enBase->getPassword()));

        // Demandes d'accès, abonnements (dans les deux sens) effacés ; plus de commandes possibles.
        $connexion = $this->em->getConnection();
        self::assertSame(0, (int) $connexion->fetchOne('SELECT COUNT(*) FROM demande_acces_artiste WHERE utilisateur_id = ?', [$id]));
        self::assertSame(0, (int) $connexion->fetchOne(
            'SELECT COUNT(*) FROM utilisateur_abonnement WHERE abonne_id = ? OR utilisateur_suivi_id = ?',
            [$id, $id],
        ));
        $profil = $this->em->getRepository(ProfilArtiste::class)->findOneBy(['utilisateur' => $id]);
        self::assertFalse($profil->getAccepteCommandeExterne());
        self::assertNull($profil->getDisponibilite());

        // Le profil public n'affiche plus que « Compte supprimé », et l'email est de nouveau libre.
        $public = $this->requete('GET', '/api/utilisateurs/'.$id);
        self::assertSame('Compte supprimé', $public['pseudo']);
        self::assertFalse($public['artiste']);
        $this->requete('POST', '/api/inscription', [
            'email' => $emailInitial,
            'motDePasse' => self::NOUVEAU_MOT_DE_PASSE,
            'identifiant' => 'revenu-'.bin2hex(random_bytes(4)),
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
    }
}
