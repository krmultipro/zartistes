// Pages génériques : en travaux (fonctionnalité pas encore développée), introuvable, accès refusé,
// et protection des pages réservées aux utilisateurs connectés ou à un rôle.
import { useEffect } from 'react'
import { Lien } from './Lien.jsx'
import { naviguer, useAdresse } from '../navigation.js'
import { useSession } from '../session.jsx'
import styles from './commun.module.css'

/** Page d'attente pour un lien de la maquette dont la fonctionnalité n'existe pas encore. */
export function PageEnTravaux({ titre, description }) {
  return (
    <section className={styles.encart} aria-labelledby="titre-travaux">
      <span className={styles.chantier}>En travaux</span>
      <h1 id="titre-travaux" className="za-titre">{titre}</h1>
      <p className="za-aide">{description ?? 'Cette page arrive bientôt sur Zartist.'}</p>
      <Lien className="za-bouton" vers="/">Retour à l’accueil</Lien>
    </section>
  )
}

export function PageIntrouvable() {
  return (
    <section className={styles.encart} aria-labelledby="titre-introuvable">
      <h1 id="titre-introuvable" className="za-titre">Page introuvable</h1>
      <p className="za-aide">L’adresse demandée n’existe pas ou plus.</p>
      <Lien className="za-bouton" vers="/">Retour à l’accueil</Lien>
    </section>
  )
}

export function AccesRefuse() {
  return (
    <section className={styles.encart} aria-labelledby="titre-refuse">
      <h1 id="titre-refuse" className="za-titre">Accès refusé</h1>
      <p className="za-aide">Votre compte n’a pas les droits nécessaires pour ouvrir cette page.</p>
      <Lien className="za-bouton" vers="/">Retour à l’accueil</Lien>
    </section>
  )
}

/**
 * Réserve une page aux utilisateurs connectés, et éventuellement à un rôle (ROLE_ADMIN…).
 * C'est du confort d'affichage : la vraie protection est côté API, qui refuse (401 / 403)
 * toute requête sans jeton valide ou sans le bon rôle, même si quelqu'un contourne React.
 */
export function PageProtegee({ role = 'ROLE_USER', children }) {
  const { utilisateur, aLeRole } = useSession()
  const { chemin, recherche } = useAdresse()

  useEffect(() => {
    if (!utilisateur) {
      naviguer(`/connexion?retour=${encodeURIComponent(chemin + recherche)}`, { remplacer: true })
    }
  }, [utilisateur, chemin, recherche])

  if (!utilisateur) {
    return null
  }
  if (!aLeRole(role)) {
    return <AccesRefuse />
  }
  return children
}
