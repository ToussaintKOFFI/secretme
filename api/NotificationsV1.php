<?php
declare(strict_types=1);

namespace SecretMe\Api;

use PDO;
use SecretMe\Core\Database;

final class NotificationsV1
{
    private const CATEGORIES = ['nouveaux_messages', 'reponses', 'reactions', 'revelations', 'defis', 'stories', 'identifications', 'sonnerie'];

    public static function handle(string $method, string $path, array $body, array $user): never
    {
        $db = Database::connection(); $userId = (int) $user['id'];
        if ($method === 'GET' && $path === 'notifications') self::list($db, $userId);
        if ($method === 'GET' && $path === 'notification-preferences') self::preferences($db, $userId);
        if (in_array($method, ['PUT', 'PATCH', 'POST'], true) && $path === 'notification-preferences') self::savePreferences($db, $userId, $body);
        if ($method === 'POST' && $path === 'notifications/read-all') self::readAll($db, $userId);
        if (preg_match('#\Anotifications/(\d+)/read\z#', $path, $match) && $method === 'POST') self::readOne($db, $userId, (int) $match[1]);
        self::respond(['ok' => false, 'error' => ['code' => 'not_found', 'message' => 'Cette route de notifications n’existe pas.']], 404);
    }

    private static function list(PDO $db, int $userId): never
    {
        $unread = $db->prepare('SELECT COUNT(*) FROM notifications WHERE utilisateur_id=? AND lu_le IS NULL'); $unread->execute([$userId]); $count = (int) $unread->fetchColumn();
        $stmt = $db->prepare('SELECT id,type,titre,contenu,url,reference_id,lu_le,cree_le FROM notifications WHERE utilisateur_id=? ORDER BY cree_le DESC,id DESC LIMIT 50');
        $stmt->execute([$userId]); $rows = $stmt->fetchAll();
        $items = array_map(static fn (array $row): array => ['id' => (int) $row['id'], 'type' => $row['type'], 'title' => $row['titre'], 'content' => $row['contenu'], 'url' => $row['url'], 'referenceId' => $row['reference_id'] ? (int) $row['reference_id'] : null, 'read' => $row['lu_le'] !== null, 'createdAt' => $row['cree_le']], $rows);
        $db->prepare('UPDATE notifications SET lu_le=NOW() WHERE utilisateur_id=? AND lu_le IS NULL')->execute([$userId]);
        self::respond(['ok' => true, 'data' => ['items' => $items, 'unread' => $count]]);
    }

    private static function preferences(PDO $db, int $userId): never
    {
        $stmt = $db->prepare('SELECT categorie,active FROM preferences_notifications WHERE utilisateur_id=?'); $stmt->execute([$userId]);
        $preferences = array_fill_keys(self::CATEGORIES, true);
        foreach ($stmt->fetchAll() as $row) if (in_array($row['categorie'], self::CATEGORIES, true)) $preferences[$row['categorie']] = (bool) $row['active'];
        self::respond(['ok' => true, 'data' => ['preferences' => $preferences]]);
    }

    private static function savePreferences(PDO $db, int $userId, array $body): never
    {
        $input = is_array($body['preferences'] ?? null) ? $body['preferences'] : [];
        $upsert = $db->prepare('INSERT INTO preferences_notifications (utilisateur_id,categorie,active) VALUES (?,?,?) ON DUPLICATE KEY UPDATE active=VALUES(active)');
        foreach (self::CATEGORIES as $category) {
            if (array_key_exists($category, $input)) $upsert->execute([$userId, $category, filter_var($input[$category], FILTER_VALIDATE_BOOL) ? 1 : 0]);
        }
        $stmt = $db->prepare('SELECT categorie,active FROM preferences_notifications WHERE utilisateur_id=?'); $stmt->execute([$userId]);
        $preferences = array_fill_keys(self::CATEGORIES, true);
        foreach ($stmt->fetchAll() as $row) if (in_array($row['categorie'], self::CATEGORIES, true)) $preferences[$row['categorie']] = (bool) $row['active'];
        self::respond(['ok' => true, 'data' => ['preferences' => $preferences]]);
    }

    private static function readOne(PDO $db, int $userId, int $notificationId): never
    {
        $stmt = $db->prepare('UPDATE notifications SET lu_le=COALESCE(lu_le,NOW()) WHERE id=? AND utilisateur_id=?'); $stmt->execute([$notificationId, $userId]);
        if (!$stmt->rowCount()) {
            $check = $db->prepare('SELECT 1 FROM notifications WHERE id=? AND utilisateur_id=?'); $check->execute([$notificationId, $userId]);
            if (!$check->fetchColumn()) self::respond(['ok' => false, 'error' => ['code' => 'notification_unavailable', 'message' => 'Cette notification n’est plus disponible.']], 404);
        }
        self::respond(['ok' => true, 'data' => ['read' => true]]);
    }

    private static function readAll(PDO $db, int $userId): never
    {
        $db->prepare('UPDATE notifications SET lu_le=NOW() WHERE utilisateur_id=? AND lu_le IS NULL')->execute([$userId]);
        self::respond(['ok' => true, 'data' => ['read' => true]]);
    }

    private static function respond(array $payload, int $status = 200): never
    {
        http_response_code($status); echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE); exit;
    }
}
