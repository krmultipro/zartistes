// Page « Suivre ma candidature » (GET /api/moi/demandes-acces).
// La dernière demande est affichée selon son statut (reçue / acceptée / refusée), puis l'historique.
import { useEffect, useState } from 'react'
import { Message } from '../../commun/Champ.jsx'
import { formaterDate } from '../../commun/outils.js'
import { Lien } from '../../commun/Lien.jsx'
import { useSession } from '../../session.jsx'
import { listerMesDemandes } from './demandeAccesApi.js'
import { StatutDemande } from './StatutDemande.jsx'
import styles from './accesArtiste.module.css'

export function MesCandidatures() {
  const { appeler, aLeRole, rafraichirUtilisateur, utilisateur } = useSession()
  const [demandes, setDemandes] = useState(null)
  const [erreur, setErreur] = useState(null)

  useEffect(() => {
    let actif = true
    listerMesDemandes(appeler)
      .then((liste) => actif && setDemandes(liste))
      .catch((err) => actif && setErreur(err.message))
    return () => {
      actif = false
    }
  }, [appeler])

  const derniere = demandes?.[0]
  const accepteeSansRole = derniere?.statut === 'ACCEPTEE' && !aLeRole('ROLE_ARTISTE')

  // Demande acceptée depuis la connexion : les rôles en mémoire sont anciens → on recharge GET /api/moi.
  useEffect(() => {
    if (accepteeSansRole) {
      rafraichirUtilisateur().catch(() => {})
    }
  }, [accepteeSansRole, rafraichirUtilisateur])

  if (erreur) {
    return <Message>{erreur}</Message>
  }
  if (!demandes) {
    return <p className="za-aide">Chargement…</p>
  }
  if (!derniere) {
    return (
      <section className={styles.encart}>
        <h1 className="za-titre">Aucune candidature</h1>
        <p className="za-aide">Vous n’avez pas encore demandé à devenir artiste.</p>
        <Lien className="za-bouton" vers="/devenir-artiste">Devenir artiste</Lien>
      </section>
    )
  }

  return (
    <>
      <h1 className="za-titre">Suivre ma candidature</h1>
      <div className="za-colonnes">
        <DerniereDemande demande={derniere} idUtilisateur={utilisateur.id} />
        <aside className="za-panneau">
          <h2 className="za-sous-titre">Candidature n° {derniere.id}</h2>
          <dl className={styles.details}>
            <dt>Statut</dt>
            <dd><StatutDemande statut={derniere.statut} /></dd>
            <dt>Envoyée le</dt>
            <dd>{formaterDate(derniere.dateDemande)}</dd>
            {derniere.dateTraitement ? (
              <>
                <dt>Traitée le</dt>
                <dd>{formaterDate(derniere.dateTraitement)}</dd>
              </>
            ) : null}
            <dt>Portfolio</dt>
            <dd className={styles.coupe}>{derniere.portfolio}</dd>
          </dl>
        </aside>
      </div>

      {demandes.length > 1 ? (
        <section className={styles.historique} aria-labelledby="titre-historique">
          <h2 id="titre-historique" className="za-sous-titre">Historique</h2>
          <table className={styles.tableau}>
            <thead>
              <tr>
                <th scope="col">N°</th>
                <th scope="col">Envoyée le</th>
                <th scope="col">Statut</th>
                <th scope="col">Message de l’équipe</th>
              </tr>
            </thead>
            <tbody>
              {demandes.map((demande) => (
                <tr key={demande.id}>
                  <td>{demande.id}</td>
                  <td>{formaterDate(demande.dateDemande, { avecHeure: false })}</td>
                  <td><StatutDemande statut={demande.statut} /></td>
                  <td>{demande.messageAdmin ?? '—'}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </section>
      ) : null}
    </>
  )
}

function DerniereDemande({ demande, idUtilisateur }) {
  if (demande.statut === 'EN_ATTENTE') {
    return (
      <section className={styles.carte}>
        <h2 className="za-sous-titre">Votre candidature a bien été reçue</h2>
        <p>L’équipe de modération examine votre dossier. Vous verrez sa décision ici.</p>
        <p className="za-aide">Vos justificatifs seront supprimés dès que la demande sera traitée.</p>
      </section>
    )
  }
  if (demande.statut === 'ACCEPTEE') {
    return (
      <section className={`${styles.carte} ${styles.carteSucces}`}>
        <h2 className="za-sous-titre">Votre candidature est acceptée</h2>
        {/* Message de l'admin : texte simple, jamais interprété comme du HTML. */}
        {demande.messageAdmin ? <blockquote className={styles.citation}>{demande.messageAdmin}</blockquote> : null}
        <div className="za-actions">
          <Lien className="za-bouton" vers="/parametres/profil">Configurer mon profil artiste</Lien>
          <Lien className="za-bouton za-bouton--secondaire" vers={`/profil/${idUtilisateur}`}>Voir mon profil public</Lien>
        </div>
      </section>
    )
  }
  return (
    <section className={`${styles.carte} ${styles.carteRefus}`}>
      <h2 className="za-sous-titre">Décision de l’équipe</h2>
      <p>Votre candidature n’a pas été retenue.</p>
      {demande.messageAdmin ? <blockquote className={styles.citation}>{demande.messageAdmin}</blockquote> : null}
      <p className="za-aide">Pièces justificatives supprimées après traitement.</p>
      <div className="za-actions">
        <Lien className="za-bouton" vers="/devenir-artiste">Envoyer un nouveau dossier</Lien>
      </div>
    </section>
  )
}
