<?php
declare(strict_types=1);

$localPath = __DIR__ . '/push.local.php';
$local = is_file($localPath) ? require $localPath : [];

return [
    'public_key' => (string) (getenv('VAPID_PUBLIC_KEY') ?: ($local['public_key'] ?? '')),
    'private_key' => (string) (getenv('VAPID_PRIVATE_KEY') ?: ($local['private_key'] ?? '')),
    'subject' => (string) (getenv('VAPID_SUBJECT') ?: ($local['subject'] ?? 'mailto:notifications@secretme.local')),
    'encryption_key' => (string) (getenv('PUSH_ENCRYPTION_KEY') ?: ($local['encryption_key'] ?? '')),
];
