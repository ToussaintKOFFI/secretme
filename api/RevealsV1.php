<?php
declare(strict_types=1);

namespace SecretMe\Api;

use PDO;
use PDOException;
use SecretMe\Core\Database;
use SecretMe\Services\NotificationService;
use Throwable;

final class RevealsV1
{
    public static function handle(string $method, string $path, array $body, array $user): never
    {
        $db = Database::connection();
        $userId = (int) $user['id'];
        if ($method === 'GET' && $path === 'reveals') self::list($db, $userId);
        if ($method === 'POST' && $path === 'reveals') self::request($db, $userId, (int) ($body['messageId'] ?? 0));
        if ($method === 'POST' && preg_match('#\Areveals/(\d+)/decision\z#', $path, $match)) {
            self::decide($db, $userId, (int) $match[1], (string) ($body['decision'] ?? ''));
        }
        self::respond(['ok' => false, 'error' => ['code' => 'not_found', 'message' => 'Cette route de révélation n’existe pas.']], 404);
    }

    private static function list(PDO $db, int $userId): never
    {
        $db->exec("UPDATE demandes_revelation SET statut='expiree' WHERE statut='en_attente' AND expire_le<=NOW()");
        $stmt = $db->prepare("SELECT d.id,d.message_id,d.statut,d.cree_le,d.expire_le,m.contenu AS message,m.expediteur_id,
            CASE WHEN m.expediteur_id=? OR c.id IS NOT NULL THEN u.pseudonyme ELSE NULL END AS expediteur_pseudo,
            CASE WHEN m.expediteur_id=? OR c.id IS NOT NULL THEN p.nom_affiche ELSE NULL END AS expediteur_nom,
            CASE WHEN d.demandeur_id=? THEN 0 ELSE 1 END AS incoming
            FROM demandes_revelation d JOIN messages_anonymes m ON m.id=d.message_id
            LEFT JOIN utilisateurs u ON u.id=m.expediteur_id LEFT JOIN profils p ON p.utilisateur_id=u.id
            LEFT JOIN consentements_revelation c ON c.demande_id=d.id
            WHERE d.demandeur_id=? OR m.expediteur_id=? ORDER BY d.cree_le DESC,d.id DESC");
        $stmt->execute([$userId, $userId, $userId, $userId, $userId]);
        $items = array_map(static fn (array $row): array => [
            'id' => (int) $row['id'], 'messageId' => (int) $row['message_id'],
            'status' => $row['statut'], 'incoming' => (bool) $row['incoming'],
            'message' => $row['message'], 'createdAt' => $row['cree_le'], 'expiresAt' => $row['expire_le'],
            'senderName' => $row['expediteur_nom'], 'senderUsername' => $row['expediteur_pseudo'],
        ], $stmt->fetchAll());
        self::respond(['ok' => true, 'data' => ['requests' => $items]]);
    }

    private static function request(PDO $db, int $userId, int $messageId): never
    {
        $stmt = $db->prepare("SELECT m.id,m.expediteur_id FROM messages_anonymes m
            JOIN abonnements a ON a.utilisateur_id=m.destinataire_id AND a.statut='actif' AND a.date_fin>NOW()
            JOIN formules_abonnement f ON f.id=a.formule_id AND f.code='plus'
            WHERE m.id=? AND m.destinataire_id=? AND m.est_signe=0 AND m.supprime_le IS NULL");
        $stmt->execute([$messageId, $userId]);
        $message = $stmt->fetch();
        if (!$message) self::fail('reveal_unavailable', 'La révélation nécessite SecretMe Plus et le choix de l’expéditeur.', 403);
        if (!$message['expediteur_id']) self::fail('sender_unavailable', 'Cet expéditeur ne possède pas de compte pouvant recevoir une demande.', 422);

        $pending = $db->prepare("SELECT COUNT(*) FROM demandes_revelation WHERE demandeur_id=? AND statut='en_attente' AND expire_le>NOW()");
        $pending->execute([$userId]);
        if ((int) $pending->fetchColumn() >= 3) self::fail('too_many_pending', 'Tu as déjà trois demandes en attente.', 409);
        $existing = $db->prepare('SELECT id FROM demandes_revelation WHERE message_id=? AND demandeur_id=? LIMIT 1');
        $existing->execute([$messageId, $userId]);
        if ($existing->fetch()) self::fail('reveal_already_requested', 'Une demande existe déjà pour ce secret.', 409);

        try {
            $insert = $db->prepare("INSERT INTO demandes_revelation (message_id,demandeur_id,statut,expire_le) VALUES (?,?,'en_attente',DATE_ADD(NOW(),INTERVAL 7 DAY))");
            $insert->execute([$messageId, $userId]);
        } catch (PDOException $error) {
            if ($error->getCode() === '23000') self::fail('reveal_already_requested', 'Une demande existe déjà pour ce secret.', 409);
            throw $error;
        }

        $requestId = (int) $db->lastInsertId();
        NotificationService::create((int) $message['expediteur_id'], 'revelation', 'revelations', 'Une demande de révélation', 'Une personne te demande de signer ce secret. Tu peux accepter ou refuser.', '?r=reveals');
        self::respond(['ok' => true, 'data' => ['requestId' => $requestId, 'status' => 'en_attente']], 201);
    }

    private static function decide(PDO $db, int $userId, int $requestId, string $decision): never
    {
        if (!in_array($decision, ['acceptee', 'refusee'], true)) self::fail('invalid_decision', 'Choisis d’accepter ou de refuser la demande.', 422);
        $db->beginTransaction();
        try {
            $stmt = $db->prepare("SELECT d.id,d.demandeur_id FROM demandes_revelation d JOIN messages_anonymes m ON m.id=d.message_id
                WHERE d.id=? AND m.expediteur_id=? AND d.statut='en_attente' AND d.expire_le>NOW() FOR UPDATE");
            $stmt->execute([$requestId, $userId]);
            $request = $stmt->fetch();
            if (!$request) {
                $db->rollBack();
                self::fail('reveal_unavailable', 'Cette demande a expiré ou a déjà reçu une réponse.', 404);
            }

            $db->prepare('UPDATE demandes_revelation SET statut=?,reponse_expediteur=?,repondu_le=NOW() WHERE id=?')->execute([$decision, $decision, $requestId]);
            if ($decision === 'acceptee') {
                $db->prepare("INSERT INTO consentements_revelation (demande_id,utilisateur_id,identite_autorisee,preuve_consentement,cree_le) VALUES (?,?, 'pseudonyme,nom_affiche', ?, NOW())")
                    ->execute([$requestId, $userId, hash('sha256', random_bytes(32))]);
            }
            $title = $decision === 'acceptee' ? 'Identité partagée volontairement' : 'Demande de révélation refusée';
            $content = $decision === 'acceptee' ? 'L’expéditeur a accepté de partager son pseudonyme.' : 'L’expéditeur a choisi de garder son anonymat.';
            NotificationService::create((int) $request['demandeur_id'], 'revelation', 'revelations', $title, $content, '?r=reveals');
            $db->commit();
        } catch (Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
        self::respond(['ok' => true, 'data' => ['status' => $decision]]);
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
