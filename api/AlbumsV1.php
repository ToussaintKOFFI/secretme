<?php
declare(strict_types=1);

namespace SecretMe\Api;

use DateTimeImmutable;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use SecretMe\Core\Database;
use SecretMe\Services\RealtimeService;

final class AlbumsV1
{
    private const MAX_PHOTO_BYTES = 6291456;
    private const PHOTO_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    public static function handle(string $method, string $path, array $body, array $user): never
    {
        $db = Database::connection();
        $userId = (int) $user['id'];
        if ($method === 'GET' && $path === 'albums') self::list($db, $userId);
        if ($method === 'POST' && $path === 'albums') self::create($db, $userId, $body);
        if ($method === 'GET' && preg_match('#\Aalbums/memories/(\d+)/media\z#', $path, $match)) self::photo($db, $userId, (int) $match[1]);
        if ($method === 'GET' && preg_match('#\Aalbums/(\d+)\z#', $path, $match)) self::show($db, $userId, (int) $match[1]);
        if ($method === 'POST' && preg_match('#\Aalbums/(\d+)/memories\z#', $path, $match)) self::addMemory($db, $userId, (int) $match[1], $body);
        self::fail('not_found', 'Cette route de souvenir n’existe pas.', 404);
    }

    private static function list(PDO $db, int $userId): never
    {
        $calendars = $db->prepare("SELECT c.id,c.nom FROM calendriers c JOIN membres_calendriers mc ON mc.calendrier_id=c.id AND mc.utilisateur_id=? WHERE mc.role IN ('createur','administrateur','editeur') ORDER BY c.nom");
        $calendars->execute([$userId]);
        $stmt = $db->prepare('SELECT a.id,a.calendrier_id,a.titre,a.description,c.nom AS calendar_name,(SELECT COUNT(*) FROM souvenirs_albums s WHERE s.album_id=a.id) AS memories FROM albums a JOIN calendriers c ON c.id=a.calendrier_id JOIN membres_calendriers mc ON mc.calendrier_id=c.id AND mc.utilisateur_id=? ORDER BY a.modifie_le DESC');
        $stmt->execute([$userId]);
        self::respond(['ok' => true, 'data' => ['calendars' => array_map(static fn (array $row): array => ['id' => (int) $row['id'], 'name' => $row['nom']], $calendars->fetchAll()), 'albums' => array_map(static fn (array $row): array => ['id' => (int) $row['id'], 'calendarId' => (int) $row['calendrier_id'], 'title' => $row['titre'], 'description' => $row['description'], 'calendarName' => $row['calendar_name'], 'memories' => (int) $row['memories']], $stmt->fetchAll())]]);
    }

    private static function create(PDO $db, int $userId, array $body): never
    {
        $calendarId = (int) ($body['calendarId'] ?? 0);
        $title = trim((string) ($body['title'] ?? ''));
        $allowed = $db->prepare("SELECT 1 FROM membres_calendriers WHERE calendrier_id=? AND utilisateur_id=? AND role IN ('createur','administrateur','editeur')");
        $allowed->execute([$calendarId, $userId]);
        if (!$allowed->fetchColumn() || mb_strlen($title) < 2 || mb_strlen($title) > 120) self::fail('invalid_album', 'Choisis un calendrier où tu peux ajouter un album et donne-lui un nom.', 422);
        $db->prepare('INSERT INTO albums (calendrier_id,createur_id,titre,description) VALUES (?,?,?,?)')->execute([$calendarId, $userId, $title, mb_substr(trim((string) ($body['description'] ?? '')), 0, 500)]);
        $id = (int) $db->lastInsertId();
        self::publish($db, $id, $calendarId, $userId);
        self::show($db, $userId, $id);
    }

    private static function show(PDO $db, int $userId, int $id): never
    {
        $stmt = $db->prepare('SELECT a.id,a.calendrier_id,a.createur_id,a.titre,a.description,c.nom AS calendar_name FROM albums a JOIN calendriers c ON c.id=a.calendrier_id JOIN membres_calendriers mc ON mc.calendrier_id=c.id AND mc.utilisateur_id=? WHERE a.id=? LIMIT 1');
        $stmt->execute([$userId, $id]);
        $album = $stmt->fetch();
        if (!$album) self::fail('album_unavailable', 'Cet album ne t’est pas accessible.', 404);
        $rows = $db->prepare('SELECT s.id,s.utilisateur_id,s.titre,s.contenu,s.date_souvenir,s.lieu,s.media_fichier,s.media_type,s.cree_le,u.pseudonyme,p.nom_affiche FROM souvenirs_albums s JOIN utilisateurs u ON u.id=s.utilisateur_id LEFT JOIN profils p ON p.utilisateur_id=u.id WHERE s.album_id=? ORDER BY COALESCE(s.date_souvenir,DATE(s.cree_le)) DESC,s.cree_le DESC');
        $rows->execute([$id]);
        $members = $db->prepare("SELECT role FROM membres_calendriers WHERE calendrier_id=? AND utilisateur_id=?"); $members->execute([$album['calendrier_id'], $userId]);
        $role = (string) $members->fetchColumn();
        $memories = array_map(static fn (array $row): array => ['id' => (int) $row['id'], 'userId' => (int) $row['utilisateur_id'], 'title' => $row['titre'], 'content' => $row['contenu'], 'date' => $row['date_souvenir'], 'place' => $row['lieu'], 'author' => (string) ($row['nom_affiche'] ?: $row['pseudonyme']), 'mediaUrl' => $row['media_fichier'] ? 'api/v1/albums/memories/' . (int) $row['id'] . '/media' : null], $rows->fetchAll());
        self::respond(['ok' => true, 'data' => ['album' => ['id' => (int) $album['id'], 'calendarId' => (int) $album['calendrier_id'], 'creatorId' => (int) $album['createur_id'], 'title' => $album['titre'], 'description' => $album['description'], 'calendarName' => $album['calendar_name'], 'canAdd' => in_array($role, ['createur', 'administrateur', 'editeur'], true), 'memories' => $memories]]]);
    }

    private static function addMemory(PDO $db, int $userId, int $albumId, array $body): never
    {
        $allowed = $db->prepare('SELECT a.id,a.calendrier_id FROM albums a JOIN membres_calendriers mc ON mc.calendrier_id=a.calendrier_id WHERE a.id=? AND mc.utilisateur_id=?');
        $allowed->execute([$albumId, $userId]);
        $album = $allowed->fetch();
        $title = trim((string) ($body['title'] ?? ''));
        if (!$album || mb_strlen($title) < 2 || mb_strlen($title) > 120) self::fail('invalid_memory', 'Vérifie le titre et l’accès à cet album.', 422);
        $date = trim((string) ($body['date'] ?? ''));
        $dateValue = null;
        if ($date !== '') {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
            $errors = DateTimeImmutable::getLastErrors();
            if (!$parsed || (is_array($errors) && ($errors['warning_count'] || $errors['error_count']))) self::fail('invalid_date', 'La date du souvenir n’est pas valide.', 422);
            $dateValue = $parsed->format('Y-m-d');
        }
        $media = null;
        if (isset($_FILES['photo']) && (int) ($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            try { $media = self::storePhoto($_FILES['photo']); }
            catch (InvalidArgumentException|RuntimeException $error) { self::fail('invalid_photo', $error->getMessage(), 422); }
        }
        try {
            $db->prepare('INSERT INTO souvenirs_albums (album_id,utilisateur_id,titre,contenu,date_souvenir,lieu,media_fichier,media_type,media_octets) VALUES (?,?,?,?,?,?,?,?,?)')->execute([$albumId, $userId, $title, mb_substr(trim((string) ($body['content'] ?? '')), 0, 1000), $dateValue, mb_substr(trim((string) ($body['place'] ?? '')), 0, 180) ?: null, $media['key'] ?? null, $media['type'] ?? null, $media['bytes'] ?? null]);
        } catch (\Throwable $error) {
            if ($media && is_file($media['path'])) unlink($media['path']);
            throw $error;
        }
        self::publish($db, $albumId, (int) $album['calendrier_id'], $userId);
        self::show($db, $userId, $albumId);
    }

    private static function storePhoto(array $upload): array
    {
        if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($upload['tmp_name'] ?? ''))) throw new InvalidArgumentException('La photo n’a pas pu être reçue. Réessaie avec un fichier plus petit.');
        $bytes = (int) ($upload['size'] ?? 0);
        if ($bytes < 1 || $bytes > self::MAX_PHOTO_BYTES) throw new InvalidArgumentException('Choisis une photo de 6 Mo maximum.');
        $tmp = (string) $upload['tmp_name'];
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($tmp);
        $image = @getimagesize($tmp);
        if (!in_array($mime, self::PHOTO_TYPES, true) || !$image || ($image['mime'] ?? '') !== $mime) throw new InvalidArgumentException('Formats acceptés : JPEG, PNG ou WebP.');
        if ((int) $image[0] > 7000 || (int) $image[1] > 7000 || (int) $image[0] * (int) $image[1] > 40000000) throw new InvalidArgumentException('Cette image est trop grande en dimensions.');
        $directory = dirname(__DIR__) . '/storage/albums';
        if (!is_dir($directory) && !mkdir($directory, 0770, true) && !is_dir($directory)) throw new RuntimeException('Le dossier sécurisé des photos ne peut pas être créé.');
        $key = bin2hex(random_bytes(24)); $path = $directory . '/' . $key;
        if (!move_uploaded_file($tmp, $path)) throw new RuntimeException('La photo n’a pas pu être enregistrée. Vérifie les droits du dossier du projet.');
        return ['key' => $key, 'type' => $mime, 'bytes' => $bytes, 'path' => $path];
    }

    private static function photo(PDO $db, int $userId, int $memoryId): never
    {
        $stmt = $db->prepare('SELECT s.media_fichier,s.media_type,s.media_octets FROM souvenirs_albums s JOIN albums a ON a.id=s.album_id JOIN membres_calendriers mc ON mc.calendrier_id=a.calendrier_id AND mc.utilisateur_id=? WHERE s.id=? LIMIT 1');
        $stmt->execute([$userId, $memoryId]);
        $photo = $stmt->fetch();
        if (!$photo || !preg_match('/\A[a-f0-9]{48}\z/i', (string) $photo['media_fichier']) || !in_array($photo['media_type'], self::PHOTO_TYPES, true)) self::fail('media_unavailable', 'Cette photo n’est pas disponible.', 404);
        $path = dirname(__DIR__) . '/storage/albums/' . $photo['media_fichier'];
        if (!is_file($path)) self::fail('media_unavailable', 'Cette photo n’est pas disponible.', 404);
        header('Content-Type: ' . $photo['media_type']); header('Content-Length: ' . (int) $photo['media_octets']); header('Cache-Control: private, no-store, max-age=0'); header('Content-Disposition: inline; filename="souvenir"');
        readfile($path); exit;
    }

    private static function publish(PDO $db, int $albumId, int $calendarId, int $senderId): void
    {
        $stmt = $db->prepare('SELECT utilisateur_id FROM membres_calendriers WHERE calendrier_id=? AND utilisateur_id<>?'); $stmt->execute([$calendarId, $senderId]);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $userId) RealtimeService::publishUser((int) $userId, 'album:update', ['albumId' => $albumId, 'calendarId' => $calendarId, 'senderId' => $senderId]);
    }

    private static function fail(string $code, string $message, int $status): never { self::respond(['ok' => false, 'error' => ['code' => $code, 'message' => $message]], $status); }
    private static function respond(array $payload, int $status = 200): never { http_response_code($status); echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE); exit; }
}
