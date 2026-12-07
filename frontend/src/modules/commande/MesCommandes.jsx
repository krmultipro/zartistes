import { useEffect, useState } from 'react'
import { Message } from '../../commun/Champ.jsx'
import { Lien } from '../../commun/Lien.jsx'
import { formaterDate } from '../../commun/outils.js'
import { euros } from '../prestation/prix.js'
import { useAdresse } from '../../navigation.js'
import { useSession } from '../../session.jsx'
import { listerMesCommandes } from './commandeApi.js'
import styles from './mesCommandes.module.css'

const STATUTS = {
  DEMANDE: 'Demande envoyée',
  PROPOSITION: 'Proposition reçue',
  EN_FIL_ATTENTE: 'En file d’attente',
  EN_COURS: 'En cours',
  EXPIREE: 'Expirée',
  ANNULEE: 'Annulée',
  TERMINEE: 'Terminée',
}

const STATUTS_ARTISTE = { ...STATUTS, DEMANDE: 'Demande reçue', PROPOSITION: 'Proposition envoyée' }

function ReponsesClient({ commande }) {
  const questions = [...(commande.reponsesObligatoires ?? []), ...(commande.reponsesFacultatives ?? [])]
  if (!questions.length) return null

  return (
    <dl className={styles.reponses}>
      {questions.map(({ question, reponses }, index) => (
        <div key={index}>
          <dt>{question}</dt>
          <dd>{reponses.join(' · ')}</dd>
        </div>
      ))}
    </dl>
  )
}

export function MesCommandes({ artiste = false }) {
  const { appeler } = useSession()
  const { recherche } = useAdresse()
  const numero = Number(new URLSearchParams(recherche).get('page'))
  const page = Number.isSafeInteger(numero) && numero > 0 ? numero : 1
  const [resultat, setResultat] = useState(null)
  const chemin = artiste ? '/commandes-en-cours' : '/commandes'
  const statuts = artiste ? STATUTS_ARTISTE : STATUTS
  const messageVide = artiste ? 'Aucune commande en cours sur vos prestations.' : 'Vous n’avez pas encore passé de commande.'

  useEffect(() => {
    let actif = true
    listerMesCommandes(appeler, page, artiste)
      .then(liste => actif && setResultat({ page, liste }))
      .catch(erreur => actif && setResultat({ page, erreur: erreur.message }))
    return () => { actif = false }
  }, [appeler, page, artiste])

  const courant = resultat?.page === page ? resultat : null
  const liste = courant?.liste
  return (
    <section>
      {artiste && <Lien vers="/espace-artiste">← Tableau de bord artiste</Lien>}
      <h1 className="za-titre">{artiste ? 'Demandes en cours' : 'Mes commandes'}</h1>
      {!courant && <p role="status">Chargement des commandes…</p>}
      <Message>{courant?.erreur}</Message>
      {liste && (liste.member.length ? (
        <ol className={styles.liste}>
          {liste.member.map(commande => (
            <li key={commande.id} className="za-panneau">
              <div className="za-actions">
                <h2 className="za-sous-titre">Commande n°{commande.id}</h2>
                <span className="za-badge">{commande.estExterne ? 'Demande externe' : (statuts[commande.statut] ?? commande.statut ?? 'Statut indisponible')}</span>
              </div>
              {artiste && <p><strong>{commande.titrePrestation}</strong></p>}
              {artiste && commande.estExterne && commande.emailClientExterne && (
                <p>
                  Contacter {commande.nomClientExterne || 'le visiteur'} par e-mail :{' '}
                  <a href={`mailto:${encodeURIComponent(commande.emailClientExterne).replace('%40', '@')}`}>{commande.emailClientExterne}</a>
                </p>
              )}
              {commande.descriptionDemande && <p>{commande.descriptionDemande}</p>}
              {artiste && <ReponsesClient commande={commande} />}
              <p>
                <strong>{commande.prixPropose != null ? 'Total proposé' : 'Total indicatif'} : </strong>
                {commande.prixPropose != null || commande.prixIndicatif != null
                  ? euros.format(commande.prixPropose ?? commande.prixIndicatif)
                  : 'Sur devis'}
              </p>
              {artiste && !commande.estExterne && commande.statut === 'DEMANDE' && (
                <div className="za-actions">
                  <button type="button" className="za-bouton" disabled>Accepter</button>
                  <button type="button" className="za-bouton za-bouton--secondaire" disabled>Refuser</button>
                </div>
              )}
              <time className="za-aide" dateTime={commande.dateDemande}>{formaterDate(commande.dateDemande)}</time>
            </li>
          ))}
        </ol>
      ) : (
        <div>
          <p>{page === 1 ? messageVide : 'Aucune commande sur cette page.'}</p>
          {page === 1 && !artiste && <Lien vers="/explorer">Explorer les services</Lien>}
        </div>
      ))}
      {(page > 1 || liste?.view?.next) && (
        <nav className="za-actions" aria-label="Pages des commandes">
          {page > 1 && <Lien vers={`${chemin}?page=${page - 1}`}>Page précédente</Lien>}
          {liste?.view?.next && <Lien vers={`${chemin}?page=${page + 1}`}>Page suivante</Lien>}
        </nav>
      )}
    </section>
  )
}
