<?php
declare(strict_types=1);

namespace SecretMe\Services;

use PDO;

final class FeatureQuotaService
{
    public static function planCode(PDO $db, int $userId): string
    {
        $stmt = $db->prepare("SELECT f.code FROM abonnements a JOIN formules_abonnement f ON f.id=a.formule_id WHERE a.utilisateur_id=? AND a.statut='actif' AND a.date_fin>NOW() AND f.actif=1 ORDER BY a.date_fin DESC LIMIT 1");
        $stmt->execute([$userId]);
        $code = $stmt->fetchColumn();
        return is_string($code) ? $code : 'gratuit';
    }

    public static function limit(PDO $db, int $userId, string $feature): int
    {
        $plan = self::planCode($db, $userId);
        $stmt = $db->prepare('SELECT limite,active FROM feature_quotas WHERE formule_code=? AND fonctionnalite=?');
        $stmt->execute([$plan, $feature]);
        $quota = $stmt->fetch();
        if ($quota) return (int) $quota['active'] === 1 ? (int) $quota['limite'] : 0;

        $stmt->execute(['gratuit', $feature]);
        $quota = $stmt->fetch();
        return $quota && (int) $quota['active'] === 1 ? (int) $quota['limite'] : 0;
    }

    public static function exceededMessage(string $feature, int $limit): string
    {
        return match ($feature) {
            'mentions_publication', 'mentions_story' => 'Vous avez atteint la limite de ' . $limit . ' identifications. Passez à SecretMe Plus pour profiter de davantage d’identifications.',
            'conversations_epinglees' => 'Vous avez atteint la limite de ' . $limit . ' conversations épinglées. Passez à SecretMe Plus pour épingler davantage de discussions.',
            default => 'La limite de cette fonctionnalité a été atteinte.',
        };
    }
}
