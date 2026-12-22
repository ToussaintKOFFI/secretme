<?php
declare(strict_types=1);

namespace SecretMe\Api;

use PDO;
use PDOException;
use SecretMe\Core\Database;
use SecretMe\Models\MessageModel;
use SecretMe\Services\MailService;
use SecretMe\Services\MediaStorage;
use SecretMe\Services\NotificationService;
use SecretMe\Services\RealtimeService;
use SecretMe\Services\SurpriseService;
use Throwable;

final class V1
{
    private const SESSION_DAYS = 30;

    private array $config;
    private array $body = [];
    private ?array $user = null;
    private ?string $sessionHash = null;

    private function __construct()
    {
        $this->config = require dirname(__DIR__) . '/config/app.php';
        $this->body = $this->readBody();
    }

    public static function handle(): never
    {
        $api = new self();
        try {
            $api->dispatch();
        } catch (PDOException $error) {
            error_log(sprintf('[SecretMe API] Échec PDO SQLSTATE=%s driver=%s source=%s:%d.', (string) $error->getCode(), (string) ($error->errorInfo[1] ?? 'inconnu'), basename($error->getFile()), $error->getLine()));
            self::respond(['ok' => false, 'error' => ['code' => 'service_unavailable', 'message' => 'Le service est momentanément indisponible.']], 503);
        } catch (Throwable $error) {
            error_log(sprintf('[SecretMe API] Erreur %s source=%s:%d.', $error::class, basename($error->getFile()), $error->getLine()));
            self::respond(['ok' => false, 'error' => ['code' => 'internal_error', 'message' => 'La demande n’a pas pu être traitée.']], 500);
        }
        self::respond(['ok' => false, 'error' => ['code' => 'not_found', 'message' => 'Cette route API n’existe pas.']], 404);
    }

    private function dispatch(): void
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $path = trim((string) ($_GET['path'] ?? $_SERVER['PATH_INFO'] ?? ''), '/');
        $path = preg_replace('#/+#', '/', rawurldecode($path)) ?? '';

        if ($method === 'OPTIONS') self::respond([], 204);
        if ($method === 'GET' && $path === 'health') self::respond(['ok' => true, 'data' => ['service' => 'secretme-api', 'version' => 'v1']]);

        if ($method === 'POST' && $path === 'auth/register') $this->register();
        if ($method === 'POST' && $path === 'auth/login') $this->login();
        if ($method === 'POST' && $path === 'auth/logout') $this->logout();
        if ($method === 'POST' && $path === 'auth/forgot-password') $this->forgotPassword();
        if ($method === 'POST' && $path === 'auth/reset-password') $this->resetPassword();
        if ($method === 'POST' && $path === 'auth/resend-verification') $this->resendVerification();
        if ($method === 'GET' && $path === 'auth/verify-email') $this->verifyEmail();

        if ($method === 'GET' && $path === 'me') {
            $user = $this->requireUser();
            self::respond(['ok' => true, 'data' => ['user' => $this->publicUser((int) $user['id'])]]);
        }
        if ($method === 'GET' && $path === 'home') $this->home();
        if (str_starts_with($path, 'chat/')) ChatV1::handle($method, $path, $this->body, $this->requireUser());
        if ($path === 'stories' || str_starts_with($path, 'stories/')) StoriesV1::handle($method, $path, $this->body, $this->requireUser());
        if (preg_match('#\A(truths|challenges|posts|polls)(?:/|\z)#', $path)) SocialV1::handle($method, $path, $this->body, $this->requireUser());
        if ($path === 'calendars' || str_starts_with($path, 'calendars/') || $path === 'activities' || str_starts_with($path, 'activities/')) CalendarsV1::handle($method, $path, $this->body, $this->requireUser());
        if ($path === 'games' || str_starts_with($path, 'games/')) GamesV1::handle($method, $path, $this->body, $this->requireUser());
        if ($path === 'identifications' || str_starts_with($path, 'identifications/')) IdentificationsV1::handle($method, $path, $this->body, $this->requireUser());
        if ($path === 'albums' || str_starts_with($path, 'albums/')) AlbumsV1::handle($method, $path, $this->body, $this->requireUser());
        if ($path === 'notifications' || str_starts_with($path, 'notifications/') || $path === 'notification-preferences') NotificationsV1::handle($method, $path, $this->body, $this->requireUser());
        if ($path === 'reveals' || str_starts_with($path, 'reveals/')) RevealsV1::handle($method, $path, $this->body, $this->requireUser());
        if ($path === 'surprises' || str_starts_with($path, 'surprises/')) SurprisesV1::handle($method, $path, $this->body, $this->requireUser());
        if ($method === 'GET' && $path === 'inbox') $this->inbox();
        if ($method === 'GET' && preg_match('#\Ainbox/(\d+)\z#', $path, $match)) $this->inboxDetail((int) $match[1]);
        if ($method === 'POST' && preg_match('#\Ainbox/(\d+)/actions\z#', $path, $match)) $this->inboxAction((int) $match[1]);
        if ($method === 'POST' && preg_match('#\Aprofiles/([a-z0-9_]{3,32})/secrets\z#i', $path, $match)) $this->sendAnonymousSecret(mb_strtolower($match[1]));
        if ($method === 'GET' && preg_match('#\Asent-secrets/(\d+)\z#', $path, $match)) $this->sentSecret((int) $match[1]);
        if ($method === 'GET' && $path === 'me/profile') {
            $user = $this->requireUser();
            self::respond(['ok' => true, 'data' => ['profile' => $this->profile((int) $user['id'])]]);
        }
        if (in_array($method, ['PATCH', 'POST'], true) && $path === 'me/profile') $this->updateProfile();

        if ($method === 'GET' && preg_match('#\Aprofiles/([a-z0-9_]{3,32})\z#i', $path, $match)) {
            $this->publicProfile(mb_strtolower($match[1]));
        }
    }

    private function register(): never
    {
        $pseudo = mb_strtolower($this->string('pseudonyme', 32));
        $email = mb_strtolower($this->string('email', 190));
        $name = $this->string('nom_affiche', 80);
        $birthDate = $this->string('date_naissance', 10);
        $password = $this->value('mot_de_passe');
        $confirm = $this->value('confirmation');
        $accepted = filter_var($this->value('accepte_conditions'), FILTER_VALIDATE_BOOL);

        try {
            $birth = new \DateTimeImmutable($birthDate, new \DateTimeZone((string) $this->config['timezone']));
            $validBirth = $birth->format('Y-m-d') === $birthDate
                && $birth <= new \DateTimeImmutable('-16 years', new \DateTimeZone((string) $this->config['timezone']))
                && $birth >= new \DateTimeImmutable('-120 years', new \DateTimeZone((string) $this->config['timezone']));
        } catch (Throwable) {
            $validBirth = false;
        }

        if (!preg_match('/\A[a-z0-9_]{3,32}\z/', $pseudo) || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || mb_strlen($name) < 2 || !$validBirth || strlen($password) < 4 || $password !== $confirm || !$accepted) {
            self::fail('invalid_registration', 'Vérifie le pseudonyme, l’adresse e-mail, le nom, la date de naissance, le mot de passe et les conditions.', 422);
        }

        $db = Database::connection();
        $duplicate = $db->prepare('SELECT id FROM utilisateurs WHERE pseudonyme=? OR email=? LIMIT 1');
        $duplicate->execute([$pseudo, $email]);
        if ($duplicate->fetchColumn()) self::fail('account_conflict', 'Ce pseudonyme ou cette adresse e-mail est déjà utilisé.', 409);

        $db->beginTransaction();
        try {
            $insert = $db->prepare("INSERT INTO utilisateurs (pseudonyme,email,date_naissance,mot_de_passe,role,statut) VALUES (?,?,?,?,'utilisateur','actif')");
            $insert->execute([$pseudo, $email, $birthDate, password_hash($password, PASSWORD_DEFAULT)]);
            $userId = (int) $db->lastInsertId();
            $db->prepare('INSERT INTO profils (utilisateur_id,nom_affiche,pays) VALUES (?,?,?)')
                ->execute([$userId, $name, $this->string('pays', 80) ?: null]);
            $db->commit();
        } catch (Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            if ($error instanceof PDOException && $error->getCode() === '23000') self::fail('account_conflict', 'Ce pseudonyme ou cette adresse e-mail est déjà utilisé.', 409);
            throw $error;
        }

        $token = $this->issueSession($userId);
        self::respond(['ok' => true, 'data' => ['token' => $token, 'tokenType' => 'Bearer', 'expiresIn' => self::SESSION_DAYS * 86400, 'user' => $this->publicUser($userId)]], 201);
    }

    private function login(): never
    {
        $db = Database::connection();
        $fingerprint = $this->clientFingerprint();
        $rate = $db->prepare("SELECT COUNT(*) FROM evenements_securite WHERE action='connexion_echec' AND empreinte_client=? AND cree_le>DATE_SUB(NOW(),INTERVAL 15 MINUTE)");
        $rate->execute([$fingerprint]);
        if ((int) $rate->fetchColumn() >= 8) self::fail('rate_limited', 'Trop de tentatives. Attends quelques minutes avant de réessayer.', 429);

        $identity = mb_strtolower($this->string('identifiant', 190));
        $stmt = $db->prepare('SELECT id,mot_de_passe,statut FROM utilisateurs WHERE email=? OR pseudonyme=? LIMIT 1');
        $stmt->execute([$identity, $identity]);
        $row = $stmt->fetch();
        if (!$row || !password_verify($this->value('mot_de_passe'), (string) $row['mot_de_passe'])) {
            $db->prepare("INSERT INTO evenements_securite (action,empreinte_client) VALUES ('connexion_echec',?)")->execute([$fingerprint]);
            self::fail('invalid_credentials', 'Identifiants incorrects. Vérifie ton adresse ou ton pseudonyme.', 401);
        }
        if ($row['statut'] !== 'actif') self::fail('account_suspended', 'Ce compte est suspendu. Contacte le support.', 403);

        $userId = (int) $row['id'];
        $db->prepare("INSERT INTO evenements_securite (utilisateur_id,action,empreinte_client) VALUES (?, 'connexion_reussie', ?)")->execute([$userId, $fingerprint]);
        $token = $this->issueSession($userId);
        self::respond(['ok' => true, 'data' => ['token' => $token, 'tokenType' => 'Bearer', 'expiresIn' => self::SESSION_DAYS * 86400, 'user' => $this->publicUser($userId)]]);
    }

    private function logout(): never
    {
        $this->requireUser();
        Database::connection()->prepare('DELETE FROM sessions_utilisateur WHERE id=?')->execute([$this->sessionHash]);
        self::respond(['ok' => true, 'data' => ['signedOut' => true]]);
    }

    private function forgotPassword(): never
    {
        $email = mb_strtolower($this->string('email', 190));
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $db = Database::connection();
            $stmt = $db->prepare("SELECT id,email FROM utilisateurs WHERE email=? AND statut='actif' LIMIT 1");
            $stmt->execute([$email]);
            $user = $stmt->fetch();
            if ($user) {
                $token = bin2hex(random_bytes(32));
                $db->prepare("INSERT INTO jetons_compte (utilisateur_id,type,jeton_hash,expire_le) VALUES (?,'reinitialisation_mot_de_passe',?,DATE_ADD(NOW(),INTERVAL 1 HOUR))")
                    ->execute([$user['id'], hash('sha256', $token)]);
                MailService::send($email, 'Réinitialise ton mot de passe SecretMe', absolute_route('reset-password', ['token' => $token]), 'Utilise ce lien dans l’heure pour choisir un nouveau mot de passe.');
            }
        }
        self::respond(['ok' => true, 'data' => ['message' => 'Si un compte correspond à cette adresse, un lien de réinitialisation a été envoyé.']]);
    }

    private function resetPassword(): never
    {
        $token = $this->string('token', 128);
        $password = $this->value('mot_de_passe');
        if (strlen($password) < 4 || $password !== $this->value('confirmation')) self::fail('invalid_password', 'Choisis un mot de passe d’au moins 4 caractères et confirme-le.', 422);

        $db = Database::connection();
        $stmt = $db->prepare("SELECT id,utilisateur_id FROM jetons_compte WHERE type='reinitialisation_mot_de_passe' AND jeton_hash=? AND utilise_le IS NULL AND expire_le>NOW() LIMIT 1");
        $stmt->execute([hash('sha256', $token)]);
        $row = $stmt->fetch();
        if (!$row) self::fail('invalid_reset_token', 'Ce lien a expiré ou a déjà été utilisé.', 400);

        $db->beginTransaction();
        try {
            $db->prepare('UPDATE utilisateurs SET mot_de_passe=? WHERE id=?')->execute([password_hash($password, PASSWORD_DEFAULT), $row['utilisateur_id']]);
            $db->prepare("UPDATE jetons_compte SET utilise_le=NOW() WHERE utilisateur_id=? AND type='reinitialisation_mot_de_passe' AND utilise_le IS NULL")->execute([$row['utilisateur_id']]);
            $db->prepare('DELETE FROM sessions_utilisateur WHERE utilisateur_id=?')->execute([$row['utilisateur_id']]);
            $db->commit();
        } catch (Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
        self::respond(['ok' => true, 'data' => ['passwordChanged' => true]]);
    }

    private function verifyEmail(): never
    {
        $token = trim((string) ($_GET['token'] ?? ''));
        $db = Database::connection();
        $stmt = $db->prepare("SELECT id,utilisateur_id FROM jetons_compte WHERE type='verification_email' AND jeton_hash=? AND utilise_le IS NULL AND expire_le>NOW() LIMIT 1");
        $stmt->execute([hash('sha256', $token)]);
        $row = $stmt->fetch();
        if (!$row) self::fail('invalid_verification_token', 'Ce lien de confirmation a expiré ou a déjà été utilisé.', 400);
        $db->beginTransaction();
        try {
            $db->prepare('UPDATE utilisateurs SET email_verifie_le=NOW() WHERE id=?')->execute([$row['utilisateur_id']]);
            $db->prepare('UPDATE jetons_compte SET utilise_le=NOW() WHERE id=?')->execute([$row['id']]);
            $db->commit();
        } catch (Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
        self::respond(['ok' => true, 'data' => ['emailVerified' => true]]);
    }

    private function resendVerification(): never
    {
        $email = mb_strtolower($this->string('email', 190));
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $db = Database::connection();
            $stmt = $db->prepare("SELECT id,email_verifie_le FROM utilisateurs WHERE email=? AND statut='actif' LIMIT 1");
            $stmt->execute([$email]);
            $user = $stmt->fetch();
            if ($user && !$user['email_verifie_le']) {
                $token = bin2hex(random_bytes(32));
                $db->prepare("INSERT INTO jetons_compte (utilisateur_id,type,jeton_hash,expire_le) VALUES (?,'verification_email',?,DATE_ADD(NOW(),INTERVAL 24 HOUR))")
                    ->execute([$user['id'], hash('sha256', $token)]);
                MailService::send($email, 'Confirme ton adresse SecretMe', absolute_route('verify-email', ['token' => $token]), 'Confirme ton adresse e-mail pour activer ton compte SecretMe.');
            }
        }
        self::respond(['ok' => true, 'data' => ['message' => 'Si le compte existe et attend une confirmation, la demande est traitée.']]);
    }

    private function updateProfile(): never
    {
        $user = $this->requireUser();
        $name = $this->string('nom_affiche', 80);
        $bio = $this->string('biographie', 280);
        $country = $this->string('pays', 80);
        if (mb_strlen($name) < 2) self::fail('invalid_profile', 'Le nom affiché doit contenir au moins 2 caractères.', 422);

        $presenceVisible = $this->boolean('presence_visible');
        $messagesOpen = $this->boolean('messages_ouverts');
        $whoCanIdentify = $this->string('qui_peut_identifier', 24) ?: 'tout_le_monde';
        if (!in_array($whoCanIdentify, ['tout_le_monde', 'contacts', 'personne'], true)) $whoCanIdentify = 'tout_le_monde';

        $db = Database::connection();
        $newAvatar = null;
        try {
            if (isset($_FILES['avatar'])) $newAvatar = MediaStorage::save($_FILES['avatar'], 'avatars');
            $removeAvatar = $this->boolean('supprimer_avatar');
            $oldAvatar = ['key' => (string) ($user['avatar'] ?? ''), 'mime' => (string) ($user['avatar_mime'] ?? '')];
            $avatarKey = $newAvatar['key'] ?? ($removeAvatar ? null : ($user['avatar'] ?? null));
            $avatarMime = $newAvatar['mime'] ?? ($removeAvatar ? null : ($user['avatar_mime'] ?? null));

            $db->beginTransaction();
            $db->prepare('UPDATE profils SET nom_affiche=?,biographie=?,pays=?,messages_ouverts=?,presence_visible=?,avatar=?,avatar_mime=? WHERE utilisateur_id=?')
                ->execute([$name, $bio ?: null, $country ?: null, $messagesOpen ? 1 : 0, $presenceVisible ? 1 : 0, $avatarKey, $avatarMime, $user['id']]);
            $db->prepare('INSERT INTO preferences_identifications (utilisateur_id,qui_peut_identifier,validation_requise) VALUES (?,?,?) ON DUPLICATE KEY UPDATE qui_peut_identifier=VALUES(qui_peut_identifier),validation_requise=VALUES(validation_requise)')
                ->execute([$user['id'], $whoCanIdentify, $this->boolean('validation_identification') ? 1 : 0]);
            $db->commit();

            if ($newAvatar || $removeAvatar) MediaStorage::delete($oldAvatar['key'] ?: null, $oldAvatar['mime'] ?: null, 'avatars');
            RealtimeService::updatePresencePrivacy((int) $user['id'], $presenceVisible);
        } catch (\InvalidArgumentException $error) {
            if ($db->inTransaction()) $db->rollBack();
            if ($newAvatar) MediaStorage::delete($newAvatar['key'], $newAvatar['mime'], 'avatars');
            self::fail('invalid_media', $error->getMessage(), 422);
        } catch (Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            if ($newAvatar) MediaStorage::delete($newAvatar['key'], $newAvatar['mime'], 'avatars');
            throw $error;
        }

        self::respond(['ok' => true, 'data' => ['profile' => $this->profile((int) $user['id'])]]);
    }

    private function publicProfile(string $pseudo): never
    {
        $stmt = Database::connection()->prepare("SELECT u.id,u.pseudonyme,(u.email_verifie_le IS NOT NULL) AS verified,p.nom_affiche,p.biographie,p.avatar,p.avatar_mime,p.pays,p.messages_ouverts FROM utilisateurs u JOIN profils p ON p.utilisateur_id=u.id WHERE u.pseudonyme=? AND u.statut='actif' AND u.supprime_le IS NULL LIMIT 1");
        $stmt->execute([$pseudo]);
        $profile = $stmt->fetch();
        if (!$profile) self::fail('profile_not_found', 'Ce profil n’existe pas.', 404);
        $types = Database::connection()->query('SELECT id,nom,description,couleur FROM types_verite WHERE actif=1 ORDER BY ordre')->fetchAll();
        unset($profile['avatar'], $profile['avatar_mime']);
        $profile['avatarUrl'] = $this->avatarUrl((int) $profile['id']);
        self::respond(['ok' => true, 'data' => ['profile' => $profile, 'categories' => $types]]);
    }

    private function home(): never
    {
        $user = $this->requireUser();
        $db = Database::connection();
        $unread = $db->prepare("SELECT COUNT(*) FROM messages_anonymes WHERE destinataire_id=? AND statut_lecture='non_lu' AND est_archive=0 AND supprime_le IS NULL");
        $unread->execute([$user['id']]);
        $unreadNotifications = $db->prepare('SELECT COUNT(*) FROM notifications WHERE utilisateur_id=? AND lu_le IS NULL');
        $unreadNotifications->execute([$user['id']]);
        $recent = $db->prepare("SELECT m.id,m.contenu,m.cree_le,t.nom AS categorie,t.couleur FROM messages_anonymes m JOIN types_verite t ON t.id=m.type_verite_id WHERE m.destinataire_id=? AND m.est_archive=0 AND m.supprime_le IS NULL ORDER BY m.cree_le DESC LIMIT 3");
        $recent->execute([$user['id']]);
        $question = $db->prepare('SELECT id,question FROM questions_journalieres WHERE actif=1 AND date_debut<=CURDATE() AND date_fin>=CURDATE() ORDER BY date_debut DESC LIMIT 1');
        $question->execute();
        $eventStmt = $db->prepare("SELECT e.id,e.titre,e.type,e.description,e.date_evenement,e.jour_anniversaire,e.mois_anniversaire,e.heure,e.lieu,(SELECT COUNT(*) FROM participations_evenements pe WHERE pe.evenement_id=e.id AND pe.reponse='oui') AS participants FROM evenements e WHERE e.statut='publie' AND (e.visibilite='publique' OR e.createur_id=? OR e.calendrier_id IN (SELECT calendrier_id FROM membres_calendriers WHERE utilisateur_id=?)) LIMIT 100");
        $eventStmt->execute([$user['id'], $user['id']]);
        $today = new \DateTimeImmutable('today', new \DateTimeZone((string) $this->config['timezone']));
        $upcoming = [];
        foreach ($eventStmt->fetchAll() as $event) {
            if ($event['type'] === 'anniversaire' && $event['jour_anniversaire'] && $event['mois_anniversaire']) {
                $year = (int) $today->format('Y');
                $date = new \DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $event['mois_anniversaire'], $event['jour_anniversaire']), $today->getTimezone());
                if ($date < $today) $date = $date->modify('+1 year');
            } elseif (!empty($event['date_evenement'])) {
                $date = new \DateTimeImmutable((string) $event['date_evenement'], $today->getTimezone());
            } else {
                continue;
            }
            if ($date >= $today) {
                $event['date_affichee'] = french_short_date($date->getTimestamp());
                $event['_date'] = $date->getTimestamp();
                $upcoming[] = $event;
            }
        }
        usort($upcoming, static fn (array $a, array $b): int => $a['_date'] <=> $b['_date']);
        if ($upcoming) unset($upcoming[0]['_date']);

        self::respond(['ok' => true, 'data' => [
            'unreadSecrets' => (int) $unread->fetchColumn(),
            'unreadNotifications' => (int) $unreadNotifications->fetchColumn(),
            'recentSecrets' => $recent->fetchAll(),
            'questionOfTheDay' => $question->fetch() ?: null,
            'availableSurprises' => SurpriseService::availableCount((int) $user['id']),
            'nextEvent' => $upcoming[0] ?? null,
        ]]);
    }

    private function inbox(): never
    {
        $user = $this->requireUser();
        $filter = (string) ($_GET['filter'] ?? 'tous');
        if (!in_array($filter, ['tous', 'non_lus', 'lus', 'archives', 'favoris'], true)) $filter = 'tous';
        $search = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 80);
        $messageModel = new MessageModel();
        self::respond(['ok' => true, 'data' => ['messages' => $messageModel->inbox((int) $user['id'], $filter, $search), 'filter' => $filter, 'query' => $search]]);
    }

    private function inboxDetail(int $messageId): never
    {
        $user = $this->requireUser();
        $db = Database::connection();
        $db->exec("UPDATE demandes_revelation SET statut='expiree' WHERE statut='en_attente' AND expire_le<=NOW()");
        $message = (new MessageModel())->detail($messageId, (int) $user['id']);
        if (!$message) self::fail('message_not_found', 'Ce message n’est plus disponible.', 404);
        if ($message['statut_lecture'] === 'non_lu') {
            $db->prepare("UPDATE messages_anonymes SET statut_lecture='lu',lu_le=NOW() WHERE id=? AND destinataire_id=?")->execute([$messageId, $user['id']]);
        }
        $request = $db->prepare('SELECT id,statut,expire_le FROM demandes_revelation WHERE message_id=? AND demandeur_id=? ORDER BY id DESC LIMIT 1');
        $request->execute([$messageId, $user['id']]);
        $reaction = $db->prepare('SELECT emoji FROM reactions WHERE message_id=? AND utilisateur_id=? LIMIT 1');
        $reaction->execute([$messageId, $user['id']]);

        $visibleSender = !empty($message['expediteur_pseudo']);
        $safe = [
            'id' => (int) $message['id'],
            'contenu' => $message['contenu'],
            'categorie' => $message['categorie'],
            'couleur' => $message['couleur'],
            'cree_le' => $message['cree_le'],
            'statut_lecture' => 'lu',
            'est_favori' => (int) $message['est_favori'],
            'est_archive' => (int) $message['est_archive'],
            'est_signe' => (int) $message['est_signe'],
            'signature_expediteur' => (int) $message['est_signe'] ? $message['signature_expediteur'] : null,
            'expediteur_pseudo' => $visibleSender ? $message['expediteur_pseudo'] : null,
            'expediteur_nom' => $visibleSender ? $message['expediteur_nom'] : null,
            'peut_bloquer' => !empty($message['expediteur_id']),
            'reponses' => $message['reponses'],
            'ma_reaction' => $reaction->fetchColumn() ?: null,
            'demande_revelation' => $request->fetch() ?: null,
        ];
        self::respond(['ok' => true, 'data' => ['message' => $safe]]);
    }

    private function inboxAction(int $messageId): never
    {
        $user = $this->requireUser();
        $db = Database::connection();
        $stmt = $db->prepare('SELECT id,expediteur_id FROM messages_anonymes WHERE id=? AND destinataire_id=? AND supprime_le IS NULL LIMIT 1');
        $stmt->execute([$messageId, $user['id']]);
        $message = $stmt->fetch();
        if (!$message) self::fail('message_not_found', 'Ce message n’est plus disponible.', 404);

        $action = $this->string('action', 24);
        if ($action === 'repondre') {
            $content = $this->string('contenu', 1000);
            if (mb_strlen($content) < 1) self::fail('invalid_reply', 'Écris une réponse avant de l’envoyer.', 422);
            $db->prepare('INSERT INTO reponses (message_id,utilisateur_id,contenu) VALUES (?,?,?)')->execute([$messageId, $user['id'], $content]);
            if ($message['expediteur_id']) NotificationService::create((int) $message['expediteur_id'], 'reponse', 'reponses', 'Nouvelle réponse', 'Une réponse a été ajoutée à ton secret.', '?r=sent-message&id=' . $messageId, $messageId);
            self::respond(['ok' => true, 'data' => ['replied' => true]], 201);
        }
        if ($action === 'favori' || $action === 'archive') {
            $column = $action === 'favori' ? 'est_favori' : 'est_archive';
            $db->prepare("UPDATE messages_anonymes SET {$column}=1-{$column} WHERE id=? AND destinataire_id=?")->execute([$messageId, $user['id']]);
            $state = $db->prepare("SELECT {$column} FROM messages_anonymes WHERE id=? AND destinataire_id=?");
            $state->execute([$messageId, $user['id']]);
            self::respond(['ok' => true, 'data' => ['action' => $action, 'active' => (bool) $state->fetchColumn()]]);
        }
        if ($action === 'supprimer') {
            $db->prepare('UPDATE messages_anonymes SET supprime_le=NOW() WHERE id=? AND destinataire_id=?')->execute([$messageId, $user['id']]);
            self::respond(['ok' => true, 'data' => ['deleted' => true]]);
        }
        if ($action === 'signaler') {
            $reason = $this->string('motif', 500) ?: 'Contenu inapproprié';
            $db->prepare("INSERT INTO signalements (message_id,signaleur_id,motif,statut) VALUES (?,?,?,'a_traiter')")->execute([$messageId, $user['id'], $reason]);
            self::respond(['ok' => true, 'data' => ['reported' => true]], 201);
        }
        if ($action === 'bloquer') {
            if (!$message['expediteur_id']) self::fail('sender_unavailable', 'Cet expéditeur n’a pas de compte associé à bloquer.', 422);
            $db->prepare('INSERT IGNORE INTO blocages (utilisateur_id,utilisateur_bloque_id,raison) VALUES (?,?,?)')->execute([$user['id'], $message['expediteur_id'], 'Blocage depuis un message reçu']);
            self::respond(['ok' => true, 'data' => ['blocked' => true]], 201);
        }
        if ($action === 'reaction') {
            $emoji = $this->string('emoji', 16);
            if (!in_array($emoji, ['💜', '✨', '🔥', '🤍'], true)) $emoji = '💜';
            $previous = $db->prepare('SELECT id FROM reactions WHERE message_id=? AND utilisateur_id=?');
            $previous->execute([$messageId, $user['id']]);
            $reactionId = $previous->fetchColumn();
            if ($reactionId) $db->prepare('UPDATE reactions SET emoji=? WHERE id=?')->execute([$emoji, $reactionId]);
            else $db->prepare('INSERT INTO reactions (message_id,utilisateur_id,emoji) VALUES (?,?,?)')->execute([$messageId, $user['id'], $emoji]);
            if ($message['expediteur_id']) NotificationService::create((int) $message['expediteur_id'], 'reaction', 'reactions', 'Une réaction à ton secret', 'Une personne a réagi à ton message.', '?r=sent-message&id=' . $messageId, $messageId);
            self::respond(['ok' => true, 'data' => ['reaction' => $emoji]]);
        }
        self::fail('invalid_action', 'Cette action n’est pas disponible.', 422);
    }

    private function sendAnonymousSecret(string $pseudo): never
    {
        $sender = $this->optionalUser();
        $db = Database::connection();
        $recipientStmt = $db->prepare("SELECT u.id,p.messages_ouverts FROM utilisateurs u JOIN profils p ON p.utilisateur_id=u.id WHERE u.pseudonyme=? AND u.statut='actif' AND u.supprime_le IS NULL LIMIT 1");
        $recipientStmt->execute([$pseudo]);
        $recipient = $recipientStmt->fetch();
        if (!$recipient) self::fail('profile_not_found', 'Ce profil n’existe pas.', 404);
        if (!(int) $recipient['messages_ouverts']) self::fail('messages_closed', 'Cette personne ne reçoit pas de nouveaux secrets.', 403);

        $content = $this->string('contenu', 1000);
        $typeId = (int) $this->value('type_verite_id');
        $signed = $this->boolean('signer');
        $signatureInput = $this->string('signature', 80);
        if (mb_strlen($content) < 2) self::fail('invalid_message', 'Écris un message de 2 à 1 000 caractères.', 422);
        if ($signed && !$sender && mb_strlen($signatureInput) < 2) self::fail('invalid_signature', 'Complète la signature si tu choisis de signer.', 422);
        if ($sender && (int) $sender['id'] === (int) $recipient['id']) self::fail('self_message', 'Tu ne peux pas t’envoyer un secret.', 422);

        $type = $db->prepare('SELECT id FROM types_verite WHERE id=? AND actif=1');
        $type->execute([$typeId]);
        if (!$type->fetchColumn()) self::fail('invalid_category', 'Choisis une catégorie disponible.', 422);

        $clientHash = $this->clientFingerprint();
        $rate = $db->prepare("SELECT COUNT(*) FROM evenements_securite WHERE action='message_anonyme' AND empreinte_client=? AND cree_le>DATE_SUB(NOW(),INTERVAL 1 HOUR)");
        $rate->execute([$clientHash]);
        if ((int) $rate->fetchColumn() >= 10) self::fail('rate_limited', 'Tu as envoyé beaucoup de messages récemment. Réessaie dans un moment.', 429);
        $shortRate = $db->prepare("SELECT COUNT(*) FROM evenements_securite WHERE action='message_anonyme' AND empreinte_client=? AND cree_le>DATE_SUB(NOW(),INTERVAL 1 MINUTE)");
        $shortRate->execute([$clientHash]);
        if ((int) $shortRate->fetchColumn() >= 3) self::fail('rate_limited', 'Tu as envoyé plusieurs secrets récemment. Attends une minute avant de réessayer.', 429);
        $recipientRate = $db->prepare('SELECT COUNT(*) FROM messages_anonymes WHERE destinataire_id=? AND cree_le>DATE_SUB(NOW(),INTERVAL 1 HOUR)');
        $recipientRate->execute([$recipient['id']]);
        if ((int) $recipientRate->fetchColumn() >= 50) self::fail('recipient_rate_limited', 'Cette boîte a reçu beaucoup de messages récemment. Réessaie plus tard.', 429);

        if ($sender) {
            $blocked = $db->prepare('SELECT id FROM blocages WHERE utilisateur_id=? AND utilisateur_bloque_id=? LIMIT 1');
            $blocked->execute([$recipient['id'], $sender['id']]);
            if ($blocked->fetchColumn()) self::fail('sender_blocked', 'Tu ne peux pas envoyer de secret à cette personne.', 403);
        }
        $signature = $signed ? ($sender ? ((string) ($sender['nom_affiche'] ?: $sender['pseudonyme'])) : $signatureInput) : null;
        $insert = $db->prepare("INSERT INTO messages_anonymes (destinataire_id,expediteur_id,type_verite_id,contenu,est_signe,signature_expediteur,statut_lecture) VALUES (?,?,?,?,?,?, 'non_lu')");
        $insert->execute([$recipient['id'], $sender['id'] ?? null, $typeId, $content, $signed ? 1 : 0, $signature]);
        $messageId = (int) $db->lastInsertId();
        NotificationService::create((int) $recipient['id'], 'message', 'nouveaux_messages', 'Un secret vient d’arriver', 'Un nouveau message attend dans ta boîte.', '?r=message&id=' . $messageId, $messageId);
        RealtimeService::publishUser((int) $recipient['id'], 'secret:new', ['id' => $messageId, 'url' => '?r=message&id=' . $messageId, 'created' => date(DATE_ATOM)]);
        $db->prepare('INSERT INTO evenements_securite (utilisateur_id,action,empreinte_client) VALUES (?,?,?)')->execute([$sender['id'] ?? null, 'message_anonyme', $clientHash]);
        self::respond(['ok' => true, 'data' => ['messageId' => $messageId, 'sent' => true]], 201);
    }

    private function sentSecret(int $messageId): never
    {
        $user = $this->requireUser();
        $db = Database::connection();
        $stmt = $db->prepare("SELECT m.id,m.contenu,m.cree_le,m.signature_expediteur,m.est_signe,t.nom AS categorie,t.couleur,p.nom_affiche AS destinataire FROM messages_anonymes m JOIN types_verite t ON t.id=m.type_verite_id JOIN utilisateurs u ON u.id=m.destinataire_id LEFT JOIN profils p ON p.utilisateur_id=u.id WHERE m.id=? AND m.expediteur_id=? LIMIT 1");
        $stmt->execute([$messageId, $user['id']]);
        $message = $stmt->fetch();
        if (!$message) self::fail('message_not_found', 'Ce message envoyé n’est plus disponible.', 404);
        $reply = $db->prepare('SELECT contenu,cree_le FROM reponses WHERE message_id=? ORDER BY cree_le ASC');
        $reply->execute([$messageId]);
        $message['reponses'] = $reply->fetchAll();
        self::respond(['ok' => true, 'data' => ['message' => $message]]);
    }

    private function profile(int $userId): array
    {
        $stmt = Database::connection()->prepare('SELECT u.id,u.pseudonyme,u.email,u.role,u.statut,u.email_verifie_le,p.nom_affiche,p.biographie,p.pays,p.messages_ouverts,p.presence_visible,p.avatar,p.avatar_mime FROM utilisateurs u JOIN profils p ON p.utilisateur_id=u.id WHERE u.id=? LIMIT 1');
        $stmt->execute([$userId]);
        $profile = $stmt->fetch();
        if (!$profile) self::fail('account_not_found', 'Ce compte n’existe plus.', 404);
        $preferences = Database::connection()->prepare('SELECT qui_peut_identifier,validation_requise FROM preferences_identifications WHERE utilisateur_id=?');
        $preferences->execute([$userId]);
        $identification = $preferences->fetch() ?: ['qui_peut_identifier' => 'tout_le_monde', 'validation_requise' => 0];
        unset($profile['avatar'], $profile['avatar_mime']);
        $profile['avatarUrl'] = $this->avatarUrl($userId);
        $profile['preferences_identifications'] = $identification;
        return $profile;
    }

    private function publicUser(int $userId): array
    {
        return $this->profile($userId);
    }

    private function requireUser(): array
    {
        if ($this->user) return $this->user;
        $header = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        if ($header === '' && function_exists('getallheaders')) {
            foreach (getallheaders() as $name => $value) if (strcasecmp((string) $name, 'Authorization') === 0) $header = (string) $value;
        }
        if (!preg_match('/\ABearer\s+([a-f0-9]{64})\z/i', $header, $match)) self::fail('unauthorized', 'Connecte-toi pour continuer.', 401);

        $this->sessionHash = hash('sha256', strtolower($match[1]));
        $stmt = Database::connection()->prepare("SELECT u.id FROM sessions_utilisateur s JOIN utilisateurs u ON u.id=s.utilisateur_id WHERE s.id=? AND s.expire_le>NOW() AND u.statut='actif' AND u.supprime_le IS NULL LIMIT 1");
        $stmt->execute([$this->sessionHash]);
        $id = $stmt->fetchColumn();
        if (!$id) {
            Database::connection()->prepare('DELETE FROM sessions_utilisateur WHERE id=?')->execute([$this->sessionHash]);
            self::fail('session_expired', 'Ta session a expiré. Connecte-toi à nouveau.', 401);
        }
        Database::connection()->prepare('UPDATE sessions_utilisateur SET expire_le=DATE_ADD(NOW(),INTERVAL ' . self::SESSION_DAYS . ' DAY) WHERE id=?')->execute([$this->sessionHash]);
        $user = Database::connection()->prepare('SELECT u.id,u.pseudonyme,u.email,u.role,u.statut,p.nom_affiche,p.biographie,p.pays,p.messages_ouverts,p.presence_visible,p.avatar,p.avatar_mime FROM utilisateurs u JOIN profils p ON p.utilisateur_id=u.id WHERE u.id=? LIMIT 1');
        $user->execute([(int) $id]);
        $this->user = $user->fetch() ?: null;
        if (!$this->user) self::fail('account_not_found', 'Ce compte n’existe plus.', 401);
        return $this->user;
    }

    private function optionalUser(): ?array
    {
        $header = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        if ($header === '' && function_exists('getallheaders')) {
            foreach (getallheaders() as $name => $value) if (strcasecmp((string) $name, 'Authorization') === 0) $header = (string) $value;
        }
        return $header === '' ? null : $this->requireUser();
    }

    private function issueSession(int $userId): string
    {
        $token = bin2hex(random_bytes(32));
        $hash = hash('sha256', $token);
        $db = Database::connection();
        $db->prepare('INSERT INTO sessions_utilisateur (id,utilisateur_id,adresse_hash,agent_hash,expire_le) VALUES (?,?,?,?,DATE_ADD(NOW(),INTERVAL ' . self::SESSION_DAYS . ' DAY))')
            ->execute([$hash, $userId, $this->clientFingerprint(), hash_hmac('sha256', (string) ($_SERVER['HTTP_USER_AGENT'] ?? 'native-app'), (string) $this->config['security_key'])]);
        return $token;
    }

    private function clientFingerprint(): string
    {
        return hash_hmac('sha256', (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), (string) $this->config['security_key']);
    }

    private function avatarUrl(int $userId): string
    {
        return rtrim((string) $this->config['base_url'], '/') . '/index.php?r=profile-avatar&id=' . $userId;
    }

    private function readBody(): array
    {
        $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
        if (str_contains($contentType, 'application/json')) {
            $decoded = json_decode((string) file_get_contents('php://input'), true);
            return is_array($decoded) ? $decoded : [];
        }
        return $_POST;
    }

    private function value(string $key): string
    {
        return (string) ($this->body[$key] ?? '');
    }

    private function string(string $key, int $max): string
    {
        return mb_substr(trim($this->value($key)), 0, $max);
    }

    private function boolean(string $key): bool
    {
        return filter_var($this->value($key), FILTER_VALIDATE_BOOL);
    }

    private static function fail(string $code, string $message, int $status): never
    {
        self::respond(['ok' => false, 'error' => ['code' => $code, 'message' => $message]], $status);
    }

    private static function respond(array $payload, int $status = 200): never
    {
        http_response_code($status);
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }
}
