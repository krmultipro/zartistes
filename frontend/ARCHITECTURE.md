# Frontend Zartist — répartition du binôme

Kery développe les prestations et les commandes. Son binôme développe la connexion et le parcours « Devenir artiste ». Le squelette Vite existe déjà. L’arborescence ci-dessous indique les fichiers prévus pour la démo.

## Arborescence cible

```text
frontend/
├── package.json
├── vite.config.js
└── src/
    ├── main.jsx                  # Point d’entrée React
    ├── App.jsx                   # Navigation et assemblage des écrans
    ├── App.css                   # Mise en page commune
    ├── index.css                 # Couleurs, typographie et styles de base
    ├── api/
    │   └── client.js             # Appels HTTP et ajout du jeton si nécessaire
    └── modules/
        ├── authentification/     # Binôme
        │   ├── Connexion.jsx
        │   └── connexionApi.js
        ├── acces-artiste/        # Binôme
        │   ├── DemandeAccesArtiste.jsx
        │   └── demandeAccesApi.js
        ├── prestation/           # Kery
        │   ├── FichePrestation.jsx
        │   └── prestationApi.js
        └── commande/             # Kery
            ├── FormulaireCommande.jsx
            └── commandeApi.js
```

Le CSS propre à un écran se place à côté du composant. Par exemple, importer `./FormulaireCommande.module.css` dans le composant de commande. Vite isole les classes des fichiers `.module.css`, ce qui permet aux deux modules d’utiliser le même nom local.

## Utiliser le CSS commun

L’accueil de développement affiche un aperçu local des styles. Les couleurs et les espacements partagés sont dans `src/index.css`, les classes `za-…` dans `src/App.css`. Les deux feuilles sont déjà chargées. Pour créer un écran, utiliser ces classes directement dans le JSX du module.

| Besoin | Classes à utiliser |
|---|---|
| Bandeau, marque, navigation et pied de page | `za-barre`, `za-marque`, `za-nav`, `za-pied` |
| Page et panneaux | `za-page`, `za-titre`, `za-colonnes`, `za-panneau`, `za-sous-titre` |
| Connexion avec visuel à gauche | `za-auth` sur le parent de l’image et du formulaire |
| Formulaire de demande | `za-formulaire` sur le formulaire, `za-champ` sur le label et `za-controle` sur l’input, le select ou le textarea |
| Actions | `za-actions` sur le groupe, `za-bouton` sur l’action principale, ajouter `za-bouton--secondaire` sur l’action secondaire |
| Aide, choix et états | `za-aide`, `za-choix`, `za-badge`, `za-erreur`. Pour un champ refusé, ajouter `aria-invalid="true"` et relier le message avec `aria-describedby`. |

Par exemple, dans le formulaire de connexion du binôme comme dans le formulaire de commande de Kery, le label entoure son champ.

```jsx
<label className="za-champ">
  Adresse e-mail
  <input className="za-controle" type="email" name="email" required />
</label>
```

## Dossiers et fichiers communs

- **`src/modules/`** regroupe les quatre modules. Chacun crée les composants, les appels API métier et les styles de ses deux modules dans leurs sous-dossiers.
- **`src/api/`** regroupe le code HTTP utilisé des deux côtés. Par exemple, `commandeApi.js` reste dans `modules/commande/` et appelle la fonction commune de `src/api/client.js`.
- **`src/` et la racine `frontend/`** contiennent les fichiers d’assemblage, de style global et de configuration listés ci-dessous.

| Fichier | Qui le modifie en premier ? | Comment travailler ensemble |
|---|---|---|
| `src/App.jsx` | Kery | Assemble les écrans. Le binôme fournit le composant de connexion et celui de candidature, avec les paramètres qu’ils attendent. |
| `src/api/client.js` | Binôme | Centralise les appels vers `/api`, l’en-tête `Authorization: Bearer …` pour les appels authentifiés et la lecture des erreurs HTTP. Les quatre modules réutilisent cette fonction. |
| `src/index.css`, `src/App.css` | Kery | Pose le style commun d’après la maquette. Chacun gère ensuite les styles de ses écrans dans son module. |
| `vite.config.js`, `package.json` et le futur `package-lock.json` | La personne qui fait le changement | Se prévenir avant de changer le proxy ou d’ajouter une dépendance. Pour une installation npm, garder le manifeste et son fichier de verrouillage dans le même commit. |

`src/main.jsx` lance déjà `App`. Les ajouts d’écrans se font dans les modules, puis se raccordent dans `App.jsx`.

## Points de raccord entre les modules

- **Connexion → commande et accès artiste.** Après `POST /api/connexion`, le composant de connexion signale le succès à `App` via `onConnexion(jeton)`. `App` conserve le jeton en mémoire pour la démo et le transmet aux écrans qui font un appel authentifié.
- **Prestation → commande.** Kery utilise la prestation affichée pour alimenter le formulaire. À l’envoi, `commandeApi.js` transmet son identifiant dans `prestationId` avec `descriptionDemande` et les éventuelles réponses `reponsesForm` à `POST /api/commandes`.
- **Client → artiste.** Le binôme envoie la candidature avec `POST /api/demandes-acces` et affiche son suivi via `GET /api/moi/demandes-acces`. Le dépôt de la demande laisse le dossier en attente. L’acceptation ou le refus relève d’un administrateur.
