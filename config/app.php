<?php

/*
|--------------------------------------------------------------------------
| Configuration des chemins de l'application
|--------------------------------------------------------------------------
*/

// En production, public est directement la racine Apache.
// En local, on conserve /secretme/public par défaut.
$isProduction = (getenv('APP_ENV') === 'production');

$scriptName = str_replace(
    '\\',
    '/',
    (string) ($_SERVER['SCRIPT_NAME'] ?? '')
);
$scriptBaseUrl = preg_match('~/index\.php$~i', $scriptName)
    ? (string) preg_replace('~/index\.php$~i', '', $scriptName)
    : null;

$defaultBaseUrl = $scriptBaseUrl !== null
    ? rtrim($scriptBaseUrl, '/')
    : ($isProduction ? '' : '/secretme/public');

$assetBaseUrl = rtrim(
    (string) (getenv('APP_BASE_URL') !== false
        ? getenv('APP_BASE_URL')
        : $defaultBaseUrl),
    '/'
);

$routeBaseUrl = rtrim(
    (string) (getenv('APP_ROUTE_BASE') !== false
        ? getenv('APP_ROUTE_BASE')
        : preg_replace('~/public$~', '', $assetBaseUrl)),
    '/'
);

if ($routeBaseUrl === '') {
    $routeBaseUrl = $assetBaseUrl;
}

/*
|--------------------------------------------------------------------------
| Sécurité
|--------------------------------------------------------------------------
*/

$securityKey = getenv('APP_KEY')
    ?: 'local-secretme-key-change-before-deployment';

$realtimeSecret = getenv('REALTIME_SECRET')
    ?: (getenv('APP_KEY') ?: '');

$realtimeSecretFile = dirname(__DIR__) . '/storage/realtime.secret';

if ($realtimeSecret === '' && is_file($realtimeSecretFile)) {
    $realtimeSecret = trim(
        (string) file_get_contents($realtimeSecretFile)
    );
}

if ($realtimeSecret === '') {
    $realtimeSecret = $securityKey;
}

/*
|--------------------------------------------------------------------------
| Configuration du serveur temps réel
|--------------------------------------------------------------------------
*/

$realtimePublicUrl = trim(
    (string) (getenv('REALTIME_PUBLIC_URL') ?: '')
);

if ($realtimePublicUrl === '') {
    $requestHost = (string) (
        $_SERVER['HTTP_HOST']
        ?? $_SERVER['SERVER_NAME']
        ?? 'localhost'
    );

    $realtimeHost = parse_url(
        'http://' . $requestHost,
        PHP_URL_HOST
    );

    if (
        !is_string($realtimeHost)
        || !preg_match('/^[a-z0-9.:-]+$/i', $realtimeHost)
    ) {
        $realtimeHost = 'localhost';
    }

    if (
        str_contains($realtimeHost, ':')
        && $realtimeHost[0] !== '['
    ) {
        $realtimeHost = '[' . $realtimeHost . ']';
    }

    $realtimeScheme = (
        (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
    ) ? 'https' : 'http';

    $realtimePublicUrl = $realtimeScheme
        . '://'
        . $realtimeHost
        . ':3001';
}

/*
|--------------------------------------------------------------------------
| Retour de la configuration
|--------------------------------------------------------------------------
*/

return [
    'name' => 'SecretMe',

    'base_url' => $assetBaseUrl,
    'route_base_url' => $routeBaseUrl,

    'public_origin' => rtrim(
        (string) (
            getenv('APP_PUBLIC_ORIGIN')
            ?: ($isProduction
                ? 'https://secretme-ef1d.onrender.com'
                : 'http://localhost')
        ),
        '/'
    ),

    'timezone' => getenv('APP_TIMEZONE') ?: 'Africa/Abidjan',

    'session_name' => 'secretme_session',

    'mail_from' => getenv('MAIL_FROM') ?: 'noreply@secretme.local',

    'security_key' => $securityKey,

    'realtime_secret' => $realtimeSecret,

    'realtime_url' => rtrim($realtimePublicUrl, '/'),

    'realtime_publish_url' => getenv('REALTIME_PUBLISH_URL')
        ?: 'http://127.0.0.1:3001/internal/publish',
];
