// Navigation entre les pages sans recharger le navigateur (sans bibliothèque de routage).
// L'adresse est lue dans window.location ; changer de page = history.pushState + un évènement.
import { useEffect, useState } from 'react'

const EVENEMENT = 'zartist:navigation'

function adresseActuelle() {
  return { chemin: window.location.pathname, recherche: window.location.search }
}

/** Renvoie le chemin et les paramètres de l'adresse actuelle, et se met à jour quand ils changent. */
export function useAdresse() {
  const [adresse, setAdresse] = useState(adresseActuelle)

  useEffect(() => {
    const mettreAJour = () => setAdresse(adresseActuelle())
    // popstate : boutons Précédent / Suivant du navigateur.
    window.addEventListener('popstate', mettreAJour)
    window.addEventListener(EVENEMENT, mettreAJour)
    return () => {
      window.removeEventListener('popstate', mettreAJour)
      window.removeEventListener(EVENEMENT, mettreAJour)
    }
  }, [])

  return adresse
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
