<?php
declare(strict_types=1);

namespace SecretMe\Api;

use PDO;
use SecretMe\Core\Database;
use SecretMe\Services\NotificationService;

final class IdentificationsV1
{
    public static function handle(string $method, string $path, array $body, array $user): never
    {
        $db = Database::connection();
        $userId = (int) $user['id'];
        if ($method === 'GET' && $path === 'identifications') self::list($db, $userId);
        if ($method === 'POST' && preg_match('#\Aidentifications/(\d+)/actions\z#', $path, $match)) self::action($db, $userId, (int) $match[1], $body);
        self::fail('not_found', 'Cette route d’identification n’existe pas.', 404);
    }

    private static function list(PDO $db, int $userId): never
    {
        $stmt = $db->prepare("SELECT i.id,i.statut,i.cree_le,i.auteur_id,i.utilisateur_id,CASE WHEN i.publication_id IS NOT NULL THEN 'publication' ELSE 'story' END AS type,COALESCE(i.publication_id,i.story_id) AS content_id,COALESCE(pub.contenu,st.legende,st.contenu) AS content,author.pseudonyme AS author_pseudo,author_profile.nom_affiche AS author_name FROM identifications i JOIN utilisateurs author ON author.id=i.auteur_id LEFT JOIN profils author_profile ON author_profile.utilisateur_id=author.id LEFT JOIN publications pub ON pub.id=i.publication_id AND pub.statut='publiee' LEFT JOIN stories st ON st.id=i.story_id AND st.expire_le>NOW() WHERE (i.utilisateur_id=? OR (i.auteur_id=? AND i.statut='en_attente')) AND i.statut IN ('en_attente','approuvee') AND (i.publication_id IS NULL OR pub.id IS NOT NULL) AND (i.story_id IS NULL OR st.id IS NOT NULL) ORDER BY i.cree_le DESC LIMIT 100");
        $stmt->execute([$userId, $userId]);
        $items = array_map(static fn (array $row): array => ['id' => (int) $row['id'], 'status' => $row['statut'], 'createdAt' => $row['cree_le'], 'authorId' => (int) $row['auteur_id'], 'userId' => (int) $row['utilisateur_id'], 'type' => $row['type'], 'contentId' => (int) $row['content_id'], 'content' => $row['content'] ?? '', 'author' => (string) ($row['author_name'] ?: $row['author_pseudo']), 'isTarget' => (int) $row['utilisateur_id'] === $userId], $stmt->fetchAll());
        self::respond(['ok' => true, 'data' => ['items' => $items]]);
    }

    private static function action(PDO $db, int $userId, int $id, array $body): never
    {
        $action = (string) ($body['action'] ?? '');
        $stmt = $db->prepare('SELECT id,auteur_id,utilisateur_id,statut FROM identifications WHERE id=?');
        $stmt->execute([$id]);
        $item = $stmt->fetch();
        if (!$item) self::fail('identification_unavailable', 'Cette identification n’est plus disponible.', 404);
        if ($action === 'remove' && (int) $item['utilisateur_id'] === $userId && $item['statut'] !== 'retiree') {
            $db->prepare("UPDATE identifications SET statut='retiree' WHERE id=? AND utilisateur_id=?")->execute([$id, $userId]);
            self::respond(['ok' => true, 'data' => ['message' => 'Ton identification a été retirée.']]);
        }
        if (in_array($action, ['approve', 'reject'], true) && (int) $item['utilisateur_id'] === $userId && $item['statut'] === 'en_attente') {
            $status = $action === 'approve' ? 'approuvee' : 'refusee';
            $db->prepare('UPDATE identifications SET statut=? WHERE id=? AND utilisateur_id=? AND statut=\'en_attente\'')->execute([$status, $id, $userId]);
            if ($action === 'approve') NotificationService::create((int) $item['auteur_id'], 'identification_approved', 'identifications', 'Identification approuvée', 'Ton identification a été approuvée.', '?r=identifications', $id);
            self::respond(['ok' => true, 'data' => ['message' => $action === 'approve' ? 'L’identification est maintenant visible.' : 'L’identification a été refusée.']]);
        }
        if ($action === 'report' && (int) $item['utilisateur_id'] === $userId && $item['statut'] === 'approuvee') {
            $reason = trim((string) ($body['reason'] ?? ''));
            if (mb_strlen($reason) < 3 || mb_strlen($reason) > 500) self::fail('invalid_reason', 'Décris brièvement le motif du signalement.', 422);
            $db->prepare('INSERT IGNORE INTO signalements_identifications (identification_id,signaleur_id,motif) VALUES (?,?,?)')->execute([$id, $userId, $reason]);
            self::respond(['ok' => true, 'data' => ['message' => 'Ton signalement a été transmis à la modération.']]);
        }
        self::fail('forbidden', 'Cette action n’est pas autorisée.', 403);
    }

    private static function fail(string $code, string $message, int $status): never { self::respond(['ok' => false, 'error' => ['code' => $code, 'message' => $message]], $status); }
    private static function respond(array $payload, int $status = 200): never { http_response_code($status); echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE); exit; }
}
