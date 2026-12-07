// Badge de statut : toujours un TEXTE, pas seulement une couleur (accessibilité, CDC §6.4).
import styles from './accesArtiste.module.css'

const LIBELLES = {
  EN_ATTENTE: 'En attente',
  ACCEPTEE: 'Acceptée',
  REFUSEE: 'Refusée',
}

export function StatutDemande({ statut }) {
  return <span className={`${styles.statut} ${styles[statut] ?? ''}`}>{LIBELLES[statut] ?? statut}</span>
}
