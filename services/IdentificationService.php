<?php
declare(strict_types=1);

namespace SecretMe\Services;

use PDO;

final class IdentificationService
{
    public static function store(PDO $db, int $authorId, string $kind, int $contentId, array $targetIds, string $contentText, string $audience = 'publique'): array
    {
        if (!$targetIds) return [];
        if (!in_array($kind, ['publication', 'story'], true) || $contentId < 1) {
            throw new \DomainException('Contenu d’identification invalide.');
        }

        $targets = [];
        foreach ($targetIds as $targetId) {
            if ((!is_int($targetId) && (!is_string($targetId) || !preg_match('/^[1-9][0-9]*$/', $targetId))) || (int) $targetId < 1) {
                throw new \DomainException('Choisis des membres valides à identifier.');
            }
            $targets[] = (int) $targetId;
        }
        $targets = array_values(array_unique($targets));
        if (count($targets) !== count($targetIds) || in_array($authorId, $targets, true)) {
            throw new \DomainException('Choisis des membres valides à identifier.');
        }
        $feature = $kind === 'story' ? 'mentions_story' : 'mentions_publication';
        $limit = FeatureQuotaService::limit($db, $authorId, $feature);
        if (count($targets) > $limit) {
            throw new \DomainException(FeatureQuotaService::exceededMessage($feature, $limit));
        }
        if ($kind === 'publication' && $audience !== 'publique') {
            throw new \DomainException('Une publication privée ne peut pas identifier d’autres membres.');
        }

        $placeholders = implode(',', array_fill(0, count($targets), '?'));
        $stmt = $db->prepare("SELECT u.id,u.pseudonyme,COALESCE(p.nom_affiche,u.pseudonyme) AS nom_affiche,COALESCE(pref.qui_peut_identifier,'tout_le_monde') AS qui_peut_identifier,COALESCE(pref.validation_requise,0) AS validation_requise FROM utilisateurs u LEFT JOIN profils p ON p.utilisateur_id=u.id LEFT JOIN preferences_identifications pref ON pref.utilisateur_id=u.id WHERE u.id IN ($placeholders) AND u.statut='actif' AND u.supprime_le IS NULL");
        $stmt->execute($targets);
        $users = $stmt->fetchAll();
        if (count($users) !== count($targets)) throw new \DomainException('Un ou plusieurs comptes ne sont plus disponibles.');
        $byId = [];
        foreach ($users as $target) $byId[(int) $target['id']] = $target;

        $block = $db->prepare('SELECT 1 FROM blocages WHERE (utilisateur_id=? AND utilisateur_bloque_id=?) OR (utilisateur_id=? AND utilisateur_bloque_id=?) LIMIT 1');
        $contact = $db->prepare("SELECT 1 FROM conversations c JOIN conversation_participants a ON a.conversation_id=c.id AND a.utilisateur_id=? AND a.quitte_le IS NULL JOIN conversation_participants b ON b.conversation_id=c.id AND b.utilisateur_id=? AND b.quitte_le IS NULL WHERE c.type='direct' LIMIT 1");
        foreach ($targets as $targetId) {
            $target = $byId[$targetId];
            $block->execute([$authorId, $targetId, $targetId, $authorId]);
            if ($block->fetchColumn()) throw new \DomainException('Une identification ne peut pas être envoyée entre des comptes qui se sont bloqués.');
            if ($target['qui_peut_identifier'] === 'personne') throw new \DomainException('@' . $target['pseudonyme'] . ' n’accepte pas les identifications.');
            if ($target['qui_peut_identifier'] === 'contacts') {
                $contact->execute([$authorId, $targetId]);
                if (!$contact->fetchColumn()) throw new \DomainException('Seuls les contacts de @' . $target['pseudonyme'] . ' peuvent l’identifier.');
            }
            if (!self::containsMention($contentText, (string) $target['pseudonyme'])) {
                throw new \DomainException('Ajoute le pseudonyme de chaque membre identifié dans le texte ou la légende.');
            }
            if ($kind === 'story' && !self::canViewStory($db, $contentId, $targetId)) {
                throw new \DomainException('@' . $target['pseudonyme'] . ' ne peut pas voir cette story selon son audience.');
            }
        }

        $statusById = [];
        $insert = $db->prepare('INSERT INTO identifications (auteur_id,utilisateur_id,publication_id,story_id,statut) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE auteur_id=VALUES(auteur_id),statut=VALUES(statut),cree_le=NOW(),modifie_le=NOW()');
        foreach ($targets as $targetId) {
            $status = (int) $byId[$targetId]['validation_requise'] === 1 ? 'en_attente' : 'approuvee';
            $insert->execute([$authorId, $targetId, $kind === 'publication' ? $contentId : null, $kind === 'story' ? $contentId : null, $status]);
            $statusById[$targetId] = ['status' => $status, 'pseudo' => (string) $byId[$targetId]['pseudonyme']];
        }
        return $statusById;
    }

    public static function notify(PDO $db, int $authorId, string $kind, int $contentId, array $targets): void
    {
        if (!$targets) return;
        $stmt = $db->prepare('SELECT pseudonyme FROM utilisateurs WHERE id=?');
        $stmt->execute([$authorId]);
        $pseudo = (string) ($stmt->fetchColumn() ?: 'Un membre');
        $label = $kind === 'story' ? 'une Story' : 'une publication';
        $route = $kind === 'story'
            ? '?r=story-view&owner=' . $authorId . '&id=' . $contentId
            : '?r=posts#publication-' . $contentId;
        foreach ($targets as $targetId => $details) {
            $content = $details['status'] === 'en_attente'
                ? '@' . $pseudo . ' vous a identifié dans ' . $label . '. En attente de votre validation.'
                : '@' . $pseudo . ' vous a identifié dans ' . $label . '.';
            NotificationService::create(
                (int) $targetId,
                $kind === 'story' ? 'identification_story' : 'identification_publication',
                'identifications',
                $kind === 'story' ? 'Identification dans une Story' : 'Identification dans une publication',
                $content,
                $route,
                $contentId
            );
        }
    }

    public static function containsMention(string $text, string $pseudo): bool
    {
        return preg_match('/(?<![\p{L}\p{N}_.-])@' . preg_quote($pseudo, '/') . '(?![\p{L}\p{N}_.-])/iu', $text) === 1;
    }

    private static function canViewStory(PDO $db, int $storyId, int $viewerId): bool
    {
        $stmt = $db->prepare("SELECT s.utilisateur_id,s.audience,EXISTS(SELECT 1 FROM story_audience_users au WHERE au.story_id=s.id AND au.utilisateur_id=? AND au.regle='autorise') AS selected,EXISTS(SELECT 1 FROM story_audience_users au WHERE au.story_id=s.id AND au.utilisateur_id=? AND au.regle='masque') AS hidden,EXISTS(SELECT 1 FROM conversations c JOIN conversation_participants a ON a.conversation_id=c.id AND a.utilisateur_id=? AND a.quitte_le IS NULL JOIN conversation_participants b ON b.conversation_id=c.id AND b.utilisateur_id=s.utilisateur_id AND b.quitte_le IS NULL WHERE c.type='direct') AS contact,EXISTS(SELECT 1 FROM blocages bl WHERE (bl.utilisateur_id=? AND bl.utilisateur_bloque_id=s.utilisateur_id) OR (bl.utilisateur_id=s.utilisateur_id AND bl.utilisateur_bloque_id=?)) AS blocked FROM stories s WHERE s.id=? AND s.expire_le>NOW()");
        $stmt->execute([$viewerId, $viewerId, $viewerId, $viewerId, $viewerId, $storyId]);
        $story = $stmt->fetch();
        if (!$story || (int) $story['blocked'] === 1) return false;
        if ((int) $story['utilisateur_id'] === $viewerId) return true;
        return match ($story['audience']) {
            'tout_le_monde' => true,
            'contacts' => (int) $story['contact'] === 1,
            'selectionnes' => (int) $story['selected'] === 1,
            'masquer' => (int) $story['hidden'] === 0,
            default => false,
        };
    }
}
