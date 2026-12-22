<?php
declare(strict_types=1);

$assetBaseUrl = rtrim((string) (getenv('APP_BASE_URL') ?: '/secretme/public'), '/');
$routeBaseUrl = rtrim((string) (getenv('APP_ROUTE_BASE') ?: preg_replace('~/public$~', '', $assetBaseUrl)), '/');
if ($routeBaseUrl === '') $routeBaseUrl = $assetBaseUrl;
$securityKey = getenv('APP_KEY') ?: 'local-secretme-key-change-before-deployment';
$realtimeSecret = getenv('REALTIME_SECRET') ?: (getenv('APP_KEY') ?: '');
$realtimeSecretFile = dirname(__DIR__) . '/storage/realtime.secret';
if ($realtimeSecret === '' && is_file($realtimeSecretFile)) $realtimeSecret = trim((string) file_get_contents($realtimeSecretFile));
if ($realtimeSecret === '') $realtimeSecret = $securityKey;
$realtimePublicUrl = trim((string) (getenv('REALTIME_PUBLIC_URL') ?: ''));
if ($realtimePublicUrl === '') {
    $requestHost = (string) ($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? 'localhost');
    $realtimeHost = parse_url('http://' . $requestHost, PHP_URL_HOST);
    if (!is_string($realtimeHost) || !preg_match('/^[a-z0-9.:-]+$/i', $realtimeHost)) $realtimeHost = 'localhost';
    if (str_contains($realtimeHost, ':') && $realtimeHost[0] !== '[') $realtimeHost = '[' . $realtimeHost . ']';
    $realtimeScheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $realtimePublicUrl = $realtimeScheme . '://' . $realtimeHost . ':3001';
}

return [
    'name' => 'SecretMe',
    'base_url' => $assetBaseUrl,
    'route_base_url' => $routeBaseUrl,
    'public_origin' => rtrim((string) (getenv('APP_PUBLIC_ORIGIN') ?: 'http://localhost'), '/'),
    'timezone' => getenv('APP_TIMEZONE') ?: 'Africa/Abidjan',
    'session_name' => 'secretme_session',
    'mail_from' => getenv('MAIL_FROM') ?: 'noreply@secretme.local',
    'security_key' => $securityKey,
    'realtime_secret' => $realtimeSecret,
    'realtime_url' => rtrim($realtimePublicUrl, '/'),
    'realtime_publish_url' => getenv('REALTIME_PUBLISH_URL') ?: 'http://127.0.0.1:3001/internal/publish',
];
