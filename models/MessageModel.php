<?php
declare(strict_types=1);

namespace SecretMe\Models;

final class MessageModel extends BaseModel
{
    public function inbox(int $userId, string $filter = 'tous', string $search = ''): array
    {
        $sql = 'SELECT m.id, m.contenu, m.statut_lecture, m.est_favori, m.est_archive, m.est_signe, m.signature_expediteur, m.cree_le, t.nom AS categorie, t.couleur AS couleur, (SELECT COUNT(*) FROM reactions r WHERE r.message_id=m.id) AS nb_reactions FROM messages_anonymes m JOIN types_verite t ON t.id=m.type_verite_id WHERE m.destinataire_id = ? AND m.supprime_le IS NULL';
        if ($filter === 'non_lus') $sql .= ' AND m.statut_lecture = \'non_lu\' AND m.est_archive=0';
        elseif ($filter === 'lus') $sql .= ' AND m.statut_lecture = \'lu\' AND m.est_archive=0';
        elseif ($filter === 'archives') $sql .= ' AND m.est_archive=1';
        elseif ($filter === 'favoris') $sql .= ' AND m.est_favori=1 AND m.est_archive=0';
        else $sql .= ' AND m.est_archive=0';
        if ($search !== '') $sql .= ' AND m.contenu LIKE ?';
        $sql .= ' ORDER BY m.cree_le DESC LIMIT 60';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($search !== '' ? [$userId, '%' . $search . '%'] : [$userId]);
        return $stmt->fetchAll();
    }

    public function detail(int $messageId, int $userId): ?array
    {
        $stmt = $this->db->prepare("SELECT m.*, t.nom AS categorie, t.couleur AS couleur, CASE WHEN m.est_signe=1 OR EXISTS (SELECT 1 FROM demandes_revelation d JOIN consentements_revelation c ON c.demande_id=d.id WHERE d.message_id=m.id AND d.statut='acceptee') THEN u.pseudonyme ELSE NULL END AS expediteur_pseudo, CASE WHEN m.est_signe=1 OR EXISTS (SELECT 1 FROM demandes_revelation d JOIN consentements_revelation c ON c.demande_id=d.id WHERE d.message_id=m.id AND d.statut='acceptee') THEN COALESCE(m.signature_expediteur,p.nom_affiche) ELSE NULL END AS expediteur_nom FROM messages_anonymes m JOIN types_verite t ON t.id=m.type_verite_id LEFT JOIN utilisateurs u ON u.id=m.expediteur_id LEFT JOIN profils p ON p.utilisateur_id=u.id WHERE m.id=? AND m.destinataire_id=? AND m.supprime_le IS NULL LIMIT 1");
        $stmt->execute([$messageId, $userId]);
        $message = $stmt->fetch();
        if (!$message) return null;
        $stmt = $this->db->prepare('SELECT r.id, r.contenu, r.cree_le, p.nom_affiche FROM reponses r LEFT JOIN profils p ON p.utilisateur_id=r.utilisateur_id WHERE r.message_id=? ORDER BY r.cree_le ASC');
        $stmt->execute([$messageId]);
        $message['reponses'] = $stmt->fetchAll();
        return $message;
    }
}
