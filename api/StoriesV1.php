<?php
declare(strict_types=1);

namespace SecretMe\Api;

use PDO;
use PDOException;
use SecretMe\Core\Database;
use SecretMe\Services\ChatService;
use SecretMe\Services\IdentificationService;
use SecretMe\Services\MediaStorage;
use SecretMe\Services\NotificationService;
use SecretMe\Services\RealtimeService;
use SecretMe\Services\StoryService;

/** Story routes using the same visibility and expiry rules as the web app. */
final class StoriesV1
{
    private const COLORS = ['#2B0D46', '#6813B8', '#8B16FF', '#D000FF', '#7423C8', '#11244C'];
    private const REACTIONS = ['💜', '❤️', '🔥', '😍', '👏', '😂'];

    public static function handle(string $method, string $path, array $body, array $user): never
    {
        $db = Database::connection();
        $userId = (int) $user['id'];
        if ($method === 'GET' && $path === 'stories') self::list($db, $userId);
        if ($method === 'POST' && $path === 'stories') self::create($db, $user, $body);
        if (preg_match('#\Astories/(\d+)/media\z#', $path, $match) && $method === 'GET') self::media($db, $userId, (int) $match[1]);
        if (preg_match('#\Astories/(\d+)/reactions\z#', $path, $match) && $method === 'POST') self::react($db, $userId, (int) $match[1], (string) ($body['emoji'] ?? ''));
        if (preg_match('#\Astories/(\d+)/replies\z#', $path, $match) && $method === 'POST') self::reply($db, $userId, (int) $match[1], (string) ($body['content'] ?? ''));
        if (preg_match('#\Astories/(\d+)\z#', $path, $match)) {
            if ($method === 'GET') self::view($db, $userId, (int) $match[1]);
            if ($method === 'DELETE') self::delete($db, $userId, (int) $match[1]);
        }
        self::fail('not_found', 'Cette route de stories n’existe pas.', 404);
    }

    private static function list(PDO $db, int $viewerId): never
    {
        StoryService::purgeExpired($db);
        $stmt = $db->prepare('SELECT s.id,s.utilisateur_id,s.type_contenu,s.contenu,s.media_key,s.media_mime,s.legende,s.couleur_fond,s.decoration,s.audience,s.cree_le,s.expire_le,u.pseudonyme,u.email_verifie_le,COALESCE(p.nom_affiche,u.pseudonyme) AS nom_affiche,EXISTS(SELECT 1 FROM vues_stories v WHERE v.story_id=s.id AND v.utilisateur_id=?) AS deja_vue,(SELECT COUNT(*) FROM vues_stories v WHERE v.story_id=s.id) AS nombre_vues,(SELECT COUNT(*) FROM reactions_stories r WHERE r.story_id=s.id) AS nombre_reactions,(SELECT r.emoji FROM reactions_stories r WHERE r.story_id=s.id AND r.utilisateur_id=? LIMIT 1) AS ma_reaction FROM stories s JOIN utilisateurs u ON u.id=s.utilisateur_id JOIN profils p ON p.utilisateur_id=s.utilisateur_id WHERE s.expire_le>NOW() AND ' . self::visibilityClause() . ' ORDER BY s.utilisateur_id,s.cree_le ASC LIMIT 100');
        $stmt->execute(array_fill(0, 8, $viewerId));
        $groups = [];
        foreach ($stmt->fetchAll() as $row) {
            $ownerId = (int) $row['utilisateur_id'];
            if (!isset($groups[$ownerId])) $groups[$ownerId] = ['owner' => ['id' => $ownerId, 'name' => $row['nom_affiche'], 'pseudo' => $row['pseudonyme'], 'verified' => $row['email_verifie_le'] !== null], 'unseen' => false, 'stories' => []];
            $item = self::shape($row, $viewerId);
            $groups[$ownerId]['stories'][] = $item;
            if (!$item['seen'] && $ownerId !== $viewerId) $groups[$ownerId]['unseen'] = true;
        }
        $groups = array_values($groups);
        usort($groups, static fn (array $a, array $b): int => ((int) ($b['owner']['id'] === $viewerId) <=> (int) ($a['owner']['id'] === $viewerId)) ?: ((int) $b['unseen'] <=> (int) $a['unseen']));
        self::respond(['ok' => true, 'data' => ['groups' => $groups]]);
    }

    private static function view(PDO $db, int $viewerId, int $storyId): never
    {
        StoryService::purgeExpired($db);
        $row = self::visibleStory($db, $viewerId, $storyId);
        if (!$row) self::fail('story_unavailable', 'Cette story n’est plus disponible.', 404);
        if ((int) $row['utilisateur_id'] !== $viewerId) {
            $db->prepare('INSERT IGNORE INTO vues_stories (story_id,utilisateur_id) VALUES (?,?)')->execute([$storyId, $viewerId]);
            $row['deja_vue'] = 1;
            $viewed = $db->prepare('SELECT COUNT(*) FROM vues_stories WHERE story_id=?'); $viewed->execute([$storyId]);
            $row['nombre_vues'] = (int) $viewed->fetchColumn();
        }
        self::respond(['ok' => true, 'data' => ['story' => self::shape($row, $viewerId)]]);
    }

    private static function create(PDO $db, array $user, array $body): never
    {
        $userId = (int) $user['id'];
        StoryService::purgeExpired($db);
        $content = mb_substr(trim((string) ($body['content'] ?? '')), 0, 1000);
        $caption = mb_substr(trim((string) ($body['caption'] ?? '')), 0, 500);
        $key = self::clientRequestKey($body); $operation = 'story.create';
        self::replayIfCached($db, $userId, $operation, $key);
        $audience = (string) ($body['audience'] ?? 'tout_le_monde');
        if (!in_array($audience, ['tout_le_monde', 'contacts', 'selectionnes', 'masquer'], true)) $audience = 'tout_le_monde';
        $color = (string) ($body['color'] ?? self::COLORS[2]);
        if (!in_array($color, self::COLORS, true)) $color = self::COLORS[2];
        $decoration = (string) ($body['decoration'] ?? 'none');
        if (!in_array($decoration, ['none', 'sparkles', 'hearts', 'confetti'], true)) $decoration = 'none';
        $upload = null;
        try { if (isset($_FILES['media'])) $upload = MediaStorage::save($_FILES['media'], 'stories'); }
        catch (\InvalidArgumentException|\RuntimeException $error) { self::fail('invalid_media', $error->getMessage(), 422); }
        if (!$upload && $content === '') self::fail('empty_story', 'Écris un texte ou choisis une photo ou une vidéo.', 422);
        $type = $upload ? $upload['type'] : 'texte';
        if ($upload && !in_array($type, ['image', 'video'], true)) { MediaStorage::delete($upload['key'], $upload['mime'], 'stories'); self::fail('invalid_media', 'Une story accepte une photo ou une vidéo.', 422); }
        $selected = self::arrayValue($body['audienceUsers'] ?? []);
        $selected = array_values(array_unique(array_filter(array_map('intval', $selected), static fn (int $id): bool => $id > 0 && $id !== $userId)));
        if (in_array($audience, ['selectionnes', 'masquer'], true)) {
            $contactIds = array_map(static fn (array $row): int => (int) $row['id'], ChatService::contacts($db, $userId, '', 100));
            $selected = array_values(array_intersect($selected, $contactIds));
            if ($audience === 'selectionnes' && !$selected) {
                if ($upload) MediaStorage::delete($upload['key'], $upload['mime'], 'stories');
                self::fail('audience_required', 'Choisis au moins un contact pour cette story.', 422);
            }
        }
        $targets = self::arrayValue($body['identifications'] ?? []);
        $db->beginTransaction();
        try {
            $db->prepare('INSERT INTO api_idempotency_keys (utilisateur_id,operation_code,cle,expire_le) VALUES (?,?,?,DATE_ADD(NOW(),INTERVAL 7 DAY))')->execute([$userId, $operation, $key]);
            $stmt = $db->prepare('INSERT INTO stories (utilisateur_id,type_contenu,contenu,media_key,media_mime,media_name,legende,audience,couleur_fond,decoration,expire_le) VALUES (?,?,?,?,?,?,?,?,?,?,DATE_ADD(NOW(),INTERVAL 24 HOUR))');
            $stmt->execute([$userId, $type, $content, $upload['key'] ?? null, $upload['mime'] ?? null, $upload['name'] ?? null, $caption ?: null, $audience, $color, $decoration]);
            $storyId = (int) $db->lastInsertId();
            if ($selected) {
                $add = $db->prepare('INSERT INTO story_audience_users (story_id,utilisateur_id,regle) VALUES (?,?,?)');
                foreach ($selected as $target) $add->execute([$storyId, $target, $audience === 'selectionnes' ? 'autorise' : 'masque']);
            }
            $identifications = IdentificationService::store($db, $userId, 'story', $storyId, $targets, $content . ' ' . $caption, $audience);
            $response = ['ok' => true, 'data' => ['storyId' => $storyId, 'expiresIn' => 86400]];
            $db->prepare('UPDATE api_idempotency_keys SET reponse_json=? WHERE utilisateur_id=? AND operation_code=? AND cle=?')->execute([json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $userId, $operation, $key]);
            $db->commit();
        } catch (\DomainException $error) {
            if ($db->inTransaction()) $db->rollBack();
            if ($upload) MediaStorage::delete($upload['key'], $upload['mime'], 'stories');
            self::fail('invalid_identification', $error->getMessage(), 422);
        } catch (PDOException $error) {
            if ($db->inTransaction()) $db->rollBack();
            if ($upload) MediaStorage::delete($upload['key'], $upload['mime'], 'stories');
            if ((string) $error->getCode() === '23000') self::replayIfCached($db, $userId, $operation, $key);
            throw $error;
        } catch (\Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            if ($upload) MediaStorage::delete($upload['key'], $upload['mime'], 'stories');
            throw $error;
        }
        IdentificationService::notify($db, $userId, 'story', $storyId, $identifications);
        foreach (ChatService::contacts($db, $userId, '', 100) as $contact) {
            $contactId = (int) $contact['id'];
            if ($audience === 'selectionnes' && !in_array($contactId, $selected, true)) continue;
            if ($audience === 'masquer' && in_array($contactId, $selected, true)) continue;
            NotificationService::create($contactId, 'story', 'stories', 'Une nouvelle story', ($contact['nom_affiche'] ?: $contact['pseudonyme']) . ' a partagé une story.', '?r=story-view&owner=' . $userId, $storyId);
            RealtimeService::publishUser($contactId, 'story:new', ['id' => $storyId, 'ownerId' => $userId, 'url' => '?r=story-view&owner=' . $userId]);
        }
        RealtimeService::publishUser($userId, 'story:new', ['id' => $storyId, 'ownerId' => $userId]);
        self::respond($response, 201);
    }

    private static function react(PDO $db, int $userId, int $storyId, string $emoji): never
    {
        if (!in_array($emoji, self::REACTIONS, true)) self::fail('invalid_reaction', 'Cette réaction n’est pas disponible.', 422);
        $story = self::visibleStory($db, $userId, $storyId);
        if (!$story) self::fail('story_unavailable', 'Cette story n’est plus disponible.', 404);
        $db->prepare('INSERT INTO reactions_stories (story_id,utilisateur_id,emoji) VALUES (?,?,?) ON DUPLICATE KEY UPDATE emoji=VALUES(emoji),cree_le=NOW()')->execute([$storyId, $userId, $emoji]);
        $count = $db->prepare('SELECT COUNT(*) FROM reactions_stories WHERE story_id=?'); $count->execute([$storyId]);
        $ownerId = (int) $story['utilisateur_id'];
        if ($ownerId !== $userId) NotificationService::create($ownerId, 'reaction_story', 'stories', 'Nouvelle réaction à ta story', $emoji . ' réagit à ta story.', '?r=story-view&owner=' . $ownerId . '&id=' . $storyId, $storyId);
        RealtimeService::publishUser($ownerId, 'story:new', ['id' => $storyId, 'ownerId' => $ownerId]);
        self::respond(['ok' => true, 'data' => ['reaction' => $emoji, 'total' => (int) $count->fetchColumn()]]);
    }

    private static function reply(PDO $db, int $userId, int $storyId, string $content): never
    {
        $content = mb_substr(trim($content), 0, 1000);
        $story = self::visibleStory($db, $userId, $storyId);
        if (!$story || $content === '') self::fail('story_unavailable', 'Cette story ou ta réponse n’est plus disponible.', 422);
        $ownerId = (int) $story['utilisateur_id'];
        if ($ownerId === $userId) self::fail('self_reply', 'Tu ne peux pas répondre à ta propre story.', 422);
        try { $conversationId = ChatService::getOrCreateDirect($db, $userId, $ownerId); }
        catch (\InvalidArgumentException $error) { self::fail('conversation_unavailable', $error->getMessage(), 403); }
        $db->beginTransaction();
        try {
            $db->prepare("INSERT INTO chat_messages (conversation_id,expediteur_id,type_contenu,contenu,story_id) VALUES (?,?,'reponse_story',?,?)")->execute([$conversationId, $userId, $content, $storyId]);
            $messageId = (int) $db->lastInsertId();
            $db->prepare('INSERT INTO chat_message_reads (message_id,utilisateur_id,distribue_le,lu_le) VALUES (?,?,NOW(),NOW())')->execute([$messageId, $userId]);
            $db->prepare('INSERT INTO chat_message_reads (message_id,utilisateur_id) SELECT ?,utilisateur_id FROM conversation_participants WHERE conversation_id=? AND utilisateur_id<>? AND quitte_le IS NULL')->execute([$messageId, $conversationId, $userId]);
            $db->prepare('UPDATE conversations SET derniere_activite_le=NOW() WHERE id=?')->execute([$conversationId]);
            $db->commit();
        } catch (\Throwable $error) { if ($db->inTransaction()) $db->rollBack(); throw $error; }
        NotificationService::create($ownerId, 'message', 'nouveaux_messages', 'Réponse à ta story', 'Quelqu’un a répondu à ta story.', '?r=chat&c=' . $conversationId, $messageId);
        RealtimeService::publishConversation($conversationId, 'chat:message', ['messageId' => $messageId, 'senderId' => $userId]);
        self::respond(['ok' => true, 'data' => ['conversationId' => $conversationId, 'messageId' => $messageId]], 201);
    }

    private static function delete(PDO $db, int $userId, int $storyId): never
    {
        $stmt = $db->prepare('SELECT media_key,media_mime FROM stories WHERE id=? AND utilisateur_id=?');
        $stmt->execute([$storyId, $userId]); $media = $stmt->fetch();
        if (!$media) self::fail('story_unavailable', 'Cette story ne t’appartient pas ou a expiré.', 404);
        $db->prepare('DELETE FROM stories WHERE id=? AND utilisateur_id=?')->execute([$storyId, $userId]);
        MediaStorage::delete($media['media_key'] ?: null, $media['media_mime'] ?: null, 'stories');
        RealtimeService::publishUser($userId, 'story:deleted', ['id' => $storyId, 'ownerId' => $userId]);
        self::respond(['ok' => true, 'data' => ['deleted' => true]]);
    }

    private static function media(PDO $db, int $userId, int $storyId): never
    {
        $story = self::visibleStory($db, $userId, $storyId);
        if (!$story || !$story['media_key'] || !$story['media_mime']) self::fail('media_unavailable', 'Cette story n’est plus disponible.', 404);
        $path = MediaStorage::path((string) $story['media_key'], (string) $story['media_mime'], 'stories');
        if (!$path) self::fail('media_expired', 'Ce média n’est plus disponible.', 410);
        self::stream($path, (string) $story['media_mime']);
    }

    private static function visibleStory(PDO $db, int $viewerId, int $storyId): ?array
    {
        if ($storyId < 1) return null;
        $stmt = $db->prepare('SELECT s.id,s.utilisateur_id,s.type_contenu,s.contenu,s.media_key,s.media_mime,s.media_name,s.legende,s.audience,s.couleur_fond,s.decoration,s.cree_le,s.expire_le,u.pseudonyme,u.email_verifie_le,COALESCE(p.nom_affiche,u.pseudonyme) AS nom_affiche,EXISTS(SELECT 1 FROM vues_stories v WHERE v.story_id=s.id AND v.utilisateur_id=?) AS deja_vue,(SELECT COUNT(*) FROM vues_stories v WHERE v.story_id=s.id) AS nombre_vues,(SELECT COUNT(*) FROM reactions_stories r WHERE r.story_id=s.id) AS nombre_reactions,(SELECT r.emoji FROM reactions_stories r WHERE r.story_id=s.id AND r.utilisateur_id=? LIMIT 1) AS ma_reaction FROM stories s JOIN utilisateurs u ON u.id=s.utilisateur_id JOIN profils p ON p.utilisateur_id=s.utilisateur_id WHERE s.id=? AND s.expire_le>NOW() AND ' . self::visibilityClause());
        $stmt->execute(array_merge([$viewerId, $viewerId, $storyId], array_fill(0, 6, $viewerId)));
        return $stmt->fetch() ?: null;
    }

    private static function visibilityClause(): string
    {
        return "(s.utilisateur_id=? OR s.audience='tout_le_monde' OR (s.audience='contacts' AND EXISTS (SELECT 1 FROM conversations c JOIN conversation_participants mine ON mine.conversation_id=c.id AND mine.utilisateur_id=? AND mine.quitte_le IS NULL JOIN conversation_participants owner ON owner.conversation_id=c.id AND owner.utilisateur_id=s.utilisateur_id AND owner.quitte_le IS NULL WHERE c.type='direct')) OR (s.audience='selectionnes' AND EXISTS (SELECT 1 FROM story_audience_users au WHERE au.story_id=s.id AND au.utilisateur_id=? AND au.regle='autorise')) OR (s.audience='masquer' AND NOT EXISTS (SELECT 1 FROM story_audience_users au WHERE au.story_id=s.id AND au.utilisateur_id=? AND au.regle='masque'))) AND NOT EXISTS (SELECT 1 FROM blocages b WHERE (b.utilisateur_id=? AND b.utilisateur_bloque_id=s.utilisateur_id) OR (b.utilisateur_id=s.utilisateur_id AND b.utilisateur_bloque_id=?))";
    }

    private static function shape(array $row, int $viewerId): array
    {
        $id = (int) $row['id'];
        $owner = (int) $row['utilisateur_id'];
        return ['id' => $id, 'ownerId' => $owner, 'owner' => $row['nom_affiche'], 'pseudo' => $row['pseudonyme'], 'ownerVerified' => $row['email_verifie_le'] !== null, 'type' => $row['type_contenu'], 'content' => $row['contenu'], 'caption' => $row['legende'], 'color' => $row['couleur_fond'], 'decoration' => $row['decoration'], 'createdAt' => $row['cree_le'], 'expiresAt' => $row['expire_le'], 'seen' => (bool) $row['deja_vue'] || $owner === $viewerId, 'isOwner' => $owner === $viewerId, 'mediaUrl' => !empty($row['media_key']) ? '/api/v1/stories/' . $id . '/media' : null, 'reaction' => $row['ma_reaction'], 'views' => (int) $row['nombre_vues'], 'reactions' => (int) $row['nombre_reactions']];
    }

    private static function arrayValue(mixed $value): array
    {
        if (is_array($value)) return $value;
        if (is_string($value)) { $decoded = json_decode($value, true); return is_array($decoded) ? $decoded : []; }
        return [];
    }

    private static function clientRequestKey(array $body): string
    {
        $key = strtolower(trim((string) ($body['clientRequestId'] ?? '')));
        if (!preg_match('/\A[a-f0-9-]{16,64}\z/D', $key)) self::fail('idempotency_required', 'Identifiant de synchronisation invalide. Réessaie.', 422);
        return $key;
    }

    private static function replayIfCached(PDO $db, int $userId, string $operation, string $key): void
    {
        $db->prepare('DELETE FROM api_idempotency_keys WHERE utilisateur_id=? AND operation_code=? AND cle=? AND expire_le<=NOW()')->execute([$userId, $operation, $key]);
        $stmt = $db->prepare('SELECT reponse_json FROM api_idempotency_keys WHERE utilisateur_id=? AND operation_code=? AND cle=? AND expire_le>NOW()');
        $stmt->execute([$userId, $operation, $key]); $response = $stmt->fetchColumn();
        if (is_string($response) && $response !== '') self::respond(json_decode($response, true) ?: ['ok' => false, 'error' => ['code' => 'sync_response_invalid', 'message' => 'La réponse synchronisée est invalide.']], 201);
        if ($response !== false) self::fail('request_processing', 'Cette story est toujours en cours de synchronisation. Actualise avant de réessayer.', 409);
    }

    private static function stream(string $path, string $mime): never
    {
        $size = (int) filesize($path); $start = 0; $end = $size - 1;
        $range = (string) ($_SERVER['HTTP_RANGE'] ?? '');
        if ($range !== '') {
            if (!preg_match('/\Abytes=(\d*)-(\d*)\z/', $range, $match) || ($match[1] === '' && $match[2] === '')) { http_response_code(416); header('Content-Range: bytes */' . $size); exit; }
            if ($match[1] === '') { $length = min($size, (int) $match[2]); $start = $size - $length; }
            else $start = (int) $match[1];
            if ($match[1] !== '' && $match[2] !== '') $end = min($end, (int) $match[2]);
            if ($start > $end || $start >= $size) { http_response_code(416); header('Content-Range: bytes */' . $size); exit; }
            http_response_code(206); header("Content-Range: bytes {$start}-{$end}/{$size}");
        }
        header('Content-Type: ' . $mime); header('Accept-Ranges: bytes'); header('Content-Length: ' . ($end - $start + 1)); header('Cache-Control: private, no-store, max-age=0'); header('X-Content-Type-Options: nosniff');
        $handle = fopen($path, 'rb');
        if (!$handle) { http_response_code(410); exit; }
        fseek($handle, $start); $remaining = $end - $start + 1;
        while ($remaining > 0 && !feof($handle)) { $chunk = fread($handle, min(65536, $remaining)); if ($chunk === false || $chunk === '') break; echo $chunk; $remaining -= strlen($chunk); }
        fclose($handle); exit;
    }

    private static function fail(string $code, string $message, int $status): never
    {
        self::respond(['ok' => false, 'error' => ['code' => $code, 'message' => $message]], $status);
    }

    private static function respond(array $payload, int $status = 200): never
    {
        http_response_code($status); echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE); exit;
    }
}
