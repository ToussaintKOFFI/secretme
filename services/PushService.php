<?php
declare(strict_types=1);

namespace SecretMe\Services;

use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use SecretMe\Core\Database;
use Throwable;

final class PushService
{
    public static function publicKey(): string
    {
        $config = self::config();
        return $config['public_key'];
    }

    public static function enabled(): bool
    {
        $config = self::config();
        return $config['public_key'] !== '' && $config['private_key'] !== '' && strlen($config['encryption_key']) >= 32;
    }

    public static function countForUser(int $userId): int
    {
        $stmt = Database::connection()->prepare('SELECT COUNT(*) FROM abonnements_push WHERE utilisateur_id=?');
        $stmt->execute([$userId]);
        return (int) $stmt->fetchColumn();
    }

    public static function saveSubscription(int $userId, array $subscription): void
    {
        $endpoint = (string) ($subscription['endpoint'] ?? '');
        $keys = $subscription['keys'] ?? [];
        $publicKey = is_array($keys) ? (string) ($keys['p256dh'] ?? '') : '';
        $authKey = is_array($keys) ? (string) ($keys['auth'] ?? '') : '';
        $parts = parse_url($endpoint);

        if (!$parts || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || empty($parts['host']) || strlen($endpoint) > 2048
            || !preg_match('/^[A-Za-z0-9_-]{40,160}$/', $publicKey)
            || !preg_match('/^[A-Za-z0-9_-]{16,100}$/', $authKey)) {
            throw new \InvalidArgumentException('Abonnement de notification invalide.');
        }

        $hash = hash('sha256', $endpoint);
        $stmt = Database::connection()->prepare(
            'INSERT INTO abonnements_push (utilisateur_id,endpoint_hash,endpoint,cle_publique,cle_auth) VALUES (?,?,?,?,?)
             ON DUPLICATE KEY UPDATE utilisateur_id=VALUES(utilisateur_id),endpoint=VALUES(endpoint),cle_publique=VALUES(cle_publique),cle_auth=VALUES(cle_auth)'
        );
        $stmt->execute([$userId, $hash, self::seal($endpoint), self::seal($publicKey), self::seal($authKey)]);
    }

    public static function removeSubscription(int $userId, string $endpoint): void
    {
        if ($endpoint === '' || strlen($endpoint) > 2048) return;
        $stmt = Database::connection()->prepare('DELETE FROM abonnements_push WHERE utilisateur_id=? AND endpoint_hash=?');
        $stmt->execute([$userId, hash('sha256', $endpoint)]);
    }

    public static function sendToUser(int $userId, string $title, string $url, int $notificationId = 0): void
    {
        if (!self::enabled()) return;

        try {
            $db = Database::connection();
            $stmt = $db->prepare('SELECT id,endpoint,cle_publique,cle_auth FROM abonnements_push WHERE utilisateur_id=?');
            $stmt->execute([$userId]);
            $subscriptions = $stmt->fetchAll();
            if (!$subscriptions) return;

            $config = self::config();
            $webPush = new WebPush(
                ['VAPID' => ['subject' => $config['subject'], 'publicKey' => $config['public_key'], 'privateKey' => $config['private_key']]],
                ['TTL' => 3600, 'urgency' => 'normal'],
                5
            );

            foreach ($subscriptions as $row) {
                try {
                    $subscription = Subscription::create([
                        'endpoint' => self::unseal((string) $row['endpoint']),
                        'keys' => [
                            'p256dh' => self::unseal((string) $row['cle_publique']),
                            'auth' => self::unseal((string) $row['cle_auth']),
                        ],
                    ]);
                    $payload = json_encode([
                        'id' => $notificationId,
                        'title' => $title,
                        'body' => 'Un nouveau message t’attend dans SecretMe.',
                        'url' => $url,
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
                    $report = $webPush->sendOneNotification($subscription, $payload);
                    if (!$report->isSuccess() && $report->isSubscriptionExpired()) {
                        $db->prepare('DELETE FROM abonnements_push WHERE id=? AND utilisateur_id=?')->execute([$row['id'], $userId]);
                    }
                } catch (Throwable $error) {
                    error_log('SecretMe Push: ' . $error->getMessage());
                }
            }
        } catch (Throwable $error) {
            error_log('SecretMe Push: ' . $error->getMessage());
        }
    }

    private static function config(): array
    {
        return require dirname(__DIR__) . '/config/push.php';
    }

    private static function encryptionKey(): string
    {
        $secret = self::config()['encryption_key'];
        if (strlen($secret) < 32) throw new \RuntimeException('Définis une clé PUSH_ENCRYPTION_KEY stable de 32 caractères minimum.');
        return hash('sha256', $secret, true);
    }

    private static function seal(string $value): string
    {
        $nonce = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($value, 'aes-256-gcm', self::encryptionKey(), OPENSSL_RAW_DATA, $nonce, $tag);
        if ($cipher === false) throw new \RuntimeException('Chiffrement de l’abonnement impossible.');
        return base64_encode($nonce . $tag . $cipher);
    }

    private static function unseal(string $value): string
    {
        $raw = base64_decode($value, true);
        if ($raw === false || strlen($raw) < 29) throw new \RuntimeException('Abonnement Push illisible.');
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::encryptionKey(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        if ($plain === false) throw new \RuntimeException('Déchiffrement de l’abonnement impossible.');
        return $plain;
    }
}
