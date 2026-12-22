<?php
declare(strict_types=1);

namespace SecretMe\Services;

use PDO;
use PDOException;

final class ChatService
{
    public static function isBlocked(PDO $db, int $firstUser, int $secondUser): bool
    {
        $stmt = $db->prepare('SELECT 1 FROM blocages WHERE (utilisateur_id=? AND utilisateur_bloque_id=?) OR (utilisateur_id=? AND utilisateur_bloque_id=?) LIMIT 1');
        $stmt->execute([$firstUser,$secondUser,$secondUser,$firstUser]);
        return (bool) $stmt->fetchColumn();
    }

    public static function getOrCreateDirect(PDO $db, int $firstUser, int $secondUser): int
    {
        if ($firstUser === $secondUser || self::isBlocked($db, $firstUser, $secondUser)) {
            throw new \InvalidArgumentException('Cette conversation ne peut pas être ouverte.');
        }
        $userCheck = $db->prepare("SELECT COUNT(*) FROM utilisateurs WHERE id IN (?,?) AND statut='actif'");
        $userCheck->execute([$firstUser,$secondUser]);
        if ((int) $userCheck->fetchColumn() !== 2) throw new \InvalidArgumentException('Ce compte n’est plus disponible.');
        $low = min($firstUser,$secondUser); $high = max($firstUser,$secondUser);
        $find = $db->prepare("SELECT id FROM conversations WHERE type='direct' AND direct_user_min=? AND direct_user_max=? LIMIT 1");
        $find->execute([$low,$high]);
        $id = $find->fetchColumn();
        if ($id) {
            $db->prepare("INSERT INTO conversation_participants (conversation_id,utilisateur_id,role) VALUES (?,?,'membre'),(?,?,'membre') ON DUPLICATE KEY UPDATE quitte_le=NULL,masquee_le=IF(utilisateur_id=?,NULL,masquee_le)")->execute([$id,$low,$id,$high,$firstUser]);
            return (int) $id;
        }
        try {
            $db->beginTransaction();
            $db->prepare("INSERT INTO conversations (type,cree_par,direct_user_min,direct_user_max) VALUES ('direct',?,?,?)")->execute([$firstUser,$low,$high]);
            $id = (int) $db->lastInsertId();
            $add = $db->prepare("INSERT INTO conversation_participants (conversation_id,utilisateur_id,role) VALUES (?,?,'membre'),(?,?,'membre')");
            $add->execute([$id,$low,$id,$high]);
            $db->commit();
            return $id;
        } catch (PDOException $error) {
            if ($db->inTransaction()) $db->rollBack();
            if ((string) $error->getCode() === '23000') {
                $find->execute([$low,$high]);
                $existing = $find->fetchColumn();
                if ($existing) return (int) $existing;
            }
            throw $error;
        } catch (\Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
    }

    public static function membership(PDO $db, int $conversationId, int $userId): ?array
    {
        $stmt = $db->prepare('SELECT c.*,p.role,p.notifications_actives,p.rejoint_le,p.quitte_le,p.masquee_le,p.messages_effaces_jusque FROM conversations c JOIN conversation_participants p ON p.conversation_id=c.id WHERE c.id=? AND p.utilisateur_id=? AND p.quitte_le IS NULL LIMIT 1');
        $stmt->execute([$conversationId,$userId]);
        $member = $stmt->fetch();
        if (!$member) return null;
        if ($member['type'] === 'direct') {
            $otherId=(int)$member['direct_user_min']===$userId?(int)$member['direct_user_max']:(int)$member['direct_user_min'];
            if(self::isBlocked($db,$userId,$otherId))return null;
        }
        return $member;
    }

    public static function contacts(PDO $db, int $userId, string $search = '', int $limit = 100): array
    {
        $sql = "SELECT DISTINCT u.id,u.pseudonyme,p.nom_affiche,p.avatar FROM conversations c JOIN conversation_participants mine ON mine.conversation_id=c.id AND mine.utilisateur_id=? AND mine.quitte_le IS NULL JOIN conversation_participants other ON other.conversation_id=c.id AND other.utilisateur_id<>? AND other.quitte_le IS NULL JOIN utilisateurs u ON u.id=other.utilisateur_id AND u.statut='actif' LEFT JOIN profils p ON p.utilisateur_id=u.id WHERE c.type='direct'";
        $params = [$userId,$userId];
        if ($search !== '') { $sql .= ' AND (u.pseudonyme LIKE ? OR p.nom_affiche LIKE ?)'; $like = '%' . addcslashes($search,'%_\\') . '%'; $params[]=$like; $params[]=$like; }
        $sql .= ' ORDER BY p.nom_affiche,u.pseudonyme LIMIT ' . max(1,min(100,$limit));
        $stmt = $db->prepare($sql); $stmt->execute($params);
        return array_values(array_filter($stmt->fetchAll(),static fn(array $contact): bool => !self::isBlocked($db,$userId,(int)$contact['id'])));
    }

    public static function roleCanManage(array $membership): bool
    {
        return in_array($membership['role'] ?? '', ['createur','administrateur'], true);
    }
}
