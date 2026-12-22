<?php
declare(strict_types=1);

namespace SecretMe\Core;

abstract class Controller
{
    protected function render(string $view, array $data = []): void
    {
        require_once dirname(__DIR__) . '/views/helpers.php';
        $user = $this->currentUser();
        $unreadStmt = $user ? Database::connection()->prepare('SELECT COUNT(*) FROM messages_anonymes WHERE destinataire_id=? AND statut_lecture=\'non_lu\' AND est_archive=0 AND supprime_le IS NULL') : null;
        $unread = 0;
        if ($unreadStmt) { $unreadStmt->execute([$user['id']]); $unread = (int) $unreadStmt->fetchColumn(); }
        $chatUnread = 0;
        if ($user) {
            $chatUnreadStmt = Database::connection()->prepare('SELECT COUNT(*) FROM chat_messages m JOIN conversation_participants mine ON mine.conversation_id=m.conversation_id AND mine.utilisateur_id=? AND mine.quitte_le IS NULL AND mine.masquee_le IS NULL WHERE m.id>mine.messages_effaces_jusque AND m.expediteur_id<>? AND m.supprime_le IS NULL AND NOT EXISTS (SELECT 1 FROM chat_message_reads r WHERE r.message_id=m.id AND r.utilisateur_id=? AND r.lu_le IS NOT NULL)');
            $chatUnreadStmt->execute([$user['id'], $user['id'], $user['id']]);
            $chatUnread = (int) $chatUnreadStmt->fetchColumn();
        }
        $notificationUnread = 0;
        $notificationCursor = 0;
        $notificationSoundEnabled = true;
        if ($user) {
            $notificationSummaryStmt = Database::connection()->prepare('SELECT COALESCE(MAX(id),0) AS last_notification_id, COALESCE(SUM(lu_le IS NULL),0) AS unread_count FROM notifications WHERE utilisateur_id=?');
            $notificationSummaryStmt->execute([$user['id']]);
            $notificationState = $notificationSummaryStmt->fetch() ?: [];
            $notificationCursor = (int) ($notificationState['last_notification_id'] ?? 0);
            $notificationUnread = (int) ($notificationState['unread_count'] ?? 0);
            $soundPreference = Database::connection()->prepare('SELECT active FROM preferences_notifications WHERE utilisateur_id=? AND categorie=\'sonnerie\'');
            $soundPreference->execute([$user['id']]);
            $savedSoundPreference = $soundPreference->fetchColumn();
            $notificationSoundEnabled = $savedSoundPreference === false || (int) $savedSoundPreference === 1;
        }
        $app = require dirname(__DIR__) . '/config/app.php';
        $csrf = $this->csrfToken();
        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);
        extract($data, EXTR_SKIP);
        ob_start();
        require dirname(__DIR__) . '/views/' . $view . '.php';
        $content = (string) ob_get_clean();
        require dirname(__DIR__) . '/views/layout.php';
    }

    protected function currentUser(): ?array
    {
        if (empty($_SESSION['user_id'])) return null;
        $stmt = Database::connection()->prepare('SELECT u.id, u.pseudonyme, u.email, u.role, u.statut, p.nom_affiche, p.avatar, p.avatar_mime, p.biographie, p.pays, p.messages_ouverts, p.presence_visible FROM utilisateurs u LEFT JOIN profils p ON p.utilisateur_id = u.id WHERE u.id = ? AND u.statut = \'actif\' LIMIT 1');
        $stmt->execute([(int) $_SESSION['user_id']]);
        $user = $stmt->fetch();
        if (!$user) { unset($_SESSION['user_id']); return null; }
        return $user;
    }

    protected function requireAuth(): array
    {
        $user = $this->currentUser();
        if (!$user) { $this->flash('Connecte-toi pour accéder à cet espace.', 'notice'); $this->redirect('login'); }
        return $user;
    }

    protected function csrfToken(): string
    {
        if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
        return $_SESSION['csrf'];
    }

    protected function verifyCsrf(): void
    {
        $token = (string) ($_POST['_csrf'] ?? '');
        if ($token === '') $token = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        if (!hash_equals($this->csrfToken(), $token)) {
            http_response_code(419);
            $message = 'La page a expiré. Recharge-la puis réessaie.';
            $accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
            $requestedWith = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''));
            if (str_contains($accept, 'application/json') || $requestedWith === 'xmlhttprequest') {
                header('Content-Type: application/json; charset=utf-8');
                header('Cache-Control: no-store');
                echo json_encode(['ok' => false, 'message' => $message], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                exit;
            }
            $this->flash($message, 'error');
            $this->redirect((string) ($_GET['r'] ?? 'home'));
        }
    }

    protected function flash(string $message, string $type = 'success'): void { $_SESSION['flash'] = ['message' => $message, 'type' => $type]; }
    protected function redirect(string $route, array $params = []): never
    {
        header('Location: ' . \route($route, $params));
        exit;
    }
    protected function input(string $key, int $max = 5000): string
    {
        $value = trim((string) ($_POST[$key] ?? ''));
        return mb_substr($value, 0, $max);
    }

    public function notFound(): void
    {
        http_response_code(404);
        $this->render('shared/not-found');
    }
}
