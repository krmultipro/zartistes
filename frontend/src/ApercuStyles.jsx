import { useState } from 'react'

// Aperçu local du CSS partagé (déplacé tel quel depuis App.jsx, accessible sur /apercu-styles).
export function ApercuStyles() {
  const [apercu, setApercu] = useState(null)

  function afficherApercu(event) {
    event.preventDefault()
    const donnees = new FormData(event.currentTarget)
    setApercu({
      nom: donnees.get('nom').trim(),
      description: donnees.get('description').trim(),
    })
  }

  return (
    <>
      <h1 className="za-titre">Styles communs</h1>
      <p className="za-aide">Aperçu local du formulaire de demande de prestation.</p>
      <div className="za-colonnes">
        <form
          id="formulaire"
          className="za-formulaire"
          onSubmit={afficherApercu}
          onReset={() => setApercu(null)}
        >
          <h2 className="za-sous-titre">Demande de prestation</h2>
          <label className="za-champ">
            Nom
            <input className="za-controle" name="nom" required />
          </label>
          <label className="za-champ">
            Description
            <textarea className="za-controle" name="description" rows="3" required />
          </label>
          <div className="za-actions">
            <button className="za-bouton za-bouton--secondaire" type="reset">Effacer</button>
            <button className="za-bouton" type="submit">Voir l’aperçu</button>
          </div>
        </form>
        <aside id="apercu" className="za-panneau" aria-labelledby="titre-apercu">
          <h2 id="titre-apercu" className="za-sous-titre">Aperçu de la demande</h2>
          <div aria-live="polite">
            {apercu ? (
              <>
                <p><span className="za-badge">Brouillon</span></p>
                <strong>{apercu.nom}</strong>
                <p>{apercu.description}</p>
              </>
            ) : (
              <p>Renseignez le formulaire pour afficher votre brouillon ici.</p>
            )}
          </div>
        </aside>
      </div>
    </>
  )
}
