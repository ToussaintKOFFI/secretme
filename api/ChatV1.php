<?php
declare(strict_types=1);

namespace SecretMe\Api;

use PDO;
use PDOException;
use SecretMe\Core\Database;
use SecretMe\Services\ChatService;
use SecretMe\Services\FeatureQuotaService;
use SecretMe\Services\MediaStorage;
use SecretMe\Services\NotificationService;
use SecretMe\Services\RealtimeService;

/** Bearer-authenticated chat API used by the native clients. */
final class ChatV1
{
    private const EMOJIS = ['💜', '❤️', '😂', '🔥', '👏', '😍'];

    public static function handle(string $method, string $path, array $body, array $user): never
    {
        $db = Database::connection();
        $userId = (int) $user['id'];

        if ($method === 'GET' && $path === 'chat/realtime-token') {
            self::respond(['ok' => true, 'data' => ['url' => (string) (require dirname(__DIR__) . '/config/app.php')['realtime_url'], 'token' => RealtimeService::token($userId), 'expiresIn' => 300]]);
        }
        if ($method === 'GET' && $path === 'chat/conversations') self::list($db, $userId);
        if ($method === 'GET' && $path === 'chat/users') self::users($db, $userId);
        if ($method === 'POST' && $path === 'chat/direct') self::direct($db, $userId, $body);
        if ($method === 'POST' && $path === 'chat/groups') self::group($db, $userId, $body);
        if (preg_match('#\Achat/media/(\d+)\z#', $path, $match) && $method === 'GET') self::media($db, $userId, (int) $match[1]);
        if (preg_match('#\Achat/messages/(\d+)/open-once\z#', $path, $match) && $method === 'GET') self::openOnce($db, $userId, (int) $match[1]);

        if (preg_match('#\Achat/conversations/(\d+)\z#', $path, $match) && $method === 'GET') self::conversation($db, $userId, (int) $match[1]);
        if (preg_match('#\Achat/conversations/(\d+)/messages\z#', $path, $match)) {
            $conversationId = (int) $match[1];
            if ($method === 'GET') self::messages($db, $userId, $conversationId);
            if ($method === 'POST') self::send($db, $userId, $conversationId, $body);
        }
        if (preg_match('#\Achat/conversations/(\d+)/read\z#', $path, $match) && $method === 'POST') self::markRead($db, $userId, (int) $match[1], (int) ($body['before'] ?? 0));
        if (preg_match('#\Achat/conversations/(\d+)/actions\z#', $path, $match) && $method === 'POST') self::action($db, $userId, (int) $match[1], (string) ($body['action'] ?? ''));
        if (preg_match('#\Achat/messages/(\d+)/reactions\z#', $path, $match) && $method === 'POST') self::react($db, $userId, (int) $match[1], (string) ($body['emoji'] ?? ''));

        self::fail('not_found', 'Cette route de messagerie n’existe pas.', 404);
    }

    private static function list(PDO $db, int $userId): never
    {
        $filter = (string) ($_GET['filter'] ?? 'tout');
        if (!in_array($filter, ['tout', 'non_lus', 'personnelles', 'groupes'], true)) $filter = 'tout';
        $search = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 80);
        $sql = "SELECT c.id,c.type,c.nom,c.derniere_activite_le,
                    CASE WHEN c.type='groupe' THEN COALESCE(c.nom,'Groupe SecretMe') ELSE COALESCE(op.nom_affiche,ou.pseudonyme,'Conversation') END AS titre,
                    CASE WHEN c.type='groupe' THEN NULL ELSE ou.id END AS other_id,
                    CASE WHEN c.type='direct' AND ou.email_verifie_le IS NOT NULL THEN 1 ELSE 0 END AS other_verified,
                    CASE WHEN c.type='direct' AND op.avatar IS NOT NULL THEN CONCAT('/index.php?r=profile-avatar&id=',ou.id) ELSE NULL END AS avatar_url,
                    CASE WHEN c.type='direct' AND op.presence_visible=1 AND op.derniere_activite_le>=DATE_SUB(NOW(),INTERVAL 5 MINUTE) THEN 1 ELSE 0 END AS other_online,
                    (SELECT m.id FROM chat_messages m WHERE m.conversation_id=c.id AND m.id>mine.messages_effaces_jusque AND m.supprime_le IS NULL ORDER BY m.id DESC LIMIT 1) AS last_id,
                    (SELECT m.contenu FROM chat_messages m WHERE m.conversation_id=c.id AND m.id>mine.messages_effaces_jusque AND m.supprime_le IS NULL ORDER BY m.id DESC LIMIT 1) AS last_content,
                    (SELECT m.type_contenu FROM chat_messages m WHERE m.conversation_id=c.id AND m.id>mine.messages_effaces_jusque AND m.supprime_le IS NULL ORDER BY m.id DESC LIMIT 1) AS last_type,
                    (SELECT m.cree_le FROM chat_messages m WHERE m.conversation_id=c.id AND m.id>mine.messages_effaces_jusque AND m.supprime_le IS NULL ORDER BY m.id DESC LIMIT 1) AS last_time,
                    (SELECT COUNT(*) FROM chat_messages m WHERE m.conversation_id=c.id AND m.id>mine.messages_effaces_jusque AND m.expediteur_id<>? AND m.supprime_le IS NULL AND NOT EXISTS (SELECT 1 FROM chat_message_reads r WHERE r.message_id=m.id AND r.utilisateur_id=? AND r.lu_le IS NOT NULL)) AS unread,
                    EXISTS(SELECT 1 FROM conversations_epinglees pin WHERE pin.utilisateur_id=mine.utilisateur_id AND pin.conversation_id=c.id) AS pinned
                FROM conversations c
                JOIN conversation_participants mine ON mine.conversation_id=c.id AND mine.utilisateur_id=? AND mine.quitte_le IS NULL AND mine.masquee_le IS NULL
                LEFT JOIN conversation_participants other ON c.type='direct' AND other.conversation_id=c.id AND other.utilisateur_id<>? AND other.quitte_le IS NULL
                LEFT JOIN utilisateurs ou ON ou.id=other.utilisateur_id AND ou.statut='actif'
                LEFT JOIN profils op ON op.utilisateur_id=ou.id
                WHERE (c.type<>'direct' OR NOT EXISTS (SELECT 1 FROM blocages b WHERE (b.utilisateur_id=c.direct_user_min AND b.utilisateur_bloque_id=c.direct_user_max) OR (b.utilisateur_id=c.direct_user_max AND b.utilisateur_bloque_id=c.direct_user_min)))";
        $params = [$userId, $userId, $userId, $userId];
        if ($filter === 'personnelles') $sql .= " AND c.type='direct'";
        if ($filter === 'groupes') $sql .= " AND c.type='groupe'";
        if ($filter === 'non_lus') $sql .= " AND (SELECT COUNT(*) FROM chat_messages m WHERE m.conversation_id=c.id AND m.id>mine.messages_effaces_jusque AND m.expediteur_id<>? AND m.supprime_le IS NULL AND NOT EXISTS (SELECT 1 FROM chat_message_reads r WHERE r.message_id=m.id AND r.utilisateur_id=? AND r.lu_le IS NOT NULL))>0";
        if ($filter === 'non_lus') array_push($params, $userId, $userId);
        if ($search !== '') {
            $sql .= ' AND (c.nom LIKE ? OR ou.pseudonyme LIKE ? OR op.nom_affiche LIKE ?)';
            $like = '%' . addcslashes($search, '%_\\') . '%';
            array_push($params, $like, $like, $like);
        }
        $sql .= ' ORDER BY pinned DESC,COALESCE(last_time,c.derniere_activite_le) DESC,c.id DESC LIMIT 80';
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $items = array_map(static function (array $row): array {
            return ['id' => (int) $row['id'], 'type' => $row['type'], 'title' => $row['titre'], 'otherUserId' => $row['other_id'] ? (int) $row['other_id'] : null, 'verified' => (bool) $row['other_verified'], 'avatarUrl' => $row['avatar_url'], 'online' => (bool) $row['other_online'], 'lastMessageId' => $row['last_id'] ? (int) $row['last_id'] : null, 'lastMessage' => self::preview($row['last_content'], $row['last_type']), 'lastAt' => $row['last_time'] ?: $row['derniere_activite_le'], 'unread' => (int) $row['unread'], 'pinned' => (bool) $row['pinned']];
        }, $stmt->fetchAll());
        self::respond(['ok' => true, 'data' => ['conversations' => $items]]);
    }

    private static function users(PDO $db, int $userId): never
    {
        $query = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 60);
        if (mb_strlen($query) < 2) self::respond(['ok' => true, 'data' => ['users' => []]]);
        $like = '%' . addcslashes($query, '%_\\') . '%';
        $stmt = $db->prepare("SELECT u.id,u.pseudonyme,u.email_verifie_le,p.nom_affiche,p.avatar,p.presence_visible,p.derniere_activite_le FROM utilisateurs u LEFT JOIN profils p ON p.utilisateur_id=u.id WHERE u.statut='actif' AND u.supprime_le IS NULL AND u.id<>? AND (u.pseudonyme LIKE ? OR p.nom_affiche LIKE ?) AND NOT EXISTS (SELECT 1 FROM blocages b WHERE (b.utilisateur_id=? AND b.utilisateur_bloque_id=u.id) OR (b.utilisateur_id=u.id AND b.utilisateur_bloque_id=?)) ORDER BY p.nom_affiche,u.pseudonyme LIMIT 30");
        $stmt->execute([$userId, $like, $like, $userId, $userId]);
        self::respond(['ok' => true, 'data' => ['users' => array_map(static fn (array $row): array => ['id' => (int) $row['id'], 'pseudo' => $row['pseudonyme'], 'name' => $row['nom_affiche'] ?: $row['pseudonyme'], 'verified' => $row['email_verifie_le'] !== null, 'avatarUrl' => $row['avatar'] ? '/index.php?r=profile-avatar&id=' . (int) $row['id'] : null, 'online' => (bool) $row['presence_visible'] && $row['derniere_activite_le'] !== null && strtotime((string) $row['derniere_activite_le']) >= time() - 300], $stmt->fetchAll())]]);
    }

    private static function direct(PDO $db, int $userId, array $body): never
    {
        try { $id = ChatService::getOrCreateDirect($db, $userId, (int) ($body['userId'] ?? 0)); }
        catch (\InvalidArgumentException $error) { self::fail('conversation_unavailable', $error->getMessage(), 422); }
        self::respond(['ok' => true, 'data' => ['conversationId' => $id]], 201);
    }

    private static function group(PDO $db, int $userId, array $body): never
    {
        $name = mb_substr(trim((string) ($body['name'] ?? '')), 0, 100);
        $description = mb_substr(trim((string) ($body['description'] ?? '')), 0, 500);
        $ids = array_values(array_unique(array_filter(array_map('intval', is_array($body['memberIds'] ?? null) ? $body['memberIds'] : []), static fn (int $id): bool => $id > 0 && $id !== $userId)));
        if (mb_strlen($name) < 2 || !$ids || count($ids) > 49) self::fail('invalid_group', 'Donne un nom au groupe et choisis entre 1 et 49 membres.', 422);
        $in = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $db->prepare("SELECT u.id FROM utilisateurs u WHERE u.id IN ($in) AND u.statut='actif' AND u.supprime_le IS NULL");
        $stmt->execute($ids);
        $valid = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        $valid = array_values(array_filter($valid, static fn (int $id): bool => !ChatService::isBlocked($db, $userId, $id)));
        if (count($valid) !== count($ids)) self::fail('member_unavailable', 'Certains comptes ne peuvent pas rejoindre ce groupe.', 422);
        $db->beginTransaction();
        try {
            $db->prepare("INSERT INTO conversations (type,nom,description,cree_par) VALUES ('groupe',?,?,?)")->execute([$name, $description ?: null, $userId]);
            $conversationId = (int) $db->lastInsertId();
            $db->prepare("INSERT INTO conversation_participants (conversation_id,utilisateur_id,role) VALUES (?,?,'createur')")->execute([$conversationId, $userId]);
            $add = $db->prepare("INSERT INTO conversation_participants (conversation_id,utilisateur_id,role) VALUES (?,?,'membre')");
            foreach ($valid as $memberId) $add->execute([$conversationId, $memberId]);
            $db->commit();
        } catch (\Throwable $error) { if ($db->inTransaction()) $db->rollBack(); throw $error; }
        foreach ($valid as $memberId) NotificationService::create($memberId, 'group_added', 'nouveaux_messages', 'Tu as rejoint un groupe', $name . ' t’a ajouté·e à un groupe.', '?r=chat&c=' . $conversationId, $conversationId);
        self::respond(['ok' => true, 'data' => ['conversationId' => $conversationId]], 201);
    }

    private static function conversation(PDO $db, int $userId, int $conversationId): never
    {
        $member = ChatService::membership($db, $conversationId, $userId);
        if (!$member) self::fail('conversation_unavailable', 'Cette conversation n’est plus accessible.', 404);
        $title = $member['nom'] ?: 'Groupe SecretMe';
        $verified = false;
        $avatarUrl = null;
        if ($member['type'] === 'direct') {
            $otherId = (int) $member['direct_user_min'] === $userId ? (int) $member['direct_user_max'] : (int) $member['direct_user_min'];
            $stmt = $db->prepare('SELECT COALESCE(p.nom_affiche,u.pseudonyme) AS title,u.email_verifie_le,p.avatar FROM utilisateurs u LEFT JOIN profils p ON p.utilisateur_id=u.id WHERE u.id=?');
            $stmt->execute([$otherId]);
            $other = $stmt->fetch();
            $title = (string) ($other['title'] ?: 'Conversation');
            $verified = $other['email_verifie_le'] !== null;
            $avatarUrl = $other['avatar'] ? '/index.php?r=profile-avatar&id=' . $otherId : null;
        }
        $members = $db->prepare("SELECT cp.utilisateur_id AS id,cp.role,COALESCE(p.nom_affiche,u.pseudonyme) AS name,u.pseudonyme AS pseudo,u.email_verifie_le FROM conversation_participants cp JOIN utilisateurs u ON u.id=cp.utilisateur_id LEFT JOIN profils p ON p.utilisateur_id=u.id WHERE cp.conversation_id=? AND cp.quitte_le IS NULL AND u.statut='actif' ORDER BY FIELD(cp.role,'createur','administrateur','membre'),cp.rejoint_le");
        $members->execute([$conversationId]);
        $db->prepare('UPDATE conversation_participants SET masquee_le=NULL WHERE conversation_id=? AND utilisateur_id=?')->execute([$conversationId, $userId]);
        self::respond(['ok' => true, 'data' => ['conversation' => ['id' => $conversationId, 'type' => $member['type'], 'title' => $title, 'verified' => $verified, 'avatarUrl' => $avatarUrl, 'role' => $member['role'], 'notifications' => (bool) $member['notifications_actives']], 'members' => array_map(static fn (array $row): array => ['id' => (int) $row['id'], 'name' => $row['name'], 'pseudo' => $row['pseudo'], 'verified' => $row['email_verifie_le'] !== null, 'role' => $row['role']], $members->fetchAll())]]);
    }

    private static function messages(PDO $db, int $userId, int $conversationId): never
    {
        $member = ChatService::membership($db, $conversationId, $userId);
        if (!$member) self::fail('conversation_unavailable', 'Cette conversation n’est plus accessible.', 404);
        $after = max(0, (int) ($_GET['after'] ?? 0));
        $before = max(0, (int) ($_GET['before'] ?? 0));
        $sql = "SELECT m.id,m.expediteur_id,m.type_contenu,m.contenu,m.media_key,m.media_mime,m.vue_unique,m.cree_le,m.modifie_le,m.supprime_le,m.repond_a_id,vu.ouvert_le AS view_opened,vu.utilisateur_id AS view_recipient,u.pseudonyme,u.email_verifie_le AS sender_email_verified,p.avatar AS sender_avatar,COALESCE(p.nom_affiche,u.pseudonyme,'Compte supprimé') AS sender_name,reply.contenu AS reply_content,reply.type_contenu AS reply_type,
                (SELECT COUNT(*) FROM conversation_participants cp WHERE cp.conversation_id=m.conversation_id AND cp.utilisateur_id<>m.expediteur_id AND cp.quitte_le IS NULL) AS recipients,
                (SELECT COUNT(*) FROM chat_message_reads r JOIN conversation_participants cp ON cp.conversation_id=m.conversation_id AND cp.utilisateur_id=r.utilisateur_id AND cp.quitte_le IS NULL WHERE r.message_id=m.id AND r.utilisateur_id<>m.expediteur_id AND r.lu_le IS NOT NULL) AS read_count,
                (SELECT COUNT(*) FROM chat_message_reads r JOIN conversation_participants cp ON cp.conversation_id=m.conversation_id AND cp.utilisateur_id=r.utilisateur_id AND cp.quitte_le IS NULL WHERE r.message_id=m.id AND r.utilisateur_id<>m.expediteur_id AND r.distribue_le IS NOT NULL) AS delivered,
                (SELECT COUNT(*) FROM chat_message_view_once vv WHERE vv.message_id=m.id AND vv.ouvert_le IS NOT NULL) AS view_opened_count
            FROM chat_messages m JOIN conversation_participants mine ON mine.conversation_id=m.conversation_id AND mine.utilisateur_id=? AND mine.quitte_le IS NULL
            LEFT JOIN chat_message_view_once vu ON vu.message_id=m.id AND vu.utilisateur_id=? LEFT JOIN utilisateurs u ON u.id=m.expediteur_id LEFT JOIN profils p ON p.utilisateur_id=u.id LEFT JOIN chat_messages reply ON reply.id=m.repond_a_id
            WHERE m.conversation_id=? AND m.id>mine.messages_effaces_jusque";
        $params = [$userId, $userId, $conversationId];
        if ($after > 0) { $sql .= ' AND m.id>?'; $params[] = $after; }
        if ($before > 0) { $sql .= ' AND m.id<?'; $params[] = $before; }
        $sql .= ' ORDER BY m.id DESC LIMIT 50';
        $stmt = $db->prepare($sql); $stmt->execute($params);
        $rows = array_reverse($stmt->fetchAll());
        $rows = self::reactions($db, $rows, $userId);
        if ($rows) self::markReadRows($db, $userId, $conversationId, (int) $rows[0]['id'], (int) $rows[count($rows) - 1]['id']);
        self::respond(['ok' => true, 'data' => ['messages' => array_map(static fn (array $row): array => self::serialize($row, $userId), $rows), 'hasOlder' => count($rows) === 50]]);
    }

    private static function send(PDO $db, int $userId, int $conversationId, array $body): never
    {
        $member = ChatService::membership($db, $conversationId, $userId);
        if (!$member) self::fail('conversation_unavailable', 'Cette conversation n’est plus accessible.', 404);
        $content = mb_substr(trim((string) ($body['content'] ?? '')), 0, 3000);
        $replyId = max(0, (int) ($body['replyTo'] ?? 0));
        $viewOnce = filter_var($body['viewOnce'] ?? false, FILTER_VALIDATE_BOOL);
        $clientRequestId = strtolower(trim((string) ($body['clientRequestId'] ?? '')));
        if (!preg_match('/\A[a-f0-9-]{16,64}\z/D', $clientRequestId)) self::fail('idempotency_required', 'Identifiant de synchronisation invalide. Réessaie d’envoyer le message.', 422);
        $operation = 'chat.send.' . $conversationId;
        $db->prepare('DELETE FROM api_idempotency_keys WHERE utilisateur_id=? AND operation_code=? AND cle=? AND expire_le<=NOW()')->execute([$userId, $operation, $clientRequestId]);
        $cached = $db->prepare('SELECT reponse_json FROM api_idempotency_keys WHERE utilisateur_id=? AND operation_code=? AND cle=? AND expire_le>NOW()');
        $cached->execute([$userId, $operation, $clientRequestId]);
        $cachedResponse = $cached->fetchColumn();
        if (is_string($cachedResponse) && $cachedResponse !== '') self::respond(json_decode($cachedResponse, true) ?: ['ok' => false, 'error' => ['code' => 'sync_response_invalid', 'message' => 'La réponse synchronisée est invalide.']], 201);
        if ($cachedResponse !== false) self::fail('request_processing', 'Ce message est toujours en cours de synchronisation. Actualise la conversation avant de réessayer.', 409);

        if ($replyId) {
            $reply = $db->prepare('SELECT id FROM chat_messages WHERE id=? AND conversation_id=? AND supprime_le IS NULL');
            $reply->execute([$replyId, $conversationId]);
            if (!$reply->fetchColumn()) self::fail('reply_unavailable', 'Le message auquel tu réponds n’est plus disponible.', 422);
        }
        $upload = null;
        try {
            if (isset($_FILES['media'])) $upload = MediaStorage::save($_FILES['media'], 'chat', true);
        } catch (\InvalidArgumentException|\RuntimeException $error) {
            self::fail('invalid_media', $error->getMessage(), 422);
        }
        if ($content === '' && !$upload) self::fail('empty_message', 'Écris un message ou choisis un média.', 422);
        if ($viewOnce && (!$upload || !in_array($upload['type'], ['image', 'video'], true) || $content !== '' || $replyId)) {
            if ($upload) MediaStorage::delete($upload['key'], $upload['mime'], 'chat');
            self::fail('invalid_view_once', 'La vue unique accepte une photo ou une vidéo envoyée seule.', 422);
        }
        $db->beginTransaction();
        try {
            $db->prepare("INSERT INTO api_idempotency_keys (utilisateur_id,operation_code,cle,expire_le) VALUES (?,?,?,DATE_ADD(NOW(),INTERVAL 7 DAY))")->execute([$userId, $operation, $clientRequestId]);
        } catch (PDOException $error) {
            if ($db->inTransaction()) $db->rollBack();
            if ($upload) MediaStorage::delete($upload['key'], $upload['mime'], 'chat');
            if ((string) $error->getCode() === '23000') {
                $cached->execute([$userId, $operation, $clientRequestId]);
                $response = $cached->fetchColumn();
                if (is_string($response) && $response !== '') self::respond(json_decode($response, true) ?: ['ok' => false, 'error' => ['code' => 'sync_response_invalid', 'message' => 'La réponse synchronisée est invalide.']], 201);
                self::fail('request_processing', 'Ce message est toujours en cours de synchronisation. Actualise la conversation avant de réessayer.', 409);
            }
            throw $error;
        }
        try {
            $contentType = !$upload ? 'texte' : match ($upload['type']) { 'image' => 'image', 'video' => 'video', 'audio' => 'audio', default => 'fichier' };
            $db->prepare('INSERT INTO chat_messages (conversation_id,expediteur_id,type_contenu,contenu,media_key,media_mime,media_name,media_octets,vue_unique,repond_a_id) VALUES (?,?,?,?,?,?,?,?,?,?)')->execute([$conversationId, $userId, $contentType, $content ?: null, $upload['key'] ?? null, $upload['mime'] ?? null, $upload['name'] ?? null, $upload['bytes'] ?? null, $viewOnce ? 1 : 0, $replyId ?: null]);
            $messageId = (int) $db->lastInsertId();
            $db->prepare('INSERT INTO chat_message_reads (message_id,utilisateur_id,distribue_le,lu_le) VALUES (?,?,NOW(),NOW())')->execute([$messageId, $userId]);
            $db->prepare('INSERT INTO chat_message_reads (message_id,utilisateur_id) SELECT ?,utilisateur_id FROM conversation_participants WHERE conversation_id=? AND utilisateur_id<>? AND quitte_le IS NULL')->execute([$messageId, $conversationId, $userId]);
            if ($viewOnce) $db->prepare('INSERT INTO chat_message_view_once (message_id,utilisateur_id) SELECT ?,utilisateur_id FROM conversation_participants WHERE conversation_id=? AND utilisateur_id<>? AND quitte_le IS NULL')->execute([$messageId, $conversationId, $userId]);
            $db->prepare('UPDATE conversations SET derniere_activite_le=NOW() WHERE id=?')->execute([$conversationId]);
            $db->prepare('UPDATE conversation_participants SET masquee_le=NULL WHERE conversation_id=? AND utilisateur_id<>? AND quitte_le IS NULL')->execute([$conversationId, $userId]);
            $rows = self::fetchByIds($db, $userId, $conversationId, [$messageId]);
            $row = self::reactions($db, $rows, $userId)[0];
            $message = self::serialize($row, $userId);
            $response = ['ok' => true, 'data' => ['message' => $message]];
            $db->prepare('UPDATE api_idempotency_keys SET reponse_json=? WHERE utilisateur_id=? AND operation_code=? AND cle=?')->execute([json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), $userId, $operation, $clientRequestId]);
            $db->commit();
        } catch (\Throwable $error) { if ($db->inTransaction()) $db->rollBack(); if ($upload) MediaStorage::delete($upload['key'], $upload['mime'], 'chat'); throw $error; }
        try {
            $recipients = $db->prepare('SELECT utilisateur_id FROM conversation_participants WHERE conversation_id=? AND utilisateur_id<>? AND quitte_le IS NULL AND notifications_actives=1');
            $recipients->execute([$conversationId, $userId]);
            foreach ($recipients->fetchAll(PDO::FETCH_COLUMN) as $recipientId) {
                try {
                    NotificationService::create((int) $recipientId, $member['type'] === 'groupe' ? 'group_message' : 'message', 'nouveaux_messages', $member['type'] === 'groupe' ? 'Nouveau message · ' . ($member['nom'] ?: 'Groupe') : 'Nouveau message privé', 'Une nouvelle discussion t’attend.', '?r=chat&c=' . $conversationId, $conversationId);
                } catch (\Throwable $error) {
                    error_log('[SecretMe Chat] Notification après envoi indisponible (' . $error::class . ').');
                }
            }
        } catch (\Throwable $error) {
            error_log('[SecretMe Chat] Notifications après envoi indisponibles (' . $error::class . ').');
        }
        RealtimeService::publishConversation($conversationId, 'chat:message', ['message' => $message, 'senderId' => $userId]);
        self::respond($response, 201);
    }

    private static function react(PDO $db, int $userId, int $messageId, string $emoji): never
    {
        if (!in_array($emoji, self::EMOJIS, true)) self::fail('invalid_reaction', 'Cette réaction n’est pas disponible.', 422);
        $stmt = $db->prepare('SELECT conversation_id FROM chat_messages WHERE id=? AND supprime_le IS NULL'); $stmt->execute([$messageId]);
        $conversationId = (int) $stmt->fetchColumn();
        if (!$conversationId || !ChatService::membership($db, $conversationId, $userId)) self::fail('message_unavailable', 'Ce message n’est plus disponible.', 404);
        $db->prepare('INSERT INTO chat_message_reactions (message_id,utilisateur_id,emoji) VALUES (?,?,?) ON DUPLICATE KEY UPDATE emoji=VALUES(emoji),cree_le=NOW()')->execute([$messageId, $userId, $emoji]);
        $rows = $db->prepare('SELECT emoji,COUNT(*) AS total,MAX(utilisateur_id=?) AS mine FROM chat_message_reactions WHERE message_id=? GROUP BY emoji ORDER BY emoji');
        $rows->execute([$userId, $messageId]);
        $summary = array_map(static fn (array $row): array => ['emoji' => $row['emoji'], 'total' => (int) $row['total'], 'mine' => (bool) $row['mine']], $rows->fetchAll());
        RealtimeService::publishConversation($conversationId, 'chat:reactions', ['messageId' => $messageId, 'reactions' => $summary]);
        self::respond(['ok' => true, 'data' => ['reactions' => $summary]]);
    }

    private static function markRead(PDO $db, int $userId, int $conversationId, int $before): never
    {
        if (!ChatService::membership($db, $conversationId, $userId)) self::fail('conversation_unavailable', 'Cette conversation n’est plus accessible.', 404);
        self::markReadRows($db, $userId, $conversationId, 1, max(1, $before));
        self::respond(['ok' => true, 'data' => ['read' => true]]);
    }

    private static function markReadRows(PDO $db, int $userId, int $conversationId, int $minimum, int $maximum): void
    {
        if ($maximum < $minimum) return;
        $stmt = $db->prepare('SELECT r.message_id FROM chat_message_reads r JOIN chat_messages m ON m.id=r.message_id JOIN conversation_participants cp ON cp.conversation_id=m.conversation_id AND cp.utilisateur_id=? AND cp.quitte_le IS NULL WHERE r.utilisateur_id=? AND r.lu_le IS NULL AND m.conversation_id=? AND m.id>cp.messages_effaces_jusque AND m.expediteur_id<>? AND m.supprime_le IS NULL AND m.id BETWEEN ? AND ? ORDER BY m.id');
        $stmt->execute([$userId, $userId, $conversationId, $userId, $minimum, $maximum]);
        $ids = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        if (!$ids) return;
        $update = $db->prepare('UPDATE chat_message_reads SET distribue_le=COALESCE(distribue_le,NOW()),lu_le=NOW() WHERE message_id=? AND utilisateur_id=? AND lu_le IS NULL');
        foreach ($ids as $id) $update->execute([$id, $userId]);
        RealtimeService::publishConversation($conversationId, 'chat:receipt', ['messageIds' => $ids, 'userId' => $userId, 'state' => 'lu']);
    }

    private static function media(PDO $db, int $userId, int $messageId): never
    {
        $stmt = $db->prepare('SELECT conversation_id,media_key,media_mime,media_name,supprime_le FROM chat_messages WHERE id=? AND vue_unique=0');
        $stmt->execute([$messageId]);
        $row = $stmt->fetch();
        if (!$row || $row['supprime_le'] || !ChatService::membership($db, (int) $row['conversation_id'], $userId)) self::fail('media_unavailable', 'Ce média n’est plus accessible.', 404);
        $path = MediaStorage::path((string) $row['media_key'], (string) $row['media_mime'], 'chat');
        if (!$path) self::fail('media_expired', 'Ce média n’est plus disponible.', 410);
        self::stream($path, (string) $row['media_mime'], (string) $row['media_name']);
    }

    private static function openOnce(PDO $db, int $userId, int $messageId): never
    {
        $stmt = $db->prepare('SELECT m.conversation_id,m.expediteur_id,m.media_key,m.media_mime,m.supprime_le,v.ouvert_le FROM chat_messages m JOIN chat_message_view_once v ON v.message_id=m.id AND v.utilisateur_id=? WHERE m.id=? AND m.vue_unique=1 AND m.type_contenu IN (\'image\',\'video\')');
        $stmt->execute([$userId, $messageId]);
        $row = $stmt->fetch();
        if (!$row || $row['supprime_le'] || (int) $row['expediteur_id'] === $userId || !ChatService::membership($db, (int) $row['conversation_id'], $userId)) self::fail('media_unavailable', 'Ce contenu n’est plus accessible.', 404);
        if ($row['ouvert_le'] !== null) self::fail('already_opened', 'Ce contenu a déjà été ouvert.', 410);
        $path = MediaStorage::path((string) $row['media_key'], (string) $row['media_mime'], 'chat');
        if (!$path) {
            $db->prepare('UPDATE chat_message_view_once SET ouvert_le=NOW() WHERE message_id=? AND utilisateur_id=? AND ouvert_le IS NULL')->execute([$messageId, $userId]);
            self::fail('media_expired', 'Ce contenu n’est plus disponible.', 410);
        }
        $claim = $db->prepare('UPDATE chat_message_view_once SET ouvert_le=NOW() WHERE message_id=? AND utilisateur_id=? AND ouvert_le IS NULL');
        $claim->execute([$messageId, $userId]);
        if ($claim->rowCount() !== 1) self::fail('already_opened', 'Ce contenu a déjà été ouvert.', 410);
        self::stream($path, (string) $row['media_mime'], 'SecretMe-vue-unique');
    }

    private static function stream(string $path, string $mime, string $name): never
    {
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string) filesize($path));
        header('Content-Disposition: inline; filename*=UTF-8\'\'' . rawurlencode($name));
        header('Cache-Control: no-store, private, max-age=0');
        header('Pragma: no-cache');
        header('X-Content-Type-Options: nosniff');
        readfile($path);
        exit;
    }

    private static function action(PDO $db, int $userId, int $conversationId, string $action): never
    {
        $member = ChatService::membership($db, $conversationId, $userId);
        if (!$member) self::fail('conversation_unavailable', 'Cette conversation n’est plus accessible.', 404);
        if ($action === 'pin') {
            $exists = $db->prepare('SELECT 1 FROM conversations_epinglees WHERE utilisateur_id=? AND conversation_id=?'); $exists->execute([$userId, $conversationId]);
            if (!$exists->fetchColumn()) {
                $limit = FeatureQuotaService::limit($db, $userId, 'conversations_epinglees');
                $count = $db->prepare('SELECT COUNT(*) FROM conversations_epinglees WHERE utilisateur_id=?'); $count->execute([$userId]);
                if ((int) $count->fetchColumn() >= $limit) self::fail('pin_limit', FeatureQuotaService::exceededMessage('conversations_epinglees', $limit), 403);
                $position = $db->prepare('SELECT COALESCE(MAX(position),0)+1 FROM conversations_epinglees WHERE utilisateur_id=?'); $position->execute([$userId]);
                $db->prepare('INSERT INTO conversations_epinglees (utilisateur_id,conversation_id,position) VALUES (?,?,?)')->execute([$userId, $conversationId, (int) $position->fetchColumn()]);
            }
        } elseif ($action === 'unpin') {
            $db->prepare('DELETE FROM conversations_epinglees WHERE utilisateur_id=? AND conversation_id=?')->execute([$userId, $conversationId]);
        } elseif ($action === 'clear') {
            $stmt = $db->prepare('SELECT COALESCE(MAX(id),0) FROM chat_messages WHERE conversation_id=?'); $stmt->execute([$conversationId]);
            $db->prepare('UPDATE conversation_participants SET messages_effaces_jusque=GREATEST(messages_effaces_jusque,?),masquee_le=NULL WHERE conversation_id=? AND utilisateur_id=?')->execute([(int) $stmt->fetchColumn(), $conversationId, $userId]);
        } elseif ($action === 'hide' && $member['type'] === 'direct') {
            $stmt = $db->prepare('SELECT COALESCE(MAX(id),0) FROM chat_messages WHERE conversation_id=?'); $stmt->execute([$conversationId]);
            $db->prepare('UPDATE conversation_participants SET masquee_le=NOW(),messages_effaces_jusque=GREATEST(messages_effaces_jusque,?) WHERE conversation_id=? AND utilisateur_id=?')->execute([(int) $stmt->fetchColumn(), $conversationId, $userId]);
        } elseif ($action === 'notifications') {
            $db->prepare('UPDATE conversation_participants SET notifications_actives=1-notifications_actives WHERE conversation_id=? AND utilisateur_id=?')->execute([$conversationId, $userId]);
        } else self::fail('invalid_action', 'Cette action n’est pas disponible.', 422);
        RealtimeService::publishUser($userId, 'chat:pins:update', ['conversationId' => $conversationId]);
        self::respond(['ok' => true, 'data' => ['action' => $action]]);
    }

    private static function fetchByIds(PDO $db, int $userId, int $conversationId, array $ids): array
    {
        $in = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $db->prepare("SELECT m.id,m.expediteur_id,m.type_contenu,m.contenu,m.media_key,m.media_mime,m.vue_unique,m.cree_le,m.modifie_le,m.supprime_le,m.repond_a_id,vu.ouvert_le AS view_opened,vu.utilisateur_id AS view_recipient,u.pseudonyme,u.email_verifie_le AS sender_email_verified,p.avatar AS sender_avatar,COALESCE(p.nom_affiche,u.pseudonyme,'Compte supprimé') AS sender_name,reply.contenu AS reply_content,reply.type_contenu AS reply_type,(SELECT COUNT(*) FROM conversation_participants cp WHERE cp.conversation_id=m.conversation_id AND cp.utilisateur_id<>m.expediteur_id AND cp.quitte_le IS NULL) AS recipients,(SELECT COUNT(*) FROM chat_message_reads r JOIN conversation_participants cp ON cp.conversation_id=m.conversation_id AND cp.utilisateur_id=r.utilisateur_id AND cp.quitte_le IS NULL WHERE r.message_id=m.id AND r.utilisateur_id<>m.expediteur_id AND r.lu_le IS NOT NULL) AS read_count,(SELECT COUNT(*) FROM chat_message_reads r JOIN conversation_participants cp ON cp.conversation_id=m.conversation_id AND cp.utilisateur_id=r.utilisateur_id AND cp.quitte_le IS NULL WHERE r.message_id=m.id AND r.utilisateur_id<>m.expediteur_id AND r.distribue_le IS NOT NULL) AS delivered,(SELECT COUNT(*) FROM chat_message_view_once vv WHERE vv.message_id=m.id AND vv.ouvert_le IS NOT NULL) AS view_opened_count FROM chat_messages m LEFT JOIN chat_message_view_once vu ON vu.message_id=m.id AND vu.utilisateur_id=? LEFT JOIN utilisateurs u ON u.id=m.expediteur_id LEFT JOIN profils p ON p.utilisateur_id=u.id LEFT JOIN chat_messages reply ON reply.id=m.repond_a_id WHERE m.conversation_id=? AND m.id IN ($in)");
        $stmt->execute(array_merge([$userId, $conversationId], $ids));
        return $stmt->fetchAll();
    }

    private static function reactions(PDO $db, array $messages, int $userId): array
    {
        if (!$messages) return [];
        $ids = array_map(static fn (array $row): int => (int) $row['id'], $messages);
        $in = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $db->prepare("SELECT message_id,emoji,COUNT(*) AS total,MAX(utilisateur_id=?) AS mine FROM chat_message_reactions WHERE message_id IN ($in) GROUP BY message_id,emoji");
        $stmt->execute(array_merge([$userId], $ids));
        $map = [];
        foreach ($stmt->fetchAll() as $reaction) $map[(int) $reaction['message_id']][] = ['emoji' => $reaction['emoji'], 'total' => (int) $reaction['total'], 'mine' => (bool) $reaction['mine']];
        foreach ($messages as &$row) $row['reactions'] = $map[(int) $row['id']] ?? [];
        unset($row);
        return $messages;
    }

    private static function serialize(array $row, int $userId): array
    {
        $mine = (int) $row['expediteur_id'] === $userId;
        $deleted = (bool) $row['supprime_le'];
        $once = (bool) $row['vue_unique'];
        return ['id' => (int) $row['id'], 'senderId' => (int) $row['expediteur_id'], 'senderName' => $row['sender_name'], 'senderVerified' => !empty($row['sender_email_verified']), 'senderAvatarUrl' => !empty($row['sender_avatar']) ? '/index.php?r=profile-avatar&id=' . (int) $row['expediteur_id'] : null, 'content' => $deleted ? 'Ce message a été supprimé.' : (string) ($row['contenu'] ?? ''), 'type' => $row['type_contenu'], 'mediaUrl' => !$deleted && !empty($row['media_key']) && !$once ? '/api/v1/chat/media/' . (int) $row['id'] : null, 'viewOnce' => $once, 'viewOnceRecipient' => $once && $mine && (int) $row['recipients'] > 0, 'viewOnceOpened' => $once && ($mine ? (int) $row['view_opened_count'] > 0 : $row['view_opened'] !== null), 'createdAt' => $row['cree_le'], 'time' => date('H:i', strtotime($row['cree_le'])), 'mine' => $mine, 'edited' => (bool) $row['modifie_le'], 'deleted' => $deleted, 'receipt' => $mine ? ((int) $row['read_count'] > 0 ? 'lu' : ((int) $row['delivered'] > 0 ? 'distribue' : 'envoye')) : null, 'replyTo' => $row['repond_a_id'] ? (int) $row['repond_a_id'] : null, 'replyContent' => $row['reply_content'], 'replyType' => $row['reply_type'], 'reactions' => $row['reactions'] ?? []];
    }

    private static function preview(?string $content, ?string $type): string
    {
        if ($content !== null && $content !== '') return mb_substr($content, 0, 120);
        return match ($type) { 'image' => 'Photo', 'video' => 'Vidéo', 'audio' => 'Message vocal', 'fichier' => 'Fichier', default => '' };
    }

    private static function fail(string $code, string $message, int $status): never
    {
        self::respond(['ok' => false, 'error' => ['code' => $code, 'message' => $message]], $status);
    }

    private static function respond(array $payload, int $status = 200): never
    {
        http_response_code($status);
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }
}
