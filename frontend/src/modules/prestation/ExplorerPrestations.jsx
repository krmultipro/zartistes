import { useEffect, useState } from 'react'
import { Lien } from '../../commun/Lien.jsx'
import { Message } from '../../commun/Champ.jsx'
import { lienHttps } from '../../commun/outils.js'
import { useAdresse } from '../../navigation.js'
import { listerPrestations } from './prestationApi.js'
import { afficherPrixBase } from './prix.js'
import styles from './explorer.module.css'

function CartePrestation({ prestation }) {
  const { titre, pseudoArtiste, domaine, description, prixBase, liensImage } = prestation
  const image = liensImage?.map(lienHttps).find(Boolean)
  return (
    <li className={styles.carte}>
      {image && <img className={styles.image} src={image} alt="" loading="lazy" />}
      <article className={styles.contenu}>
        {domaine && <span className="za-badge">{domaine}</span>}
        <h2 className="za-sous-titre">{titre}</h2>
        {pseudoArtiste && <p className="za-aide"><mark className={styles.signature}>Par {pseudoArtiste}</mark></p>}
        <p>{description}</p>
        <strong>{afficherPrixBase(prixBase)}</strong>
        <Lien className={styles.lienFiche} vers={`/prestations/${prestation.id}`} aria-label={`Voir la prestation « ${titre} »`}>
          Voir la prestation
        </Lien>
      </article>
    </li>
  )
}

export function ExplorerPrestations() {
  const { recherche } = useAdresse()
  const numero = Number(new URLSearchParams(recherche).get('page'))
  const page = Number.isSafeInteger(numero) && numero > 0 ? numero : 1
  const [resultat, setResultat] = useState(null)

  useEffect(() => {
    let actif = true
    listerPrestations(page)
      .then(catalogue => actif && setResultat({ page, catalogue }))
      .catch(erreur => actif && setResultat({ page, erreur: erreur.message }))
    return () => { actif = false }
  }, [page])

  const courant = resultat?.page === page ? resultat : null
  const catalogue = courant?.catalogue
  return (
    <section>
      <h1 className="za-titre">Explorer les services</h1>
      {!courant && <p role="status">Chargement des prestations…</p>}
      <Message>{courant?.erreur}</Message>
      {catalogue && (
        catalogue.member.length ? (
          <ul className={styles.grille}>
            {catalogue.member.map(prestation => <CartePrestation key={prestation.id} prestation={prestation} />)}
          </ul>
        ) : <p>Aucune prestation sur cette page.</p>
      )}
      {(page > 1 || catalogue?.view?.next) && (
        <nav className="za-actions" aria-label="Pages des prestations">
          {page > 1 && <Lien vers={`/explorer?page=${page - 1}`}>Page précédente</Lien>}
          {catalogue?.view?.next && <Lien vers={`/explorer?page=${page + 1}`}>Page suivante</Lien>}
        </nav>
      )}
    </section>
  )
}
