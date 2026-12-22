<?php
declare(strict_types=1);

namespace SecretMe\Controllers;

use PDO;
use SecretMe\Core\Controller;
use SecretMe\Core\Database;
use SecretMe\Services\ChatService;
use SecretMe\Services\FeatureQuotaService;
use SecretMe\Services\MediaStorage;
use SecretMe\Services\NotificationService;
use SecretMe\Services\RealtimeService;

final class ChatController extends Controller
{
    private const EMOJIS=['💜','❤️','😂','🔥','👏','😍'];

    public function index(): void
    {
        $user=$this->requireAuth();$db=Database::connection();$userId=(int)$user['id'];$filter=(string)($_GET['filter']??'tout');if(!in_array($filter,['tout','non_lus','personnelles','groupes'],true))$filter='tout';$search=mb_substr(trim((string)($_GET['q']??'')),0,80);$newMode=(string)($_GET['new']??'');if(!in_array($newMode,['','direct','groupe'],true))$newMode='';
        $conversation=null;$messages=[];$members=[];$older=false;$oldestMessageId=0;
        if(!empty($_GET['c'])){$conversationId=(int)$_GET['c'];$membership=ChatService::membership($db,$conversationId,$userId);if(!$membership){$this->flash('Cette conversation n’est plus accessible.','error');$this->redirect('chat');}if($membership['masquee_le']!==null){$db->prepare('UPDATE conversation_participants SET masquee_le=NULL WHERE conversation_id=? AND utilisateur_id=?')->execute([$conversationId,$userId]);$membership['masquee_le']=null;}$conversation=$this->conversationHeader($db,$membership,$userId);$members=$this->members($db,$conversationId);$rows=$this->messageRows($db,$conversationId,$userId,null,(int)($_GET['before']??0),51);$older=count($rows)>50;if($older)array_pop($rows);$messages=array_reverse($rows);if($messages)$oldestMessageId=(int)$messages[0]['id'];$this->markRead($db,$conversationId,$userId,1);$messages=$this->attachReactions($db,$messages,$userId);}
        $searchUsers=$newMode?$this->searchUsers($db,$userId,$search,$newMode==='groupe'&&$search===''):[];if($conversation&&$conversation['type']==='groupe')$searchUsers=$this->searchUsers($db,$userId,$search,true);
        $conversations=$conversation?$this->conversationList($db,$userId,'tout',''): $this->conversationList($db,$userId,$filter,$search);
        $this->render('chat/chat',compact('user','filter','search','newMode','searchUsers','conversations','conversation','messages','members','older','oldestMessageId'));
    }

    public function poll(): never
    {
        $user=$this->currentUser();if(!$user)$this->respond(['ok'=>false,'message'=>'Connecte-toi à nouveau.'],401);$db=Database::connection();$conversationId=(int)($_GET['c']??0);$membership=ChatService::membership($db,$conversationId,(int)$user['id']);if(!$membership)$this->respond(['ok'=>false,'message'=>'Cette conversation n’est plus accessible.'],403);
        $after=max(0,(int)($_GET['after']??0));$rows=$this->messageRows($db,$conversationId,(int)$user['id'],$after,0,50,true);$this->markRead($db,$conversationId,(int)$user['id'],$after+1);$rows=$this->attachReactions($db,$rows,(int)$user['id']);$items=array_map(fn(array $message):array=>$this->serializeMessage($message,(int)$user['id']),$rows);$last=$items?(int)$items[count($items)-1]['id']:$after;
        $receiptQuery=$db->prepare("SELECT m.id,CASE WHEN SUM(r.lu_le IS NOT NULL AND cp.utilisateur_id IS NOT NULL)>0 THEN 'lu' WHEN SUM(r.distribue_le IS NOT NULL AND cp.utilisateur_id IS NOT NULL)>0 THEN 'distribue' ELSE 'envoye' END AS etat FROM chat_messages m LEFT JOIN chat_message_reads r ON r.message_id=m.id AND r.utilisateur_id<>m.expediteur_id LEFT JOIN conversation_participants cp ON cp.conversation_id=m.conversation_id AND cp.utilisateur_id=r.utilisateur_id AND cp.quitte_le IS NULL WHERE m.conversation_id=? AND m.expediteur_id=? AND m.supprime_le IS NULL GROUP BY m.id ORDER BY m.id DESC LIMIT 100");$receiptQuery->execute([$conversationId,$user['id']]);$receipts=array_map(static fn(array $row):array=>['id'=>(int)$row['id'],'state'=>$row['etat']],$receiptQuery->fetchAll());
        $unread=$db->prepare('SELECT COUNT(*) FROM chat_messages m JOIN conversation_participants mine ON mine.conversation_id=m.conversation_id AND mine.utilisateur_id=? AND mine.quitte_le IS NULL AND mine.masquee_le IS NULL WHERE m.id>mine.messages_effaces_jusque AND m.expediteur_id<>? AND m.supprime_le IS NULL AND NOT EXISTS (SELECT 1 FROM chat_message_reads r WHERE r.message_id=m.id AND r.utilisateur_id=? AND r.lu_le IS NOT NULL)');$unread->execute([$user['id'],$user['id'],$user['id']]);$this->respond(['ok'=>true,'items'=>$items,'lastId'=>$last,'unread'=>(int)$unread->fetchColumn(),'receipts'=>$receipts]);
    }

    public function receipt(): never
    {
        $user=$this->currentUser();if(!$user)$this->respond(['ok'=>false,'message'=>'Connecte-toi à nouveau.'],401);
        if($_SERVER['REQUEST_METHOD']!=='POST')$this->respond(['ok'=>false,'message'=>'Méthode non autorisée.'],405);
        $csrf=(string)($_SERVER['HTTP_X_CSRF_TOKEN']??'');if(!hash_equals($this->csrfToken(),$csrf))$this->respond(['ok'=>false,'message'=>'La page a expiré. Recharge-la puis réessaie.'],419);
        $data=json_decode((string)file_get_contents('php://input'),true);if(!is_array($data))$this->respond(['ok'=>false,'message'=>'Requête invalide.'],400);
        $db=Database::connection();$conversationId=(int)($data['conversationId']??0);$membership=ChatService::membership($db,$conversationId,(int)$user['id']);if(!$membership)$this->respond(['ok'=>false,'message'=>'Cette conversation n’est plus accessible.'],403);
        $action=(string)($data['action']??'');$messageId=(int)($data['messageId']??0);$userId=(int)$user['id'];
        if($action==='distributed'){
            $check=$db->prepare('SELECT m.id FROM chat_message_reads r JOIN chat_messages m ON m.id=r.message_id WHERE r.message_id=? AND r.utilisateur_id=? AND r.distribue_le IS NULL AND m.conversation_id=? AND m.expediteur_id<>? AND m.supprime_le IS NULL');$check->execute([$messageId,$userId,$conversationId,$userId]);$found=(int)$check->fetchColumn();
            if($found){$db->prepare('UPDATE chat_message_reads SET distribue_le=NOW() WHERE message_id=? AND utilisateur_id=? AND distribue_le IS NULL')->execute([$messageId,$userId]);RealtimeService::publishConversation($conversationId,'chat:receipt',['messageIds'=>[$found],'userId'=>$userId,'state'=>'distribue']);}
            $this->respond(['ok'=>true]);
        }
        if($action==='read'){$before=max(0,(int)($data['before']??$messageId));$this->markReadUpTo($db,$conversationId,$userId,$before);$this->respond(['ok'=>true]);}
        $this->respond(['ok'=>false,'message'=>'Action inconnue.'],400);
    }

    public function unread(): never
    {
        $user=$this->currentUser();if(!$user)$this->respond(['ok'=>false,'message'=>'Connecte-toi à nouveau.'],401);$db=Database::connection();
        $stmt=$db->prepare('SELECT COUNT(*) FROM chat_messages m JOIN conversation_participants mine ON mine.conversation_id=m.conversation_id AND mine.utilisateur_id=? AND mine.quitte_le IS NULL AND mine.masquee_le IS NULL WHERE m.id>mine.messages_effaces_jusque AND m.expediteur_id<>? AND m.supprime_le IS NULL AND NOT EXISTS (SELECT 1 FROM chat_message_reads r WHERE r.message_id=m.id AND r.utilisateur_id=? AND r.lu_le IS NOT NULL)');$stmt->execute([$user['id'],$user['id'],$user['id']]);$this->respond(['ok'=>true,'unread'=>(int)$stmt->fetchColumn()]);
    }

    public function media(): never
    {
        $user=$this->requireAuth();$db=Database::connection();$messageId=(int)($_GET['id']??0);$stmt=$db->prepare('SELECT m.conversation_id,m.media_key,m.media_mime,m.media_name,m.supprime_le FROM chat_messages m WHERE m.id=? AND m.vue_unique=0');$stmt->execute([$messageId]);$message=$stmt->fetch();if(!$message||$message['supprime_le']||!ChatService::membership($db,(int)$message['conversation_id'],(int)$user['id'])){$this->notFound();exit;}$path=MediaStorage::path((string)$message['media_key'],(string)$message['media_mime'],'chat');if(!$path){http_response_code(404);exit;}$this->stream($path,(string)$message['media_mime'],(string)$message['media_name']);
    }

    public function openViewOnce(): never
    {
        $user=$this->currentUser();
        if(!$user)$this->respond(['ok'=>false,'message'=>'Connecte-toi à nouveau.'],401);
        if($_SERVER['REQUEST_METHOD']!=='POST')$this->respond(['ok'=>false,'message'=>'Méthode non autorisée.'],405);
        $csrf=(string)($_SERVER['HTTP_X_CSRF_TOKEN']??'');
        if(!hash_equals($this->csrfToken(),$csrf))$this->respond(['ok'=>false,'message'=>'La page a expiré. Recharge-la puis réessaie.'],419);
        $data=json_decode((string)file_get_contents('php://input'),true);
        if(!is_array($data))$this->respond(['ok'=>false,'message'=>'Requête invalide.'],400);

        $db=Database::connection();$messageId=(int)($data['messageId']??0);$userId=(int)$user['id'];
        $stmt=$db->prepare("SELECT m.conversation_id,m.expediteur_id,m.media_key,m.media_mime,m.supprime_le,v.ouvert_le FROM chat_messages m JOIN chat_message_view_once v ON v.message_id=m.id AND v.utilisateur_id=? WHERE m.id=? AND m.vue_unique=1 AND m.type_contenu IN ('image','video')");
        $stmt->execute([$userId,$messageId]);$message=$stmt->fetch();
        if(!$message||$message['supprime_le']||(int)$message['expediteur_id']===$userId||!ChatService::membership($db,(int)$message['conversation_id'],$userId)){
            $this->respond(['ok'=>false,'message'=>'Ce contenu n’est plus disponible.'],404);
        }
        if($message['ouvert_le']!==null)$this->respond(['ok'=>false,'message'=>'Ce contenu a déjà été ouvert.'],410);

        $path=MediaStorage::path((string)$message['media_key'],(string)$message['media_mime'],'chat');
        if(!$path){$db->prepare('UPDATE chat_message_view_once SET ouvert_le=NOW() WHERE message_id=? AND utilisateur_id=? AND ouvert_le IS NULL')->execute([$messageId,$userId]);$this->respond(['ok'=>false,'message'=>'Contenu expiré.'],410);}
        $handle=fopen($path,'rb');
        if(!$handle)$this->respond(['ok'=>false,'message'=>'Contenu expiré.'],410);
        $claim=$db->prepare('UPDATE chat_message_view_once SET ouvert_le=NOW() WHERE message_id=? AND utilisateur_id=? AND ouvert_le IS NULL');
        $claim->execute([$messageId,$userId]);
        if($claim->rowCount()!==1){fclose($handle);$this->respond(['ok'=>false,'message'=>'Ce contenu a déjà été ouvert.'],410);}

        $pending=$db->prepare('SELECT COUNT(*) FROM chat_message_view_once WHERE message_id=? AND ouvert_le IS NULL');
        $pending->execute([$messageId]);
        $this->streamViewOnce($db,$handle,(string)$message['media_mime'],(string)$message['media_key'],(int)$pending->fetchColumn()===0?$messageId:null);
    }

    public function groupAvatar(): never
    {
        $user=$this->requireAuth();$db=Database::connection();$conversationId=(int)($_GET['id']??0);$member=ChatService::membership($db,$conversationId,(int)$user['id']);if(!$member||$member['type']!=='groupe'||!$member['avatar_key']||!$member['avatar_mime']){$this->notFound();exit;}$path=MediaStorage::path($member['avatar_key'],$member['avatar_mime'],'chat');if(!$path){http_response_code(404);exit;}$this->stream($path,(string)$member['avatar_mime'],'SecretMe-groupe');
    }

    public function action(): void
    {
        $this->verifyCsrf();$user=$this->currentUser();if(!$user){if($this->wantsJson())$this->respond(['ok'=>false,'message'=>'Ta session a expiré. Connecte-toi à nouveau.'],401);$user=$this->requireAuth();}$db=Database::connection();$action=(string)($_POST['action']??'');$userId=(int)$user['id'];
        if($action==='nouvelle_directe'){$target=(int)($_POST['utilisateur_id']??0);try{$conversation=ChatService::getOrCreateDirect($db,$userId,$target);}catch(\InvalidArgumentException $error){$this->flash($error->getMessage(),'error');$this->redirect('chat',['new'=>'direct']);}$this->redirect('chat',['c'=>$conversation]);}
        if($action==='creer_groupe'){$this->createGroup($db,$user);}
        $conversationId=(int)($_POST['conversation_id']??0);$membership=ChatService::membership($db,$conversationId,$userId);if(!$membership){if($this->wantsJson())$this->respond(['ok'=>false,'message'=>'Cette conversation n’est plus accessible.'],403);$this->flash('Cette conversation n’est plus accessible.','error');$this->redirect('chat');}
        if($action==='envoyer'){$this->sendMessage($db,$user,$membership);}
        if($action==='epingler'){$this->pinConversation($db,$userId,$conversationId);}
        if($action==='desepingler'){$db->prepare('DELETE FROM conversations_epinglees WHERE utilisateur_id=? AND conversation_id=?')->execute([$userId,$conversationId]);RealtimeService::publishUser($userId,'chat:pins:update',['conversationId'=>$conversationId]);$this->flash('Conversation désépinglée.');$this->redirect('chat');}
        if($action==='reagir'){$this->reactToMessage($db,$userId,$membership);}
        if($action==='modifier'){$this->editMessage($db,$userId,$membership);}
        if($action==='supprimer'){$this->deleteMessage($db,$userId,$membership);}
        if($action==='repondre'){$this->replyToMessage($db,$userId,$membership);}
        if($action==='vider_conversation'){$last=$db->prepare('SELECT COALESCE(MAX(id),0) FROM chat_messages WHERE conversation_id=?');$last->execute([$conversationId]);$lastMessageId=(int)$last->fetchColumn();$db->prepare('UPDATE conversation_participants SET messages_effaces_jusque=GREATEST(messages_effaces_jusque,?),masquee_le=NULL WHERE conversation_id=? AND utilisateur_id=? AND quitte_le IS NULL')->execute([$lastMessageId,$conversationId,$userId]);$this->flash('Le contenu de cette conversation a été vidé pour toi.');$this->redirect('chat',['c'=>$conversationId]);}
        if($action==='supprimer_conversation'){if($membership['type']!=='direct'){$this->flash('Seules les conversations privées peuvent être supprimées de ta liste.','error');$this->redirect('chat',['c'=>$conversationId]);}$last=$db->prepare('SELECT COALESCE(MAX(id),0) FROM chat_messages WHERE conversation_id=?');$last->execute([$conversationId]);$lastMessageId=(int)$last->fetchColumn();$db->prepare('UPDATE conversation_participants SET masquee_le=NOW(),messages_effaces_jusque=GREATEST(messages_effaces_jusque,?) WHERE conversation_id=? AND utilisateur_id=? AND quitte_le IS NULL')->execute([$lastMessageId,$conversationId,$userId]);$this->flash('La conversation a été supprimée de ton chat.');$this->redirect('chat');}
        if($action==='notification'){$db->prepare('UPDATE conversation_participants SET notifications_actives=1-notifications_actives WHERE conversation_id=? AND utilisateur_id=? AND quitte_le IS NULL')->execute([$conversationId,$userId]);$this->flash('Préférence de notifications mise à jour.');$this->redirect('chat',['c'=>$conversationId]);}
        if($action==='ajouter_membre'){$this->addMember($db,$userId,$membership);}
        if($action==='retirer_membre'){$this->removeMember($db,$userId,$membership);}
        if($action==='role_membre'){$this->changeRole($db,$userId,$membership);}
        if($action==='modifier_groupe'){$this->updateGroup($db,$userId,$membership);}
        if($action==='quitter_groupe'){$this->leaveGroup($db,$userId,$membership);}
        $this->flash('Action inconnue.','error');$this->redirect('chat',['c'=>$conversationId]);
    }

    private function conversationList(PDO $db,int $userId,string $filter,string $search): array
    {
        $sql="SELECT c.id,c.type,c.nom,c.avatar_key,c.avatar_mime,c.derniere_activite_le,pin.position AS pin_position,other_user.id AS other_user_id,CASE WHEN c.type='groupe' THEN COALESCE(c.nom,'Groupe SecretMe') ELSE COALESCE(other_profile.nom_affiche,other_user.pseudonyme,'Conversation') END AS titre,CASE WHEN c.type='groupe' THEN c.avatar_key ELSE other_profile.avatar END AS image,(SELECT m.id FROM chat_messages m WHERE m.conversation_id=c.id AND m.id>mine.messages_effaces_jusque AND m.supprime_le IS NULL ORDER BY m.id DESC LIMIT 1) AS last_id,(SELECT m.contenu FROM chat_messages m WHERE m.conversation_id=c.id AND m.id>mine.messages_effaces_jusque AND m.supprime_le IS NULL ORDER BY m.id DESC LIMIT 1) AS last_content,(SELECT m.type_contenu FROM chat_messages m WHERE m.conversation_id=c.id AND m.id>mine.messages_effaces_jusque AND m.supprime_le IS NULL ORDER BY m.id DESC LIMIT 1) AS last_type,(SELECT m.vue_unique FROM chat_messages m WHERE m.conversation_id=c.id AND m.id>mine.messages_effaces_jusque AND m.supprime_le IS NULL ORDER BY m.id DESC LIMIT 1) AS last_view_once,(SELECT m.cree_le FROM chat_messages m WHERE m.conversation_id=c.id AND m.id>mine.messages_effaces_jusque AND m.supprime_le IS NULL ORDER BY m.id DESC LIMIT 1) AS last_time,(SELECT COUNT(*) FROM chat_messages m WHERE m.conversation_id=c.id AND m.id>mine.messages_effaces_jusque AND m.expediteur_id<>? AND m.supprime_le IS NULL AND NOT EXISTS (SELECT 1 FROM chat_message_reads r WHERE r.message_id=m.id AND r.utilisateur_id=? AND r.lu_le IS NOT NULL)) AS non_lus FROM conversations c JOIN conversation_participants mine ON mine.conversation_id=c.id AND mine.utilisateur_id=? AND mine.quitte_le IS NULL AND mine.masquee_le IS NULL LEFT JOIN conversations_epinglees pin ON pin.conversation_id=c.id AND pin.utilisateur_id=mine.utilisateur_id LEFT JOIN conversation_participants other ON c.type='direct' AND other.conversation_id=c.id AND other.utilisateur_id<>? AND other.quitte_le IS NULL LEFT JOIN utilisateurs other_user ON other_user.id=other.utilisateur_id AND other_user.statut='actif' LEFT JOIN profils other_profile ON other_profile.utilisateur_id=other_user.id WHERE 1=1";
        $params=[$userId,$userId,$userId,$userId];
        if($filter==='personnelles')$sql.=" AND c.type='direct'";elseif($filter==='groupes')$sql.=" AND c.type='groupe'";elseif($filter==='non_lus')$sql.=' AND (SELECT COUNT(*) FROM chat_messages m WHERE m.conversation_id=c.id AND m.id>mine.messages_effaces_jusque AND m.expediteur_id<>? AND m.supprime_le IS NULL AND NOT EXISTS (SELECT 1 FROM chat_message_reads r WHERE r.message_id=m.id AND r.utilisateur_id=? AND r.lu_le IS NOT NULL))>0';
        if($filter==='non_lus'){$params[]=$userId;$params[]=$userId;}
        if($search!==''){$sql.=' AND (c.nom LIKE ? OR other_user.pseudonyme LIKE ? OR other_profile.nom_affiche LIKE ?)';$like='%'.addcslashes($search,'%_\\').'%';array_push($params,$like,$like,$like);}
        $sql.=' ORDER BY (pin.conversation_id IS NOT NULL) DESC,pin.position ASC,pin.epingle_le ASC,COALESCE(last_time,c.derniere_activite_le) DESC,c.id DESC LIMIT 80';$stmt=$db->prepare($sql);$stmt->execute($params);return $stmt->fetchAll();
    }

    private function pinConversation(PDO $db,int $userId,int $conversationId): never
    {
        $db->beginTransaction();
        try {
            $lock=$db->prepare('SELECT id FROM utilisateurs WHERE id=? FOR UPDATE');$lock->execute([$userId]);
            $exists=$db->prepare('SELECT 1 FROM conversations_epinglees WHERE utilisateur_id=? AND conversation_id=?');$exists->execute([$userId,$conversationId]);
            if($exists->fetchColumn()){$db->commit();$this->flash('Cette conversation est déjà épinglée.','notice');$this->redirect('chat');}
            $limit=FeatureQuotaService::limit($db,$userId,'conversations_epinglees');
            $count=$db->prepare('SELECT COUNT(*) FROM conversations_epinglees WHERE utilisateur_id=?');$count->execute([$userId]);
            if((int)$count->fetchColumn()>=$limit){$db->rollBack();$this->flash(FeatureQuotaService::exceededMessage('conversations_epinglees',$limit),'error');$this->redirect('chat');}
            $position=$db->prepare('SELECT COALESCE(MAX(position),0)+1 FROM conversations_epinglees WHERE utilisateur_id=?');$position->execute([$userId]);
            $db->prepare('INSERT INTO conversations_epinglees (utilisateur_id,conversation_id,position) VALUES (?,?,?)')->execute([$userId,$conversationId,(int)$position->fetchColumn()]);
            $db->commit();
        } catch(\Throwable $error) {
            if($db->inTransaction())$db->rollBack();
            throw $error;
        }
        RealtimeService::publishUser($userId,'chat:pins:update',['conversationId'=>$conversationId]);
        $this->flash('Conversation épinglée en haut de ta liste.');
        $this->redirect('chat');
    }

    private function conversationHeader(PDO $db,array $membership,int $userId): array
    {
        $conversation=$membership;
        if($conversation['type']==='direct'){$otherId=(int)$conversation['direct_user_min']===$userId?(int)$conversation['direct_user_max']:(int)$conversation['direct_user_min'];$stmt=$db->prepare('SELECT u.id,u.pseudonyme,p.nom_affiche,p.avatar FROM utilisateurs u LEFT JOIN profils p ON p.utilisateur_id=u.id WHERE u.id=? LIMIT 1');$stmt->execute([$otherId]);$other=$stmt->fetch()?:[];$conversation['titre']=$other['nom_affiche']?:($other['pseudonyme']??'Conversation');$conversation['other_id']=$otherId;$conversation['image']=profile_avatar_url(['id'=>$otherId,'avatar'=>$other['avatar']??null]);$conversation['other_pseudo']=$other['pseudonyme']??'';}else{$conversation['titre']=$conversation['nom']?:'Groupe SecretMe';$conversation['image']=$conversation['avatar_key']?route('chat-group-avatar',['id'=>$conversation['id']]):null;}
        return $conversation;
    }

    private function members(PDO $db,int $conversationId): array
    {
        $stmt=$db->prepare('SELECT cp.utilisateur_id,cp.role,cp.rejoint_le,p.nom_affiche,p.avatar,u.pseudonyme FROM conversation_participants cp JOIN utilisateurs u ON u.id=cp.utilisateur_id LEFT JOIN profils p ON p.utilisateur_id=u.id WHERE cp.conversation_id=? AND cp.quitte_le IS NULL AND u.statut=\'actif\' ORDER BY FIELD(cp.role,\'createur\',\'administrateur\',\'membre\'),cp.rejoint_le');$stmt->execute([$conversationId]);return $stmt->fetchAll();
    }

    private function messageRows(PDO $db,int $conversationId,int $userId,?int $after=null,int $before=0,int $limit=50,bool $ascending=false): array
    {
        $sql="SELECT m.id,m.conversation_id,m.expediteur_id,m.type_contenu,m.contenu,m.media_key,m.media_mime,m.media_name,m.media_octets,m.vue_unique,m.repond_a_id,m.story_id,m.cree_le,m.modifie_le,m.supprime_le,vu.utilisateur_id AS vue_unique_destinataire,vu.ouvert_le AS vue_unique_ouvert_le,u.pseudonyme,COALESCE(p.nom_affiche,u.pseudonyme,'Compte supprimé') AS expediteur_nom,p.avatar,reply.contenu AS reponse_contenu,reply.type_contenu AS reponse_type,(SELECT COUNT(*) FROM conversation_participants cp WHERE cp.conversation_id=m.conversation_id AND cp.utilisateur_id<>m.expediteur_id AND cp.quitte_le IS NULL) AS destinataires,(SELECT COUNT(*) FROM chat_message_reads r JOIN conversation_participants cp ON cp.conversation_id=m.conversation_id AND cp.utilisateur_id=r.utilisateur_id AND cp.quitte_le IS NULL WHERE r.message_id=m.id AND r.utilisateur_id<>m.expediteur_id AND r.lu_le IS NOT NULL) AS lus,(SELECT COUNT(*) FROM chat_message_reads r JOIN conversation_participants cp ON cp.conversation_id=m.conversation_id AND cp.utilisateur_id=r.utilisateur_id AND cp.quitte_le IS NULL WHERE r.message_id=m.id AND r.utilisateur_id<>m.expediteur_id AND r.distribue_le IS NOT NULL) AS distribues FROM chat_messages m JOIN conversation_participants mine ON mine.conversation_id=m.conversation_id AND mine.utilisateur_id=? AND mine.quitte_le IS NULL LEFT JOIN chat_message_view_once vu ON vu.message_id=m.id AND vu.utilisateur_id=? LEFT JOIN utilisateurs u ON u.id=m.expediteur_id LEFT JOIN profils p ON p.utilisateur_id=u.id LEFT JOIN chat_messages reply ON reply.id=m.repond_a_id WHERE m.conversation_id=? AND m.id>mine.messages_effaces_jusque";
        $params=[$userId,$userId,$conversationId];if($after!==null){$sql.=' AND m.id>?';$params[]=$after;}if($before>0){$sql.=' AND m.id<?';$params[]=$before;}$sql.=' ORDER BY m.id '.($ascending?'ASC':'DESC');if($limit>0)$sql.=' LIMIT '.max(1,min(51,$limit));$stmt=$db->prepare($sql);$stmt->execute($params);return $stmt->fetchAll();
    }

    private function markRead(PDO $db,int $conversationId,int $userId,int $minimumId): void
    {
        $stmt=$db->prepare('SELECT r.message_id FROM chat_message_reads r JOIN chat_messages m ON m.id=r.message_id JOIN conversation_participants mine ON mine.conversation_id=m.conversation_id AND mine.utilisateur_id=? AND mine.quitte_le IS NULL WHERE r.utilisateur_id=? AND r.lu_le IS NULL AND m.conversation_id=? AND m.id>mine.messages_effaces_jusque AND m.expediteur_id<>? AND m.supprime_le IS NULL AND m.id>=? ORDER BY m.id');$stmt->execute([$userId,$userId,$conversationId,$userId,max(1,$minimumId)]);$ids=array_map('intval',$stmt->fetchAll(PDO::FETCH_COLUMN));
        if(!$ids)return;$update=$db->prepare('UPDATE chat_message_reads SET distribue_le=COALESCE(distribue_le,NOW()),lu_le=NOW() WHERE message_id=? AND utilisateur_id=? AND lu_le IS NULL');foreach($ids as $id)$update->execute([$id,$userId]);
        RealtimeService::publishConversation($conversationId,'chat:receipt',['messageIds'=>$ids,'userId'=>$userId,'state'=>'lu']);
    }

    private function markReadUpTo(PDO $db,int $conversationId,int $userId,int $maximumId): void
    {
        if($maximumId<1)return;$stmt=$db->prepare('SELECT r.message_id FROM chat_message_reads r JOIN chat_messages m ON m.id=r.message_id JOIN conversation_participants mine ON mine.conversation_id=m.conversation_id AND mine.utilisateur_id=? AND mine.quitte_le IS NULL WHERE r.utilisateur_id=? AND r.lu_le IS NULL AND m.conversation_id=? AND m.id>mine.messages_effaces_jusque AND m.expediteur_id<>? AND m.supprime_le IS NULL AND m.id<=? ORDER BY m.id');$stmt->execute([$userId,$userId,$conversationId,$userId,$maximumId]);$ids=array_map('intval',$stmt->fetchAll(PDO::FETCH_COLUMN));
        if(!$ids)return;$update=$db->prepare('UPDATE chat_message_reads SET distribue_le=COALESCE(distribue_le,NOW()),lu_le=NOW() WHERE message_id=? AND utilisateur_id=? AND lu_le IS NULL');foreach($ids as $id)$update->execute([$id,$userId]);
        RealtimeService::publishConversation($conversationId,'chat:receipt',['messageIds'=>$ids,'userId'=>$userId,'state'=>'lu']);
    }

    private function attachReactions(PDO $db,array $messages,int $userId): array
    {
        if(!$messages)return $messages;$ids=array_map(static fn(array $message):int=>(int)$message['id'],$messages);$in=implode(',',array_fill(0,count($ids),'?'));$stmt=$db->prepare('SELECT message_id,emoji,COUNT(*) AS total,MAX(utilisateur_id=?) AS par_moi FROM chat_message_reactions WHERE message_id IN ('.$in.') GROUP BY message_id,emoji');$stmt->execute(array_merge([$userId],$ids));$map=[];foreach($stmt->fetchAll() as $row)$map[(int)$row['message_id']][]=$row;foreach($messages as &$message)$message['reactions']=$map[(int)$message['id']]??[];unset($message);return $messages;
    }

    private function serializeMessage(array $message,int $userId): array
    {
        $isMine=(int)$message['expediteur_id']===$userId;$type=$message['type_contenu'];$viewOnce=(bool)$message['vue_unique'];$media=$message['media_key']&&!$viewOnce?route('chat-media',['id'=>$message['id']]):null;$receipt='';if($isMine)$receipt=(int)$message['lus']>0?'lu':((int)$message['distribues']>0?'distribue':'envoye');
        return ['id'=>(int)$message['id'],'sender'=>(int)$message['expediteur_id'],'name'=>$message['expediteur_nom'],'avatar'=>profile_avatar_url(['id'=>(int)$message['expediteur_id'],'avatar'=>$message['avatar']]),'content'=>$message['supprime_le']?'Ce message a été supprimé.':(string)($message['contenu']??''),'type'=>$type,'media'=>$message['supprime_le']?null:$media,'mime'=>$viewOnce?null:$message['media_mime'],'fileName'=>$viewOnce?null:$message['media_name'],'viewOnce'=>$viewOnce,'viewOnceOpened'=>$viewOnce&&$message['vue_unique_ouvert_le']!==null,'viewOnceRecipient'=>$viewOnce&&$message['vue_unique_destinataire']!==null,'created'=>date('H:i',strtotime($message['cree_le'])),'date'=>date('j M',strtotime($message['cree_le'])),'mine'=>$isMine,'edited'=>(bool)$message['modifie_le'],'deleted'=>(bool)$message['supprime_le'],'receipt'=>$receipt,'reply'=>$message['reponse_contenu'],'replyType'=>$message['reponse_type'],'storyId'=>$message['story_id']?(int)$message['story_id']:null,'reactions'=>$message['reactions']??[]];
    }

    private function createGroup(PDO $db,array $user): never
    {
        $name=$this->input('nom',100);$description=$this->input('description',500);$ids=array_values(array_unique(array_filter(array_map('intval',is_array($_POST['membres']??null)?$_POST['membres']:[]),static fn(int $id):bool=>$id>0&&(int)$user['id']!==$id)));if(mb_strlen($name)<2||!$ids){$this->flash('Donne un nom au groupe et choisis au moins un autre membre.','error');$this->redirect('chat',['new'=>'groupe']);}
        $valid=$this->validatedUsers($db,$ids,(int)$user['id']);if(count($valid)!==count($ids)){$this->flash('Certains comptes ne sont plus disponibles pour ce groupe.','error');$this->redirect('chat',['new'=>'groupe']);}
        $avatar=null;try{if(isset($_FILES['avatar']))$avatar=MediaStorage::save($_FILES['avatar'],'chat');}catch(\InvalidArgumentException $error){$this->flash($error->getMessage(),'error');$this->redirect('chat',['new'=>'groupe']);}if($avatar&&$avatar['type']!=='image'){MediaStorage::delete($avatar['key'],$avatar['mime'],'chat');$this->flash('La photo du groupe doit être une image.','error');$this->redirect('chat',['new'=>'groupe']);}
        $db->beginTransaction();try{$db->prepare("INSERT INTO conversations (type,nom,description,avatar_key,avatar_mime,cree_par) VALUES ('groupe',?,?,?,?,?)")->execute([$name,$description?:null,$avatar['key']??null,$avatar['mime']??null,$user['id']]);$conversationId=(int)$db->lastInsertId();$add=$db->prepare("INSERT INTO conversation_participants (conversation_id,utilisateur_id,role) VALUES (?,?,'createur')");$add->execute([$conversationId,$user['id']]);$addMember=$db->prepare("INSERT INTO conversation_participants (conversation_id,utilisateur_id,role) VALUES (?,?,'membre')");foreach($valid as $person)$addMember->execute([$conversationId,(int)$person['id']]);$db->commit();}catch(\Throwable $error){if($db->inTransaction())$db->rollBack();if($avatar)MediaStorage::delete($avatar['key'],$avatar['mime'],'chat');throw $error;}
        foreach($valid as $person)NotificationService::create((int)$person['id'],'group_added','nouveaux_messages','Tu as rejoint un groupe',$name.' t’a ajouté·e à un groupe.','?r=chat&c='.$conversationId,$conversationId);$this->redirect('chat',['c'=>$conversationId]);
    }

    private function sendMessage(PDO $db,array $user,array $membership): never
    {
        $conversationId=(int)$membership['id'];
        $userId=(int)$user['id'];
        $content=$this->input('contenu',3000);
        $replyId=(int)($_POST['repond_a_id']??0);
        $viewOnce=(string)($_POST['vue_unique']??'')==='1';
        $uploads=[];

        try {
            foreach($this->uploadedFiles($_FILES['media']??[]) as $file) {
                $saved=MediaStorage::save($file,'chat',true);
                if($saved)$uploads[]=$saved;
            }
        } catch(\InvalidArgumentException|\RuntimeException $error) {
            foreach($uploads as $saved)MediaStorage::delete($saved['key'],$saved['mime'],'chat');
            $this->sendFailure($error->getMessage(),$conversationId,422);
        }

        if($viewOnce&&!$uploads)$this->sendFailure('Choisis une photo ou une vidéo avant l’envoi en vue unique.',$conversationId,422);
        if(!$uploads&&$content==='')$this->sendFailure('Écris un message ou ajoute un fichier.',$conversationId,422);
        if($viewOnce) {
            $validTypes=array_reduce($uploads,static fn(bool $valid,array $upload):bool=>$valid&&in_array($upload['type'],['image','video'],true),true);
            $onlyPhotos=count($uploads)<=1||array_reduce($uploads,static fn(bool $valid,array $upload):bool=>$valid&&$upload['type']==='image',true);
            if(!$uploads||$content!==''||$replyId||!$validTypes||!$onlyPhotos) {
                foreach($uploads as $saved)MediaStorage::delete($saved['key'],$saved['mime'],'chat');
                $this->sendFailure('La vue unique accepte une ou plusieurs photos, ou une vidéo. Envoie le texte séparément.',$conversationId,422);
            }
        }
        if($replyId){
            $check=$db->prepare('SELECT id FROM chat_messages WHERE id=? AND conversation_id=? AND supprime_le IS NULL');
            $check->execute([$replyId,$conversationId]);
            if(!$check->fetchColumn()){
                foreach($uploads as $saved)MediaStorage::delete($saved['key'],$saved['mime'],'chat');
                $this->sendFailure('Le message auquel tu réponds n’est plus disponible.',$conversationId,422);
            }
        }

        if(!$uploads)$uploads=[null];
        $messageIds=[];
        $db->beginTransaction();
        try {
            $insert=$db->prepare('INSERT INTO chat_messages (conversation_id,expediteur_id,type_contenu,contenu,media_key,media_mime,media_name,media_octets,vue_unique,repond_a_id) VALUES (?,?,?,?,?,?,?,?,?,?)');
            foreach($uploads as $index=>$upload) {
                $type=$upload?match($upload['type']){'image'=>'image','video'=>'video','audio'=>'audio',default=>'fichier'}:'texte';
                if($upload&&!empty($_POST['voice']))$type='audio';
                $insert->execute([$conversationId,$userId,$type,$index===0?($content?:null):null,$upload['key']??null,$upload['mime']??null,$upload['name']??null,$upload['bytes']??null,$viewOnce?1:0,$replyId?:null]);
                $messageId=(int)$db->lastInsertId();
                $messageIds[]=$messageId;
                $db->prepare('INSERT INTO chat_message_reads (message_id,utilisateur_id,distribue_le,lu_le) VALUES (?,?,NOW(),NOW())')->execute([$messageId,$userId]);
                $db->prepare('INSERT INTO chat_message_reads (message_id,utilisateur_id) SELECT ?,utilisateur_id FROM conversation_participants WHERE conversation_id=? AND utilisateur_id<>? AND quitte_le IS NULL')->execute([$messageId,$conversationId,$userId]);
                if($viewOnce)$db->prepare('INSERT INTO chat_message_view_once (message_id,utilisateur_id) SELECT ?,utilisateur_id FROM conversation_participants WHERE conversation_id=? AND utilisateur_id<>? AND quitte_le IS NULL')->execute([$messageId,$conversationId,$userId]);
            }
            $db->prepare('UPDATE conversations SET derniere_activite_le=NOW() WHERE id=?')->execute([$conversationId]);
            $db->commit();
        } catch(\Throwable $error) {
            if($db->inTransaction())$db->rollBack();
            foreach($uploads as $saved)if($saved)MediaStorage::delete($saved['key'],$saved['mime'],'chat');
            throw $error;
        }

        $this->notifyConversation($db,$conversationId,$userId,$membership['type']==='groupe'?'group_message':'message');
        $data=[];
        foreach($messageIds as $messageId) {
            $messages=$this->messageRows($db,$conversationId,$userId,$messageId-1,$messageId+1,1);
            $messages=$this->attachReactions($db,$messages,$userId);
            $item=$this->serializeMessage($messages[0],$userId);
            $data[]=$item;
            RealtimeService::publishConversation($conversationId,'chat:message',['message'=>$item,'senderId'=>$userId]);
        }
        if($this->wantsJson())$this->respond(['ok'=>true,'message'=>$data[0]??null,'messages'=>$data]);
        $this->redirect('chat',['c'=>$conversationId]);
    }

    private function uploadedFiles(array $files): array
    {
        if(!isset($files['name']))return [];
        if(!is_array($files['name']))return (int)($files['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE?[]:[$files];
        $uploads=[];
        foreach($files['name'] as $index=>$name) {
            $error=(int)($files['error'][$index]??UPLOAD_ERR_NO_FILE);
            if($error===UPLOAD_ERR_NO_FILE)continue;
            $uploads[]=['name'=>$name,'type'=>$files['type'][$index]??'','tmp_name'=>$files['tmp_name'][$index]??'','error'=>$error,'size'=>$files['size'][$index]??0];
        }
        if(count($uploads)>10)throw new \InvalidArgumentException('Tu peux envoyer jusqu’à 10 photos à la fois.');
        if(array_sum(array_map(static fn(array $upload):int=>(int)$upload['size'],$uploads))>50_000_000)throw new \InvalidArgumentException('La taille totale des médias ne peut pas dépasser 50 Mo.');
        return $uploads;
    }

    private function reactToMessage(PDO $db,int $userId,array $membership): never
    {
        $messageId=(int)($_POST['message_id']??0);$emoji=(string)($_POST['emoji']??'');if(!in_array($emoji,self::EMOJIS,true)){$this->flash('Réaction non disponible.','error');$this->redirect('chat',['c'=>$membership['id']]);}$check=$db->prepare('SELECT id FROM chat_messages WHERE id=? AND conversation_id=? AND supprime_le IS NULL');$check->execute([$messageId,$membership['id']]);if(!$check->fetchColumn()){$this->flash('Ce message n’est plus disponible.','error');$this->redirect('chat',['c'=>$membership['id']]);}$db->prepare('INSERT INTO chat_message_reactions (message_id,utilisateur_id,emoji) VALUES (?,?,?) ON DUPLICATE KEY UPDATE emoji=VALUES(emoji),cree_le=NOW()')->execute([$messageId,$userId,$emoji]);$reactions=$db->prepare('SELECT emoji,COUNT(*) AS total FROM chat_message_reactions WHERE message_id=? GROUP BY emoji ORDER BY emoji');$reactions->execute([$messageId]);$summary=array_map(static fn(array $row):array=>['emoji'=>$row['emoji'],'total'=>(int)$row['total']],$reactions->fetchAll());RealtimeService::publishConversation((int)$membership['id'],'chat:reactions',['messageId'=>$messageId,'reactions'=>$summary]);$this->redirect('chat',['c'=>$membership['id']]);
    }

    private function editMessage(PDO $db,int $userId,array $membership): never
    {
        $id=(int)($_POST['message_id']??0);$content=$this->input('contenu',3000);$check=$db->prepare("SELECT id FROM chat_messages WHERE id=? AND conversation_id=? AND expediteur_id=? AND type_contenu IN ('texte','reponse_story') AND media_key IS NULL AND supprime_le IS NULL AND cree_le>=DATE_SUB(NOW(),INTERVAL 15 MINUTE)");$check->execute([$id,$membership['id'],$userId]);if(!$check->fetchColumn()||$content===''){$this->flash('Ce message ne peut plus être modifié.','error');$this->redirect('chat',['c'=>$membership['id']]);}$db->prepare('UPDATE chat_messages SET contenu=?,modifie_le=NOW() WHERE id=? AND expediteur_id=?')->execute([$content,$id,$userId]);RealtimeService::publishConversation((int)$membership['id'],'chat:edited',['messageId'=>$id,'content'=>$content,'edited'=>date('H:i')]);$this->redirect('chat',['c'=>$membership['id']]);
    }

    private function deleteMessage(PDO $db,int $userId,array $membership): never
    {
        $id=(int)($_POST['message_id']??0);$stmt=$db->prepare('SELECT expediteur_id,media_key,media_mime FROM chat_messages WHERE id=? AND conversation_id=? AND supprime_le IS NULL');$stmt->execute([$id,$membership['id']]);$message=$stmt->fetch();if(!$message||((int)$message['expediteur_id']!==$userId&&!ChatService::roleCanManage($membership))){$this->flash('Tu ne peux pas supprimer ce message.','error');$this->redirect('chat',['c'=>$membership['id']]);}$db->prepare('UPDATE chat_messages SET contenu=NULL,media_key=NULL,media_mime=NULL,media_name=NULL,media_octets=NULL,supprime_le=NOW() WHERE id=?')->execute([$id]);MediaStorage::delete($message['media_key']?:null,$message['media_mime']?:null,'chat');RealtimeService::publishConversation((int)$membership['id'],'chat:deleted',['messageId'=>$id]);$this->redirect('chat',['c'=>$membership['id']]);
    }

    private function replyToMessage(PDO $db,int $userId,array $membership): never
    {
        $this->sendMessage($db,['id'=>$userId],array_merge($membership,['id'=>(int)$membership['id']]));
    }

    private function addMember(PDO $db,int $userId,array $membership): never
    {
        if($membership['type']!=='groupe'||!ChatService::roleCanManage($membership)){$this->flash('Seuls les administrateurs peuvent ajouter un membre.','error');$this->redirect('chat',['c'=>$membership['id']]);}$target=(int)($_POST['utilisateur_id']??0);$valid=$this->validatedUsers($db,[$target],$userId);if(!$valid){$this->flash('Ce compte ne peut pas être ajouté au groupe.','error');$this->redirect('chat',['c'=>$membership['id']]);}$db->prepare("INSERT INTO conversation_participants (conversation_id,utilisateur_id,role) VALUES (?,?,'membre') ON DUPLICATE KEY UPDATE quitte_le=NULL")->execute([$membership['id'],$target]);NotificationService::create($target,'group_added','nouveaux_messages','Tu as rejoint un groupe','Un administrateur t’a ajouté·e à un groupe.','?r=chat&c='.(int)$membership['id'],(int)$membership['id']);$this->flash('Membre ajouté au groupe.');$this->redirect('chat',['c'=>$membership['id']]);
    }

    private function removeMember(PDO $db,int $userId,array $membership): never
    {
        $target=(int)($_POST['utilisateur_id']??0);$targetRole=$this->memberRole($db,(int)$membership['id'],$target);if($membership['type']!=='groupe'||!ChatService::roleCanManage($membership)||$targetRole===null||$target===$userId||($targetRole==='createur')||($targetRole==='administrateur'&&$membership['role']!=='createur')){$this->flash('Tu ne peux pas retirer ce membre.','error');$this->redirect('chat',['c'=>$membership['id']]);}$db->prepare('UPDATE conversation_participants SET quitte_le=NOW() WHERE conversation_id=? AND utilisateur_id=? AND quitte_le IS NULL')->execute([$membership['id'],$target]);$this->flash('Le membre a quitté le groupe.');$this->redirect('chat',['c'=>$membership['id']]);
    }

    private function changeRole(PDO $db,int $userId,array $membership): never
    {
        $target=(int)($_POST['utilisateur_id']??0);$role=(string)($_POST['role']??'');if($membership['type']!=='groupe'||$membership['role']!=='createur'||!in_array($role,['administrateur','membre'],true)||$target===$userId||$this->memberRole($db,(int)$membership['id'],$target)===null){$this->flash('Seul·e le créateur peut gérer les administrateurs.','error');$this->redirect('chat',['c'=>$membership['id']]);}$db->prepare('UPDATE conversation_participants SET role=? WHERE conversation_id=? AND utilisateur_id=? AND quitte_le IS NULL')->execute([$role,$membership['id'],$target]);$this->flash('Rôle du membre mis à jour.');$this->redirect('chat',['c'=>$membership['id']]);
    }

    private function updateGroup(PDO $db,int $userId,array $membership): never
    {
        if($membership['type']!=='groupe'||!ChatService::roleCanManage($membership)){$this->flash('Seuls les administrateurs peuvent modifier le groupe.','error');$this->redirect('chat',['c'=>$membership['id']]);}$name=$this->input('nom',100);$description=$this->input('description',500);if(mb_strlen($name)<2){$this->flash('Le nom du groupe doit contenir au moins deux caractères.','error');$this->redirect('chat',['c'=>$membership['id']]);}$avatar=null;try{if(isset($_FILES['avatar']))$avatar=MediaStorage::save($_FILES['avatar'],'chat');}catch(\InvalidArgumentException $error){$this->flash($error->getMessage(),'error');$this->redirect('chat',['c'=>$membership['id']]);}if($avatar&&$avatar['type']!=='image'){MediaStorage::delete($avatar['key'],$avatar['mime'],'chat');$this->flash('La photo du groupe doit être une image.','error');$this->redirect('chat',['c'=>$membership['id']]);}$old=null;if($avatar){$stmt=$db->prepare('SELECT avatar_key,avatar_mime FROM conversations WHERE id=?');$stmt->execute([$membership['id']]);$old=$stmt->fetch();$db->prepare('UPDATE conversations SET nom=?,description=?,avatar_key=?,avatar_mime=? WHERE id=?')->execute([$name,$description?:null,$avatar['key'],$avatar['mime'],$membership['id']]);}else{$db->prepare('UPDATE conversations SET nom=?,description=? WHERE id=?')->execute([$name,$description?:null,$membership['id']]);}if($old)MediaStorage::delete($old['avatar_key']?:null,$old['avatar_mime']?:null,'chat');$this->flash('Informations du groupe mises à jour.');$this->redirect('chat',['c'=>$membership['id']]);
    }

    private function leaveGroup(PDO $db,int $userId,array $membership): never
    {
        if($membership['type']!=='groupe'){$this->flash('Tu ne peux quitter que les groupes.','error');$this->redirect('chat',['c'=>$membership['id']]);}$conversationId=(int)$membership['id'];$db->beginTransaction();try{if($membership['role']==='createur'){$stmt=$db->prepare("SELECT utilisateur_id FROM conversation_participants WHERE conversation_id=? AND utilisateur_id<>? AND quitte_le IS NULL ORDER BY FIELD(role,'administrateur','membre'),rejoint_le LIMIT 1");$stmt->execute([$conversationId,$userId]);$next=(int)$stmt->fetchColumn();if($next){$db->prepare("UPDATE conversation_participants SET role='membre' WHERE conversation_id=? AND utilisateur_id=?")->execute([$conversationId,$userId]);$db->prepare("UPDATE conversation_participants SET role='createur' WHERE conversation_id=? AND utilisateur_id=?")->execute([$conversationId,$next]);$db->prepare('UPDATE conversations SET cree_par=? WHERE id=?')->execute([$next,$conversationId]);}else{$db->commit();$this->deleteConversation($db,$conversationId);$this->flash('Le groupe sans membre a été fermé.');$this->redirect('chat');}}$db->prepare('UPDATE conversation_participants SET quitte_le=NOW() WHERE conversation_id=? AND utilisateur_id=?')->execute([$conversationId,$userId]);$db->commit();}catch(\Throwable $error){if($db->inTransaction())$db->rollBack();throw $error;}$this->flash('Tu as quitté le groupe.');$this->redirect('chat');
    }

    private function deleteConversation(PDO $db,int $conversationId): void
    {
        $messages=$db->prepare('SELECT media_key,media_mime FROM chat_messages WHERE conversation_id=?');$messages->execute([$conversationId]);$files=$messages->fetchAll();$stmt=$db->prepare('SELECT avatar_key,avatar_mime FROM conversations WHERE id=?');$stmt->execute([$conversationId]);$avatar=$stmt->fetch();$db->prepare('DELETE FROM conversations WHERE id=?')->execute([$conversationId]);foreach($files as $file)MediaStorage::delete($file['media_key']?:null,$file['media_mime']?:null,'chat');if($avatar)MediaStorage::delete($avatar['avatar_key']?:null,$avatar['avatar_mime']?:null,'chat');
    }

    private function memberRole(PDO $db,int $conversationId,int $target): ?string
    {
        $stmt=$db->prepare('SELECT role FROM conversation_participants WHERE conversation_id=? AND utilisateur_id=? AND quitte_le IS NULL');$stmt->execute([$conversationId,$target]);$role=$stmt->fetchColumn();return $role===false?null:(string)$role;
    }

    private function validatedUsers(PDO $db,array $ids,int $actorId): array
    {
        if(!$ids)return [];$in=implode(',',array_fill(0,count($ids),'?'));$stmt=$db->prepare("SELECT u.id,u.pseudonyme,p.nom_affiche FROM utilisateurs u LEFT JOIN profils p ON p.utilisateur_id=u.id WHERE u.id IN ($in) AND u.statut='actif'");$stmt->execute($ids);return array_values(array_filter($stmt->fetchAll(),static fn(array $row):bool=>!ChatService::isBlocked($db,$actorId,(int)$row['id'])));
    }

    private function searchUsers(PDO $db,int $userId,string $search,bool $listFirst100): array
    {
        if(!$listFirst100&&mb_strlen($search)<2)return [];$sql="SELECT u.id,u.pseudonyme,p.nom_affiche,p.avatar FROM utilisateurs u LEFT JOIN profils p ON p.utilisateur_id=u.id WHERE u.statut='actif' AND u.id<>? AND NOT EXISTS (SELECT 1 FROM blocages b WHERE (b.utilisateur_id=? AND b.utilisateur_bloque_id=u.id) OR (b.utilisateur_id=u.id AND b.utilisateur_bloque_id=?))";$params=[$userId,$userId,$userId];if($search!==''){$sql.=' AND (u.pseudonyme LIKE ? OR p.nom_affiche LIKE ?)';$like='%'.addcslashes($search,'%_\\').'%';$params[]=$like;$params[]=$like;}$sql.=' ORDER BY p.nom_affiche,u.pseudonyme LIMIT 100';$stmt=$db->prepare($sql);$stmt->execute($params);return $stmt->fetchAll();
    }

    private function notifyConversation(PDO $db,int $conversationId,int $senderId,string $type): void
    {
        $db->prepare('UPDATE conversation_participants SET masquee_le=NULL WHERE conversation_id=? AND utilisateur_id<>? AND quitte_le IS NULL')->execute([$conversationId,$senderId]);
        $stmt=$db->prepare('SELECT p.utilisateur_id,c.type,c.nom FROM conversation_participants p JOIN conversations c ON c.id=p.conversation_id WHERE p.conversation_id=? AND p.utilisateur_id<>? AND p.quitte_le IS NULL AND p.notifications_actives=1');$stmt->execute([$conversationId,$senderId]);foreach($stmt->fetchAll() as $recipient){$title=$recipient['type']==='groupe'?'Nouveau message · '.($recipient['nom']?:'Groupe'):'Nouveau message privé';NotificationService::create((int)$recipient['utilisateur_id'],$type,'nouveaux_messages',$title,'Une nouvelle discussion t’attend.','?r=chat&c='.$conversationId,$conversationId);}
    }

    private function wantsJson(): bool { return str_contains((string)($_SERVER['HTTP_ACCEPT']??''),'application/json')||strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH']??''))==='xmlhttprequest'; }
    private function sendFailure(string $message,int $conversationId,int $status): never { if($this->wantsJson())$this->respond(['ok'=>false,'message'=>$message],$status);$this->flash($message,'error');$this->redirect('chat',['c'=>$conversationId]); }
    private function respond(array $data,int $status=200): never { http_response_code($status);header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE);exit; }

    private function streamViewOnce(PDO $db,$handle,string $mime,string $key,?int $cleanupMessageId): never
    {
        $size=(int)fstat($handle)['size'];
        while(ob_get_level()>0)ob_end_clean();
        header('Content-Type: '.$mime);
        header('Content-Length: '.$size);
        header('Content-Disposition: inline');
        header('Accept-Ranges: none');
        header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: 0');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Cross-Origin-Resource-Policy: same-origin');
        header('Referrer-Policy: no-referrer');
        header('X-Robots-Tag: noindex, nofollow');
        session_write_close();

        $sent=0;
        while(!feof($handle)) {
            $chunk=fread($handle,8192);
            if($chunk===false||$chunk==='')break;
            echo $chunk;
            $sent+=strlen($chunk);
            if(connection_aborted())break;
        }
        fclose($handle);

        if($cleanupMessageId!==null&&$sent===$size) {
            $stmt=$db->prepare('SELECT media_key,media_mime FROM chat_messages WHERE id=? AND vue_unique=1');
            $stmt->execute([$cleanupMessageId]);
            $media=$stmt->fetch();
            if($media&&$media['media_key']===$key) {
                $db->prepare('UPDATE chat_messages SET media_key=NULL,media_mime=NULL,media_name=NULL,media_octets=NULL WHERE id=? AND vue_unique=1')->execute([$cleanupMessageId]);
                MediaStorage::delete($key,(string)$media['media_mime'],'chat');
            }
        }
        exit;
    }

    private function stream(string $path,string $mime,string $name): never
    {
        $size=(int)filesize($path);$start=0;$end=$size-1;$range=(string)($_SERVER['HTTP_RANGE']??'');if($range!==''&&preg_match('/bytes=(\d*)-(\d*)/',$range,$matches)){$start=$matches[1]===''?max(0,$size-(int)$matches[2]):(int)$matches[1];$end=$matches[2]===''?$end:min($end,(int)$matches[2]);if($start>$end||$start>=$size){http_response_code(416);header('Content-Range: bytes */'.$size);exit;}http_response_code(206);header("Content-Range: bytes $start-$end/$size");}$inline=in_array($mime,['image/jpeg','image/png','image/webp','video/mp4','video/webm','audio/webm','audio/ogg','audio/mpeg'],true);$safeName=preg_replace('/[^a-zA-Z0-9._-]/','_',basename($name))?:'fichier';header('Content-Type: '.$mime);header('Content-Length: '.($end-$start+1));header('Accept-Ranges: bytes');header('Content-Disposition: '.($inline?'inline':'attachment').'; filename="'.$safeName.'"');header('Cache-Control: private, max-age=60');header('X-Content-Type-Options: nosniff');header('Cross-Origin-Resource-Policy: same-origin');$handle=fopen($path,'rb');if(!$handle){http_response_code(404);exit;}fseek($handle,$start);$remaining=$end-$start+1;while($remaining>0&&!feof($handle)){$chunk=fread($handle,min(8192,$remaining));if($chunk===false||$chunk==='')break;echo $chunk;$remaining-=strlen($chunk);}fclose($handle);exit;
    }
}
