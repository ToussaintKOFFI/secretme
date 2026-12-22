<?php
declare(strict_types=1);

namespace SecretMe\Controllers;

use SecretMe\Core\Controller;
use SecretMe\Core\Database;
use SecretMe\Services\NotificationService;

final class IdentificationController extends Controller
{
    public function suggestions(): never
    {
        $user = $this->currentUser();
        if (!$user) $this->json(['ok' => false, 'message' => 'Connecte-toi à nouveau.'], 401);
        $db = Database::connection();
        $query = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 32);
        $escaped = addcslashes($query, '%_\\');
        $like = '%' . $escaped . '%';
        $sql = "SELECT u.id,u.pseudonyme,p.nom_affiche,p.avatar FROM utilisateurs u LEFT JOIN profils p ON p.utilisateur_id=u.id LEFT JOIN preferences_identifications pref ON pref.utilisateur_id=u.id WHERE u.statut='actif' AND u.supprime_le IS NULL AND u.id<>? AND (u.pseudonyme LIKE ? OR p.nom_affiche LIKE ?) AND (pref.qui_peut_identifier IS NULL OR pref.qui_peut_identifier='tout_le_monde' OR (pref.qui_peut_identifier='contacts' AND EXISTS (SELECT 1 FROM conversations c JOIN conversation_participants mine ON mine.conversation_id=c.id AND mine.utilisateur_id=? AND mine.quitte_le IS NULL JOIN conversation_participants owner ON owner.conversation_id=c.id AND owner.utilisateur_id=u.id AND owner.quitte_le IS NULL WHERE c.type='direct'))) AND NOT EXISTS (SELECT 1 FROM blocages b WHERE (b.utilisateur_id=? AND b.utilisateur_bloque_id=u.id) OR (b.utilisateur_id=u.id AND b.utilisateur_bloque_id=?)) ORDER BY (u.pseudonyme LIKE ?) DESC,p.nom_affiche,u.pseudonyme LIMIT 8";
        $stmt = $db->prepare($sql);
        $stmt->execute([(int) $user['id'], $like, $like, (int) $user['id'], (int) $user['id'], (int) $user['id'], $escaped . '%']);
        $results = array_map(static fn(array $row): array => [
            'id' => (int) $row['id'],
            'pseudo' => (string) $row['pseudonyme'],
            'name' => (string) ($row['nom_affiche'] ?: $row['pseudonyme']),
            'avatar' => profile_avatar_url(['id' => (int) $row['id'], 'avatar' => $row['avatar']]),
        ], $stmt->fetchAll());
        $this->json(['ok' => true, 'items' => $results]);
    }

    public function index(): void
    {
        $user = $this->requireAuth();
        $db = Database::connection();
        $userId = (int) $user['id'];
        $stmt = $db->prepare("SELECT i.id,i.statut,i.cree_le,i.auteur_id,i.utilisateur_id,CASE WHEN i.publication_id IS NOT NULL THEN 'publication' ELSE 'story' END AS type,COALESCE(i.publication_id,i.story_id) AS contenu_id,COALESCE(pub.contenu,st.legende,st.contenu) AS contenu,author.pseudonyme AS auteur_pseudo,author_profile.nom_affiche AS auteur_nom FROM identifications i JOIN utilisateurs author ON author.id=i.auteur_id LEFT JOIN profils author_profile ON author_profile.utilisateur_id=author.id LEFT JOIN publications pub ON pub.id=i.publication_id AND pub.statut='publiee' LEFT JOIN stories st ON st.id=i.story_id AND st.expire_le>NOW() WHERE (i.utilisateur_id=? OR (i.auteur_id=? AND i.statut='en_attente')) AND i.statut IN ('en_attente','approuvee') AND (i.publication_id IS NULL OR pub.id IS NOT NULL) AND (i.story_id IS NULL OR st.id IS NOT NULL) ORDER BY i.cree_le DESC LIMIT 100");
        $stmt->execute([$userId, $userId]);
        $identifications = $stmt->fetchAll();
        foreach ($identifications as &$item) {
            $item['url'] = $item['type'] === 'story'
                ? route('story-view', ['owner' => (int) $item['auteur_id'], 'id' => (int) $item['contenu_id']])
                : route('posts') . '#publication-' . (int) $item['contenu_id'];
        }
        unset($item);
        $this->render('identifications/identifications', compact('identifications', 'user'));
    }

    public function action(): void
    {
        $this->verifyCsrf();
        $user = $this->requireAuth();
        $db = Database::connection();
        $userId = (int) $user['id'];
        $identificationId = (int) ($_POST['identification_id'] ?? 0);
        $action = (string) ($_POST['action'] ?? '');
        $stmt = $db->prepare('SELECT id,auteur_id,utilisateur_id,statut,publication_id,story_id FROM identifications WHERE id=?');
        $stmt->execute([$identificationId]);
        $identification = $stmt->fetch();
        if (!$identification) {
            $this->flash('Cette identification n’est plus disponible.', 'error');
            $this->redirect('identifications');
        }

        if ($action === 'retirer' && (int) $identification['utilisateur_id'] === $userId && $identification['statut'] !== 'retiree') {
            $db->prepare("UPDATE identifications SET statut='retiree' WHERE id=? AND utilisateur_id=?")->execute([$identificationId, $userId]);
            $this->flash('Ton identification a été retirée.');
            $this->redirect('identifications');
        }

        if (in_array($action, ['approuver', 'refuser'], true) && (int) $identification['utilisateur_id'] === $userId && $identification['statut'] === 'en_attente') {
            $status = $action === 'approuver' ? 'approuvee' : 'refusee';
            $db->prepare('UPDATE identifications SET statut=? WHERE id=? AND utilisateur_id=? AND statut=\'en_attente\'')->execute([$status, $identificationId, $userId]);
            if ($action === 'approuver') {
                NotificationService::create((int) $identification['auteur_id'], 'identification_approved', 'identifications', 'Identification approuvée', '@' . $user['pseudonyme'] . ' a approuvé ton identification.', '?r=identifications', $identificationId);
            }
            $this->flash($action === 'approuver' ? 'L’identification est maintenant visible.' : 'L’identification a été refusée.');
            $this->redirect('identifications');
        }

        if ($action === 'signaler' && (int) $identification['utilisateur_id'] === $userId && $identification['statut'] === 'approuvee') {
            $reason = $this->input('motif', 500);
            if (mb_strlen($reason) < 3) {
                $this->flash('Décris brièvement le motif du signalement.', 'error');
                $this->redirect('identifications');
            }
            $exists = $db->prepare('SELECT id FROM signalements_identifications WHERE identification_id=? AND signaleur_id=?');
            $exists->execute([$identificationId, $userId]);
            if (!$exists->fetchColumn()) {
                $db->prepare('INSERT INTO signalements_identifications (identification_id,signaleur_id,motif) VALUES (?,?,?)')->execute([$identificationId, $userId, $reason]);
            }
            $this->flash('Ton signalement a été transmis à la modération.');
            $this->redirect('identifications');
        }

        $this->flash('Cette action n’est pas autorisée.', 'error');
        $this->redirect('identifications');
    }

    private function json(array $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }
}
