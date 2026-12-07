import { useRef, useState } from 'react'
import { Champ, Message } from '../../commun/Champ.jsx'
import { Lien } from '../../commun/Lien.jsx'
import { useSession } from '../../session.jsx'
import { publierPrestation } from './prestationApi.js'

export function PublierPrestation() {
  const { appeler } = useSession()
  const verrou = useRef(false)
  const [enCours, setEnCours] = useState(false)
  const [erreur, setErreur] = useState(null)
  const [prestation, setPrestation] = useState(null)

  async function publier(event) {
    event.preventDefault()
    if (verrou.current) return
    const saisie = new FormData(event.currentTarget)
    verrou.current = true
    setEnCours(true)
    setErreur(null)
    try {
      const fiche = await publierPrestation(appeler, {
        titre: saisie.get('titre').trim(),
        description: saisie.get('description').trim(),
        conditions: saisie.get('conditions').trim(),
        prixBase: saisie.get('prixBase').trim().replace(',', '.') || null,
        estActif: true,
      })
      setPrestation(fiche)
    } catch (e) {
      setErreur(e)
      verrou.current = false
    } finally {
      setEnCours(false)
    }
  }

  return (
    <section>
      <Lien vers="/espace-artiste">← Tableau de bord artiste</Lien>
      {prestation ? (
        <>
          <h1 className="za-titre">Prestation publiée</h1>
          <Message type="succes">« {prestation.titre} » est disponible dans le catalogue.</Message>
          <Lien className="za-bouton" vers={`/prestations/${prestation.id}`}>Voir la fiche publiée</Lien>
        </>
      ) : (
        <form className="za-formulaire" onSubmit={publier}>
          <h1 className="za-titre">Créer une prestation</h1>
          <Message>{erreur?.message}</Message>
          <Champ name="titre" libelle="Titre" maxLength={255} required erreur={erreur?.violations?.titre} />
          <Champ name="description" libelle="Description" element="textarea" required erreur={erreur?.violations?.description} />
          <Champ name="conditions" libelle="Conditions de la prestation" element="textarea" required erreur={erreur?.violations?.conditions} />
          <Champ name="prixBase" libelle="Prix de base (€)" inputMode="decimal" pattern="[0-9]{1,8}([.,][0-9]{1,2})?"
            aide="Laisser vide pour une prestation sur devis." erreur={erreur?.violations?.prixBase} />
          <button type="submit" className="za-bouton" disabled={enCours}>{enCours ? 'Publication en cours…' : 'Publier'}</button>
        </form>
      )}
    </section>
  )
}
