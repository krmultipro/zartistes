#!/usr/bin/env bash
# Sans argument : sauvegarde zartist_test, teste la restauration et conserve le dump vérifié.
# Avec un fichier .dump : restaure cette sauvegarde dans une nouvelle base et la conserve.
# ZARTIST_BACKUP_DIR permet de choisir le dossier de sauvegarde sur la machine hôte.
set -euo pipefail
umask 077

if (( $# > 1 )); then
    echo "Usage : $0 [sauvegarde.dump]" >&2
    exit 2
fi

projet=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)
postgres=(docker compose --project-directory "$projet" -f "$projet/compose.yaml" exec -T database)
utilisateur=zartist
source_db=zartist_test
fichier_temporaire=''
base_a_nettoyer=''

journal() {
    printf '[%s] %s\n' "$(date -u '+%F %T UTC')" "$*" >&2
}

nettoyer() {
    local statut=$?
    if [[ -n $base_a_nettoyer ]]; then
        "${postgres[@]}" dropdb -U "$utilisateur" "$base_a_nettoyer" || statut=1
    fi
    if [[ -n $fichier_temporaire ]]; then
        rm -f -- "$fichier_temporaire" || statut=1
    fi
    if (( statut != 0 )); then journal "Échec de la sauvegarde ou de la restauration."; fi
    exit "$statut"
}
trap nettoyer EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

# Les dumps PostgreSQL décrivent les lignes sous forme de blocs COPY.
# Associer chaque ligne à sa table et trier rend la comparaison indépendante
# de l’ordre physique des lignes. Inclure aussi les tables vides et les séquences.
empreinte_donnees() {
    LC_ALL=C awk '
        bloc && $0 == "\\." { bloc = 0; next }
        bloc { print table "\t" $0; next }
        /^COPY / { table = $0; bloc = 1; print table; next }
        /^SELECT pg_catalog\.setval\(/ { print }
    ' | LC_ALL=C sort | sha256sum
}

horodatage=$(date -u '+%Y%m%dT%H%M%SZ')
if (( $# == 0 )); then
    dossier=${ZARTIST_BACKUP_DIR:-"${XDG_STATE_HOME:-$HOME/.local/state}/zartist/sauvegardes"}
    mkdir -p -- "$dossier"
    fichier_temporaire=$(mktemp -- "$dossier/.zartist_test-${horodatage}-XXXXXXXX")
    archive=$fichier_temporaire
    journal "Sauvegarde de $source_db."
    "${postgres[@]}" pg_dump -U "$utilisateur" --format=custom "$source_db" > "$archive"
else
    archive=$1
    if [[ ! -s $archive ]]; then
        journal "Archive introuvable ou vide : $archive"
        exit 1
    fi
fi

base_restauree="zartist_restauration_${horodatage,,}_${BASHPID}_${RANDOM}"
journal "Restauration dans $base_restauree."
"${postgres[@]}" createdb -U "$utilisateur" --template=template0 "$base_restauree"
base_a_nettoyer=$base_restauree
"${postgres[@]}" pg_restore -U "$utilisateur" --exit-on-error --single-transaction \
    --dbname="$base_restauree" < "$archive"

journal "Comparaison des données de l’archive et de la base restaurée."
attendu=$("${postgres[@]}" pg_restore --data-only --file=- < "$archive" | empreinte_donnees)
obtenu=$("${postgres[@]}" pg_dump -U "$utilisateur" --data-only "$base_restauree" | empreinte_donnees)
if [[ $attendu != "$obtenu" ]]; then
    journal "Les données restaurées diffèrent de l’archive."
    exit 1
fi
"${postgres[@]}" psql -X -v ON_ERROR_STOP=1 -U "$utilisateur" -d "$base_restauree" \
    -c 'SELECT (SELECT count(*) FROM utilisateur) AS comptes,
               (SELECT count(*) FROM service) AS prestations,
               (SELECT count(*) FROM commande) AS commandes,
               (SELECT count(*) FROM oeuvre) AS oeuvres;'

if (( $# == 0 )); then
    nom=${fichier_temporaire##*/}
    destination="$dossier/${nom#.}.dump"
    mv -- "$fichier_temporaire" "$destination"
    fichier_temporaire=''
    journal "Sauvegarde vérifiée : $destination"
else
    base_a_nettoyer=''
    journal "Base restaurée, vérifiée et conservée : $base_restauree"
fi
