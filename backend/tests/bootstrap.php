<?php

use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

if (method_exists(Dotenv::class, 'bootEnv')) {
    (new Dotenv())->bootEnv(dirname(__DIR__).'/.env');
}

if ($_SERVER['APP_DEBUG']) {
    umask(0000);
}

// Une paire éphémère pour les JWT de la suite, indépendante des clés de développement.
$key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
if (!$key || !openssl_pkey_export($key, $privateKey)) {
    throw new RuntimeException('Impossible de générer les clés JWT de test.');
}
$_SERVER['JWT_SECRET_KEY'] = $_ENV['JWT_SECRET_KEY'] = $privateKey;
$_SERVER['JWT_PUBLIC_KEY'] = $_ENV['JWT_PUBLIC_KEY'] = openssl_pkey_get_details($key)['key'];
$_SERVER['JWT_PASSPHRASE'] = $_ENV['JWT_PASSPHRASE'] = '';

// Le webhook de recette est signé localement et ne nécessite aucune clé Stripe réelle.
$_SERVER['STRIPE_WEBHOOK_SECRET'] = $_ENV['STRIPE_WEBHOOK_SECRET'] = 'whsec_recette_locale';
