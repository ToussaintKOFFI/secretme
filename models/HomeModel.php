<?php
declare(strict_types=1);

namespace SecretMe\Models;

/** Couche de données associée à SecretMe\Controllers\HomeController. */
final class HomeModel extends BaseModel
{
    public function dashboard(int $userId): array
    {
        $unread = $this->db->prepare('SELECT COUNT(*) FROM messages_anonymes WHERE destinataire_id=? AND statut_lecture=\'non_lu\' AND est_archive=0');
        $unread->execute([$userId]);

        $recent = $this->fetchAll('SELECT m.id, m.contenu, m.cree_le, t.nom AS categorie, t.couleur FROM messages_anonymes m JOIN types_verite t ON t.id=m.type_verite_id WHERE m.destinataire_id=? AND m.est_archive=0 ORDER BY m.cree_le DESC LIMIT 3', [$userId]);
        $question = $this->fetchOne('SELECT id, question FROM questions_journalieres WHERE actif=1 AND date_debut<=CURDATE() AND date_fin>=CURDATE() ORDER BY date_debut DESC LIMIT 1');
        $upcoming = $this->fetchAll('SELECT e.id,e.titre,e.type,e.description,e.date_evenement,e.jour_anniversaire,e.mois_anniversaire,e.heure,e.lieu,
                (SELECT COUNT(*) FROM participations_evenements pe WHERE pe.evenement_id=e.id AND pe.reponse=\'oui\') AS participants
            FROM evenements e WHERE e.statut=\'publie\' AND (e.visibilite=\'publique\' OR e.createur_id=? OR e.calendrier_id IN (SELECT calendrier_id FROM membres_calendriers WHERE utilisateur_id=?)) LIMIT 100', [$userId, $userId]);

        return [
            'unread' => (int) $unread->fetchColumn(),
            'recent' => $recent,
            'question' => $question,
            'upcoming' => $upcoming,
        ];
    }
}
