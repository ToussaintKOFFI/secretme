<?php
require_once dirname(__DIR__) . '/helpers.php';
$app = require dirname(__DIR__, 2) . '/config/app.php';
$databaseConfig = require dirname(__DIR__, 2) . '/config/database.php';
$connectionTarget = htmlspecialchars((string)$databaseConfig['host'] . ':' . (string)$databaseConfig['port'] . ' · ' . (string)$databaseConfig['database'], ENT_QUOTES, 'UTF-8');
$issueText = match ($databaseIssue ?? 'unknown') {
    'server' => 'Le serveur MySQL/MariaDB configuré est injoignable depuis l’application. Vérifie sa disponibilité chez le fournisseur, que DB_HOST contient uniquement le nom d’hôte, que DB_PORT correspond au port externe et que le réseau autorise les connexions depuis l’hébergeur. Ne réimporte pas le schéma pour cette erreur.',
    'ssl' => 'La connexion MySQL exige TLS, mais son certificat CA manque ou le pilote PDO MySQL ne prend pas SSL en charge. Ajoute le certificat CA comme fichier secret chez l’hébergeur et définis DB_SSL_CA sur son chemin.',
    'config' => 'DATABASE_URL doit contenir une URL MySQL valide. Vérifie sa configuration chez l’hébergeur sans publier le mot de passe.',
    'credentials' => 'MySQL répond, mais refuse les identifiants. Vérifie le nom d’utilisateur et le mot de passe dans la configuration de l’application.',
    'database' => 'MySQL répond, mais ne trouve pas cette base. Vérifie son nom dans la configuration de l’application ; importe le schéma seulement si la base existe mais que ses tables manquent.',
    'query' => 'La connexion et la base répondent, mais une requête de l’application est invalide ou attend un élément de schéma différent. Réimporter schema.sql ne corrigera pas cette erreur.',
    default => 'Vérifie que le serveur MySQL/MariaDB est disponible depuis l’application, puis contrôle l’hôte, le port, le nom de la base et les identifiants configurés.',
};
$issueTitle = match ($databaseIssue ?? 'unknown') {
    'server' => 'Le serveur MySQL ne répond pas.',
    'ssl' => 'Le certificat TLS MySQL est requis.',
    'config' => 'La configuration MySQL est invalide.',
    'credentials' => 'MySQL refuse la connexion.',
    'database' => 'La base SecretMe est introuvable.',
    'query' => 'Une requête SQL empêche cette page de s’afficher.',
    default => 'La base existe peut-être, mais PHP ne peut pas y accéder.',
};
$content = '<section class="simple-page setup-error"><span class="empty-glyph">◈</span><span class="eyebrow">Connexion MySQL</span><h1>' . htmlspecialchars($issueTitle, ENT_QUOTES, 'UTF-8') . '</h1><p>' . htmlspecialchars($issueText, ENT_QUOTES, 'UTF-8') . '</p><p class="database-target">Connexion configurée : <code>' . $connectionTarget . '</code></p><a class="button button-small" href="' . htmlspecialchars(\route('home'), ENT_QUOTES, 'UTF-8') . '">Réessayer</a></section>';
$user = null; $csrf = ''; $flash = null; $pageTitle='Installation — SecretMe';
require dirname(__DIR__) . '/layout.php';
?>
