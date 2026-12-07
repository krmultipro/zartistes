// Page « Créer un compte ». Les règles reprennent InscriptionDto (le serveur reste la référence).
import { useState } from 'react'
import { Champ, Message } from '../../commun/Champ.jsx'
import { Lien } from '../../commun/Lien.jsx'
import { naviguer, retourSur, useAdresse } from '../../navigation.js'
import { useSession } from '../../session.jsx'
import { seConnecter, sInscrire } from './authentificationApi.js'
import styles from './authentification.module.css'

const VIDE = { identifiant: '', pseudo: '', email: '', motDePasse: '', confirmation: '' }

export function Inscription() {
  const { ouvrirSession, annoncer, utilisateur } = useSession()
  const { recherche } = useAdresse()
  const retour = retourSur(new URLSearchParams(recherche).get('retour'))

  const [valeurs, setValeurs] = useState(VIDE)
  const [conditions, setConditions] = useState(false)
  const [erreurs, setErreurs] = useState({})
  const [erreurGenerale, setErreurGenerale] = useState(null)
  const [envoiEnCours, setEnvoiEnCours] = useState(false)

  function modifier(event) {
    setValeurs({ ...valeurs, [event.target.name]: event.target.value })
  }

  async function envoyer(event) {
    event.preventDefault()
    if (envoiEnCours) {
      return
    }
    // La confirmation ne sert qu'à éviter une faute de frappe : elle n'est pas envoyée à l'API.
    if (valeurs.motDePasse !== valeurs.confirmation) {
      setErreurs({ confirmation: 'Les deux mots de passe ne sont pas identiques.' })
      return
    }
    setEnvoiEnCours(true)
    setErreurs({})
    setErreurGenerale(null)
    try {
      const donnees = {
        email: valeurs.email.trim(),
        motDePasse: valeurs.motDePasse,
        identifiant: valeurs.identifiant.trim(),
        pseudo: valeurs.pseudo.trim() || null,
      }
      await sInscrire(donnees)
      // Compte créé : connexion automatique avec les mêmes identifiants.
      const { token } = await seConnecter(donnees.email, donnees.motDePasse)
      await ouvrirSession(token)
      annoncer('Bienvenue sur Zartist ! Votre compte est créé.')
      naviguer(retour, { remplacer: true })
    } catch (err) {
      // 422 : une erreur sous chaque champ (doublon d'email ou d'identifiant compris).
      setErreurs(err.violations ?? {})
      setErreurGenerale(err.violations?.[''] ?? err.message)
    } finally {
      setEnvoiEnCours(false)
    }
  }

  if (utilisateur) {
    return (
      <section className={styles.dejaConnecte}>
        <h1 className="za-titre">Vous avez déjà un compte</h1>
        <Lien className="za-bouton" vers="/">Retour à l’accueil</Lien>
      </section>
    )
  }

  return (
    <div className="za-auth">
      <div className={styles.visuel}>
        <p className={styles.accroche}>Votre prochaine idée commence ici.</p>
      </div>
      <form onSubmit={envoyer} className={styles.formulaire}>
        <div>
          <h1 className="za-titre">Créer un compte</h1>
          <p className="za-aide">Commandez une création ou proposez vos services.</p>
        </div>
        <Message>{erreurGenerale}</Message>
        <Champ
          libelle="Identifiant"
          name="identifiant"
          autoComplete="username"
          required
          minLength={3}
          maxLength={50}
          // Même règle que le serveur : lettres, chiffres, _ . -
          pattern="[a-zA-Z0-9_.\-]+"
          aide="3 à 50 caractères : lettres, chiffres, « _ », « . » et « - ». Il apparaît dans l’adresse de votre profil."
          erreur={erreurs.identifiant}
          value={valeurs.identifiant}
          onChange={modifier}
        />
        <Champ
          libelle="Pseudo"
          name="pseudo"
          autoComplete="nickname"
          maxLength={50}
          aide="Facultatif : le nom affiché sur votre profil."
          erreur={erreurs.pseudo}
          value={valeurs.pseudo}
          onChange={modifier}
        />
        <Champ
          libelle="Adresse e-mail"
          type="email"
          name="email"
          autoComplete="email"
          required
          maxLength={180}
          erreur={erreurs.email}
          value={valeurs.email}
          onChange={modifier}
        />
        <Champ
          libelle="Mot de passe"
          type="password"
          name="motDePasse"
          autoComplete="new-password"
          required
          minLength={8}
          maxLength={4096}
          aide="12 caractères ou plus, en mélangeant minuscules, majuscules, chiffres et symboles."
          erreur={erreurs.motDePasse}
          value={valeurs.motDePasse}
          onChange={modifier}
        />
        <Champ
          libelle="Confirmer le mot de passe"
          type="password"
          name="confirmation"
          autoComplete="new-password"
          required
          erreur={erreurs.confirmation}
          value={valeurs.confirmation}
          onChange={modifier}
        />
        <label className="za-choix">
          <input type="checkbox" required checked={conditions} onChange={(e) => setConditions(e.target.checked)} />
          <span>
            J’accepte les <Lien vers="/conditions-generales">conditions générales</Lien> et la{' '}
            <Lien vers="/confidentialite">politique de confidentialité</Lien>.
          </span>
        </label>
        <button className="za-bouton" type="submit" disabled={envoiEnCours}>
          {envoiEnCours ? 'Création…' : 'Créer mon compte'}
        </button>
        <p className="za-aide">
          Déjà inscrit ? <Lien vers={`/connexion?retour=${encodeURIComponent(retour)}`}>Se connecter</Lien>
        </p>
      </form>
    </div>
  )
}
