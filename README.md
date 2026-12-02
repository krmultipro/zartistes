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
docker compose run --rm --no-deps php composer install
docker compose up -d --wait --no-build
```

Ouvre [localhost:8000](http://localhost:8000). Tu devrais voir la page d’accueil de Symfony.

## 3. Préparer ta base de test

Ces commandes créent la base `zartist_test` sur ton PC, ajoutent les tables et vérifient le résultat.

```powershell
docker compose exec php php bin/console doctrine:database:create --env=test --if-not-exists
docker compose exec php php bin/console doctrine:migrations:migrate --env=test --no-interaction
docker compose exec php php bin/console doctrine:schema:validate --env=test
```

Si la dernière commande affiche deux fois **[OK]**, ta base de test est prête. Les 16 tables du projet sont créées. Les comptes et les commandes seront ajoutés pendant tes tests.

Le navigateur utilise une autre base locale, `zartist`. La commande suivante y crée les mêmes tables.

```powershell
docker compose exec php php bin/console doctrine:migrations:migrate --env=dev --no-interaction
```

## Les fois suivantes

- **Démarrer** — Ouvre Docker Desktop, puis lance `docker compose up -d --wait` dans le dossier du projet.
- **Arrêter** — Lance `docker compose stop`. Tes données sont conservées.
