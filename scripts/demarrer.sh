#!/usr/bin/env bash
# Depuis Git Bash, Linux ou macOS, initialise un clone et démarre les services de développement.
set -euo pipefail
cd "$(dirname "$0")/.."

project_dir="$PWD"
case "$(uname -s)" in
    MINGW*|MSYS*)
        project_dir="$(pwd -W)"
        export MSYS_NO_PATHCONV=1
        ;;
    Linux*)
        export ZARTIST_UID="${ZARTIST_UID:-$(id -u)}"
        export ZARTIST_GID="${ZARTIST_GID:-$(id -g)}"
        ;;
esac

mkdir -p backend/vendor backend/var/cache backend/var/log
docker build -t zartist-php-dev .
docker run --rm --user "${ZARTIST_UID:-1000}:${ZARTIST_GID:-1000}" \
    --mount "type=bind,source=$project_dir,target=/projet" \
    zartist-php-dev php /projet/scripts/postgresql/identifiants.php

docker compose up -d --wait database
docker compose exec -T database sh /docker-entrypoint-initdb.d/10-roles.sh
docker compose up -d --wait php
docker compose exec -T php php bin/console lexik:jwt:generate-keypair --skip-if-exists
docker compose run --rm --no-deps -T migrations doctrine:migrations:migrate --no-interaction --env=dev
docker compose up -d --wait --no-deps frontend
