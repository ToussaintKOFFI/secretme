<?php
declare(strict_types=1);

$databaseUrlConfig = null;
$databaseUrl = getenv('DATABASE_URL');

if (is_string($databaseUrl) && trim($databaseUrl) !== '') {
    $urlParts = parse_url(trim($databaseUrl));
    if (
        $urlParts === false
        || strtolower((string) ($urlParts['scheme'] ?? '')) !== 'mysql'
        || empty($urlParts['host'])
        || empty($urlParts['path'])
        || !isset($urlParts['user'])
    ) {
        throw new \PDOException('DATABASE_URL doit être une URL MySQL valide.', 9002);
    }

    $urlOptions = [];
    parse_str((string) ($urlParts['query'] ?? ''), $urlOptions);
    $sslMode = strtolower(str_replace(
        '_',
        '-',
        (string) ($urlOptions['ssl-mode'] ?? $urlOptions['ssl_mode'] ?? '')
    ));

    $databaseUrlConfig = [
        'host' => $urlParts['host'],
        'port' => (string) ($urlParts['port'] ?? '3306'),
        'database' => rawurldecode(ltrim($urlParts['path'], '/')),
        'username' => rawurldecode($urlParts['user']),
        'password' => rawurldecode((string) ($urlParts['pass'] ?? '')),
        'ssl_required' => in_array($sslMode, ['required', 'verify-ca', 'verify-identity'], true),
    ];
}

$host = trim((string) (getenv('DB_HOST') ?: '127.0.0.1'));
$configuredPort = getenv('DB_PORT');
$port = trim((string) ($configuredPort ?: '3306'));
$sslRequired = filter_var(getenv('DB_SSL') ?: false, FILTER_VALIDATE_BOOLEAN);

if (preg_match('/^([^:]+):([0-9]+)$/', $host, $hostWithPort)) {
    $host = $hostWithPort[1];
    if ($configuredPort === false || trim((string) $configuredPort) === '') {
        $port = $hostWithPort[2];
    }
}

return [
    'host' => $databaseUrlConfig['host'] ?? $host,
    'port' => $databaseUrlConfig['port'] ?? $port,
    'database' => $databaseUrlConfig['database'] ?? (getenv('DB_NAME') ?: 'secretme'),
    'username' => $databaseUrlConfig['username'] ?? (getenv('DB_USER') ?: 'root'),
    'password' => $databaseUrlConfig['password'] ?? (getenv('DB_PASSWORD') ?: ''),
    'charset' => 'utf8mb4',
    'ssl_ca' => getenv('DB_SSL_CA') ?: null,
    'ssl_required' => !empty($databaseUrlConfig['ssl_required']) || $sslRequired,
];
