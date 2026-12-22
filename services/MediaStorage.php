<?php
declare(strict_types=1);

namespace SecretMe\Services;

final class MediaStorage
{
    private const TYPES = [
        'image/jpeg' => ['jpg', 'image'],
        'image/png' => ['png', 'image'],
        'image/webp' => ['webp', 'image'],
        'video/mp4' => ['mp4', 'video'],
        'video/webm' => ['webm', 'video'],
        'audio/webm' => ['webm', 'audio'],
        'audio/ogg' => ['ogg', 'audio'],
        'audio/mpeg' => ['mp3', 'audio'],
        'application/pdf' => ['pdf', 'file'],
        'text/plain' => ['txt', 'file'],
    ];

    public static function save(array $upload, string $scope, bool $documents = false): ?array
    {
        if (!in_array($scope, ['stories', 'chat', 'avatars'], true)) throw new \InvalidArgumentException('Destination de média invalide.');
        $error = (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_NO_FILE) return null;
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            throw new \InvalidArgumentException('Le fichier dépasse la limite d’envoi configurée dans PHP/WAMP. Choisis un fichier plus léger ou augmente upload_max_filesize et post_max_size.');
        }
        if ($error !== UPLOAD_ERR_OK || empty($upload['tmp_name']) || !is_uploaded_file((string) $upload['tmp_name'])) {
            throw new \InvalidArgumentException('Le fichier n’a pas pu être reçu. Réessaie avec un autre fichier.');
        }
        $size = (int) ($upload['size'] ?? 0);
        $maximumBytes = $scope === 'stories' ? 42_000_000 : ($scope === 'avatars' ? 6_000_000 : 22_000_000);
        if ($size < 1 || $size > $maximumBytes) {
            throw new \InvalidArgumentException('Le fichier dépasse la taille autorisée.');
        }
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file((string) $upload['tmp_name']);
        $mapping = self::TYPES[$mime] ?? null;
        if (!$mapping || (!$documents && !in_array($mapping[1], ['image','video','audio'], true))) {
            throw new \InvalidArgumentException('Ce format de fichier n’est pas pris en charge. Utilise une image, une vidéo, un audio ou un PDF.');
        }
        if ($scope === 'stories' && !in_array($mapping[1], ['image','video'], true)) {
            throw new \InvalidArgumentException('Une story accepte une photo ou une vidéo.');
        }
        if ($scope === 'avatars' && $mapping[1] !== 'image') {
            throw new \InvalidArgumentException('Choisis une image JPEG, PNG ou WebP pour ta photo de profil.');
        }
        if ($mapping[1] === 'image') {
            $image = @getimagesize((string) $upload['tmp_name']);
            if (!$image || (int) $image[0] > 9000 || (int) $image[1] > 9000 || (int) $image[0] * (int) $image[1] > 45_000_000) {
                throw new \InvalidArgumentException('Cette image est invalide ou trop grande en dimensions.');
            }
        }

        $directory = self::directory($scope);
        if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
            throw new \RuntimeException('Le dossier privé de téléversement n’a pas pu être créé.');
        }
        $key = bin2hex(random_bytes(24));
        $path = $directory . DIRECTORY_SEPARATOR . $key . '.' . $mapping[0];
        if (!move_uploaded_file((string) $upload['tmp_name'], $path)) {
            throw new \RuntimeException('Le fichier n’a pas pu être enregistré.');
        }
        @chmod($path, 0640);
        $original = basename((string) ($upload['name'] ?? 'fichier'));
        $original = preg_replace('/[\x00-\x1F\x7F]+/u', '', $original) ?? 'fichier';
        $original = mb_substr(trim($original), 0, 180) ?: 'fichier';
        return ['key' => $key, 'mime' => $mime, 'extension' => $mapping[0], 'type' => $mapping[1], 'name' => $original, 'bytes' => $size, 'path' => $path];
    }

    public static function path(string $key, string $mime, string $scope): ?string
    {
        $mapping = self::TYPES[$mime] ?? null;
        if (!$mapping || !preg_match('/\A[a-f0-9]{48}\z/D', $key) || !in_array($scope, ['stories','chat','avatars'], true)) return null;
        $path = self::directory($scope) . DIRECTORY_SEPARATOR . $key . '.' . $mapping[0];
        return is_file($path) ? $path : null;
    }

    public static function delete(?string $key, ?string $mime, string $scope): void
    {
        if (!$key || !$mime) return;
        $path = self::path($key, $mime, $scope);
        if ($path) @unlink($path);
    }

    private static function directory(string $scope): string
    {
        return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'secretme' . DIRECTORY_SEPARATOR . $scope;
    }
}
