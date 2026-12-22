<?php
declare(strict_types=1);

namespace SecretMe\Services;

final class RealtimeService
{
    public static function token(int $userId): string
    {
        $app = require dirname(__DIR__) . '/config/app.php';
        $issuedAt = time();
        $payload = self::base64Url(json_encode([
            'iss' => 'SecretMe',
            'sub' => $userId,
            'iat' => $issuedAt,
            'exp' => $issuedAt + 300,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        $signature = hash_hmac('sha256', $payload, (string) $app['realtime_secret'], true);
        return $payload . '.' . self::base64Url($signature);
    }

    public static function publishConversation(int $conversationId, string $event, array $payload): void
    {
        self::publish(['scope' => 'conversation', 'conversationId' => $conversationId, 'event' => $event, 'payload' => $payload]);
    }

    public static function publishUser(int $userId, string $event, array $payload): void
    {
        self::publish(['scope' => 'user', 'userId' => $userId, 'event' => $event, 'payload' => $payload]);
    }

    public static function publishFeed(string $event, array $payload): void
    {
        self::publish(['scope' => 'feed', 'event' => $event, 'payload' => $payload]);
    }

    public static function updatePresencePrivacy(int $userId, bool $visible): void
    {
        self::publish(['scope' => 'presence', 'event' => 'presence:privacy', 'payload' => ['userId' => $userId, 'visible' => $visible]]);
    }

    public static function disconnectUser(int $userId): void
    {
        self::publish(['scope' => 'presence', 'event' => 'presence:logout', 'payload' => ['userId' => $userId]]);
    }

    private static function publish(array $event): void
    {
        $app = require dirname(__DIR__) . '/config/app.php';
        try {
            $body = json_encode($event, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $timestamp = (string) time();
            $signature = hash_hmac('sha256', $timestamp . "\n" . $body, (string) $app['realtime_secret']);
            $context = stream_context_create(['http' => [
                'method' => 'POST',
                'timeout' => 0.35,
                'ignore_errors' => true,
                'header' => "Content-Type: application/json\r\nX-SecretMe-Timestamp: {$timestamp}\r\nX-SecretMe-Signature: {$signature}\r\n",
                'content' => $body,
            ]]);
            @file_get_contents((string) $app['realtime_publish_url'], false, $context);
        } catch (\Throwable $error) {
            error_log('[SecretMe Realtime] Échec de préparation d’un événement (' . $error::class . ').');
        }
    }

    private static function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
