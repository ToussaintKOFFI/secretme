<?php
declare(strict_types=1);

namespace SecretMe\Api;

use PDO;
use PDOException;
use SecretMe\Core\Database;
use SecretMe\Services\IdentificationService;
use SecretMe\Services\RealtimeService;

/** Text social features already present in the web app. */
final class SocialV1
{
    public static function handle(string $method, string $path, array $body, array $user): never
    {
        $db = Database::connection(); $userId = (int) $user['id'];
        if ($method === 'GET' && $path === 'truths') self::truths($db, $userId);
        if ($method === 'POST' && $path === 'truths/answer') self::answer($db, $userId, $body);
        if ($method === 'GET' && $path === 'challenges') self::challenges($db, $userId);
        if (preg_match('#\Achallenges/(\d+)/join\z#', $path, $match) && $method === 'POST') self::joinChallenge($db, $userId, (int) $match[1]);
        if ($method === 'GET' && $path === 'posts') self::posts($db, $userId);
        if ($method === 'POST' && $path === 'posts') self::createPost($db, $userId, $body);
        if (preg_match('#\Aposts/(\d+)\z#', $path, $match) && $method === 'DELETE') self::deletePost($db, $userId, (int) $match[1]);
        if ($method === 'GET' && $path === 'polls') self::polls($db, $userId);
        if ($method === 'POST' && $path === 'polls') self::createPoll($db, $userId, $body);
        if (preg_match('#\Apolls/(\d+)/vote\z#', $path, $match) && $method === 'POST') self::vote($db, $userId, (int) $match[1], (int) ($body['optionId'] ?? 0));
        self::fail('not_found', 'Cette route communautaire n’existe pas.', 404);
    }

    private static function truths(PDO $db, int $userId): never
    {
        $question = $db->query('SELECT id,question,date_fin FROM questions_journalieres WHERE actif=1 AND date_debut<=CURDATE() AND date_fin>=CURDATE() ORDER BY date_debut DESC LIMIT 1')->fetch();
        $answer = null;
        if ($question) {
            $stmt = $db->prepare('SELECT reponse,publique,cree_le FROM participations_questions WHERE question_id=? AND utilisateur_id=?');
            $stmt->execute([(int) $question['id'], $userId]); $answer = $stmt->fetch() ?: null;
        }
        self::respond(['ok' => true, 'data' => ['question' => $question ? ['id' => (int) $question['id'], 'question' => $question['question'], 'dateFin' => $question['date_fin']] : null, 'answer' => $answer]]);
    }

    private static function answer(PDO $db, int $userId, array $body): never
    {
        $questionId = (int) ($body['questionId'] ?? 0); $answer = mb_substr(trim((string) ($body['answer'] ?? '')), 0, 500); $public = filter_var($body['public'] ?? false, FILTER_VALIDATE_BOOL);
        if ($answer === '') self::fail('empty_answer', 'Écris une réponse avant de l’enregistrer.', 422);
        $check = $db->prepare('SELECT id FROM questions_journalieres WHERE id=? AND actif=1 AND date_debut<=CURDATE() AND date_fin>=CURDATE()'); $check->execute([$questionId]);
        if (!$check->fetchColumn()) self::fail('question_closed', 'Cette question n’est plus ouverte.', 404);
        $db->prepare('INSERT INTO participations_questions (question_id,utilisateur_id,reponse,publique) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE reponse=VALUES(reponse),publique=VALUES(publique)')->execute([$questionId, $userId, $answer, $public ? 1 : 0]);
        if ($public) RealtimeService::publishFeed('truth:update', ['questionId' => $questionId, 'senderId' => $userId, 'url' => '?r=truths']);
        self::respond(['ok' => true, 'data' => ['saved' => true, 'public' => $public]]);
    }

    private static function challenges(PDO $db, int $userId): never
    {
        $stmt = $db->prepare('SELECT d.id,d.titre,d.description,d.date_debut,d.date_fin,p.statut AS participation FROM defis d LEFT JOIN participations_defis p ON p.defi_id=d.id AND p.utilisateur_id=? WHERE d.actif=1 AND d.date_fin>=CURDATE() ORDER BY d.date_debut DESC LIMIT 30');
        $stmt->execute([$userId]);
        $items = array_map(static fn (array $row): array => ['id' => (int) $row['id'], 'title' => $row['titre'], 'description' => $row['description'], 'starts' => $row['date_debut'], 'ends' => $row['date_fin'], 'status' => $row['participation']], $stmt->fetchAll());
        self::respond(['ok' => true, 'data' => ['challenges' => $items]]);
    }

    private static function joinChallenge(PDO $db, int $userId, int $challengeId): never
    {
        $stmt = $db->prepare('SELECT id FROM defis WHERE id=? AND actif=1 AND date_debut<=CURDATE() AND date_fin>=CURDATE()'); $stmt->execute([$challengeId]);
        if (!$stmt->fetchColumn()) self::fail('challenge_closed', 'Ce défi n’est plus ouvert.', 404);
        $db->prepare('INSERT IGNORE INTO participations_defis (defi_id,utilisateur_id,statut) VALUES (?,?,\'inscrit\')')->execute([$challengeId, $userId]);
        self::respond(['ok' => true, 'data' => ['participating' => true]]);
    }

    private static function posts(PDO $db, int $userId): never
    {
        $stmt = $db->prepare("SELECT p.id,p.utilisateur_id,p.contenu,p.visibilite,p.cree_le,u.pseudonyme,COALESCE(pr.nom_affiche,u.pseudonyme) AS nom_affiche FROM publications p JOIN utilisateurs u ON u.id=p.utilisateur_id JOIN profils pr ON pr.utilisateur_id=u.id WHERE p.statut='publiee' AND (p.utilisateur_id=? OR p.visibilite='publique') ORDER BY p.cree_le DESC LIMIT 40");
        $stmt->execute([$userId]); $posts = $stmt->fetchAll();
        if ($posts) {
            $ids = array_map(static fn (array $post): int => (int) $post['id'], $posts); $in = implode(',', array_fill(0, count($ids), '?'));
            $tags = $db->prepare("SELECT i.id,i.publication_id,i.utilisateur_id,i.statut,u.pseudonyme,COALESCE(p.nom_affiche,u.pseudonyme) AS nom_affiche FROM identifications i JOIN utilisateurs u ON u.id=i.utilisateur_id LEFT JOIN profils p ON p.utilisateur_id=u.id WHERE i.publication_id IN ($in) AND (i.statut='approuvee' OR (i.statut='en_attente' AND (i.auteur_id=? OR i.utilisateur_id=?))) ORDER BY i.cree_le");
            $tags->execute(array_merge($ids, [$userId, $userId])); $byPost = [];
            foreach ($tags->fetchAll() as $tag) $byPost[(int) $tag['publication_id']][] = ['id' => (int) $tag['id'], 'userId' => (int) $tag['utilisateur_id'], 'pseudo' => $tag['pseudonyme'], 'name' => $tag['nom_affiche'], 'status' => $tag['statut']];
            foreach ($posts as &$post) $post = ['id' => (int) $post['id'], 'userId' => (int) $post['utilisateur_id'], 'name' => $post['nom_affiche'], 'pseudo' => $post['pseudonyme'], 'content' => $post['contenu'], 'visibility' => $post['visibilite'], 'createdAt' => $post['cree_le'], 'mine' => (int) $post['utilisateur_id'] === $userId, 'identifications' => $byPost[(int) $post['id']] ?? []];
            unset($post);
        }
        self::respond(['ok' => true, 'data' => ['posts' => $posts]]);
    }

    private static function createPost(PDO $db, int $userId, array $body): never
    {
        $content = mb_substr(trim((string) ($body['content'] ?? '')), 0, 2000); $visibility = (string) ($body['visibility'] ?? 'publique');
        $targets = self::arrayValue($body['identifications'] ?? []);
        if (mb_strlen($content) < 2 || !in_array($visibility, ['publique', 'privee'], true)) self::fail('invalid_post', 'Écris une publication et choisis sa visibilité.', 422);
        $key = self::clientRequestKey($body); $operation = 'social.post.create';
        self::replayIfCached($db, $userId, $operation, $key);
        $db->beginTransaction();
        try {
            $db->prepare('INSERT INTO api_idempotency_keys (utilisateur_id,operation_code,cle,expire_le) VALUES (?,?,?,DATE_ADD(NOW(),INTERVAL 7 DAY))')->execute([$userId, $operation, $key]);
            $db->prepare("INSERT INTO publications (utilisateur_id,contenu,visibilite,statut) VALUES (?,?,?,'publiee')")->execute([$userId, $content, $visibility]);
            $postId = (int) $db->lastInsertId();
            $identifications = IdentificationService::store($db, $userId, 'publication', $postId, $targets, $content, $visibility);
            $response = ['ok' => true, 'data' => ['postId' => $postId]];
            $db->prepare('UPDATE api_idempotency_keys SET reponse_json=? WHERE utilisateur_id=? AND operation_code=? AND cle=?')->execute([json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $userId, $operation, $key]);
            $db->commit();
        } catch (\DomainException $error) {
            if ($db->inTransaction()) $db->rollBack(); self::fail('invalid_identification', $error->getMessage(), 422);
        } catch (PDOException $error) {
            if ($db->inTransaction()) $db->rollBack();
            if ((string) $error->getCode() === '23000') self::replayIfCached($db, $userId, $operation, $key);
            throw $error;
        } catch (\Throwable $error) { if ($db->inTransaction()) $db->rollBack(); throw $error; }
        IdentificationService::notify($db, $userId, 'publication', $postId, $identifications);
        if ($visibility === 'publique') RealtimeService::publishFeed('post:new', ['id' => $postId, 'senderId' => $userId, 'url' => '?r=posts']);
        self::respond($response, 201);
    }

    private static function deletePost(PDO $db, int $userId, int $postId): never
    {
        $stmt = $db->prepare("UPDATE publications SET statut='supprimee' WHERE id=? AND utilisateur_id=? AND statut<>'supprimee'"); $stmt->execute([$postId, $userId]);
        if (!$stmt->rowCount()) self::fail('post_unavailable', 'Cette publication ne t’appartient pas ou a déjà été supprimée.', 404);
        self::respond(['ok' => true, 'data' => ['deleted' => true]]);
    }

    private static function polls(PDO $db, int $userId): never
    {
        $stmt = $db->prepare('SELECT s.id,s.utilisateur_id,s.question,s.expire_le,s.cree_le,COALESCE(p.nom_affiche,u.pseudonyme) AS nom_affiche,u.pseudonyme,EXISTS(SELECT 1 FROM reponses_sondages v WHERE v.sondage_id=s.id AND v.utilisateur_id=?) AS a_vote,(SELECT option_id FROM reponses_sondages v WHERE v.sondage_id=s.id AND v.utilisateur_id=? LIMIT 1) AS mon_option FROM sondages s JOIN utilisateurs u ON u.id=s.utilisateur_id JOIN profils p ON p.utilisateur_id=s.utilisateur_id WHERE s.expire_le IS NULL OR s.expire_le>NOW() ORDER BY s.cree_le DESC LIMIT 40');
        $stmt->execute([$userId, $userId]); $polls = $stmt->fetchAll(); $optionsQuery = $db->prepare('SELECT o.id,o.texte,(SELECT COUNT(*) FROM reponses_sondages v WHERE v.option_id=o.id) AS votes FROM options_sondages o WHERE o.sondage_id=? ORDER BY o.ordre');
        foreach ($polls as &$poll) {
            $optionsQuery->execute([(int) $poll['id']]);
            $options = array_map(static fn (array $row): array => ['id' => (int) $row['id'], 'text' => $row['texte'], 'votes' => (int) $row['votes']], $optionsQuery->fetchAll());
            $poll = ['id' => (int) $poll['id'], 'userId' => (int) $poll['utilisateur_id'], 'name' => $poll['nom_affiche'], 'pseudo' => $poll['pseudonyme'], 'question' => $poll['question'], 'expiresAt' => $poll['expire_le'], 'createdAt' => $poll['cree_le'], 'voted' => (bool) $poll['a_vote'], 'myOptionId' => $poll['mon_option'] ? (int) $poll['mon_option'] : null, 'options' => $options, 'total' => array_sum(array_map(static fn (array $option): int => $option['votes'], $options))];
        }
        unset($poll);
        self::respond(['ok' => true, 'data' => ['polls' => $polls]]);
    }

    private static function createPoll(PDO $db, int $userId, array $body): never
    {
        $question = mb_substr(trim((string) ($body['question'] ?? '')), 0, 240);
        $options = array_values(array_filter(array_map(static fn ($value): string => mb_substr(trim((string) $value), 0, 120), self::arrayValue($body['options'] ?? [])), static fn (string $value): bool => $value !== ''));
        if (mb_strlen($question) < 4 || count($options) < 2 || count($options) > 4) self::fail('invalid_poll', 'Une question et deux à quatre choix sont nécessaires.', 422);
        $key = self::clientRequestKey($body); $operation = 'social.poll.create';
        self::replayIfCached($db, $userId, $operation, $key);
        $db->beginTransaction();
        try {
            $db->prepare('INSERT INTO api_idempotency_keys (utilisateur_id,operation_code,cle,expire_le) VALUES (?,?,?,DATE_ADD(NOW(),INTERVAL 7 DAY))')->execute([$userId, $operation, $key]);
            $db->prepare('INSERT INTO sondages (utilisateur_id,question,expire_le) VALUES (?,?,DATE_ADD(NOW(),INTERVAL 7 DAY))')->execute([$userId, $question]);
            $pollId = (int) $db->lastInsertId(); $add = $db->prepare('INSERT INTO options_sondages (sondage_id,texte,ordre) VALUES (?,?,?)');
            foreach ($options as $index => $option) $add->execute([$pollId, $option, $index + 1]);
            $response = ['ok' => true, 'data' => ['pollId' => $pollId]];
            $db->prepare('UPDATE api_idempotency_keys SET reponse_json=? WHERE utilisateur_id=? AND operation_code=? AND cle=?')->execute([json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $userId, $operation, $key]);
            $db->commit();
        } catch (PDOException $error) {
            if ($db->inTransaction()) $db->rollBack();
            if ((string) $error->getCode() === '23000') self::replayIfCached($db, $userId, $operation, $key);
            throw $error;
        } catch (\Throwable $error) { if ($db->inTransaction()) $db->rollBack(); throw $error; }
        RealtimeService::publishFeed('poll:update', ['pollId' => $pollId, 'senderId' => $userId, 'url' => '?r=polls']);
        self::respond($response, 201);
    }

    private static function vote(PDO $db, int $userId, int $pollId, int $optionId): never
    {
        $check = $db->prepare('SELECT s.id FROM sondages s JOIN options_sondages o ON o.sondage_id=s.id WHERE s.id=? AND o.id=? AND s.utilisateur_id<>? AND (s.expire_le IS NULL OR s.expire_le>NOW())');
        $check->execute([$pollId, $optionId, $userId]);
        if (!$check->fetchColumn()) self::fail('option_unavailable', 'Ce choix n’est plus disponible.', 404);
        $prior = $db->prepare('SELECT id FROM reponses_sondages WHERE sondage_id=? AND utilisateur_id=?'); $prior->execute([$pollId, $userId]);
        if ($prior->fetchColumn()) self::fail('already_voted', 'Tu as déjà répondu à ce sondage.', 409);
        try { $db->prepare('INSERT INTO reponses_sondages (sondage_id,option_id,utilisateur_id) VALUES (?,?,?)')->execute([$pollId, $optionId, $userId]); }
        catch (PDOException $error) { if ((string) $error->getCode() === '23000') self::fail('already_voted', 'Tu as déjà répondu à ce sondage.', 409); throw $error; }
        RealtimeService::publishFeed('poll:update', ['pollId' => $pollId, 'senderId' => $userId, 'url' => '?r=polls']);
        self::respond(['ok' => true, 'data' => ['voted' => true, 'optionId' => $optionId]]);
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
        if ($response !== false) self::fail('request_processing', 'Cette opération est toujours en cours de synchronisation. Actualise avant de réessayer.', 409);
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
