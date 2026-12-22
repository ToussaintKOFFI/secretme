<?php
declare(strict_types=1);

namespace SecretMe\Services;

use SecretMe\Core\Database;

final class SurpriseService
{
    private const CASES = [
        ['message', 'Tu mérites qu’on célèbre tout ce que tu es.'],
        ['verite', 'Ta façon d’écouter fait du bien autour de toi.'],
        ['message', 'Quelqu’un aime ton rire plus qu’il ne te le dira.'],
        ['surprise', 'Les petits pas que tu fais comptent aussi.'],
        ['message', 'La gentillesse que tu offres reste dans les souvenirs.'],
        ['verite', 'Tu as le droit de prendre ton temps.'],
        ['message', 'Tu rends ma vie plus belle ! Merci d’être toi ❤️'],
        ['surprise', 'Quelqu’un est fier de la personne que tu deviens.'],
        ['message', 'Ta présence rend les journées moins lourdes.'],
        ['surprise', 'Aujourd’hui, fais une place à une nouvelle joie.'],
        ['verite', 'Ce que tu ressens mérite d’être entendu.'],
        ['message', 'Un petit mot sincère peut changer toute une journée.'],
    ];

    public static function ensureToday(int $userId): void
    {
        $db = Database::connection();
        $insert = $db->prepare('INSERT IGNORE INTO surprises_quotidiennes (utilisateur_id,date_jour,numero_case,categorie,contenu) VALUES (?,?,?,?,?)');
        $today = date('Y-m-d');
        foreach (self::CASES as $index => [$category, $content]) {
            $insert->execute([$userId, $today, $index + 1, $category, $content]);
        }
    }

    public static function todayForUser(int $userId): array
    {
        self::ensureToday($userId);
        $stmt = Database::connection()->prepare('SELECT id,numero_case,categorie,contenu,ouverte_le,reaction FROM surprises_quotidiennes WHERE utilisateur_id=? AND date_jour=? ORDER BY numero_case');
        $stmt->execute([$userId, date('Y-m-d')]);
        return $stmt->fetchAll();
    }

    public static function availableCount(int $userId): int
    {
        self::ensureToday($userId);
        $stmt = Database::connection()->prepare('SELECT COUNT(*) FROM surprises_quotidiennes WHERE utilisateur_id=? AND date_jour=? AND ouverte_le IS NULL');
        $stmt->execute([$userId, date('Y-m-d')]);
        return (int) $stmt->fetchColumn();
    }
}
