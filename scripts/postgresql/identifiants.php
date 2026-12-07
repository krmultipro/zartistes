<?php

// Génère les mots de passe une fois par poste, sans afficher ni écraser les valeurs existantes.
declare(strict_types=1);

umask(0077);
$chemin = dirname(__DIR__, 2).'/.env';
$fichier = fopen($chemin, 'c+');
if (!$fichier || !flock($fichier, LOCK_EX)) {
    throw new RuntimeException('Impossible de préparer le fichier .env du projet.');
}
$contenu = stream_get_contents($fichier);
foreach (['ZARTIST_ADMIN_PASSWORD', 'ZARTIST_APP_PASSWORD', 'ZARTIST_MIGRATIONS_PASSWORD'] as $nom) {
    if (!preg_match('/^'.preg_quote($nom, '/').'=/m', $contenu)) {
        fwrite($fichier, PHP_EOL.$nom.'='.bin2hex(random_bytes(32)).PHP_EOL);
    }
}
fclose($fichier);
echo "Identifiants locaux prêts.\n";
