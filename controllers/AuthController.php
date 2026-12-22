<?php
declare(strict_types=1);

namespace SecretMe\Controllers;

use SecretMe\Core\Controller;
use SecretMe\Core\Database;
use SecretMe\Services\MailService;
use SecretMe\Services\RealtimeService;

final class AuthController extends Controller
{
    public function form(string $mode): void
    {
        if ($this->currentUser()) $this->redirect('home');
        $this->render('auth/auth', ['mode' => $mode]);
    }

    public function forgotForm(): void { $this->render('auth/email-form', ['mode'=>'forgot']); }
    public function resetForm(): void
    {
        $token=(string)($_GET['token']??'');
        $stmt=Database::connection()->prepare("SELECT id FROM jetons_compte WHERE type='reinitialisation_mot_de_passe' AND jeton_hash=? AND utilise_le IS NULL AND expire_le>NOW() LIMIT 1");
        $stmt->execute([hash('sha256',$token)]);
        if (!$stmt->fetch()) { $this->flash('Ce lien a expiré ou a déjà été utilisé.', 'error'); $this->redirect('forgot-password'); }
        $this->render('auth/reset-password',['token'=>$token]);
    }

    private function sendAccountEmail(string $email, string $subject, string $url, string $message): bool
    {
        return MailService::send($email, $subject, $url, $message);
    }

    public function register(): void
    {
        $this->verifyCsrf();
        $pseudo = mb_strtolower($this->input('pseudonyme', 32));
        $email = mb_strtolower($this->input('email', 190));
        $name = $this->input('nom_affiche', 80);
        $birthDate=$this->input('date_naissance',10);
        try{$birth=new \DateTimeImmutable($birthDate);$validBirth=$birth->format('Y-m-d')===$birthDate&&$birth<=new \DateTimeImmutable('-16 years')&&$birth>=new \DateTimeImmutable('-120 years');}catch(\Throwable){$validBirth=false;}
        $password = (string) ($_POST['mot_de_passe'] ?? '');
        $confirm = (string) ($_POST['confirmation'] ?? '');
        if (!preg_match('/^[a-z0-9_]{3,32}$/', $pseudo) || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($name) < 2 || !$validBirth || strlen($password) < 4 || $password !== $confirm || !isset($_POST['accepte_conditions'])) {
            $this->flash('Vérifie tes informations, ta date de naissance (16 ans minimum) et ton mot de passe (4 caractères minimum).', 'error'); $this->redirect('register');
        }
        $db = Database::connection();
        $stmt = $db->prepare('SELECT id FROM utilisateurs WHERE pseudonyme=? OR email=? LIMIT 1'); $stmt->execute([$pseudo, $email]);
        if ($stmt->fetch()) { $this->flash('Ce pseudonyme ou cette adresse e-mail est déjà utilisé.', 'error'); $this->redirect('register'); }
        $db->beginTransaction();
        try {
            $stmt = $db->prepare('INSERT INTO utilisateurs (pseudonyme,email,date_naissance,mot_de_passe,role,statut) VALUES (?,?,?, ?,\'utilisateur\',\'actif\')');
            $stmt->execute([$pseudo, $email,$birthDate,password_hash($password, PASSWORD_DEFAULT)]);
            $id = (int) $db->lastInsertId();
            $stmt = $db->prepare('INSERT INTO profils (utilisateur_id,nom_affiche,pays) VALUES (?,?,?)'); $stmt->execute([$id, $name, $this->input('pays', 80) ?: null]);
            $db->commit();
        } catch (\Throwable $error) { if($db->inTransaction())$db->rollBack(); throw $error; }
        session_regenerate_id(true);
        $_SESSION['user_id'] = $id;
        $this->flash('Compte créé. Bienvenue sur SecretMe !');
        $this->redirect('home');
    }

    public function login(): void
    {
        $this->verifyCsrf();
        $config=require dirname(__DIR__).'/config/app.php';$fingerprint=hash_hmac('sha256',(string)($_SERVER['REMOTE_ADDR']??'unknown'),(string)$config['security_key']);$db=Database::connection();
        $rate=$db->prepare("SELECT COUNT(*) FROM evenements_securite WHERE action='connexion_echec' AND empreinte_client=? AND cree_le>DATE_SUB(NOW(),INTERVAL 15 MINUTE)");$rate->execute([$fingerprint]);
        if((int)$rate->fetchColumn()>=8){$this->flash('Trop de tentatives. Attends quelques minutes avant de réessayer.','error');$this->redirect('login');}
        $identity = mb_strtolower($this->input('identifiant', 190));
        $stmt = $db->prepare('SELECT id, mot_de_passe, statut FROM utilisateurs WHERE email=? OR pseudonyme=? LIMIT 1');
        $stmt->execute([$identity, $identity]); $row = $stmt->fetch();
        if (!$row || !password_verify((string) ($_POST['mot_de_passe'] ?? ''), $row['mot_de_passe'])) {
            $db->prepare("INSERT INTO evenements_securite (action,empreinte_client) VALUES ('connexion_echec',?)")->execute([$fingerprint]);
            $this->flash('Identifiants incorrects. Vérifie ton adresse ou ton pseudonyme.', 'error'); $this->redirect('login');
        }
        if ($row['statut'] !== 'actif') { $this->flash('Ce compte est suspendu. Contacte le support.', 'error'); $this->redirect('login'); }
        session_regenerate_id(true); $_SESSION['user_id'] = (int) $row['id'];
        $db->prepare("INSERT INTO evenements_securite (utilisateur_id,action,empreinte_client) VALUES (?, 'connexion_reussie', ?)")->execute([$row['id'],$fingerprint]);
        $this->redirect('home');
    }

    public function logout(): void
    {
        $this->verifyCsrf();
        $user = $this->currentUser();
        if ($user) RealtimeService::disconnectUser((int) $user['id']);
        $_SESSION = [];
        if (ini_get('session.use_cookies')) { $params = session_get_cookie_params(); setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']); }
        session_destroy();
        header('Location: ' . \route('home')); exit;
    }

    public function verifyEmail(): void
    {
        $token=(string)($_GET['token']??''); $db=Database::connection();
        $stmt=$db->prepare("SELECT id,utilisateur_id FROM jetons_compte WHERE type='verification_email' AND jeton_hash=? AND utilise_le IS NULL AND expire_le>NOW() LIMIT 1");
        $stmt->execute([hash('sha256',$token)]); $row=$stmt->fetch();
        if (!$row) { $this->flash('Ce lien de confirmation a expiré ou a déjà été utilisé.','error'); $this->redirect('login'); }
        $db->beginTransaction();
        try { $db->prepare('UPDATE utilisateurs SET email_verifie_le=NOW() WHERE id=?')->execute([$row['utilisateur_id']]); $db->prepare('UPDATE jetons_compte SET utilise_le=NOW() WHERE id=?')->execute([$row['id']]); $db->commit(); }
        catch (\Throwable $error) { $db->rollBack(); throw $error; }
        $this->flash('Adresse confirmée. Tu peux maintenant te connecter.'); $this->redirect('login');
    }

    public function resendVerification(): void
    {
        $this->verifyCsrf(); $email=mb_strtolower($this->input('email',190));
        if (filter_var($email,FILTER_VALIDATE_EMAIL)) {
            $db=Database::connection(); $stmt=$db->prepare('SELECT id,email_verifie_le FROM utilisateurs WHERE email=? AND statut=\'actif\' LIMIT 1'); $stmt->execute([$email]); $row=$stmt->fetch();
            if ($row && !$row['email_verifie_le']) {
                $token=bin2hex(random_bytes(32)); $db->prepare("INSERT INTO jetons_compte (utilisateur_id,type,jeton_hash,expire_le) VALUES (?,'verification_email',?,DATE_ADD(NOW(),INTERVAL 24 HOUR))")->execute([$row['id'],hash('sha256',$token)]);
                $this->sendAccountEmail($email,'Confirme ton adresse SecretMe',absolute_route('verify-email',['token'=>$token]),'Confirme ton adresse e-mail pour activer ton compte SecretMe.');
            }
        }
        $this->flash('Si le compte existe et attend une confirmation, la demande est traitée. Si aucun e-mail n’arrive, vérifie le SMTP dans config/mail.local.php.','notice'); $this->redirect('login');
    }

    public function forgot(): void
    {
        $this->verifyCsrf(); $email=mb_strtolower($this->input('email',190));
        if (filter_var($email,FILTER_VALIDATE_EMAIL)) {
            $db=Database::connection(); $stmt=$db->prepare('SELECT id,email FROM utilisateurs WHERE email=? AND statut=\'actif\' LIMIT 1'); $stmt->execute([$email]); $row=$stmt->fetch();
            if ($row) { $token=bin2hex(random_bytes(32)); $db->prepare("INSERT INTO jetons_compte (utilisateur_id,type,jeton_hash,expire_le) VALUES (?,'reinitialisation_mot_de_passe',?,DATE_ADD(NOW(),INTERVAL 1 HOUR))")->execute([$row['id'],hash('sha256',$token)]); $this->sendAccountEmail($email,'Réinitialise ton mot de passe SecretMe',absolute_route('reset-password',['token'=>$token]),'Utilise ce lien dans l’heure pour choisir un nouveau mot de passe.'); }
        }
        $this->flash('Si un compte correspond à cette adresse, un lien de réinitialisation a été envoyé.','notice'); $this->redirect('login');
    }

    public function reset(): void
    {
        $this->verifyCsrf(); $token=(string)($_POST['token']??''); $password=(string)($_POST['mot_de_passe']??''); $confirm=(string)($_POST['confirmation']??'');
        if (strlen($password)<4 || $password!==$confirm) { $this->flash('Choisis un mot de passe d’au moins 4 caractères et confirme-le.','error'); $this->redirect('reset-password',['token'=>$token]); }
        $db=Database::connection(); $stmt=$db->prepare("SELECT id,utilisateur_id FROM jetons_compte WHERE type='reinitialisation_mot_de_passe' AND jeton_hash=? AND utilise_le IS NULL AND expire_le>NOW() LIMIT 1"); $stmt->execute([hash('sha256',$token)]); $row=$stmt->fetch();
        if (!$row) { $this->flash('Ce lien a expiré ou a déjà été utilisé.','error'); $this->redirect('forgot-password'); }
        $db->beginTransaction();
        try { $db->prepare('UPDATE utilisateurs SET mot_de_passe=? WHERE id=?')->execute([password_hash($password,PASSWORD_DEFAULT),$row['utilisateur_id']]); $db->prepare('UPDATE jetons_compte SET utilise_le=NOW() WHERE utilisateur_id=? AND type=\'reinitialisation_mot_de_passe\'')->execute([$row['utilisateur_id']]); $db->commit(); }
        catch (\Throwable $error) { $db->rollBack(); throw $error; }
        $this->flash('Mot de passe mis à jour. Connecte-toi avec ton nouveau mot de passe.'); $this->redirect('login');
    }
}
