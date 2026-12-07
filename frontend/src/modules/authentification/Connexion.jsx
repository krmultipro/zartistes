// Page « Connexion » (maquette : visuel à gauche, formulaire à droite).
import { useEffect, useState } from 'react'
import { Champ, Message } from '../../commun/Champ.jsx'
import { Lien } from '../../commun/Lien.jsx'
import { naviguer, retourSur, useAdresse } from '../../navigation.js'
import { useSession } from '../../session.jsx'
import { seConnecter } from './authentificationApi.js'
import styles from './authentification.module.css'

export function Connexion() {
  const { ouvrirSession, utilisateur } = useSession()
  const { recherche } = useAdresse()
  // Page où revenir après la connexion. retourSur() n'accepte qu'un chemin interne (redirection ouverte).
  const retour = retourSur(new URLSearchParams(recherche).get('retour'))

  const [email, setEmail] = useState('')
  const [motDePasse, setMotDePasse] = useState('')
  const [erreur, setErreur] = useState(null)
  const [envoiEnCours, setEnvoiEnCours] = useState(false)
  const [bloque, setBloque] = useState(false)

  // Après « Plusieurs tentatives… » (5 échecs par minute côté serveur), on bloque le bouton 60 s.
  useEffect(() => {
    if (!bloque) {
      return undefined
    }
    const minuteur = setTimeout(() => setBloque(false), 60_000)
    return () => clearTimeout(minuteur)
  }, [bloque])

  async function envoyer(event) {
    event.preventDefault()
    if (envoiEnCours) {
      return
    }
    setEnvoiEnCours(true)
    setErreur(null)
    try {
      const { token } = await seConnecter(email.trim(), motDePasse)
      await ouvrirSession(token)
      naviguer(retour, { remplacer: true })
    } catch (err) {
      // Le message de l'API est affiché tel quel : « Identifiants invalides. », compte suspendu
      // avec la date de fin et le motif, trop de tentatives… Il ne dit jamais si l'email existe.
      setErreur(err.message)
      setMotDePasse('')
      if (/tentatives/i.test(err.message)) {
        setBloque(true)
      }
    } finally {
      setEnvoiEnCours(false)
    }
  }

  if (utilisateur) {
    return (
      <section className={styles.dejaConnecte}>
        <h1 className="za-titre">Vous êtes déjà connecté</h1>
        <Lien className="za-bouton" vers={retour}>Continuer</Lien>
      </section>
    )
  }

  return (
    <div className="za-auth">
      <div className={styles.visuel}>
        <p className={styles.accroche}>Bienvenue !</p>
      </div>
      <form onSubmit={envoyer} className={styles.formulaire}>
        <div>
          <h1 className="za-titre">Connexion</h1>
          <p className="za-aide">Heureux de vous revoir sur Zartist.</p>
        </div>
        <Message>{erreur}</Message>
        <Champ
          libelle="Adresse e-mail"
          type="email"
          name="email"
          autoComplete="email"
          required
          maxLength={180}
          value={email}
          onChange={(e) => setEmail(e.target.value)}
        />
        <Champ
          libelle="Mot de passe"
          type="password"
          name="motDePasse"
          autoComplete="current-password"
          required
          value={motDePasse}
          onChange={(e) => setMotDePasse(e.target.value)}
        />
        <Lien vers="/mot-de-passe-oublie" className={styles.lienDiscret}>Mot de passe oublié ?</Lien>
        <button className="za-bouton" type="submit" disabled={envoiEnCours || bloque}>
          {envoiEnCours ? 'Connexion…' : bloque ? 'Patientez une minute…' : 'Se connecter'}
        </button>
        <p className="za-aide">
          Pas encore de compte ? <Lien vers={`/inscription?retour=${encodeURIComponent(retour)}`}>Créer un compte</Lien>
        </p>
      </form>
    </div>
  )
}
