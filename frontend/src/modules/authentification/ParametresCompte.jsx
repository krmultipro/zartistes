// Paramètres → Compte et sécurité : e-mail, mot de passe, sessions, suppression du compte (RGPD).
import { useState } from 'react'
import { Champ, Message } from '../../commun/Champ.jsx'
import { Lien } from '../../commun/Lien.jsx'
import { naviguer } from '../../navigation.js'
import { useSession } from '../../session.jsx'
import { changerMotDePasse, supprimerMonCompte } from './authentificationApi.js'
import { Parametres } from './Parametres.jsx'
import styles from './authentification.module.css'

export function ParametresCompte() {
  const { utilisateur, deconnecter } = useSession()

  function seDeconnecter() {
    naviguer('/')
    deconnecter('Vous êtes déconnecté.')
  }

  return (
    <Parametres titre="Compte et sécurité">
      <section className={styles.carte} aria-labelledby="titre-email">
        <h2 id="titre-email" className="za-sous-titre">Adresse e-mail</h2>
        <p>
          {utilisateur.email}{' '}
          <span className="za-badge">{utilisateur.emailEstVerifie ? 'Vérifiée' : 'Non vérifiée'}</span>
        </p>
        <p className="za-aide">
          <Lien vers="/parametres/changer-email">Modifier mon adresse e-mail</Lien>
        </p>
      </section>

      <FormulaireMotDePasse />

      <section className={styles.carte} aria-labelledby="titre-sessions">
        <h2 id="titre-sessions" className="za-sous-titre">Sessions</h2>
        <p className="za-aide">
          Changer votre mot de passe déconnecte automatiquement tous vos autres appareils.
        </p>
        <div className="za-actions">
          <button className="za-bouton za-bouton--secondaire" type="button" onClick={seDeconnecter}>
            Me déconnecter de cet appareil
          </button>
        </div>
      </section>

      <SuppressionCompte />
    </Parametres>
  )
}

function FormulaireMotDePasse() {
  const { appeler, setJeton } = useSession()
  const [valeurs, setValeurs] = useState({ ancienMotDePasse: '', nouveauMotDePasse: '', confirmation: '' })
  const [erreurs, setErreurs] = useState({})
  const [message, setMessage] = useState(null)
  const [envoiEnCours, setEnvoiEnCours] = useState(false)

  function modifier(event) {
    setValeurs({ ...valeurs, [event.target.name]: event.target.value })
  }

  async function envoyer(event) {
    event.preventDefault()
    if (envoiEnCours) {
      return
    }
    if (valeurs.nouveauMotDePasse !== valeurs.confirmation) {
      setErreurs({ confirmation: 'Les deux mots de passe ne sont pas identiques.' })
      return
    }
    setEnvoiEnCours(true)
    setErreurs({})
    setMessage(null)
    try {
      const { token } = await changerMotDePasse(appeler, valeurs.ancienMotDePasse, valeurs.nouveauMotDePasse)
      // L'ancien jeton ne marche plus : on garde le nouveau pour rester connecté ici.
      setJeton(token)
      setValeurs({ ancienMotDePasse: '', nouveauMotDePasse: '', confirmation: '' })
      setMessage({ type: 'succes', texte: 'Mot de passe modifié. Vos autres appareils ont été déconnectés.' })
    } catch (err) {
      // 422 (mot de passe actuel faux, nouveau trop faible…) ou 429 (5 essais par 15 minutes).
      setErreurs(err.violations ?? {})
      setMessage({ type: 'erreur', texte: err.message })
    } finally {
      setEnvoiEnCours(false)
    }
  }

  return (
    <form className={styles.carte} onSubmit={envoyer} aria-labelledby="titre-mot-de-passe">
      <h2 id="titre-mot-de-passe" className="za-sous-titre">Mot de passe</h2>
      <Message type={message?.type}>{message?.texte}</Message>
      <Champ
        libelle="Mot de passe actuel"
        type="password"
        name="ancienMotDePasse"
        autoComplete="current-password"
        required
        erreur={erreurs.ancienMotDePasse}
        value={valeurs.ancienMotDePasse}
        onChange={modifier}
      />
      <div className={styles.deuxColonnes}>
        <Champ
          libelle="Nouveau mot de passe"
          type="password"
          name="nouveauMotDePasse"
          autoComplete="new-password"
          required
          minLength={8}
          maxLength={4096}
          aide="12 caractères ou plus, avec majuscules, chiffres et symboles."
          erreur={erreurs.nouveauMotDePasse}
          value={valeurs.nouveauMotDePasse}
          onChange={modifier}
        />
        <Champ
          libelle="Confirmer le nouveau mot de passe"
          type="password"
          name="confirmation"
          autoComplete="new-password"
          required
          erreur={erreurs.confirmation}
          value={valeurs.confirmation}
          onChange={modifier}
        />
      </div>
      <div className="za-actions">
        <button className="za-bouton" type="submit" disabled={envoiEnCours}>
          {envoiEnCours ? 'Modification…' : 'Modifier le mot de passe'}
        </button>
      </div>
    </form>
  )
}

function SuppressionCompte() {
  const { appeler, deconnecter } = useSession()
  const [comprend, setComprend] = useState(false)
  const [motDePasse, setMotDePasse] = useState('')
  const [erreurs, setErreurs] = useState({})
  const [message, setMessage] = useState(null)
  const [envoiEnCours, setEnvoiEnCours] = useState(false)

  async function envoyer(event) {
    event.preventDefault()
    if (envoiEnCours) {
      return
    }
    setEnvoiEnCours(true)
    setErreurs({})
    setMessage(null)
    try {
      await supprimerMonCompte(appeler, motDePasse)
      naviguer('/', { remplacer: true })
      deconnecter('Votre compte a été supprimé. Merci d’avoir utilisé Zartist.')
    } catch (err) {
      setErreurs(err.violations ?? {})
      setMessage(err.message)
      setMotDePasse('')
      setEnvoiEnCours(false)
    }
  }

  return (
    <form className={`${styles.carte} ${styles.danger}`} onSubmit={envoyer} aria-labelledby="titre-suppression">
      <h2 id="titre-suppression" className="za-sous-titre">Supprimer mon compte</h2>
      <p>
        Votre profil et vos données personnelles sont effacés. Les commandes et les messages sont conservés
        au nom de « Compte supprimé ». <strong>Cette action est irréversible.</strong>
      </p>
      <Message>{message}</Message>
      <label className="za-choix">
        <input type="checkbox" required checked={comprend} onChange={(e) => setComprend(e.target.checked)} />
        Je comprends que la suppression est définitive.
      </label>
      <Champ
        libelle="Mot de passe (confirmation)"
        type="password"
        name="motDePasse"
        autoComplete="current-password"
        required
        erreur={erreurs.motDePasse}
        value={motDePasse}
        onChange={(e) => setMotDePasse(e.target.value)}
      />
      <div className="za-actions">
        <button className={`za-bouton ${styles.boutonDanger}`} type="submit" disabled={envoiEnCours || !comprend}>
          {envoiEnCours ? 'Suppression…' : 'Supprimer définitivement mon compte'}
        </button>
      </div>
    </form>
  )
}
