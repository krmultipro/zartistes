import { useRef, useState } from 'react'
import { Champ, Message } from '../../commun/Champ.jsx'
import { Lien } from '../../commun/Lien.jsx'
import { useSession } from '../../session.jsx'
import { afficherPrixBase, euros } from '../prestation/prix.js'
import { usePrestation } from '../prestation/usePrestation.js'
import { creerCommande } from './commandeApi.js'

function ChoixMultiple({ champ, name, aide }) {
  function valider(groupe) {
    if (!groupe) return
    const sansReponse = champ.estObligatoire && !groupe.querySelector('input:checked')
    groupe.elements[0]?.setCustomValidity(sansReponse ? 'Cochez au moins une réponse.' : '')
  }

  return (
    <fieldset className="za-champ" ref={valider} onChange={event => valider(event.currentTarget)}>
      <legend>{champ.categorie}{champ.estObligatoire && ' (au moins une réponse obligatoire)'}</legend>
      {aide && <p className="za-aide">{aide}</p>}
      {champ.options.map(option => (
        <label key={option.code} className="za-choix">
          <input type="checkbox" name={name} value={option.code} />
          {option.libelle}
        </label>
      ))}
    </fieldset>
  )
}

function ChampPrestation({ champ }) {
  const aide = [champ.description]
  if (Number(champ.prixSupplementaire) > 0) {
    aide.push(`Supplément de ${euros.format(champ.prixSupplementaire)}`)
  }
  const props = {
    libelle: champ.categorie,
    name: `reponsesForm[${champ.id}]`,
    required: champ.estObligatoire,
    aide: aide.filter(Boolean).join(' · '),
  }
  if (champ.type === 'texte') {
    return <Champ {...props} element="textarea" rows={2} />
  }

  if (champ.type === 'choix_multiple') {
    return <ChoixMultiple champ={champ} name={props.name} aide={props.aide} />
  }

  return (
    <Champ {...props} element="select" defaultValue="">
      <option value="">Choisir une option</option>
      {champ.options.map(option => <option key={option.code} value={option.code}>{option.libelle}</option>)}
    </Champ>
  )
}

export function FormulaireCommande({ id }) {
  const { prestation, erreur } = usePrestation(id)
  const { appeler } = useSession()
  const verrouEnvoi = useRef(false)
  const [envoiEnCours, setEnvoiEnCours] = useState(false)
  const [erreurEnvoi, setErreurEnvoi] = useState(null)
  const [numero, setNumero] = useState(null)

  async function envoyer(event) {
    event.preventDefault()
    if (verrouEnvoi.current) return
    verrouEnvoi.current = true
    setEnvoiEnCours(true)
    setErreurEnvoi(null)
    try {
      const commande = await creerCommande(appeler, prestation, new FormData(event.currentTarget))
      setNumero(commande.id)
    } catch (e) {
      setErreurEnvoi(e)
      verrouEnvoi.current = false
    } finally {
      setEnvoiEnCours(false)
    }
  }

  return (
    <>
      <Lien vers={`/prestations/${id}`}>← Retour à la fiche</Lien>
      {erreur && <Message>{erreur}</Message>}
      {!prestation && !erreur && <p role="status">Chargement du formulaire…</p>}
      {numero !== null && (
        <>
          <Message type="succes">Commande n°{numero} créée pour « {prestation.titre} ».</Message>
          <Lien className="za-bouton" vers="/commandes">Voir mes commandes</Lien>
        </>
      )}
      {prestation && numero === null && (
        <form className="za-formulaire" aria-labelledby="titre-demande" onSubmit={envoyer}>
          <header>
            <h1 className="za-sous-titre" id="titre-demande">Demande de prestation · {prestation.titre}</h1>
            <p className="za-aide">{afficherPrixBase(prestation.prixBase)}</p>
          </header>
          {erreurEnvoi && <Message>{erreurEnvoi.violations?.[''] || erreurEnvoi.message}</Message>}
          <Champ libelle="Description de votre demande" name="descriptionDemande" element="textarea" rows={4}
            erreur={erreurEnvoi?.violations?.descriptionDemande} required />
          {prestation.champsSupplementaires.map(champ => <ChampPrestation key={champ.id} champ={champ} />)}
          <button type="submit" className="za-bouton" disabled={envoiEnCours}>
            {envoiEnCours ? 'Envoi en cours…' : 'Envoyer'}
          </button>
        </form>
      )}
    </>
  )
}
