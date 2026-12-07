// Espace admin : liste des candidatures (GET /api/demandes-acces), filtrée par statut, 30 par page.
// Page réservée à ROLE_ADMIN dans App.jsx ; l'API vérifie aussi le rôle (403 sinon).
import { useEffect, useState } from 'react'
import { Message } from '../../commun/Champ.jsx'
import { formaterDate, nomAffiche } from '../../commun/outils.js'
import { Lien } from '../../commun/Lien.jsx'
import { naviguer, useAdresse } from '../../navigation.js'
import { useSession } from '../../session.jsx'
import { listerDemandes } from './demandeAccesApi.js'
import { StatutDemande } from './StatutDemande.jsx'
import styles from './accesArtiste.module.css'

const PAR_PAGE = 30
const FILTRES = [
  { valeur: 'EN_ATTENTE', texte: 'En attente' },
  { valeur: 'ACCEPTEE', texte: 'Acceptées' },
  { valeur: 'REFUSEE', texte: 'Refusées' },
  { valeur: '', texte: 'Toutes' },
]

export function AdminCandidatures() {
  const { appeler } = useSession()
  const { recherche } = useAdresse()
  // Le filtre et la page sont dans l'adresse : on peut partager le lien ou revenir en arrière.
  const parametres = new URLSearchParams(recherche)
  const statut = FILTRES.some((f) => f.valeur === parametres.get('statut')) ? parametres.get('statut') : 'EN_ATTENTE'
  const page = Math.max(1, Number.parseInt(parametres.get('page') ?? '1', 10) || 1)

  // Le résultat garde la recherche qui l'a produit : s'il ne correspond plus au filtre affiché,
  // c'est que le nouveau chargement est en cours (pas besoin de remettre l'état à zéro).
  const recherchee = `${statut}|${page}`
  const [resultat, setResultat] = useState({ recherche: null })
  const demandes = resultat.recherche === recherchee ? resultat.demandes : null
  const erreur = resultat.recherche === recherchee ? resultat.erreur : null

  useEffect(() => {
    let actif = true
    listerDemandes(appeler, { statut, page })
      .then((liste) => actif && setResultat({ recherche: `${statut}|${page}`, demandes: liste }))
      .catch((err) => actif && setResultat({ recherche: `${statut}|${page}`, erreur: err.message }))
    return () => {
      actif = false
    }
  }, [appeler, statut, page])

  function adresse(nouveauStatut, nouvellePage) {
    return `/admin/candidatures?statut=${encodeURIComponent(nouveauStatut)}&page=${nouvellePage}`
  }

  return (
    <>
      <h1 className="za-titre">Candidatures artistes</h1>
      <p className="za-aide">Les plus anciennes d’abord.</p>

      <div className={styles.filtres}>
        <label className="za-champ">
          Statut
          <select className="za-controle" value={statut} onChange={(e) => naviguer(adresse(e.target.value, 1))}>
            {FILTRES.map((filtre) => (
              <option key={filtre.valeur} value={filtre.valeur}>{filtre.texte}</option>
            ))}
          </select>
        </label>
      </div>

      <Message>{erreur}</Message>
      {!demandes && !erreur ? <p className="za-aide">Chargement…</p> : null}
      {demandes?.length === 0 ? <p className="za-aide">Aucune candidature pour ce filtre.</p> : null}

      {demandes?.length ? (
        <table className={styles.tableau}>
          <thead>
            <tr>
              <th scope="col">Envoyée le</th>
              <th scope="col">Candidat</th>
              <th scope="col">Présentation</th>
              <th scope="col">Statut</th>
              <th scope="col"><span className={styles.masque}>Action</span></th>
            </tr>
          </thead>
          <tbody>
            {demandes.map((demande) => (
              <tr key={demande.id}>
                <td>{formaterDate(demande.dateDemande, { avecHeure: false })}</td>
                <td>
                  <strong>{nomAffiche(demande.utilisateur)}</strong>
                  <div className="za-aide">{demande.utilisateur?.email}</div>
                </td>
                <td>{demande.message.length > 90 ? `${demande.message.slice(0, 90)}…` : demande.message}</td>
                <td><StatutDemande statut={demande.statut} /></td>
                <td>
                  <Lien vers={`/admin/candidatures/${demande.id}`}>
                    {demande.statut === 'EN_ATTENTE' ? 'Examiner' : 'Voir'}
                  </Lien>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      ) : null}

      <nav className="za-actions" aria-label="Pages">
        {page > 1 ? <Lien className="za-bouton za-bouton--secondaire" vers={adresse(statut, page - 1)}>Page précédente</Lien> : null}
        {demandes?.length === PAR_PAGE ? <Lien className="za-bouton za-bouton--secondaire" vers={adresse(statut, page + 1)}>Page suivante</Lien> : null}
      </nav>
    </>
  )
}
