# Zartist — démarrage sur Windows

**Prérequis** — Installe Git et lance Docker Desktop. Tape les commandes dans PowerShell, dans l’ordre.

## 1. Récupérer le projet

**Si tu as déjà le projet**, ouvre PowerShell dans le dossier qui contient `compose.yaml` et lance `git pull`.

**Si c’est ton premier téléchargement**, utilise ces deux commandes.

```powershell
git clone https://github.com/krmultipro/zartistes.git zartist
cd zartist
```

## 2. Démarrer Symfony et PostgreSQL

```powershell
docker build -t zartist-php-dev .
docker run --rm --mount "type=bind,source=${PWD},target=/projet" zartist-php-dev php /projet/scripts/postgresql/identifiants.php
docker compose up -d --wait database
docker compose exec -T database sh /docker-entrypoint-initdb.d/10-roles.sh
docker compose run --rm --no-deps php composer install
docker compose up -d --wait --no-build
```

Le générateur conserve les mots de passe existants dans le fichier local `.env` à la racine du dépôt. Garde ce fichier privé. Sur Linux, lance le générateur avec `php scripts/postgresql/identifiants.php` sur l’hôte, ou ajoute `--user "$(id -u):$(id -g)"` à la commande `docker run` pour que le fichier t’appartienne. Le script PostgreSQL peut être rejoué sur un volume existant. Il met aussi à jour le mot de passe du compte d’administration local `zartist` (par exemple pour pgAdmin). La sauvegarde en ligne de commande utilise toujours ce compte depuis le conteneur PostgreSQL.

Ouvre [localhost:8000](http://localhost:8000). Tu devrais voir la page d’accueil de Symfony.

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
