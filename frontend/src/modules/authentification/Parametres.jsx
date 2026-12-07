// Mise en page des pages « Paramètres » : menu à gauche, contenu à droite (maquette).
import { lienHttps, nomAffiche } from '../../commun/outils.js'
import { Lien } from '../../commun/Lien.jsx'
import { useAdresse } from '../../navigation.js'
import { useSession } from '../../session.jsx'
import styles from './authentification.module.css'

const MENU = [
  { vers: '/parametres/profil', texte: 'Profil public' },
  { vers: '/parametres/compte', texte: 'Compte et sécurité' },
  { vers: '/parametres/notifications', texte: 'Notifications' },
  { vers: '/parametres/paiements', texte: 'Paiements' },
]

export function Avatar({ utilisateur, taille = 56 }) {
  const photo = lienHttps(utilisateur?.photoProfil)
  if (photo) {
    // referrerPolicy : l'hébergeur de l'image ne voit pas depuis quelle page de Zartist elle est chargée.
    return <img className={styles.avatar} src={photo} alt="" width={taille} height={taille} referrerPolicy="no-referrer" />
  }
  return (
    <span className={styles.avatar} style={{ width: taille, height: taille }} aria-hidden="true">
      {nomAffiche(utilisateur).charAt(0).toUpperCase()}
    </span>
  )
}

export function Parametres({ titre, children }) {
  const { utilisateur } = useSession()
  const { chemin } = useAdresse()

  return (
    <>
      <h1 className="za-titre">Paramètres</h1>
      <p className="za-aide">Gérez votre profil et la sécurité de votre compte.</p>
      <div className={styles.parametres}>
        <nav className={styles.menu} aria-label="Paramètres">
          <div className={styles.identite}>
            <Avatar utilisateur={utilisateur} />
            <div>
              <strong>{nomAffiche(utilisateur)}</strong>
              <div className="za-aide">@{utilisateur.identifiant}</div>
            </div>
          </div>
          <ul>
            {MENU.map((entree) => (
              <li key={entree.vers}>
                <Lien vers={entree.vers} aria-current={chemin === entree.vers ? 'page' : undefined}>
                  {entree.texte}
                </Lien>
              </li>
            ))}
            <li>
              <Lien vers={`/profil/${utilisateur.id}`}>Voir mon profil public</Lien>
            </li>
          </ul>
        </nav>
        <section className={styles.contenu} aria-label={titre}>
          {children}
        </section>
      </div>
    </>
  )
}
