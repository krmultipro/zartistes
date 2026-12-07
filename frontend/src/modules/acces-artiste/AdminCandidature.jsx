// Espace admin : « Examiner une candidature » puis accepter (avec un domaine) ou refuser (avec un motif).
import { useCallback, useEffect, useState } from 'react'
import { Champ, Message } from '../../commun/Champ.jsx'
import { formaterDate, lienHttps, nomAffiche } from '../../commun/outils.js'
import { PageIntrouvable } from '../../commun/Pages.jsx'
import { Lien } from '../../commun/Lien.jsx'
import { naviguer } from '../../navigation.js'
import { useSession } from '../../session.jsx'
import { DOMAINES, lireDemande, traiterDemande } from './demandeAccesApi.js'
import { StatutDemande } from './StatutDemande.jsx'
import styles from './accesArtiste.module.css'

/** Lien externe saisi par le candidat : cliquable seulement en https, ouvert dans un nouvel onglet isolé. */
function LienExterne({ url }) {
  const sur = lienHttps(url)
  if (!sur) {
    return <span>{url}</span>
  }
  return (
    <a href={sur} target="_blank" rel="noopener noreferrer">
      {sur}
    </a>
  )
}

export function AdminCandidature({ id }) {
  const { appeler, annoncer } = useSession()
  const [demande, setDemande] = useState(null)
  const [erreurChargement, setErreurChargement] = useState(null)
  const [decision, setDecision] = useState('ACCEPTEE')
  const [domaine, setDomaine] = useState('')
  const [message, setMessage] = useState('')
  const [erreurs, setErreurs] = useState({})
  const [erreurGenerale, setErreurGenerale] = useState(null)
  const [envoiEnCours, setEnvoiEnCours] = useState(false)

  const charger = useCallback(
    () => lireDemande(appeler, id).then(setDemande).catch(setErreurChargement),
    [appeler, id],
  )

  useEffect(() => {
    let actif = true
    lireDemande(appeler, id)
      .then((reponse) => actif && setDemande(reponse))
      .catch((err) => actif && setErreurChargement(err))
    return () => {
      actif = false
    }
  }, [appeler, id])

  async function envoyer(event) {
    event.preventDefault()
    if (envoiEnCours) {
      return
    }
    // Action irréversible : confirmation explicite.
    const action = decision === 'ACCEPTEE' ? `accepter cette candidature (domaine : ${domaine})` : 'refuser cette candidature'
    if (!window.confirm(`Confirmer : ${action} ? Cette décision est définitive.`)) {
      return
    }
    setEnvoiEnCours(true)
    setErreurs({})
    setErreurGenerale(null)
    try {
      await traiterDemande(appeler, id, { decision, message: message.trim(), domaine })
      annoncer(decision === 'ACCEPTEE' ? 'Candidature acceptée : le compte a maintenant le rôle artiste.' : 'Candidature refusée.')
      naviguer('/admin/candidatures')
    } catch (err) {
      setErreurs(err.violations ?? {})
      setErreurGenerale(err.message)
      // 409 : un autre administrateur l'a traitée entre-temps → on recharge pour afficher sa décision.
      if (err.statut === 409) {
        charger()
      }
      setEnvoiEnCours(false)
    }
  }

  if (erreurChargement?.statut === 404) {
    return <PageIntrouvable />
  }
  if (erreurChargement) {
    return <Message>{erreurChargement.message}</Message>
  }
  if (!demande) {
    return <p className="za-aide">Chargement…</p>
  }

  const candidat = demande.utilisateur ?? {}

  return (
    <>
      <p><Lien vers="/admin/candidatures">← Retour aux candidatures</Lien></p>
      <h1 className="za-titre">Examiner une candidature</h1>
      <div className="za-colonnes">
        <section className={styles.carte} aria-labelledby="titre-dossier">
          <h2 id="titre-dossier" className="za-sous-titre">Candidature n° {demande.id} <StatutDemande statut={demande.statut} /></h2>
          <dl className={styles.details}>
            <dt>Candidat</dt>
            <dd>
              <Lien vers={`/profil/${candidat.id}`}>{nomAffiche(candidat)}</Lien> (@{candidat.identifiant})
            </dd>
            <dt>E-mail</dt>
            <dd>{candidat.email}</dd>
            <dt>Envoyée le</dt>
            <dd>{formaterDate(demande.dateDemande)}</dd>
            <dt>Portfolio</dt>
            <dd className={styles.coupe}><LienExterne url={demande.portfolio} /></dd>
            <dt>SIRET</dt>
            <dd>{demande.siret ?? (demande.statut === 'EN_ATTENTE' ? 'Non fourni' : 'Supprimé après traitement')}</dd>
            <dt>Justificatif</dt>
            <dd className={styles.coupe}>
              {demande.justificatif ? (
                <LienExterne url={demande.justificatif} />
              ) : demande.statut === 'EN_ATTENTE' ? 'Non fourni' : 'Pièces justificatives supprimées après traitement'}
            </dd>
          </dl>
          <h3 className={styles.petitTitre}>Présentation</h3>
          {/* Texte du candidat : affiché en texte (React l'échappe), jamais comme du HTML. */}
          <p className={styles.texteLibre}>{demande.message}</p>
        </section>

        {demande.statut === 'EN_ATTENTE' ? (
          <form className={styles.formulaire} onSubmit={envoyer} aria-labelledby="titre-decision">
            <h2 id="titre-decision" className="za-sous-titre">Rendre une décision</h2>
            <Message>{erreurGenerale}</Message>
            <fieldset className={styles.groupe}>
              <legend>Décision</legend>
              <label className="za-choix">
                <input type="radio" name="decision" value="ACCEPTEE" checked={decision === 'ACCEPTEE'} onChange={(e) => setDecision(e.target.value)} />
                Accepter
              </label>
              <label className="za-choix">
                <input type="radio" name="decision" value="REFUSEE" checked={decision === 'REFUSEE'} onChange={(e) => setDecision(e.target.value)} />
                Refuser
              </label>
            </fieldset>
            {decision === 'ACCEPTEE' ? (
              <Champ
                libelle="Domaine artistique attribué"
                element="select"
                required
                erreur={erreurs.domaine}
                value={domaine}
                onChange={(e) => setDomaine(e.target.value)}
              >
                <option value="">Choisir…</option>
                {DOMAINES.map((nom) => (
                  <option key={nom} value={nom}>{nom}</option>
                ))}
              </Champ>
            ) : null}
            <Champ
              libelle={decision === 'ACCEPTEE' ? 'Message d’accueil' : 'Motif du refus'}
              element="textarea"
              rows={5}
              required
              maxLength={2000}
              aide="Visible par le candidat."
              erreur={erreurs.message}
              value={message}
              onChange={(e) => setMessage(e.target.value)}
            />
            <div className="za-actions">
              <button className="za-bouton" type="submit" disabled={envoiEnCours}>
                {envoiEnCours ? 'Envoi…' : decision === 'ACCEPTEE' ? 'Accepter la candidature' : 'Refuser la candidature'}
              </button>
            </div>
          </form>
        ) : (
          <aside className="za-panneau">
            <h2 className="za-sous-titre">Décision</h2>
            <p><StatutDemande statut={demande.statut} /> le {formaterDate(demande.dateTraitement)}</p>
            <p className={styles.texteLibre}>{demande.messageAdmin}</p>
            <Message>{erreurGenerale}</Message>
          </aside>
        )}
      </div>
    </>
  )
}
