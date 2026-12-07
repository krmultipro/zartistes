# Zartist — démarrer le projet en local

Les deux postes utilisent Git et Docker avec Compose. Les commandes de démarrage ci-dessous sont les mêmes pour vous deux.

| Poste | Où taper les commandes |
|---|---|
| Kery · Linux | Dans un terminal Bash, avec Docker démarré. |
| Binôme · Windows | Lancer Docker Desktop, attendre qu’il soit prêt, puis ouvrir **Git Bash**. |

## 1. Récupérer la branche du frontend

```bash
git clone --branch 44-frontend https://github.com/krmultipro/zartistes.git zartist
cd zartist
```

Si le dépôt est déjà présent, ouvrir un terminal dans le dossier qui contient `compose.yaml`, passer sur la branche `44-frontend` puis récupérer ses mises à jour.

## 2. Premier démarrage

```bash
bash scripts/demarrer.sh
```

Le script installe les dépendances dans Docker, prépare les mots de passe PostgreSQL et les clés JWT sur ce poste, applique les migrations à la base de développement et lance les trois services. Il peut être relancé sur une installation existante. Au premier lancement, Docker, Composer et npm téléchargent leurs dépendances.

Ouvrir [le frontend React](http://localhost:5173). Dans React, utiliser des chemins relatifs comme `/api/moi`. Vite relaie ces appels au service Symfony sur le réseau Docker. Pour vérifier ce trajet dans le navigateur, ouvrir [Swagger en passant par le frontend](http://localhost:5173/api/docs).

Modifier les fichiers de `frontend/src/` sur le poste pour actualiser la page. Pour le jeu de données Portrait et la base de tests, suivre les sections ci-dessous.

### Ouvrir la documentation API Platform

Une fois Docker démarré, ouvre [Swagger UI](http://localhost:8000/api/docs) dans ton navigateur. Tu y trouveras les routes de l’API Zartist.

Pour consulter une prestation, ouvre `GET /api/prestations/{id}`, clique sur **Try it out**, saisis l’identifiant d’une prestation active dans ta base locale `zartist`, puis clique sur **Execute**. La réponse JSON apparaît sous **Response body**. Un identifiant absent ou une prestation inactive donne une réponse `404`.

## 3. Préparer ta base de test

Le script d’initialisation prépare les deux bases locales `zartist` et `zartist_test`. Le service `migrations` utilise le rôle `zartist_migrations`, propriétaire des tables. Symfony et les workers utilisent `zartist_app`, qui peut lire et écrire les données dans le schéma `public`. Le journal des migrations est réservé au rôle de migration. Les nouveaux objets métier créés par ce rôle dans `public` héritent des droits applicatifs. Pour une future table administrative, retirer ces droits dans la migration qui la crée.

Pour appliquer les migrations de test et vérifier le schéma :

```powershell
docker compose run --rm migrations doctrine:migrations:migrate --env=test --no-interaction
docker compose exec php php bin/console doctrine:schema:validate --env=test
```

Si la dernière commande affiche deux fois **[OK]**, ta base de test est prête. Les comptes et les commandes seront ajoutés pendant tes tests.

Le navigateur utilise une autre base locale, `zartist`. La commande suivante y crée les mêmes tables.

```powershell
docker compose run --rm migrations doctrine:migrations:migrate --env=dev --no-interaction
```

### Consulter les propositions et leurs notifications

Un client connecté consulte ses achats via `GET /api/commandes`. Un artiste consulte les demandes adressées à ses prestations via `GET /api/commandes?vue=recues`. Les listes sont paginées, de la plus récente à la plus ancienne.

L’artiste envoie `POST /api/commandes/{id}/proposition` avec `prixPropose` (par exemple `"150.00"`), `messageProposition` et `dateLimite` (format `AAAA-MM-JJ`). Le client peut ensuite relire la proposition et retrouver l’avis dans `GET /api/notifications`.

Après application des migrations de développement, démarrer le traitement des emails de démonstration :

```powershell
docker compose --profile emails up -d worker-emails echeances
```

Le worker lit la file PostgreSQL et Mailpit capture le courrier sur [localhost:8025](http://localhost:8025). Pour un véritable relais, configurer `MAILER_DSN` et `MAILER_FROM` dans `backend/.env.local` et redémarrer le worker. Les messages en échec après les nouvelles tentatives sont consultables avec `docker compose exec php php bin/console messenger:failed:show`.

### Parcours de commande

| Action après `POST /api/commandes/{id}/` | Acteur | Effet |
| --- | --- | --- |
| `contre-demande` | Client | Enregistre le `message` et rouvre la demande pour sept jours. |
| `paiement` | Client | Renvoie l’URL de Checkout. Le webhook confirme ensuite le paiement. |
| `demarrer` | Artiste | Passe une commande financée en cours. |
| `livrer` | Artiste | Enregistre les liens HTTP(S) de la liste `livrables` et la date de livraison. |
| `valider` | Client | Valide la livraison et termine la commande. |
| `annuler` | Client ou artiste | Annule avant paiement avec `motifAnnulation`. |

Un invité peut envoyer `prestationId`, `descriptionDemande` et `emailClientExterne` à `POST /api/commandes/externes` si l’artiste accepte les demandes externes et que la prestation est disponible. L’artiste retrouve l’adresse dans le détail de la demande. Le règlement se fait hors plateforme.

Les demandes et les propositions apparaissent comme `EXPIREE` au bout de sept jours. Le service Compose `echeances` enregistre les expirations et prépare les notifications pour les deux participants chaque minute.

### Checkout en mode test

Renseigner `STRIPE_SECRET_KEY` (clé de test), `STRIPE_WEBHOOK_SECRET` (secret de signature de l’endpoint) et `STRIPE_RETURN_URL` (page de retour du client) dans `backend/.env.local`. Configurer Stripe pour envoyer `checkout.session.completed` et `payment_intent.succeeded` à `POST /api/stripe/webhook`. En local, Stripe CLI peut transférer ces événements à `http://localhost:8000/api/stripe/webhook`.

La proposition fixe le montant en euros. Un paiement confirmé après son expiration est remboursé. Les tests PHPUnit simulent Stripe localement.

## 4. Charger ou relancer la fixture Portrait

Depuis le dossier `zartist/`, avec Docker démarré et les migrations appliquées, lance cette commande pour ajouter la prestation **Portrait** à la base locale utilisée par Swagger, `zartist`.

```powershell
docker compose exec php php bin/console doctrine:fixtures:load --group=PrestationFixtures --append --env=dev
```

Garde `--append` pour conserver les données existantes. Tu peux relancer la commande : si le portrait de l’artiste de démo existe déjà, la fixture le garde.

Pour retrouver son identifiant sur ton PC, lance cette commande dans le même terminal.

```powershell
docker compose exec database psql -U zartist -d zartist -c "SELECT s.id FROM service s JOIN utilisateur u ON u.id = s.artiste_id WHERE u.email = 'artiste.portrait@example.test' AND s.titre = 'Portrait'"
```

Dans [Swagger UI](http://localhost:8000/api/docs), ouvre `GET /api/prestations/{id}`, clique sur **Try it out**, saisis cet identifiant puis clique sur **Execute**. La réponse attendue est `200`, avec un portrait à 20 € et la question « Quel style ? » (Manga ou Réaliste).

## Les fois suivantes

- **Démarrer** — Ouvre Docker Desktop, puis lance `docker compose up -d --wait` dans le dossier du projet.
- **Arrêter** — Lance `docker compose stop`. Tes données sont conservées.
