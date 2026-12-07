import { Champ, Message } from '../../commun/Champ.jsx'
import { Lien } from '../../commun/Lien.jsx'
import { afficherPrixBase, euros } from '../prestation/prix.js'
import { usePrestation } from '../prestation/usePrestation.js'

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

  const multiple = champ.type === 'choix_multiple'
  return (
    <Champ {...props} element="select" multiple={multiple} defaultValue={multiple ? [] : ''}>
      {!multiple && <option value="">Choisir une option</option>}
      {champ.options.map(option => <option key={option.code} value={option.code}>{option.libelle}</option>)}
    </Champ>
  )
}

export function FormulaireCommande({ id }) {
  const { prestation, erreur } = usePrestation(id)
  return (
    <>
      <Lien vers={`/prestations/${id}`}>← Retour à la fiche</Lien>
      {erreur && <Message>{erreur}</Message>}
      {!prestation && !erreur && <p role="status">Chargement du formulaire…</p>}
      {prestation && (
        <form className="za-formulaire" aria-labelledby="titre-demande" onSubmit={event => event.preventDefault()}>
          <header>
            <h1 className="za-sous-titre" id="titre-demande">Demande de prestation · {prestation.titre}</h1>
            <p className="za-aide">{afficherPrixBase(prestation.prixBase)}</p>
          </header>
          <Champ libelle="Description de votre demande" name="descriptionDemande" element="textarea" rows={4} required />
          {prestation.champsSupplementaires.map(champ => <ChampPrestation key={champ.id} champ={champ} />)}
          <p className="za-aide">Saisie locale. L’envoi à l’artiste sera disponible à la prochaine étape.</p>
        </form>
      )}
    </>
  )
}
