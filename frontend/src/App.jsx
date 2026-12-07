// Assemblage des écrans : bandeau, annonce, page correspondant à l'adresse, pied de page.
// Chaque route associe un motif d'adresse à une page. Les pages réservées passent par <PageProtegee>.
import { useEffect } from 'react'
import './App.css'
import { ApercuStyles } from './ApercuStyles.jsx'
import { Message } from './commun/Champ.jsx'
import { EnTete } from './commun/EnTete.jsx'
import { PageEnTravaux, PageIntrouvable, PageProtegee } from './commun/Pages.jsx'
import commun from './commun/commun.module.css'
import { AdminCandidature } from './modules/acces-artiste/AdminCandidature.jsx'
import { AdminCandidatures } from './modules/acces-artiste/AdminCandidatures.jsx'
import { DevenirArtiste } from './modules/acces-artiste/DevenirArtiste.jsx'
import { MesCandidatures } from './modules/acces-artiste/MesCandidatures.jsx'
import { Connexion } from './modules/authentification/Connexion.jsx'
import { Inscription } from './modules/authentification/Inscription.jsx'
import { Parametres } from './modules/authentification/Parametres.jsx'
import { ParametresCompte } from './modules/authentification/ParametresCompte.jsx'
import { ParametresProfil } from './modules/authentification/ParametresProfil.jsx'
import { ExplorerPrestations } from './modules/prestation/ExplorerPrestations.jsx'
import { TableauArtiste } from './modules/prestation/TableauArtiste.jsx'
import { PublierPrestation } from './modules/prestation/PublierPrestation.jsx'
import { FormulaireCommande } from './modules/commande/FormulaireCommande.jsx'
import { MesCommandes } from './modules/commande/MesCommandes.jsx'
import { FichePrestation } from './modules/prestation/FichePrestation.jsx'
import { ProfilPublic } from './modules/authentification/ProfilPublic.jsx'
import { Lien } from './commun/Lien.jsx'
import { useAdresse } from './navigation.js'
import { useSession } from './session.jsx'

function Accueil() {
  const { utilisateur, aLeRole } = useSession()
  return (
    <section className={commun.encart}>
      <h1 className="za-titre">Trouvez le service qui vous correspond</h1>
      <p className="za-aide">Des artistes réunionnais pour vos illustrations, vidéos, musiques et plus encore.</p>
      <div className="za-actions">
        <Lien className="za-bouton" vers="/explorer">Explorer les services</Lien>
        {!utilisateur ? <Lien className="za-bouton za-bouton--secondaire" vers="/inscription">Créer un compte</Lien> : null}
        {utilisateur && !aLeRole('ROLE_ARTISTE') ? (
          <Lien className="za-bouton za-bouton--secondaire" vers="/devenir-artiste">Devenir artiste</Lien>
        ) : null}
      </div>
    </section>
  )
}

// Paramètres pas encore développés : même mise en page, contenu « en travaux ».
function ParametresEnTravaux({ titre }) {
  return (
    <PageProtegee>
      <Parametres titre={titre}>
        <PageEnTravaux titre={titre} />
      </Parametres>
    </PageProtegee>
  )
}

// Fonctionnalités des modules Prestation / Commande (coéquipier) ou pas encore prévues côté API.
const EN_TRAVAUX = {
  '/artistes': 'Les artistes',
  '/aide': 'Aide',
  '/conditions-generales': 'Conditions générales',
  '/confidentialite': 'Confidentialité',
  '/mentions-legales': 'Mentions légales',
  '/verifier-email': 'Vérifiez votre e-mail',
  '/mot-de-passe-oublie': 'Mot de passe oublié',
  '/nouveau-mot-de-passe': 'Nouveau mot de passe',
}

const ROUTES = [
  [/^\/$/, () => <Accueil />],
  [/^\/explorer$/, () => <ExplorerPrestations />],
  [/^\/commandes$/, () => <PageProtegee><MesCommandes /></PageProtegee>],
  [/^\/espace-artiste$/, () => <PageProtegee role="ROLE_ARTISTE"><TableauArtiste /></PageProtegee>],
  [/^\/espace-artiste\/publier$/, () => <PageProtegee role="ROLE_ARTISTE"><PublierPrestation /></PageProtegee>],
  [/^\/commandes-en-cours$/, () => <PageProtegee role="ROLE_ARTISTE"><MesCommandes key="artiste" artiste /></PageProtegee>],
  [/^\/prestations\/([1-9]\d*)$/, (id) => <FichePrestation key={id} id={id} />],
  [/^\/prestations\/([1-9]\d*)\/demande$/, (id) => (
    <PageProtegee><FormulaireCommande key={id} id={id} /></PageProtegee>
  )],
  [/^\/connexion$/, () => <Connexion />],
  [/^\/inscription$/, () => <Inscription />],
  [/^\/profil\/(\d+)$/, (id) => <ProfilPublic key={id} id={id} />],
  [/^\/parametres(\/profil)?$/, () => <PageProtegee><ParametresProfil /></PageProtegee>],
  [/^\/parametres\/compte$/, () => <PageProtegee><ParametresCompte /></PageProtegee>],
  [/^\/parametres\/notifications$/, () => <ParametresEnTravaux titre="Notifications" />],
  [/^\/parametres\/paiements$/, () => <ParametresEnTravaux titre="Paiements" />],
  [/^\/parametres\/changer-email$/, () => <ParametresEnTravaux titre="Changer d’adresse e-mail" />],
  [/^\/devenir-artiste$/, () => <PageProtegee><DevenirArtiste /></PageProtegee>],
  [/^\/mes-candidatures$/, () => <PageProtegee><MesCandidatures /></PageProtegee>],
  [/^\/admin\/candidatures$/, () => <PageProtegee role="ROLE_ADMIN"><AdminCandidatures /></PageProtegee>],
  [/^\/admin\/candidatures\/(\d+)$/, (id) => <PageProtegee role="ROLE_ADMIN"><AdminCandidature key={id} id={id} /></PageProtegee>],
  [/^\/apercu-styles$/, () => <ApercuStyles />],
]

function pageDe(chemin) {
  if (EN_TRAVAUX[chemin]) {
    return <PageEnTravaux titre={EN_TRAVAUX[chemin]} />
  }
  for (const [motif, page] of ROUTES) {
    const correspondance = chemin.match(motif)
    if (correspondance) {
      return page(correspondance[1])
    }
  }
  return <PageIntrouvable />
}

export default function App() {
  const { chemin } = useAdresse()
  const { annonce, setAnnonce } = useSession()

  // Une annonce s'affiche sur la page qui suit l'action, puis disparaît au changement de page suivant.
  useEffect(() => {
    if (!annonce) {
      return
    }
    if (annonce.montreSur === null) {
      setAnnonce({ ...annonce, montreSur: chemin })
    } else if (annonce.montreSur !== chemin) {
      setAnnonce(null)
    }
  }, [chemin, annonce, setAnnonce])

  return (
    <div className="za-app">
      <a className={commun.evitement} href="#contenu">Aller au contenu</a>
      <EnTete />
      {annonce ? (
        <div className={commun.annonce}>
          <Message type="succes">{annonce.texte}</Message>
        </div>
      ) : null}
      <main id="contenu" className="za-page">
        {pageDe(chemin)}
      </main>
      <footer className="za-pied">
        <nav className="za-actions" aria-label="Pied de page">
          <span>Zartist · Un espace pour vos idées et leurs artistes.</span>
          <Lien vers="/conditions-generales">Conditions générales</Lien>
          <Lien vers="/confidentialite">Confidentialité</Lien>
          <Lien vers="/mentions-legales">Mentions légales</Lien>
          <Lien vers="/aide">Aide</Lien>
        </nav>
      </footer>
    </div>
  )
}
