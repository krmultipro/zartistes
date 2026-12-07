// Champ de formulaire accessible : libellé, aide, compteur et erreur reliés au contrôle
// (aria-describedby), et aria-invalid quand l'API ou le navigateur refuse la valeur.
import { useId } from 'react'
import styles from './commun.module.css'

export function Champ({ libelle, erreur, aide, compteur, element = 'input', children, ...controle }) {
  const id = useId()
  const idAide = aide ? `${id}-aide` : undefined
  const idErreur = erreur ? `${id}-erreur` : undefined
  const decrit = [idAide, idErreur].filter(Boolean).join(' ') || undefined
  const Controle = element

  return (
    <label className="za-champ">
      <span>
        {libelle}
        {controle.required ? <span className={styles.obligatoire}> (obligatoire)</span> : null}
      </span>
      <Controle
        className="za-controle"
        aria-invalid={erreur ? 'true' : undefined}
        aria-describedby={decrit}
        {...controle}
      >
        {children}
      </Controle>
      {aide ? (
        <span id={idAide} className={styles.aide}>
          {aide}
        </span>
      ) : null}
      {compteur !== undefined && controle.maxLength ? (
        <span className={styles.aide}>
          {compteur} / {controle.maxLength} caractères
        </span>
      ) : null}
      {erreur ? (
        <span id={idErreur} className="za-erreur" role="alert">
          {erreur}
        </span>
      ) : null}
    </label>
  )
}

/** Message d'erreur ou de succès en haut d'un formulaire, annoncé aux lecteurs d'écran. */
export function Message({ type = 'erreur', children }) {
  if (!children) {
    return null
  }
  return (
    <p className={type === 'succes' ? styles.succes : styles.alerte} role={type === 'succes' ? 'status' : 'alert'}>
      {children}
    </p>
  )
}
