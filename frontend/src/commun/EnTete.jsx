// Bandeau du site : liens principaux, puis les actions selon que l'on est connecté ou non, et le rôle.
// Les liens n'apparaissent que pour les rôles concernés (confort) ; l'API reste la vraie protection.
import { nomAffiche } from './outils.js'
import { Lien } from './Lien.jsx'
import { Avatar } from '../modules/authentification/Parametres.jsx'
import { naviguer, useAdresse } from '../navigation.js'
import { useSession } from '../session.jsx'
import styles from './commun.module.css'

export function EnTete() {
  const { utilisateur, aLeRole, deconnecter } = useSession()
  const { chemin } = useAdresse()

  function courant(vers) {
    return chemin === vers || chemin.startsWith(`${vers}/`) ? 'page' : undefined
  }

  function seDeconnecter() {
    // L'API est sans session : se déconnecter = oublier le jeton côté navigateur.
    naviguer('/')
    deconnecter('Vous êtes déconnecté.')
  }

  return (
    <header className="za-barre">
      <Lien className="za-marque" vers="/">
        <img src="/zartist.png" alt="" /> Zartist
      </Lien>
      <nav className="za-nav" aria-label="Navigation principale">
        <Lien vers="/explorer" aria-current={courant('/explorer')}>Explorer</Lien>
        <Lien vers="/artistes" aria-current={courant('/artistes')}>Les artistes</Lien>
        {utilisateur ? <Lien vers="/commandes" aria-current={courant('/commandes')}>Mes commandes</Lien> : null}
        {aLeRole('ROLE_ARTISTE') && (
          <Lien vers="/espace-artiste" aria-current={courant('/espace-artiste') || courant('/commandes-en-cours')}>Tableau de bord artiste</Lien>
        )}
        {utilisateur && !aLeRole('ROLE_ARTISTE') ? (
          <Lien vers="/devenir-artiste" aria-current={courant('/devenir-artiste')}>Devenir artiste</Lien>
        ) : null}
        {aLeRole('ROLE_ADMIN') ? (
          <Lien vers="/admin/candidatures" aria-current={courant('/admin/candidatures')}>Candidatures</Lien>
        ) : null}
      </nav>
      <div className={styles.compte}>
        {utilisateur ? (
          <>
            <Lien className={styles.lienProfil} vers={`/profil/${utilisateur.id}`} aria-current={courant(`/profil/${utilisateur.id}`)}>
              <Avatar utilisateur={utilisateur} taille={36} />
              <span className={styles.identite}>
                <small>Mon profil</small>
                <strong>{nomAffiche(utilisateur)}</strong>
              </span>
            </Lien>
            <Lien vers="/parametres/profil" aria-current={courant('/parametres')}>Paramètres</Lien>
            <button type="button" className={styles.boutonLien} onClick={seDeconnecter}>Se déconnecter</button>
          </>
        ) : (
          <>
            <Lien vers="/connexion" aria-current={courant('/connexion')}>Connexion</Lien>
            <Lien vers="/inscription" aria-current={courant('/inscription')}>Créer un compte</Lien>
          </>
        )}
      </div>
    </header>
  )
}
