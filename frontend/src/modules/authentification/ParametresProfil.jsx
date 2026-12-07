// Paramètres → Profil public : PATCH /api/moi (et PATCH /api/moi/profil-artiste pour un artiste).
import { useEffect, useState } from 'react'
import { Champ, Message } from '../../commun/Champ.jsx'
import { useSession } from '../../session.jsx'
import { lireMonProfilArtiste, modifierMonProfil, modifierMonProfilArtiste } from './authentificationApi.js'
import { Parametres } from './Parametres.jsx'
import styles from './authentification.module.css'

const MAX_RESEAUX = 10

// L'API n'envoie pas les champs vides : on part d'une chaîne vide pour chaque champ du formulaire.
function valeursDepuis(utilisateur) {
  return {
    identifiant: utilisateur.identifiant ?? '',
    pseudo: utilisateur.pseudo ?? '',
    statut: utilisateur.statut ?? '',
    description: utilisateur.description ?? '',
    photoProfil: utilisateur.photoProfil ?? '',
    banniere: utilisateur.banniere ?? '',
    reseaux: utilisateur.reseaux ?? [],
  }
}

/** Ne garde que les champs modifiés (PATCH = seuls les champs envoyés changent). */
function champsModifies(initiales, valeurs) {
  const modifies = {}
  for (const [champ, valeur] of Object.entries(valeurs)) {
    const nette = Array.isArray(valeur) ? valeur.map((lien) => lien.trim()).filter(Boolean) : valeur.trim()
    if (JSON.stringify(nette) !== JSON.stringify(initiales[champ])) {
      modifies[champ] = nette
    }
  }
  return modifies
}

export function ParametresProfil() {
  const { utilisateur, setUtilisateur, appeler, aLeRole } = useSession()
  const [initiales, setInitiales] = useState(() => valeursDepuis(utilisateur))
  const [valeurs, setValeurs] = useState(initiales)
  const [erreurs, setErreurs] = useState({})
  const [message, setMessage] = useState(null)
  const [envoiEnCours, setEnvoiEnCours] = useState(false)

  function modifier(event) {
    setValeurs({ ...valeurs, [event.target.name]: event.target.value })
  }

  function modifierReseau(index, lien) {
    setValeurs({ ...valeurs, reseaux: valeurs.reseaux.map((ancien, i) => (i === index ? lien : ancien)) })
  }

  async function envoyer(event) {
    event.preventDefault()
    if (envoiEnCours) {
      return
    }
    const modifies = champsModifies(initiales, valeurs)
    if (Object.keys(modifies).length === 0) {
      setMessage({ type: 'succes', texte: 'Aucune modification à enregistrer.' })
      return
    }
    setEnvoiEnCours(true)
    setErreurs({})
    setMessage(null)
    try {
      const misAJour = await modifierMonProfil(appeler, modifies)
      setUtilisateur(misAJour)
      const nouvelles = valeursDepuis(misAJour)
      setInitiales(nouvelles)
      setValeurs(nouvelles)
      setMessage({ type: 'succes', texte: 'Profil enregistré.' })
    } catch (err) {
      setErreurs(err.violations ?? {})
      setMessage({ type: 'erreur', texte: err.violations?.[''] ?? err.message })
    } finally {
      setEnvoiEnCours(false)
    }
  }

  return (
    <Parametres titre="Profil public">
      <form className={styles.carte} onSubmit={envoyer}>
        <h2 className="za-sous-titre">Modifier mon profil</h2>
        <Message type={message?.type}>{message?.texte}</Message>
        <div className={styles.deuxColonnes}>
          <Champ
            libelle="Pseudo"
            name="pseudo"
            maxLength={50}
            erreur={erreurs.pseudo}
            value={valeurs.pseudo}
            onChange={modifier}
          />
          <Champ
            libelle="Identifiant"
            name="identifiant"
            required
            minLength={3}
            maxLength={50}
            pattern="[a-zA-Z0-9_.\-]+"
            aide="Lettres, chiffres, « _ », « . » et « - »."
            erreur={erreurs.identifiant}
            value={valeurs.identifiant}
            onChange={modifier}
          />
        </div>
        <Champ
          libelle="Message de statut"
          name="statut"
          maxLength={150}
          compteur={valeurs.statut.length}
          aide="Ex. « De retour de vacances ! »"
          erreur={erreurs.statut}
          value={valeurs.statut}
          onChange={modifier}
        />
        <Champ
          libelle="Description"
          name="description"
          element="textarea"
          rows={5}
          maxLength={2000}
          compteur={valeurs.description.length}
          erreur={erreurs.description}
          value={valeurs.description}
          onChange={modifier}
        />
        <div className={styles.deuxColonnes}>
          <Champ
            libelle="Lien de la photo de profil"
            name="photoProfil"
            type="url"
            pattern="https://.*"
            maxLength={2048}
            placeholder="https://…"
            aide="Le téléversement d’image arrivera plus tard."
            erreur={erreurs.photoProfil}
            value={valeurs.photoProfil}
            onChange={modifier}
          />
          <Champ
            libelle="Lien de la bannière"
            name="banniere"
            type="url"
            pattern="https://.*"
            maxLength={2048}
            placeholder="https://…"
            erreur={erreurs.banniere}
            value={valeurs.banniere}
            onChange={modifier}
          />
        </div>
        <fieldset className={styles.groupe}>
          <legend>Réseaux sociaux ({valeurs.reseaux.length} / {MAX_RESEAUX})</legend>
          {erreurs.reseaux ? <p className="za-erreur" role="alert">{erreurs.reseaux}</p> : null}
          {valeurs.reseaux.map((lien, index) => (
            <div className={styles.ligneReseau} key={index}>
              <Champ
                libelle={`Lien ${index + 1}`}
                type="url"
                pattern="https://.*"
                maxLength={2048}
                placeholder="https://…"
                erreur={erreurs[`reseaux[${index}]`]}
                value={lien}
                onChange={(e) => modifierReseau(index, e.target.value)}
              />
              <button
                type="button"
                className="za-bouton za-bouton--secondaire"
                onClick={() => setValeurs({ ...valeurs, reseaux: valeurs.reseaux.filter((_, i) => i !== index) })}
              >
                Retirer
              </button>
            </div>
          ))}
          {valeurs.reseaux.length < MAX_RESEAUX ? (
            <button
              type="button"
              className="za-bouton za-bouton--secondaire"
              onClick={() => setValeurs({ ...valeurs, reseaux: [...valeurs.reseaux, ''] })}
            >
              Ajouter un lien
            </button>
          ) : null}
        </fieldset>
        <div className="za-actions">
          <button className="za-bouton" type="submit" disabled={envoiEnCours}>
            {envoiEnCours ? 'Enregistrement…' : 'Enregistrer les modifications'}
          </button>
        </div>
      </form>
      {aLeRole('ROLE_ARTISTE') ? <ProfilArtiste /> : null}
    </Parametres>
  )
}

/** Partie artiste : domaine (lecture seule), disponibilité, commandes de clients sans compte. */
function ProfilArtiste() {
  const { appeler } = useSession()
  const [profil, setProfil] = useState(null)
  const [chargement, setChargement] = useState('en cours')
  const [disponibilite, setDisponibilite] = useState('')
  const [externe, setExterne] = useState(false)
  const [erreurs, setErreurs] = useState({})
  const [message, setMessage] = useState(null)
  const [envoiEnCours, setEnvoiEnCours] = useState(false)

  useEffect(() => {
    let actif = true
    lireMonProfilArtiste(appeler)
      .then((reponse) => {
        if (!actif) return
        setProfil(reponse)
        setDisponibilite(reponse.disponibilite ?? '')
        setExterne(reponse.accepteCommandeExterne)
        setChargement('fini')
      })
      .catch((err) => {
        // Un administrateur a les droits artiste sans profil artiste : 404.
        if (actif) setChargement(err.statut === 404 ? 'absent' : err.message)
      })
    return () => {
      actif = false
    }
  }, [appeler])

  async function envoyer(event) {
    event.preventDefault()
    if (envoiEnCours) {
      return
    }
    setEnvoiEnCours(true)
    setErreurs({})
    setMessage(null)
    try {
      // Un vrai booléen (true/false) : l'API refuse "true" en texte.
      const misAJour = await modifierMonProfilArtiste(appeler, {
        disponibilite: disponibilite.trim(),
        accepteCommandeExterne: externe,
      })
      setProfil(misAJour)
      setMessage({ type: 'succes', texte: 'Profil artiste enregistré.' })
    } catch (err) {
      setErreurs(err.violations ?? {})
      setMessage({ type: 'erreur', texte: err.message })
    } finally {
      setEnvoiEnCours(false)
    }
  }

  if (chargement === 'en cours') {
    return <p className="za-aide">Chargement du profil artiste…</p>
  }
  if (chargement === 'absent') {
    return <p className="za-aide">Ce compte n’a pas de profil artiste.</p>
  }
  if (chargement !== 'fini') {
    return <Message>{chargement}</Message>
  }

  return (
    <form className={styles.carte} onSubmit={envoyer}>
      <h2 className="za-sous-titre">Mon profil artiste</h2>
      <p>
        Domaine : <span className="za-badge">{profil.domaine}</span>{' '}
        <span className="za-aide">(attribué par l’équipe de modération)</span>
      </p>
      <Message type={message?.type}>{message?.texte}</Message>
      <Champ
        libelle="Ma disponibilité"
        name="disponibilite"
        maxLength={100}
        compteur={disponibilite.length}
        aide="Ex. « Commandes ouvertes jusqu’au 20/12 », « Complet pour décembre »."
        erreur={erreurs.disponibilite}
        value={disponibilite}
        onChange={(e) => setDisponibilite(e.target.value)}
      />
      <label className="za-choix">
        <input type="checkbox" checked={externe} onChange={(e) => setExterne(e.target.checked)} />
        J’accepte les commandes de clients sans compte
      </label>
      <p className="za-aide">Ces commandes se font hors de la plateforme (échanges et paiement).</p>
      <p className="za-aide">
        Paiements : {profil.stripeConnecte ? 'compte Stripe connecté.' : 'configurez vos paiements (bientôt disponible).'}
      </p>
      <div className="za-actions">
        <button className="za-bouton" type="submit" disabled={envoiEnCours}>
          {envoiEnCours ? 'Enregistrement…' : 'Enregistrer'}
        </button>
      </div>
    </form>
  )
}
