// Navigation entre les pages sans recharger le navigateur (sans bibliothèque de routage).
// L'adresse est lue dans window.location ; changer de page = history.pushState + un évènement.
import { useSyncExternalStore } from 'react'

const EVENEMENT = 'zartist:navigation'

function ecouterAdresse(mettreAJour) {
  window.addEventListener('popstate', mettreAJour)
  window.addEventListener(EVENEMENT, mettreAJour)
  return () => {
    window.removeEventListener('popstate', mettreAJour)
    window.removeEventListener(EVENEMENT, mettreAJour)
  }
}

function lireAdresse() {
  return window.location.href
}

/** Suit aussi les redirections déclenchées dès le premier affichage d'une page protégée. */
export function useAdresse() {
  const adresse = new URL(useSyncExternalStore(ecouterAdresse, lireAdresse))
  return { chemin: adresse.pathname, recherche: adresse.search }
}

/** Va sur une autre page de l'application. remplacer : ne pas ajouter d'entrée dans l'historique. */
export function naviguer(destination, { remplacer = false } = {}) {
  if (remplacer) {
    window.history.replaceState(null, '', destination)
  } else {
    window.history.pushState(null, '', destination)
  }
  window.scrollTo(0, 0)
  window.dispatchEvent(new Event(EVENEMENT))
}

/**
 * Sécurité (« redirection ouverte ») : le paramètre ?retour= vient de l'adresse, donc il peut être forgé.
 * Seuls les chemins internes sont acceptés : « /quelque-chose », mais pas « //site-pirate.com » ni « https://… ».
 */
export function retourSur(valeur, parDefaut = '/') {
  if (typeof valeur === 'string' && valeur.startsWith('/') && !valeur.startsWith('//') && !valeur.startsWith('/\\')) {
    return valeur
  }
  return parDefaut
}
