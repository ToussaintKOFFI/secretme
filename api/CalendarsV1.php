<?php
declare(strict_types=1);

namespace SecretMe\Api;

use DateTimeImmutable;
use PDO;
use SecretMe\Core\Database;
use SecretMe\Services\RealtimeService;

final class CalendarsV1
{
    public static function handle(string $method, string $path, array $body, array $user): never
    {
        $db = Database::connection();
        $userId = (int) $user['id'];
        if ($method === 'GET' && $path === 'calendars') self::list($db, $userId);
        if ($method === 'POST' && $path === 'calendars') self::create($db, $userId, $body);
        if ($method === 'POST' && $path === 'calendars/join') self::join($db, $userId, $body);
        if ($method === 'GET' && $path === 'activities') self::activities($db, $userId);
        if ($method === 'POST' && preg_match('#\Aactivities/(\d+)/rsvp\z#', $path, $match)) self::rsvp($db, $userId, (int) $match[1], $body);
        if (preg_match('#\Acalendars/(\d+)\z#', $path, $match) && $method === 'GET') self::show($db, $userId, (int) $match[1]);
        if (preg_match('#\Acalendars/(\d+)/events\z#', $path, $match) && $method === 'POST') self::createEvent($db, $userId, (int) $match[1], $body);
        self::fail('not_found', 'Cette route de calendrier n’existe pas.', 404);
    }

    private static function list(PDO $db, int $userId): never
    {
        $stmt = $db->prepare('SELECT c.id,c.nom,c.description,c.type,c.code_invitation,(SELECT COUNT(*) FROM membres_calendriers mc2 WHERE mc2.calendrier_id=c.id) AS members,(SELECT COUNT(*) FROM evenements e WHERE e.calendrier_id=c.id AND e.statut=\'publie\') AS events FROM calendriers c JOIN membres_calendriers mine ON mine.calendrier_id=c.id AND mine.utilisateur_id=? ORDER BY c.modifie_le DESC LIMIT 30');
        $stmt->execute([$userId]);
        $items = array_map(static fn (array $row): array => self::calendarRow($row), $stmt->fetchAll());
        self::respond(['ok' => true, 'data' => ['calendars' => $items]]);
    }

    private static function create(PDO $db, int $userId, array $body): never
    {
        $name = trim((string) ($body['name'] ?? ''));
        $type = (string) ($body['type'] ?? 'amis');
        $description = trim((string) ($body['description'] ?? ''));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) self::fail('invalid_name', 'Le nom doit contenir entre 2 et 100 caractères.', 422);
        if (!in_array($type, ['famille', 'amis', 'couple', 'promotion', 'communaute', 'autre'], true)) self::fail('invalid_type', 'Choisis un type de calendrier valide.', 422);
        $db->beginTransaction();
        try {
            $code = strtoupper(bin2hex(random_bytes(6)));
            $db->prepare('INSERT INTO calendriers (createur_id,nom,description,type,code_invitation) VALUES (?,?,?,?,?)')->execute([$userId, $name, mb_substr($description, 0, 500), $type, $code]);
            $id = (int) $db->lastInsertId();
            $db->prepare('INSERT INTO membres_calendriers (calendrier_id,utilisateur_id,role) VALUES (?,?,\'createur\')')->execute([$id, $userId]);
            $db->commit();
        } catch (\Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
        self::show($db, $userId, $id);
    }

    private static function join(PDO $db, int $userId, array $body): never
    {
        $code = strtoupper(preg_replace('/[^A-Z0-9]/', '', (string) ($body['code'] ?? '')) ?? '');
        if (strlen($code) !== 12) self::fail('invalid_invitation', 'Le code d’invitation doit contenir 12 caractères.', 422);
        $stmt = $db->prepare('SELECT id FROM calendriers WHERE code_invitation=? LIMIT 1');
        $stmt->execute([$code]);
        $calendarId = (int) $stmt->fetchColumn();
        if (!$calendarId) self::fail('invitation_not_found', 'Ce code d’invitation est introuvable.', 404);
        $db->prepare('INSERT IGNORE INTO membres_calendriers (calendrier_id,utilisateur_id,role) VALUES (?,?,\'lecteur\')')->execute([$calendarId, $userId]);
        self::publishCalendarUpdate($db, $calendarId, $userId);
        self::show($db, $userId, $calendarId);
    }

    private static function show(PDO $db, int $userId, int $id): never
    {
        $stmt = $db->prepare('SELECT c.id,c.createur_id,c.nom,c.description,c.type,c.code_invitation,mc.role FROM calendriers c JOIN membres_calendriers mc ON mc.calendrier_id=c.id AND mc.utilisateur_id=? WHERE c.id=? LIMIT 1');
        $stmt->execute([$userId, $id]);
        $calendar = $stmt->fetch();
        if (!$calendar) self::fail('calendar_unavailable', 'Ce calendrier ne t’est pas accessible.', 404);
        $events = $db->prepare('SELECT e.id,e.titre,e.type,e.description,e.date_evenement,e.heure,e.lieu,e.budget_estime,e.participants_max,(SELECT COUNT(*) FROM participations_evenements pe WHERE pe.evenement_id=e.id AND pe.reponse=\'oui\') AS participants,(SELECT reponse FROM participations_evenements mine WHERE mine.evenement_id=e.id AND mine.utilisateur_id=?) AS myResponse FROM evenements e WHERE e.calendrier_id=? AND e.statut=\'publie\' ORDER BY COALESCE(e.date_evenement,DATE_ADD(NOW(),INTERVAL 100 YEAR)),e.id DESC LIMIT 40');
        $events->execute([$userId, $id]);
        $members = $db->prepare('SELECT u.id,u.pseudonyme,p.nom_affiche,mc.role FROM membres_calendriers mc JOIN utilisateurs u ON u.id=mc.utilisateur_id LEFT JOIN profils p ON p.utilisateur_id=u.id WHERE mc.calendrier_id=? ORDER BY FIELD(mc.role,\'createur\',\'administrateur\',\'editeur\',\'lecteur\'),mc.rejoint_le');
        $members->execute([$id]);
        $memberRows = array_map(static fn (array $member): array => ['id' => (int) $member['id'], 'name' => (string) ($member['nom_affiche'] ?: $member['pseudonyme']), 'pseudo' => (string) $member['pseudonyme'], 'role' => $member['role']], $members->fetchAll());
        self::respond(['ok' => true, 'data' => ['calendar' => [
            'id' => (int) $calendar['id'], 'creatorId' => (int) $calendar['createur_id'], 'name' => $calendar['nom'], 'description' => $calendar['description'], 'type' => $calendar['type'], 'invitationCode' => $calendar['code_invitation'], 'role' => $calendar['role'],
            'members' => $memberRows, 'events' => array_map(static fn (array $event): array => self::eventRow($event), $events->fetchAll()),
        ]]]);
    }

    private static function createEvent(PDO $db, int $userId, int $calendarId, array $body): never
    {
        $roleStmt = $db->prepare('SELECT role FROM membres_calendriers WHERE calendrier_id=? AND utilisateur_id=?');
        $roleStmt->execute([$calendarId, $userId]);
        $role = $roleStmt->fetchColumn();
        if (!$role) self::fail('calendar_unavailable', 'Ce calendrier ne t’est pas accessible.', 404);
        if (!in_array($role, ['createur', 'administrateur', 'editeur'], true)) self::fail('forbidden', 'Tu n’as pas le droit d’ajouter un événement à ce calendrier.', 403);
        $title = trim((string) ($body['title'] ?? ''));
        $type = (string) ($body['type'] ?? 'sortie');
        if (mb_strlen($title) < 2 || mb_strlen($title) > 120) self::fail('invalid_title', 'Le titre doit contenir entre 2 et 120 caractères.', 422);
        if (!in_array($type, ['anniversaire', 'sortie', 'celebration', 'autre'], true)) self::fail('invalid_type', 'Choisis un type d’événement valide.', 422);
        $date = null;
        try { if (!empty($body['date'])) $date = (new DateTimeImmutable((string) $body['date']))->format('Y-m-d H:i:s'); }
        catch (\Throwable) { self::fail('invalid_date', 'Choisis une date valide.', 422); }
        if ($type !== 'anniversaire' && $date === null) self::fail('date_required', 'Choisis une date pour cet événement.', 422);
        $hour = isset($body['time']) && $body['time'] !== '' ? (string) $body['time'] : null;
        if ($hour !== null && !preg_match('/\A(?:[01]\d|2[0-3]):[0-5]\d\z/', $hour)) self::fail('invalid_time', 'Choisis une heure valide.', 422);
        $budget = is_numeric($body['budget'] ?? null) && (float) $body['budget'] >= 0 ? (float) $body['budget'] : null;
        $max = filter_var($body['maxParticipants'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 2, 'max_range' => 500]]) ?: null;
        $db->prepare('INSERT INTO evenements (createur_id,calendrier_id,titre,type,description,date_evenement,heure,lieu,budget_estime,participants_max,visibilite,statut) VALUES (?,?,?,?,?,?,?,?,?,?,\'calendrier\',\'publie\')')->execute([$userId, $calendarId, $title, mb_substr(trim((string) ($body['description'] ?? '')), 0, 1000), $date, $hour, mb_substr(trim((string) ($body['place'] ?? '')), 0, 180) ?: null, $budget, $max]);
        $id = (int) $db->lastInsertId();
        self::publishCalendarUpdate($db, $calendarId, $userId);
        $stmt = $db->prepare('SELECT e.id,e.titre,e.type,e.description,e.date_evenement,e.heure,e.lieu,e.budget_estime,e.participants_max,0 AS participants,NULL AS myResponse FROM evenements e WHERE e.id=?');
        $stmt->execute([$id]);
        self::respond(['ok' => true, 'data' => ['event' => self::eventRow($stmt->fetch())]], 201);
    }

    private static function activities(PDO $db, int $userId): never
    {
        $stmt = $db->prepare('SELECT e.id,e.titre,e.type,e.description,e.date_evenement,e.heure,e.lieu,e.budget_estime,e.participants_max,c.nom AS calendar_name,(SELECT COUNT(*) FROM participations_evenements pe WHERE pe.evenement_id=e.id AND pe.reponse=\'oui\') AS participants,(SELECT reponse FROM participations_evenements mine WHERE mine.evenement_id=e.id AND mine.utilisateur_id=?) AS myResponse FROM evenements e LEFT JOIN calendriers c ON c.id=e.calendrier_id WHERE e.statut=\'publie\' AND e.visibilite=\'publique\' AND e.date_evenement>=NOW() AND e.type IN (\'sortie\',\'celebration\',\'autre\') ORDER BY e.date_evenement LIMIT 50');
        $stmt->execute([$userId]);
        self::respond(['ok' => true, 'data' => ['activities' => array_map(static function (array $row): array { $item = self::eventRow($row); $item['calendarName'] = $row['calendar_name']; return $item; }, $stmt->fetchAll())]]);
    }

    private static function rsvp(PDO $db, int $userId, int $eventId, array $body): never
    {
        $response = (string) ($body['response'] ?? '');
        if (!in_array($response, ['oui', 'peut_etre', 'non'], true)) self::fail('invalid_response', 'Choisis une réponse valide.', 422);
        $check = $db->prepare('SELECT id FROM evenements WHERE id=? AND statut=\'publie\' AND visibilite=\'publique\'');
        $check->execute([$eventId]);
        if (!$check->fetchColumn()) self::fail('activity_unavailable', 'Cette sortie n’est plus disponible.', 404);
        $db->prepare('INSERT INTO participations_evenements (evenement_id,utilisateur_id,reponse) VALUES (?,?,?) ON DUPLICATE KEY UPDATE reponse=VALUES(reponse)')->execute([$eventId, $userId, $response]);
        self::respond(['ok' => true, 'data' => ['response' => $response]]);
    }

    private static function calendarRow(array $row): array
    {
        return ['id' => (int) $row['id'], 'name' => $row['nom'], 'description' => $row['description'], 'type' => $row['type'], 'invitationCode' => $row['code_invitation'], 'members' => (int) $row['members'], 'events' => (int) $row['events']];
    }

    private static function eventRow(array $row): array
    {
        return ['id' => (int) $row['id'], 'title' => $row['titre'], 'type' => $row['type'], 'description' => $row['description'], 'date' => $row['date_evenement'], 'time' => $row['heure'], 'place' => $row['lieu'], 'budget' => $row['budget_estime'] === null ? null : (float) $row['budget_estime'], 'maxParticipants' => $row['participants_max'] === null ? null : (int) $row['participants_max'], 'participants' => (int) ($row['participants'] ?? 0), 'myResponse' => $row['myResponse'] ?? null];
    }

    private static function publishCalendarUpdate(PDO $db, int $calendarId, int $senderId): void
    {
        $stmt = $db->prepare('SELECT utilisateur_id FROM membres_calendriers WHERE calendrier_id=? AND utilisateur_id<>?');
        $stmt->execute([$calendarId, $senderId]);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $userId) RealtimeService::publishUser((int) $userId, 'calendar:update', ['calendarId' => $calendarId, 'senderId' => $senderId]);
    }

    private static function fail(string $code, string $message, int $status): never { self::respond(['ok' => false, 'error' => ['code' => $code, 'message' => $message]], $status); }
    private static function respond(array $payload, int $status = 200): never { http_response_code($status); echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE); exit; }
}
