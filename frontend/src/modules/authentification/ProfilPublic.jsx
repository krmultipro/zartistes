// Profil public d'un utilisateur (/profil/{id}), consultable sans compte (RM01).
// Partie artiste : domaine, disponibilité, commandes sans compte. Services, portfolio et collection
// relèvent des modules Prestation et Oeuvre : emplacements « en travaux » pour l'instant.
import { useEffect, useState } from 'react'
import { Message } from '../../commun/Champ.jsx'
import { lienHttps, nomAffiche } from '../../commun/outils.js'
import { PageIntrouvable } from '../../commun/Pages.jsx'
import { Lien } from '../../commun/Lien.jsx'
import { useSession } from '../../session.jsx'
import { lireProfilArtistePublic, lireProfilPublic } from './authentificationApi.js'
import { Avatar } from './Parametres.jsx'
import styles from './authentification.module.css'

const ONGLETS = ['Services', 'Portfolio', 'Collection']

export function ProfilPublic({ id }) {
  const { utilisateur: connecte } = useSession()
  const [etat, setEtat] = useState({ chargement: true })
  const [onglet, setOnglet] = useState(ONGLETS[0])

  // Un autre id = un autre composant (key={id} dans App.jsx) : pas besoin de remettre l'état à zéro ici.
  useEffect(() => {
    let actif = true
    ;(async () => {
      try {
        const profil = await lireProfilPublic(id)
        // N'appeler /profil-artiste que pour un artiste (sinon 404 inutile).
        const artiste = profil.artiste ? await lireProfilArtistePublic(id) : null
        if (actif) setEtat({ profil, artiste })
      } catch (err) {
        if (actif) setEtat({ erreur: err })
      }
    })()
    return () => {
      actif = false
    }
  }, [id])

  if (etat.chargement) {
    return <p className="za-aide">Chargement du profil…</p>
  }
  if (etat.erreur?.statut === 404) {
    return <PageIntrouvable />
  }
  if (etat.erreur) {
    return <Message>{etat.erreur.message}</Message>
  }

  const { profil, artiste } = etat
  // Compte supprimé (anonymisé) : identifiant « supprimé-{id} », plus aucune donnée personnelle.
  const supprime = profil.identifiant?.startsWith('supprimé-')
  const banniere = lienHttps(profil.banniere)
  const estMoi = connecte?.id === profil.id

  return (
    <article>
      {banniere && !supprime ? (
        <img className={styles.banniere} src={banniere} alt="" referrerPolicy="no-referrer" />
      ) : (
        <div className={styles.banniere} aria-hidden="true" />
      )}
      <div className={styles.entete}>
        <Avatar utilisateur={supprime ? null : profil} taille={96} />
        <div className={styles.enteteTexte}>
          <h1 className="za-titre">{supprime ? 'Compte supprimé' : nomAffiche(profil)}</h1>
          {!supprime ? <p className="za-aide">@{profil.identifiant}</p> : null}
          {/* Texte saisi par l'utilisateur : affiché en texte (React l'échappe), jamais comme HTML. */}
          {profil.statut ? <p className={styles.statut}>{profil.statut}</p> : null}
          {artiste ? (
            <p className={styles.badges}>
              <span className="za-badge">Artiste · {artiste.domaine}</span>
              {artiste.disponibilite ? <span className="za-badge">{artiste.disponibilite}</span> : null}
              {artiste.accepteCommandeExterne ? <span className="za-badge">Accepte les commandes sans compte</span> : null}
            </p>
          ) : null}
        </div>
        {estMoi ? (
          <Lien className="za-bouton za-bouton--secondaire" vers="/parametres/profil">Modifier mon profil</Lien>
        ) : null}
      </div>

      <div className={styles.profilCorps}>
        <aside className="za-panneau">
          <h2 className="za-sous-titre">À propos</h2>
          <p className={styles.description}>{profil.description || 'Pas encore de description.'}</p>
          {profil.reseaux?.length ? (
            <ul className={styles.reseaux}>
              {profil.reseaux.map((lien) => {
                const sur = lienHttps(lien)
                return sur ? (
                  <li key={lien}>
                    {/* noopener : la page ouverte ne peut pas contrôler Zartist (window.opener). */}
                    <a href={sur} target="_blank" rel="noopener noreferrer">{new URL(sur).hostname}</a>
                  </li>
                ) : null
              })}
            </ul>
          ) : null}
        </aside>

        {artiste ? (
          <section aria-label="Travaux de l’artiste">
            <div className={styles.onglets} role="tablist">
              {ONGLETS.map((nom) => (
                <button
                  key={nom}
                  type="button"
                  role="tab"
                  aria-selected={onglet === nom}
                  className={onglet === nom ? styles.ongletActif : styles.onglet}
                  onClick={() => setOnglet(nom)}
                >
                  {nom}
                </button>
              ))}
            </div>
            <div className="za-panneau" role="tabpanel">
              <p>
                <span className={styles.chantier}>En travaux</span>
              </p>
              <p className="za-aide">L’onglet « {onglet} » sera alimenté par les modules Prestation et Œuvre.</p>
            </div>
          </section>
        ) : null}
      </div>
    </article>
  )
}
