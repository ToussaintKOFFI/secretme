<?php
declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

$path = dirname(__DIR__) . '/config/push.local.php';
if (is_file($path)) {
    fwrite(STDERR, "La paire VAPID locale existe déjà; elle n'a pas été remplacée.\n");
    exit(1);
}

$openssl = (string) (getenv('OPENSSL_BINARY') ?: 'C:\\wamp64\\bin\\apache\\apache2.4.65\\bin\\openssl.exe');
$temporaryKey = dirname(__DIR__) . '/config/.push-key-generation.tmp';
if (is_file($temporaryKey) || !is_file($openssl)) {
    fwrite(STDERR, "OpenSSL CLI est introuvable. Définis OPENSSL_BINARY vers openssl.exe.\n");
    exit(1);
}
$command = escapeshellarg($openssl) . ' ecparam -name prime256v1 -genkey -noout -out ' . escapeshellarg($temporaryKey) . ' 2>NUL';
exec($command, $output, $exitCode);
$privatePem = $exitCode === 0 ? file_get_contents($temporaryKey) : false;
@unlink($temporaryKey);
$privateKeyObject = $privatePem !== false ? openssl_pkey_get_private($privatePem) : false;
$details = $privateKeyObject ? openssl_pkey_get_details($privateKeyObject) : false;
if (!is_array($details) || ($details['type'] ?? null) !== OPENSSL_KEYTYPE_EC
    || strlen((string) ($details['ec']['x'] ?? '')) !== 32
    || strlen((string) ($details['ec']['y'] ?? '')) !== 32
    || strlen((string) ($details['ec']['d'] ?? '')) !== 32) {
    fwrite(STDERR, "Impossible de lire une clé OpenSSL P-256 (code OpenSSL: {$exitCode}).\n");
    exit(1);
}
$base64url = static fn (string $value): string => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
$keys = [
    'publicKey' => $base64url("\x04" . $details['ec']['x'] . $details['ec']['y']),
    'privateKey' => $base64url($details['ec']['d']),
];
$values = [
    'public_key' => $keys['publicKey'],
    'private_key' => $keys['privateKey'],
    'subject' => 'mailto:notifications@secretme.local',
    'encryption_key' => $base64url(random_bytes(32)),
];
$php = "<?php\ndeclare(strict_types=1);\n\nreturn " . var_export($values, true) . ";\n";
if (file_put_contents($path, $php, LOCK_EX) === false) {
    fwrite(STDERR, "Impossible d'écrire la configuration VAPID locale.\n");
    exit(1);
}
@chmod($path, 0600);
echo "Paire VAPID locale créée. La clé privée reste dans config/push.local.php.\n";
