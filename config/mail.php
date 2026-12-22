<?php
declare(strict_types=1);

$localPath = __DIR__ . '/mail.local.php';
$local = is_file($localPath) ? require $localPath : [];
$local = is_array($local) ? $local : [];
$app = require __DIR__ . '/app.php';
$env = static fn (string $key): string|false => getenv($key);
$value = static function (string $key, string $envKey, mixed $default = '') use ($local, $env): mixed {
    $environmentValue = $env($envKey);
    return $local[$key] ?? ($environmentValue !== false && $environmentValue !== '' ? $environmentValue : $default);
};

return [
    'transport' => strtolower((string) $value('transport', 'MAIL_TRANSPORT', 'mail')),
    'host' => trim((string) $value('host', 'MAIL_HOST')),
    'port' => (int) $value('port', 'MAIL_PORT', 587),
    'encryption' => strtolower((string) $value('encryption', 'MAIL_ENCRYPTION', 'tls')),
    'username' => (string) $value('username', 'MAIL_USERNAME'),
    'password' => (string) $value('password', 'MAIL_PASSWORD'),
    'from_email' => trim((string) $value('from_email', 'MAIL_FROM', $app['mail_from'])),
    'from_name' => trim((string) $value('from_name', 'MAIL_FROM_NAME', 'SecretMe')),
    'timeout' => max(3, min(30, (int) $value('timeout', 'MAIL_TIMEOUT', 10))),
];
