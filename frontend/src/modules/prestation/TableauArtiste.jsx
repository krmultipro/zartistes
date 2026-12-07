import { Lien } from '../../commun/Lien.jsx'
import styles from './tableauArtiste.module.css'

export function TableauArtiste() {
  return (
    <section>
      <h1 className="za-titre">Tableau de bord artiste</h1>
      <nav className={styles.actions} aria-label="Actions de l’artiste">
        <Lien className={styles.action} vers="/commandes-en-cours">Demandes en cours</Lien>
        <Lien className={styles.action} vers="/espace-artiste/publier">Créer une prestation</Lien>
      </nav>
    </section>
  )
}
