<?php
declare(strict_types=1);

$host = trim((string) (getenv('DB_HOST') ?: '127.0.0.1'));
$configuredPort = getenv('DB_PORT');
$port = trim((string) ($configuredPort ?: '3306'));

if (preg_match('/^([^:]+):([0-9]+)$/', $host, $hostWithPort)) {
    $host = $hostWithPort[1];
    if ($configuredPort === false || trim((string) $configuredPort) === '') {
        $port = $hostWithPort[2];
    }
}

return [
    'host' => $host,
    'port' => $port,
    'database' => getenv('DB_NAME') ?: 'secretme',
    'username' => getenv('DB_USER') ?: 'root',
    'password' => getenv('DB_PASSWORD') ?: '',
    'charset' => 'utf8mb4',
    'ssl_ca' => getenv('DB_SSL_CA') ?: null,
];
