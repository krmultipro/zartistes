// Appels API du module authentification (compte, profil).
// « appeler » = fonction authentifiée fournie par useSession() : elle ajoute le jeton et gère le 401.
import { appelerApi } from '../../api/client.js'

/** POST /api/connexion → { token } */
export function seConnecter(email, motDePasse) {
  return appelerApi('/connexion', { methode: 'POST', corps: { email, motDePasse } })
}

/** POST /api/inscription → profil privé (201). */
export function sInscrire({ email, motDePasse, identifiant, pseudo }) {
  return appelerApi('/inscription', { methode: 'POST', corps: { email, motDePasse, identifiant, pseudo } })
}

/** PATCH /api/moi : n'envoyer que les champs modifiés. */
export function modifierMonProfil(appeler, champs) {
  return appeler('/moi', { methode: 'PATCH', corps: champs })
}

/** POST /api/moi/mot-de-passe → { token } : nouveau jeton, les autres sessions sont coupées. */
export function changerMotDePasse(appeler, ancienMotDePasse, nouveauMotDePasse) {
  return appeler('/moi/mot-de-passe', { methode: 'POST', corps: { ancienMotDePasse, nouveauMotDePasse } })
}

/** POST /api/moi/suppression → 204 (compte anonymisé). */
export function supprimerMonCompte(appeler, motDePasse) {
  return appeler('/moi/suppression', { methode: 'POST', corps: { motDePasse } })
}

/** GET /api/utilisateurs/{id} : profil public, sans jeton. */
export function lireProfilPublic(id) {
  return appelerApi(`/utilisateurs/${encodeURIComponent(id)}`)
}

/** GET /api/utilisateurs/{id}/profil-artiste : domaine, disponibilité… (404 si pas artiste). */
export function lireProfilArtistePublic(id) {
  return appelerApi(`/utilisateurs/${encodeURIComponent(id)}/profil-artiste`)
}

/** GET /api/moi/profil-artiste (ROLE_ARTISTE). */
export function lireMonProfilArtiste(appeler) {
  return appeler('/moi/profil-artiste')
}

/** PATCH /api/moi/profil-artiste : disponibilité, commandes externes. */
export function modifierMonProfilArtiste(appeler, champs) {
  return appeler('/moi/profil-artiste', { methode: 'PATCH', corps: champs })
}
