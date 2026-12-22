<?php
declare(strict_types=1);

namespace SecretMe\Controllers;

use SecretMe\Core\Controller;
use SecretMe\Core\Database;
use SecretMe\Services\MediaStorage;
use SecretMe\Services\NotificationService;
use SecretMe\Services\RealtimeService;

final class ProfileController extends Controller
{
    public function show(): void
    {
        $pseudo = mb_strtolower(trim((string) ($_GET['u'] ?? '')));
        $stmt = Database::connection()->prepare('SELECT u.id,u.pseudonyme,p.nom_affiche,p.biographie,p.avatar,p.avatar_mime,p.pays,p.messages_ouverts FROM utilisateurs u JOIN profils p ON p.utilisateur_id=u.id WHERE u.pseudonyme=? AND u.statut=\'actif\' AND u.supprime_le IS NULL LIMIT 1');
        $stmt->execute([$pseudo]); $profile = $stmt->fetch();
        if (!$profile) { http_response_code(404); $this->render('shared/not-found'); return; }
        $viewer = $this->currentUser();
        if ($viewer && (int) $viewer['id'] === (int) $profile['id']) $this->redirect('profile');
        $types = Database::connection()->query('SELECT id,nom,description,couleur FROM types_verite WHERE actif=1 ORDER BY ordre')->fetchAll();
        $this->render('profiles/public-profile', compact('profile', 'types','viewer'));
    }

    public function avatar(): never
    {
        $db=Database::connection();$stmt=$db->prepare("SELECT p.avatar,p.avatar_mime FROM utilisateurs u JOIN profils p ON p.utilisateur_id=u.id WHERE u.id=? AND u.statut='actif' AND u.supprime_le IS NULL LIMIT 1");$stmt->execute([(int)($_GET['id']??0)]);$avatar=$stmt->fetch();
        if(!$avatar||!$avatar['avatar_mime']){http_response_code(404);exit;}
        $path=MediaStorage::path((string)$avatar['avatar'],(string)$avatar['avatar_mime'],'avatars');if(!$path){http_response_code(404);exit;}
        header('Content-Type: '.(string)$avatar['avatar_mime']);header('Content-Length: '.(int)filesize($path));header('Content-Disposition: inline; filename="profile-avatar"');header('Cache-Control: public, max-age=3600');header('X-Content-Type-Options: nosniff');header('Cross-Origin-Resource-Policy: same-origin');readfile($path);exit;
    }

    public function send(): void
    {
        $this->verifyCsrf();
        $recipientId = (int) ($_POST['destinataire_id'] ?? 0);
        $typeId = (int) ($_POST['type_verite_id'] ?? 0);
        $content = $this->input('contenu', 1000);
        $sign = isset($_POST['signer']) && $_POST['signer'] === '1';
        if (mb_strlen($content) < 2 || mb_strlen($content) > 1000 || ($sign && $this->currentUser()===null && mb_strlen($this->input('signature',80)) < 2)) {
            $this->flash('Écris un message de 2 à 1 000 caractères et complète ta signature si tu la choisis.', 'error'); $this->redirect('public-profile', ['u' => (string) ($_POST['pseudo'] ?? '')]);
        }
        $db = Database::connection();
        $appConfig=require dirname(__DIR__).'/config/app.php';$clientHash=hash_hmac('sha256',(string)($_SERVER['REMOTE_ADDR']??'unknown'),(string)$appConfig['security_key']);$securityLimit=$db->prepare("SELECT COUNT(*) FROM evenements_securite WHERE action='message_anonyme' AND empreinte_client=? AND cree_le>DATE_SUB(NOW(),INTERVAL 1 HOUR)");$securityLimit->execute([$clientHash]);
        if((int)$securityLimit->fetchColumn()>=10){$this->flash('Tu as envoyé beaucoup de messages récemment. Réessaie dans un moment.','error');$this->redirect('public-profile',['u'=>(string)($_POST['pseudo']??'')]);}
        $now=time(); $sentTimes=array_values(array_filter($_SESSION['public_send_times'][$recipientId]??[],static fn($time)=>$time>$now-60));
        if(count($sentTimes)>=3){$this->flash('Tu as envoyé plusieurs secrets récemment. Attends une minute avant de réessayer.','error');$this->redirect('public-profile',['u'=>(string)($_POST['pseudo']??'')]);}
        $limit=$db->prepare('SELECT COUNT(*) FROM messages_anonymes WHERE destinataire_id=? AND cree_le>DATE_SUB(NOW(),INTERVAL 1 HOUR)');$limit->execute([$recipientId]);
        if((int)$limit->fetchColumn()>=50){$this->flash('Cette boîte a reçu beaucoup de messages récemment. Réessaie plus tard.','error');$this->redirect('public-profile',['u'=>(string)($_POST['pseudo']??'')]);}
        $stmt = $db->prepare('SELECT u.id,p.messages_ouverts FROM utilisateurs u JOIN profils p ON p.utilisateur_id=u.id WHERE u.id=? AND u.statut=\'actif\''); $stmt->execute([$recipientId]); $recipient = $stmt->fetch();
        if (!$recipient || !$recipient['messages_ouverts']) { $this->flash('Cette personne ne reçoit pas de nouveaux secrets.', 'error'); $this->redirect('home'); }
        $stmt = $db->prepare('SELECT id FROM types_verite WHERE id=? AND actif=1'); $stmt->execute([$typeId]);
        if (!$stmt->fetch()) { $this->flash('Choisis une catégorie valide.', 'error'); $this->redirect('public-profile', ['u' => (string) ($_POST['pseudo'] ?? '')]); }
        $sender = $this->currentUser();
        if ($sender && (int) $sender['id'] === $recipientId) { $this->flash('Tu ne peux pas t’envoyer un secret.', 'error'); $this->redirect('home'); }
        $signature=$sign?($sender?($sender['nom_affiche']?:$sender['pseudonyme']):$this->input('signature',80)):null;
        if($sender){$blocked=$db->prepare('SELECT id FROM blocages WHERE utilisateur_id=? AND utilisateur_bloque_id=? LIMIT 1');$blocked->execute([$recipientId,$sender['id']]);if($blocked->fetchColumn()){$this->flash('Tu ne peux pas envoyer de secret à cette personne.','error');$this->redirect('public-profile',['u'=>(string)($_POST['pseudo']??'')]);}}
        $stmt = $db->prepare('INSERT INTO messages_anonymes (destinataire_id,expediteur_id,type_verite_id,contenu,est_signe,signature_expediteur,statut_lecture) VALUES (?,?,?,?,?,?,\'non_lu\')');
        $stmt->execute([$recipientId, $sender ? $sender['id'] : null, $typeId, $content, $sign ? 1 : 0, $signature]);$messageId=(int)$db->lastInsertId();
        NotificationService::create($recipientId,'message','nouveaux_messages','Un secret vient d’arriver','Un nouveau message attend dans ta boîte.','?r=message&id='.$messageId,$messageId);
        RealtimeService::publishUser($recipientId,'secret:new',['id'=>$messageId,'url'=>'?r=message&id='.$messageId,'created'=>date(DATE_ATOM)]);
        $db->prepare('INSERT INTO evenements_securite (utilisateur_id,action,empreinte_client) VALUES (?,?,?)')->execute([$sender['id']??null,'message_anonyme',$clientHash]);
        $sentTimes[]=$now;$_SESSION['public_send_times'][$recipientId]=$sentTimes;
        $this->flash('Ton message a été envoyé.'); $this->redirect('public-profile', ['u' => (string) ($_POST['pseudo'] ?? '')]);
    }

    public function edit(): void
    {
        $user = $this->requireAuth();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->verifyCsrf();
            $name = $this->input('nom_affiche', 80); $bio = $this->input('biographie', 280); $country = $this->input('pays', 80);
            if (mb_strlen($name) < 2) { $this->flash('Le nom affiché doit contenir au moins 2 caractères.', 'error'); $this->redirect('profile'); }
            $presenceVisible = isset($_POST['presence_visible']) ? 1 : 0;
            $whoCanIdentify = (string) ($_POST['qui_peut_identifier'] ?? 'tout_le_monde');
            if (!in_array($whoCanIdentify, ['tout_le_monde', 'contacts', 'personne'], true)) $whoCanIdentify = 'tout_le_monde';
            $newAvatar=null;
            try { if(isset($_FILES['avatar']))$newAvatar=MediaStorage::save($_FILES['avatar'],'avatars'); }
            catch(\InvalidArgumentException|\RuntimeException $error){$this->flash($error->getMessage(),'error');$this->redirect('profile');}
            $oldAvatar=['key'=>(string)($user['avatar']??''),'mime'=>(string)($user['avatar_mime']??'')];
            $avatarKey=$newAvatar['key']??(isset($_POST['supprimer_avatar'])?null:($user['avatar']??null));
            $avatarMime=$newAvatar['mime']??(isset($_POST['supprimer_avatar'])?null:($user['avatar_mime']??null));
            $stmt = Database::connection()->prepare('UPDATE profils SET nom_affiche=?,biographie=?,pays=?,messages_ouverts=?,presence_visible=?,avatar=?,avatar_mime=? WHERE utilisateur_id=?');
            try{$stmt->execute([$name, $bio ?: null, $country ?: null, isset($_POST['messages_ouverts']) ? 1 : 0, $presenceVisible,$avatarKey,$avatarMime,$user['id']]);}
            catch(\Throwable $error){if($newAvatar)MediaStorage::delete($newAvatar['key'],$newAvatar['mime'],'avatars');throw $error;}
            Database::connection()->prepare('INSERT INTO preferences_identifications (utilisateur_id,qui_peut_identifier,validation_requise) VALUES (?,?,?) ON DUPLICATE KEY UPDATE qui_peut_identifier=VALUES(qui_peut_identifier),validation_requise=VALUES(validation_requise)')
                ->execute([$user['id'], $whoCanIdentify, isset($_POST['validation_identification']) ? 1 : 0]);
            if($newAvatar||isset($_POST['supprimer_avatar']))MediaStorage::delete($oldAvatar['key']?:null,$oldAvatar['mime']?:null,'avatars');
            RealtimeService::updatePresencePrivacy((int)$user['id'], $presenceVisible === 1);
            $this->flash('Ton profil a été mis à jour.'); $this->redirect('profile');
        }
        $stmt = Database::connection()->prepare('SELECT qui_peut_identifier,validation_requise FROM preferences_identifications WHERE utilisateur_id=?');
        $stmt->execute([$user['id']]);
        $identificationPreferences = $stmt->fetch() ?: ['qui_peut_identifier' => 'tout_le_monde', 'validation_requise' => 0];
        $this->render('profiles/profile-edit', compact('user', 'identificationPreferences'));
    }
}
