#!/bin/sh
# L'initialisation de l'image postgres l'exécute sur un volume neuf.
# Sur un volume existant, le lancer explicitement dans le service database.
set -eu

psql_admin() {
    psql -X -v ON_ERROR_STOP=1 -U "$POSTGRES_USER" -d "$1"
}

psql_admin postgres <<'SQL'
BEGIN;
\getenv admin_password POSTGRES_PASSWORD
\getenv app_password ZARTIST_APP_PASSWORD
\getenv migrations_password ZARTIST_MIGRATIONS_PASSWORD
SELECT 'CREATE ROLE zartist_app LOGIN' WHERE NOT EXISTS (SELECT FROM pg_roles WHERE rolname = 'zartist_app') \gexec
SELECT 'CREATE ROLE zartist_migrations LOGIN' WHERE NOT EXISTS (SELECT FROM pg_roles WHERE rolname = 'zartist_migrations') \gexec
ALTER ROLE zartist_app LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS PASSWORD :'app_password';
ALTER ROLE zartist_migrations LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS PASSWORD :'migrations_password';
ALTER ROLE zartist PASSWORD :'admin_password';
COMMIT;
SELECT 'CREATE DATABASE zartist_test' WHERE NOT EXISTS (SELECT FROM pg_database WHERE datname = 'zartist_test') \gexec
SQL

for base in zartist zartist_test; do
    psql_admin "$base" <<'SQL'
BEGIN;
REVOKE CREATE ON SCHEMA public FROM PUBLIC;
GRANT USAGE ON SCHEMA public TO zartist_app;
GRANT USAGE, CREATE ON SCHEMA public TO zartist_migrations;
-- Les tables existantes, y compris le journal Doctrine, étaient créées par zartist.
-- PostgreSQL transfère aussi les index et les séquences attachées à ces tables.
SELECT format('ALTER TABLE public.%I OWNER TO zartist_migrations', relname)
FROM pg_class WHERE relnamespace = 'public'::regnamespace
  AND relkind IN ('r', 'p') AND relowner = 'zartist'::regrole
\gexec
COMMIT;
SQL
done
