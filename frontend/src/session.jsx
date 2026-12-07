// Session de l'utilisateur connecté : jeton JWT + informations de GET /api/moi.
//
// Le jeton est gardé dans l'état React ET copié dans sessionStorage, pour qu'un rechargement de
// page ne déconnecte pas. sessionStorage est propre à l'onglet et vidé à sa fermeture (contrairement
// à localStorage, qui reste sur l'ordinateur). On n'y range QUE le jeton : les informations de
// l'utilisateur sont redemandées à l'API (GET /api/moi), qui vérifie aussi la signature du jeton.
//
// Limite connue : un script injecté (XSS) pourrait lire sessionStorage. On réduit ce risque en
// n'insérant jamais de HTML ni de code construit à partir de texte (règles bloquantes dans
// .oxlintrc.json). Solution plus sûre prévue plus tard : un cookie HttpOnly (A_FAIRE_REACT.md).
import { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react'
import { appelerApi, ErreurApi } from './api/client.js'
import { naviguer } from './navigation.js'

const ContexteSession = createContext(null)

const CLE_STOCKAGE = 'zartist.jeton'

/** Un JWT : trois morceaux base64url séparés par des points. Tout le reste est ignoré. */
const FORMAT_JWT = /^[\w-]+\.[\w-]+\.[\w-]+$/

/**
 * Relit le jeton sauvegardé, s'il a la forme d'un JWT et n'est pas déjà expiré.
 * Lire la date d'expiration n'est PAS une vérification de sécurité (n'importe qui peut écrire
 * dans sessionStorage) : ça évite seulement un appel inutile. C'est l'API qui vérifie la signature.
 */
function lireJetonSauvegarde() {
  try {
    const jeton = window.sessionStorage.getItem(CLE_STOCKAGE)
    if (jeton && FORMAT_JWT.test(jeton)) {
      const contenu = jeton.split('.')[1].replace(/-/g, '+').replace(/_/g, '/')
      const { exp } = JSON.parse(window.atob(contenu))
      if (typeof exp === 'number' && exp * 1000 > Date.now()) {
        return jeton
      }
    }
    window.sessionStorage.removeItem(CLE_STOCKAGE)
  } catch {
    // Stockage indisponible (navigation privée stricte) ou contenu illisible : pas de session.
  }
  return null
}

// Même hiérarchie que security.yaml : un admin a les droits artiste, un artiste les droits utilisateur.
const ROLES_INCLUS = {
  ROLE_ADMIN: ['ROLE_ADMIN', 'ROLE_ARTISTE', 'ROLE_USER'],
  ROLE_ARTISTE: ['ROLE_ARTISTE', 'ROLE_USER'],
  ROLE_USER: ['ROLE_USER'],
}

// Messages techniques en anglais du bundle JWT (jeton expiré, ou révoqué par un changement de mot de passe).
function messageSessionTerminee(erreur) {
  return /jwt|token/i.test(erreur.message) ? 'Votre session a expiré. Reconnectez-vous.' : erreur.message
}

export function FournisseurSession({ children }) {
  const [jeton, setJeton] = useState(lireJetonSauvegarde)
  const [utilisateur, setUtilisateur] = useState(null)
  // Vrai tant que l'API n'a pas confirmé le jeton relu au chargement de la page.
  const [restauration, setRestauration] = useState(jeton !== null)
  // Message affiché en haut de la page suivante (ex. « Votre compte a été supprimé »).
  // { texte, montreSur } : App note la page où il s'affiche et l'efface quand on en change.
  const [annonce, setAnnonce] = useState(null)
  const annoncer = useCallback((texte) => setAnnonce(texte ? { texte, montreSur: null } : null), [])

  // Chaque changement du jeton (connexion, nouveau jeton après un changement de mot de passe,
  // déconnexion, 401, suppression du compte) est recopié dans sessionStorage : une seule règle,
  // donc pas d'oubli possible.
  useEffect(() => {
    try {
      if (jeton) {
        window.sessionStorage.setItem(CLE_STOCKAGE, jeton)
      } else {
        window.sessionStorage.removeItem(CLE_STOCKAGE)
      }
    } catch {
      // Stockage indisponible : la session reste en mémoire seulement.
    }
  }, [jeton])

  // Après un rechargement : on redemande l'utilisateur à l'API avec le jeton relu.
  // Jeton refusé (expiré, révoqué par un changement de mot de passe, compte suspendu…) → on l'oublie.
  useEffect(() => {
    if (!restauration) {
      return
    }
    appelerApi('/moi', { jeton })
      .then(setUtilisateur)
      .catch(() => setJeton(null))
      .finally(() => setRestauration(false))
  }, [restauration, jeton])

  const deconnecter = useCallback(
    (message = null) => {
      setJeton(null)
      setUtilisateur(null)
      annoncer(message)
    },
    [annoncer],
  )

  /** Ouvre la session avec un jeton reçu de l'API et charge l'utilisateur (rôles compris). */
  const ouvrirSession = useCallback(async (nouveauJeton) => {
    const moi = await appelerApi('/moi', { jeton: nouveauJeton })
    setJeton(nouveauJeton)
    setUtilisateur(moi)
    setAnnonce(null)
    return moi
  }, [])

  /**
   * Appel authentifié. Sur 401 (jeton expiré, mot de passe changé ailleurs, compte suspendu),
   * on ferme la session et on renvoie vers la connexion en affichant la raison.
   */
  const appeler = useCallback(
    async (chemin, options = {}) => {
      try {
        return await appelerApi(chemin, { ...options, jeton })
      } catch (erreur) {
        if (erreur instanceof ErreurApi && erreur.statut === 401 && jeton) {
          deconnecter(messageSessionTerminee(erreur))
          const retour = encodeURIComponent(window.location.pathname + window.location.search)
          naviguer(`/connexion?retour=${retour}`, { remplacer: true })
        }
        throw erreur
      }
    },
    [jeton, deconnecter],
  )

  /** Recharge GET /api/moi (ex. après une demande acceptée : nouveaux rôles). */
  const rafraichirUtilisateur = useCallback(async () => {
    const moi = await appeler('/moi')
    setUtilisateur(moi)
    return moi
  }, [appeler])

  const aLeRole = useCallback(
    (role) => (utilisateur?.roles ?? []).some((possede) => (ROLES_INCLUS[possede] ?? [possede]).includes(role)),
    [utilisateur],
  )

  const valeur = useMemo(
    () => ({
      jeton,
      utilisateur,
      annonce,
      setAnnonce,
      annoncer,
      setJeton,
      setUtilisateur,
      ouvrirSession,
      deconnecter,
      appeler,
      rafraichirUtilisateur,
      aLeRole,
    }),
    [jeton, utilisateur, annonce, annoncer, ouvrirSession, deconnecter, appeler, rafraichirUtilisateur, aLeRole],
  )

  // Pendant la vérification, on n'affiche pas encore les pages : sinon une page réservée
  // renverrait vers la connexion avant la réponse de l'API.
  return (
    <ContexteSession.Provider value={valeur}>
      {restauration ? <p className="za-aide" role="status">Chargement de votre session…</p> : children}
    </ContexteSession.Provider>
  )
}

// eslint-disable-next-line react/only-export-components -- le hook va avec son fournisseur
export function useSession() {
  return useContext(ContexteSession)
}
