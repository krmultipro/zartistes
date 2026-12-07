import { useEffect, useRef, useState } from 'react'
import { Champ, Message } from '../../commun/Champ.jsx'
import { Lien } from '../../commun/Lien.jsx'
import { useSession } from '../../session.jsx'
import { lireProfilArtistePublic } from '../authentification/authentificationApi.js'
import { afficherPrixBase, euros } from '../prestation/prix.js'
import { usePrestation } from '../prestation/usePrestation.js'
import { creerCommande } from './commandeApi.js'
import styles from './formulaireCommande.module.css'

function ReferencesVisuelles() {
  return (
    <fieldset className={styles.references} disabled>
      <legend>Références et fichiers</legend>
      <button type="button">
        <svg viewBox="0 0 24 24" aria-hidden="true">
          <path d="M12 16V3m-5 5 5-5 5 5M3 16v4a1 1 0 0 0 1 1h16a1 1 0 0 0 1-1v-4" />
        </svg>
        Importer un fichier
      </button>
      <button type="button">
        <svg viewBox="0 0 24 24" aria-hidden="true">
          <path d="m10 13 4-4m-5 2-3 3a3.5 3.5 0 0 0 5 5l3-3m-4-8 3-3a3.5 3.5 0 0 1 5 5l-3 3" />
        </svg>
        Ajouter un lien
      </button>
    </fieldset>
  )
}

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
  const { appeler, utilisateur } = useSession()
  const sansCompte = !utilisateur
  const connexion = `/connexion?retour=${encodeURIComponent(`/prestations/${id}/demande`)}`
  const [profil, setProfil] = useState(null)
  const artisteId = prestation?.artiste?.id
  const complet = prestation?.placesDisponible === 0
  useEffect(() => {
    if (!sansCompte || !artisteId || complet) return
    let actif = true
    lireProfilArtistePublic(artisteId)
      .then(artiste => { if (actif) setProfil({ accepte: artiste.accepteCommandeExterne }) })
      .catch(e => { if (actif) setProfil(e.statut === 404 ? { accepte: false } : { erreur: e.message }) })
    return () => { actif = false }
  }, [sansCompte, artisteId, complet])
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
      const commande = await creerCommande(appeler, prestation, new FormData(event.currentTarget), sansCompte)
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
      {(!prestation || (sansCompte && !complet && !profil)) && !erreur && <p role="status">Chargement du formulaire…</p>}
      {numero !== null && (
        <>
          <Message type="succes">{sansCompte
            ? `Demande n°${numero} envoyée. L’artiste pourra vous répondre par e-mail.`
            : `Commande n°${numero} créée pour « ${prestation.titre} ».`}</Message>
          {sansCompte
            ? <Lien className="za-bouton" vers="/explorer">Explorer les services</Lien>
            : <Lien className="za-bouton" vers="/commandes">Voir mes commandes</Lien>}
        </>
      )}
      {complet && numero === null && <p>Cette prestation est complète.</p>}
      {sansCompte && !complet && profil?.erreur && <Message>{profil.erreur}</Message>}
      {sansCompte && !complet && profil?.accepte === false && (
        <section>
          <p>Cet artiste réserve les demandes aux personnes ayant un compte.</p>
          <Lien className="za-bouton" vers={connexion}>Inscription / Connexion</Lien>
        </section>
      )}
      {prestation && !complet && (!sansCompte || profil?.accepte) && numero === null && (
        <form className="za-formulaire" aria-labelledby="titre-demande" onSubmit={envoyer}>
          <header>
            <h1 className="za-sous-titre" id="titre-demande">Demande de prestation · {prestation.titre}</h1>
            <p className="za-aide">{afficherPrixBase(prestation.prixBase)}</p>
          </header>
          {erreurEnvoi && <Message>{erreurEnvoi.violations?.[''] || erreurEnvoi.message}</Message>}
          {sansCompte && (
            <>
              <Champ libelle="Nom (facultatif)" name="nomClientExterne" autoComplete="name" maxLength={180}
                erreur={erreurEnvoi?.violations?.nomClientExterne} />
              <Champ libelle="E-mail de contact" name="emailClientExterne" type="email" autoComplete="email" maxLength={180}
                erreur={erreurEnvoi?.violations?.emailClientExterne} required />
            </>
          )}
          <Champ libelle="Description de votre demande" name="descriptionDemande" element="textarea" rows={4}
            erreur={erreurEnvoi?.violations?.descriptionDemande} required />
          <ReferencesVisuelles />
          {prestation.champsSupplementaires.map(champ => <ChampPrestation key={champ.id} champ={champ} />)}
          {sansCompte && <p className="za-aide">L’artiste pourra vous répondre par e-mail. Les échanges et le paiement se poursuivent hors de Zartist.</p>}
          <div className="za-actions">
            {sansCompte && <Lien className="za-bouton za-bouton--secondaire" vers={connexion}>Inscription / Connexion</Lien>}
            <button type="submit" className="za-bouton" disabled={envoiEnCours}>
              {envoiEnCours ? 'Envoi en cours…' : (sansCompte ? 'Envoyer sans compte' : 'Envoyer')}
            </button>
          </div>
        </form>
      )}
    </>
  )
}
