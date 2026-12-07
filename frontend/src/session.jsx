// Session de l'utilisateur connecté : jeton JWT + informations de GET /api/moi.
//
// Sécurité : le jeton est gardé EN MÉMOIRE (état React), comme prévu dans ARCHITECTURE.md.
// Il n'est ni dans localStorage ni dans un cookie lisible : un script injecté (XSS) ne peut pas le
// retrouver après coup, et il disparaît à la fermeture de l'onglet. Contrepartie : recharger la page
// déconnecte (la page de connexion ramène ensuite à la page demandée).
import { createContext, useCallback, useContext, useMemo, useState } from 'react'
import { appelerApi, ErreurApi } from './api/client.js'
import { naviguer } from './navigation.js'

const ContexteSession = createContext(null)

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
  const [jeton, setJeton] = useState(null)
  const [utilisateur, setUtilisateur] = useState(null)
  // Message affiché en haut de la page suivante (ex. « Votre compte a été supprimé »).
  // { texte, montreSur } : App note la page où il s'affiche et l'efface quand on en change.
  const [annonce, setAnnonce] = useState(null)
  const annoncer = useCallback((texte) => setAnnonce(texte ? { texte, montreSur: null } : null), [])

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

  return <ContexteSession.Provider value={valeur}>{children}</ContexteSession.Provider>
}

// eslint-disable-next-line react/only-export-components -- le hook va avec son fournisseur
export function useSession() {
  return useContext(ContexteSession)
}
