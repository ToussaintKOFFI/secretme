<?php
declare(strict_types=1);

namespace SecretMe\Api;

use PDO;
use SecretMe\Core\Database;
use SecretMe\Services\SurpriseService;

final class SurprisesV1
{
    public static function handle(string $method, string $path, array $body, array $user): never
    {
        $db = Database::connection();
        $userId = (int) $user['id'];
        if ($method === 'GET' && $path === 'surprises') self::list($db, $userId);
        if ($method === 'POST' && preg_match('#\Asurprises/(\d+)/open\z#', $path, $match)) self::open($db, $userId, (int) $match[1]);
        if ($method === 'POST' && preg_match('#\Asurprises/(\d+)/reaction\z#', $path, $match)) self::react($db, $userId, (int) $match[1], (string) ($body['reaction'] ?? 'coeur'));
        self::respond(['ok' => false, 'error' => ['code' => 'not_found', 'message' => 'Cette route de surprise n’existe pas.']], 404);
    }

    private static function list(PDO $db, int $userId): never
    {
        $items = array_map(static fn (array $row): array => [
            'id' => (int) $row['id'], 'number' => (int) $row['numero_case'], 'category' => $row['categorie'],
            'opened' => $row['ouverte_le'] !== null, 'content' => $row['ouverte_le'] !== null ? $row['contenu'] : null,
            'reaction' => $row['reaction'],
        ], SurpriseService::todayForUser($userId));
        self::respond(['ok' => true, 'data' => ['cases' => $items, 'available' => count(array_filter($items, static fn (array $item): bool => !$item['opened']))]]);
    }

    private static function open(PDO $db, int $userId, int $caseId): never
    {
        SurpriseService::ensureToday($userId);
        $db->prepare('UPDATE surprises_quotidiennes SET ouverte_le=COALESCE(ouverte_le,NOW()) WHERE id=? AND utilisateur_id=? AND date_jour=?')->execute([$caseId, $userId, date('Y-m-d')]);
        $stmt = $db->prepare('SELECT id,numero_case,categorie,contenu,ouverte_le,reaction FROM surprises_quotidiennes WHERE id=? AND utilisateur_id=? AND date_jour=? LIMIT 1');
        $stmt->execute([$caseId, $userId, date('Y-m-d')]);
        $row = $stmt->fetch();
        if (!$row) self::fail('surprise_unavailable', 'Cette surprise n’est plus disponible.', 404);
        self::respond(['ok' => true, 'data' => ['surprise' => [
            'id' => (int) $row['id'], 'number' => (int) $row['numero_case'], 'category' => $row['categorie'],
            'opened' => $row['ouverte_le'] !== null, 'content' => $row['contenu'], 'reaction' => $row['reaction'],
        ]]]);
    }

    private static function react(PDO $db, int $userId, int $caseId, string $reaction): never
    {
        if (!in_array($reaction, ['coeur', 'etoile'], true)) self::fail('invalid_reaction', 'Cette réaction n’est pas disponible.', 422);
        $stmt = $db->prepare('UPDATE surprises_quotidiennes SET reaction=? WHERE id=? AND utilisateur_id=? AND date_jour=? AND ouverte_le IS NOT NULL');
        $stmt->execute([$reaction, $caseId, $userId, date('Y-m-d')]);
        if (!$stmt->rowCount()) {
            $check = $db->prepare('SELECT 1 FROM surprises_quotidiennes WHERE id=? AND utilisateur_id=? AND date_jour=? AND ouverte_le IS NOT NULL');
            $check->execute([$caseId, $userId, date('Y-m-d')]);
            if (!$check->fetchColumn()) self::fail('surprise_unavailable', 'Ouvre cette case avant de réagir.', 404);
        }
        self::respond(['ok' => true, 'data' => ['reaction' => $reaction]]);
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
