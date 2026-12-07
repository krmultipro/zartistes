// Page « Devenir artiste sur Zartist » : dépôt du dossier (POST /api/demandes-acces).
// Règles de DemandeAccesDto : message 20–2000, portfolio https, SIRET 14 chiffres ou justificatif https.
import { useEffect, useState } from 'react'
import { Champ, Message } from '../../commun/Champ.jsx'
import { Lien } from '../../commun/Lien.jsx'
import { naviguer } from '../../navigation.js'
import { useSession } from '../../session.jsx'
import { deposerDemande, listerMesDemandes } from './demandeAccesApi.js'
import styles from './accesArtiste.module.css'

const VIDE = { message: '', portfolio: '', siret: '', justificatif: '' }

export function DevenirArtiste() {
  const { appeler, aLeRole, annoncer } = useSession()
  const [enAttente, setEnAttente] = useState(null)
  const [chargement, setChargement] = useState(true)
  const [valeurs, setValeurs] = useState(VIDE)
  const [erreurs, setErreurs] = useState({})
  const [erreurGenerale, setErreurGenerale] = useState(null)
  const [envoiEnCours, setEnvoiEnCours] = useState(false)

  // Une demande déjà en attente ? Le formulaire est alors remplacé par un lien vers le suivi.
  useEffect(() => {
    let actif = true
    listerMesDemandes(appeler)
      .then((demandes) => actif && setEnAttente(demandes.find((d) => d.statut === 'EN_ATTENTE') ?? null))
      .catch((err) => actif && setErreurGenerale(err.message))
      .finally(() => actif && setChargement(false))
    return () => {
      actif = false
    }
  }, [appeler])

  function modifier(event) {
    setValeurs({ ...valeurs, [event.target.name]: event.target.value })
  }

  async function envoyer(event) {
    event.preventDefault()
    if (envoiEnCours) {
      return
    }
    const siret = valeurs.siret.replace(/\s/g, '')
    const justificatif = valeurs.justificatif.trim()
    if (siret === '' && justificatif === '') {
      setErreurGenerale('Fournissez un SIRET ou un justificatif de votre lien avec La Réunion.')
      return
    }
    setEnvoiEnCours(true)
    setErreurs({})
    setErreurGenerale(null)
    try {
      await deposerDemande(appeler, {
        message: valeurs.message.trim(),
        portfolio: valeurs.portfolio.trim(),
        siret: siret || null,
        justificatif: justificatif || null,
      })
      annoncer('Votre candidature a bien été envoyée.')
      naviguer('/mes-candidatures')
    } catch (err) {
      // 422 : erreurs par champ ; la règle « SIRET ou justificatif » arrive sans champ (clé '').
      // 409 / 403 : déjà artiste, déjà en attente, demandes suspendues (motif dans le message).
      setErreurs(err.violations ?? {})
      setErreurGenerale(err.violations?.[''] ?? err.message)
      setEnvoiEnCours(false)
    }
  }

  if (aLeRole('ROLE_ARTISTE')) {
    return (
      <section className={styles.encart}>
        <h1 className="za-titre">Vous êtes déjà artiste</h1>
        <p className="za-aide">Votre compte a déjà accès à l’espace artiste.</p>
        <Lien className="za-bouton" vers="/parametres/profil">Gérer mon profil artiste</Lien>
      </section>
    )
  }
  if (chargement) {
    return <p className="za-aide">Chargement…</p>
  }
  if (enAttente) {
    return (
      <section className={styles.encart}>
        <h1 className="za-titre">Candidature en cours d’examen</h1>
        <p className="za-aide">Vous avez déjà une candidature en attente. Vous serez informé de la décision.</p>
        <Lien className="za-bouton" vers="/mes-candidatures">Suivre ma candidature</Lien>
      </section>
    )
  }

  return (
    <>
      <h1 className="za-titre">Devenir artiste sur Zartist</h1>
      <p className="za-aide">Présentez votre travail : l’équipe de modération examine chaque dossier.</p>
      <div className="za-colonnes">
        <form className={styles.formulaire} onSubmit={envoyer}>
          <h2 className="za-sous-titre">Votre dossier</h2>
          <Message>{erreurGenerale}</Message>
          <Champ
            libelle="Présentez-vous et votre pratique"
            name="message"
            element="textarea"
            rows={6}
            required
            minLength={20}
            maxLength={2000}
            compteur={valeurs.message.length}
            aide="20 caractères minimum."
            erreur={erreurs.message}
            value={valeurs.message}
            onChange={modifier}
          />
          <Champ
            libelle="Lien vers votre portfolio"
            name="portfolio"
            type="url"
            required
            pattern="https://.*"
            maxLength={2048}
            placeholder="https://…"
            erreur={erreurs.portfolio}
            value={valeurs.portfolio}
            onChange={modifier}
          />
          <fieldset className={styles.groupe}>
            <legend>Votre lien avec La Réunion (au moins un des deux)</legend>
            <Champ
              libelle="Numéro SIRET"
              name="siret"
              inputMode="numeric"
              autoComplete="off"
              pattern="[0-9 ]{14,17}"
              maxLength={17}
              aide="14 chiffres, si vous êtes déclaré à La Réunion."
              erreur={erreurs.siret}
              value={valeurs.siret}
              onChange={modifier}
            />
            <Champ
              libelle="Lien vers un justificatif"
              name="justificatif"
              type="url"
              pattern="https://.*"
              maxLength={2048}
              placeholder="https://…"
              aide="Justificatif de domicile, certificat de scolarité, attestation de travail…"
              erreur={erreurs.justificatif}
              value={valeurs.justificatif}
              onChange={modifier}
            />
          </fieldset>
          <p className="za-aide">Vos justificatifs sont supprimés dès que votre demande est traitée.</p>
          <div className="za-actions">
            <button className="za-bouton" type="submit" disabled={envoiEnCours}>
              {envoiEnCours ? 'Envoi…' : 'Envoyer ma candidature'}
            </button>
          </div>
        </form>

        <aside className="za-panneau">
          <h2 className="za-sous-titre">Justificatifs acceptés</h2>
          <ul>
            <li>Justificatif de domicile à La Réunion</li>
            <li>Certificat de scolarité dans un établissement réunionnais</li>
            <li>SIRET local ou attestation de travail</li>
            <li>Participation à un projet artistique réunionnais</li>
          </ul>
          <h2 className="za-sous-titre">Après l’envoi</h2>
          <ol>
            <li>L’équipe examine votre dossier.</li>
            <li>Vous recevez la décision et son message.</li>
            <li>Si elle est acceptée, votre espace artiste s’ouvre.</li>
          </ol>
        </aside>
      </div>
    </>
  )
}
