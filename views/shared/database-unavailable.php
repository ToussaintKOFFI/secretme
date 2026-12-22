<?php
require_once dirname(__DIR__) . '/helpers.php';
$app = require dirname(__DIR__, 2) . '/config/app.php';
$databaseConfig = require dirname(__DIR__, 2) . '/config/database.php';
$connectionTarget = htmlspecialchars((string)$databaseConfig['host'] . ':' . (string)$databaseConfig['port'] . ' · ' . (string)$databaseConfig['database'], ENT_QUOTES, 'UTF-8');
$issueText = match ($databaseIssue ?? 'unknown') {
    'server' => 'Le service MySQL/MariaDB ne répond pas. Dans Wampserver, ouvre MySQL > Service : installe le service s’il ne l’est pas, puis démarre-le. Une base déjà créée reste inaccessible à PHP tant que ce service est arrêté ; ne réimporte pas le schéma pour cette erreur.',
    'credentials' => 'MySQL répond, mais refuse les identifiants. Vérifie le nom d’utilisateur et le mot de passe dans config/database.php.',
    'database' => 'MySQL répond, mais ne trouve pas cette base. Vérifie son nom dans config/database.php ; importe le schéma seulement si la base existe mais que ses tables manquent.',
    'query' => 'La connexion et la base répondent, mais une requête de l’application est invalide ou attend un élément de schéma différent. Réimporter schema.sql ne corrigera pas cette erreur.',
    default => 'Vérifie que le service MySQL/MariaDB est démarré, puis contrôle le serveur, le port, le nom de la base et les identifiants dans config/database.php.',
};
$issueTitle = match ($databaseIssue ?? 'unknown') {
    'server' => 'Le serveur MySQL ne répond pas.',
    'credentials' => 'MySQL refuse la connexion.',
    'database' => 'La base SecretMe est introuvable.',
    'query' => 'Une requête SQL empêche cette page de s’afficher.',
    default => 'La base existe peut-être, mais PHP ne peut pas y accéder.',
};
$content = '<section class="simple-page setup-error"><span class="empty-glyph">◈</span><span class="eyebrow">Connexion MySQL</span><h1>' . htmlspecialchars($issueTitle, ENT_QUOTES, 'UTF-8') . '</h1><p>' . htmlspecialchars($issueText, ENT_QUOTES, 'UTF-8') . '</p><p class="database-target">Connexion configurée : <code>' . $connectionTarget . '</code></p><a class="button button-small" href="' . htmlspecialchars(\route('home'), ENT_QUOTES, 'UTF-8') . '">Réessayer</a></section>';
$user = null; $csrf = ''; $flash = null; $pageTitle='Installation — SecretMe';
require dirname(__DIR__) . '/layout.php';
?>
