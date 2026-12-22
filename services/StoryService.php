<?php
declare(strict_types=1);

namespace SecretMe\Services;

use PDO;

final class StoryService
{
    public static function purgeExpired(PDO $db): int
    {
        if ((int) $db->query("SELECT GET_LOCK('secretme_story_cleanup_v1',0)")->fetchColumn() !== 1) return 0;
        try {
            $expired = $db->query('SELECT media_key,media_mime FROM stories WHERE expire_le<=NOW()')->fetchAll();
            if (!$expired) return 0;
            $deleted = $db->exec('DELETE FROM stories WHERE expire_le<=NOW()');
            foreach ($expired as $item) MediaStorage::delete($item['media_key'] ?: null,$item['media_mime'] ?: null,'stories');
            return (int) $deleted;
        } finally {
            $db->query("SELECT RELEASE_LOCK('secretme_story_cleanup_v1')");
        }
    }
}
