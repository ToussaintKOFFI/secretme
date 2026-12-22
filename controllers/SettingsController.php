<?php
declare(strict_types=1);

namespace SecretMe\Controllers;

use SecretMe\Core\Controller;
use SecretMe\Core\Database;
use SecretMe\Services\PushService;

final class SettingsController extends Controller
{
    public function security(): void
    {
        $user=$this->requireAuth();
        if($_SERVER['REQUEST_METHOD']==='POST'){
            $this->verifyCsrf();$action=(string)($_POST['action']??'');$db=Database::connection();
            if($action==='password'){
                $stmt=$db->prepare('SELECT mot_de_passe FROM utilisateurs WHERE id=?');$stmt->execute([$user['id']]);$hash=$stmt->fetchColumn();
                $current=(string)($_POST['mot_de_passe_actuel']??'');$next=(string)($_POST['mot_de_passe']??'');$confirm=(string)($_POST['confirmation']??'');
                if(!$hash||!password_verify($current,$hash)||strlen($next)<4||$next!==$confirm){$this->flash('Vérifie ton mot de passe actuel et choisis un nouveau mot de passe (4 caractères minimum).','error');$this->redirect('security');}
                $db->prepare('UPDATE utilisateurs SET mot_de_passe=? WHERE id=?')->execute([password_hash($next,PASSWORD_DEFAULT),$user['id']]);session_regenerate_id(true);$_SESSION['user_id']=(int)$user['id'];$this->flash('Mot de passe mis à jour.');$this->redirect('security');
            }
            if($action==='delete'){
                $stmt=$db->prepare('SELECT mot_de_passe,role FROM utilisateurs WHERE id=?');$stmt->execute([$user['id']]);$row=$stmt->fetch();
                if(!$row||!password_verify((string)($_POST['mot_de_passe_actuel']??''),$row['mot_de_passe'])||$this->input('confirmation_mot','20')!=='SUPPRIMER'||$row['role']==='administrateur'){$this->flash('La confirmation a échoué. Un compte administrateur doit être transféré avant sa suppression.','error');$this->redirect('security');}
                $db->prepare('DELETE FROM utilisateurs WHERE id=?')->execute([$user['id']]);$_SESSION=[];session_destroy();header('Location: '.\route('home'));exit;
            }
            $this->flash('Action inconnue.','error');$this->redirect('security');
        }
        $this->render('settings/security');
    }
    public function notifications(): void
    {
        $user=$this->requireAuth(); $db=Database::connection();
        if ($_SERVER['REQUEST_METHOD']==='POST') {
            $this->verifyCsrf();
            $items=['nouveaux_messages','reponses','reactions','revelations','defis','stories','identifications','sonnerie'];
            foreach ($items as $item) {
                $stmt=$db->prepare('INSERT INTO preferences_notifications (utilisateur_id,categorie,active) VALUES (?,?,?) ON DUPLICATE KEY UPDATE active=VALUES(active)');
                $stmt->execute([$user['id'],$item,isset($_POST[$item])?1:0]);
            }
            $this->flash('Tes préférences ont été enregistrées.'); $this->redirect('notifications-settings');
        }
        $stmt=$db->prepare('SELECT categorie,active FROM preferences_notifications WHERE utilisateur_id=?'); $stmt->execute([$user['id']]); $preferences=[];
        foreach($stmt->fetchAll() as $p) $preferences[$p['categorie']]=$p['active'];
        $pushPublicKey=PushService::publicKey(); $pushCount=PushService::countForUser((int)$user['id']); $pushEnabled=PushService::enabled();
        $this->render('settings/notification-settings',compact('preferences','pushPublicKey','pushCount','pushEnabled'));
    }
    public function settingsIndex(): void
    {
        $user=$this->requireAuth();
        $this->render('settings/settings',compact('user'));
    }
    public function pushSubscription(): void
    {
        $user=$this->currentUser();
        if(!$user){$this->json(['ok'=>false,'message'=>'Connecte-toi à nouveau.'],401);}
        if($_SERVER['REQUEST_METHOD']!=='POST'){$this->json(['ok'=>false,'message'=>'Méthode non autorisée.'],405);}
        $csrf=(string)($_SERVER['HTTP_X_CSRF_TOKEN']??'');
        if(!hash_equals($this->csrfToken(),$csrf)){$this->json(['ok'=>false,'message'=>'La page a expiré. Recharge-la puis réessaie.'],419);}
        $data=json_decode((string)file_get_contents('php://input'),true);
        if(!is_array($data)){$this->json(['ok'=>false,'message'=>'Requête invalide.'],400);}
        try{
            if(($data['action']??'')==='unsubscribe'){
                PushService::removeSubscription((int)$user['id'],(string)($data['endpoint']??''));
                $this->json(['ok'=>true,'message'=>'Notifications désactivées sur cet appareil.']);
            }
            if(!PushService::enabled()){$this->json(['ok'=>false,'message'=>'Le serveur Push n’est pas configuré.'],503);}
            PushService::saveSubscription((int)$user['id'],is_array($data['subscription']??null)?$data['subscription']:[]);
            $this->json(['ok'=>true,'message'=>'Notifications activées sur cet appareil.']);
        }catch(\InvalidArgumentException $error){$this->json(['ok'=>false,'message'=>$error->getMessage()],422);}
    }
    public function pollNotifications(): void
    {
        $user=$this->currentUser();
        if(!$user){$this->json(['ok'=>false,'message'=>'Connecte-toi à nouveau.'],401);}
        $after=max(0,(int)($_GET['after']??0)); $db=Database::connection();
        $stmt=$db->prepare('SELECT id,titre,url FROM notifications WHERE utilisateur_id=? AND id>? ORDER BY id ASC LIMIT 20');
        $stmt->execute([$user['id'],$after]); $items=$stmt->fetchAll();
        $lastId=$items?(int)$items[count($items)-1]['id']:$after;
        $this->json(['ok'=>true,'items'=>$items,'lastId'=>$lastId]);
    }
    public function notificationPreview(): void
    {
        $user=$this->currentUser();
        if(!$user){$this->json(['ok'=>false,'message'=>'Connecte-toi à nouveau.'],401);}
        $db=Database::connection();
        $stmt=$db->prepare('SELECT id,titre,contenu,cree_le FROM notifications WHERE utilisateur_id=? ORDER BY id DESC LIMIT 8');
        $stmt->execute([$user['id']]);
        $items=array_map(static fn(array $item):array=>[
            'id'=>(int)$item['id'],
            'title'=>(string)$item['titre'],
            'content'=>(string)($item['contenu']??''),
            'created'=>date('j M · H:i',strtotime((string)$item['cree_le'])),
        ],$stmt->fetchAll());
        $unread=$db->prepare('SELECT COUNT(*) FROM notifications WHERE utilisateur_id=? AND lu_le IS NULL');
        $unread->execute([$user['id']]);
        $this->json(['ok'=>true,'items'=>$items,'unread'=>(int)$unread->fetchColumn()]);
    }
    public function pushTest(): void
    {
        $user=$this->requireAuth(); $this->verifyCsrf();
        if(!PushService::enabled()||PushService::countForUser((int)$user['id'])===0){$this->flash('Active d’abord les notifications sur cet appareil.','error');$this->redirect('notifications-settings');}
        PushService::sendToUser((int)$user['id'],'SecretMe est prêt !','?r=notifications-settings');
        $this->flash('Notification test envoyée. Regarde le téléphone ou l’ordinateur associé.');
        $this->redirect('notifications-settings');
    }
    public function notificationsList(): void
    {
        $user=$this->requireAuth(); $stmt=Database::connection()->prepare('SELECT id,type,titre,contenu,url,reference_id,lu_le,cree_le FROM notifications WHERE utilisateur_id=? ORDER BY cree_le DESC LIMIT 50'); $stmt->execute([$user['id']]); $notifications=$stmt->fetchAll();
        Database::connection()->prepare('UPDATE notifications SET lu_le=NOW() WHERE utilisateur_id=? AND lu_le IS NULL')->execute([$user['id']]);
        $this->render('settings/notifications',compact('notifications'));
    }
    public function pricing(): void
    {
        $plans=Database::connection()->query('SELECT id,code,nom,description,prix_mensuel,prix_annuel,devise,fonctionnalites FROM formules_abonnement WHERE actif=1 ORDER BY ordre')->fetchAll();
        $this->render('settings/pricing',compact('plans'));
    }
    public function subscription(): void
    {
        $user=$this->requireAuth(); $stmt=Database::connection()->prepare('SELECT f.nom,f.description,f.prix_mensuel,a.statut,a.date_debut,a.date_fin FROM abonnements a JOIN formules_abonnement f ON f.id=a.formule_id WHERE a.utilisateur_id=? AND a.statut=\'actif\' AND a.date_fin>NOW() ORDER BY a.date_fin DESC LIMIT 1'); $stmt->execute([$user['id']]); $subscription=$stmt->fetch()?:null;
        $this->render('settings/subscription',compact('subscription'));
    }
    private function json(array $data,int $status=200): never
    {
        http_response_code($status); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
        echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); exit;
    }
}
