import { useState } from 'react'
import { Message } from '../../commun/Champ.jsx'
import { Lien } from '../../commun/Lien.jsx'
import { lienHttps } from '../../commun/outils.js'
import { usePrestation } from './usePrestation.js'
import { afficherPrixBase, euros } from './prix.js'
import styles from './fiche.module.css'

const types = { texte: 'Réponse libre', choix_unique: 'Un seul choix', choix_multiple: 'Plusieurs choix possibles' }

function OptionPrestation({ champ }) {
  return (
    <li>
      <h3>{champ.categorie}</h3>
      <p className="za-aide">{types[champ.type]} · {champ.estObligatoire ? 'Obligatoire' : 'Facultatif'}</p>
      {champ.description && <p>{champ.description}</p>}
      {champ.options.length > 0 && <ul>{champ.options.map(option => <li key={option.code}>{option.libelle}</li>)}</ul>}
      {Number(champ.prixSupplementaire) > 0 && <p>Supplément de {euros.format(champ.prixSupplementaire)}</p>}
    </li>
  )
}

export function FichePrestation({ id }) {
  const { prestation, erreur } = usePrestation(id)
  const [conditionsAcceptees, setConditionsAcceptees] = useState(false)
  const image = prestation?.liensImage?.map(lienHttps).find(Boolean)
  const places = prestation?.placesDisponible
  return (
    <>
      <Lien vers="/explorer">← Retour aux prestations</Lien>
      {erreur && <Message>{erreur}</Message>}
      {!prestation && !erreur && <p role="status">Chargement de la prestation…</p>}
      {prestation && (
        <article className={styles.fiche}>
          <header>
            {prestation.domaine && <span className="za-badge">{prestation.domaine}</span>}
            <h1 className="za-titre">{prestation.titre}</h1>
            <strong>{afficherPrixBase(prestation.prixBase)}</strong>
            {places > 0 && <span>{places === 1 ? '1 place disponible' : `${places} places disponibles`}</span>}
            {places === 0 && <span className="za-badge">Prestation complète</span>}
          </header>
          <div className="za-colonnes">
            <section className="za-panneau">
              {image && <img className={styles.image} src={image} alt="" />}
              <h2 className="za-sous-titre">Description</h2>
              <p>{prestation.description}</p>
              <h2 className="za-sous-titre">Conditions de la prestation</h2>
              <p>{prestation.conditions}</p>
              {places !== 0 && (
                <div className={styles.demande}>
                  <label className="za-choix">
                    <input type="checkbox" checked={conditionsAcceptees}
                      onChange={event => setConditionsAcceptees(event.target.checked)} />
                    J’accepte les conditions de la prestation
                  </label>
                  {conditionsAcceptees ? (
                    <Lien className="za-bouton" vers={`/prestations/${prestation.id}/demande`}>Faire une demande</Lien>
                  ) : (
                    <button className="za-bouton" type="button" disabled>Faire une demande</button>
                  )}
                </div>
              )}
            </section>
            <section className="za-panneau">
              <h2 className="za-sous-titre">Options de la prestation</h2>
              {prestation.champsSupplementaires.length ? (
                <ul className={styles.options}>
                  {prestation.champsSupplementaires.map(champ => <OptionPrestation key={champ.id} champ={champ} />)}
                </ul>
              ) : <p>Aucune option supplémentaire.</p>}
            </section>
          </div>
        </article>
      )}
    </>
  )
}
