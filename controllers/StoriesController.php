<?php
declare(strict_types=1);

namespace SecretMe\Controllers;

use PDO;
use SecretMe\Core\Controller;
use SecretMe\Core\Database;
use SecretMe\Services\ChatService;
use SecretMe\Services\FeatureQuotaService;
use SecretMe\Services\IdentificationService;
use SecretMe\Services\MediaStorage;
use SecretMe\Services\NotificationService;
use SecretMe\Services\RealtimeService;
use SecretMe\Services\StoryService;

final class StoriesController extends Controller
{
    private const COLORS = ['#2B0D46','#6813B8','#8B16FF','#D000FF','#7423C8','#11244C'];
    private const REACTIONS = ['💜','❤️','🔥','😍','👏','😂'];

    public function index(): void
    {
        $user=$this->requireAuth(); $db=Database::connection(); StoryService::purgeExpired($db);
        $rows=$this->visibleStories($db,(int)$user['id']); $groups=[];
        foreach($rows as $story){$key=(int)$story['utilisateur_id'];if(!isset($groups[$key]))$groups[$key]=['owner'=>$story,'stories'=>[],'unseen'=>false];$groups[$key]['stories'][]=$story;if(!(int)$story['deja_vue']&&$key!==(int)$user['id'])$groups[$key]['unseen']=true;}
        $contacts=ChatService::contacts($db,(int)$user['id'],'',100);
        usort($groups,static fn(array $a,array $b):int=>((int)$b['owner']['utilisateur_id']===(int)$user['id'])<=>((int)$a['owner']['utilisateur_id']===(int)$user['id']) ?: ((int)$b['unseen']<=>(int)$a['unseen']));
        $mentionLimit=FeatureQuotaService::limit($db,(int)$user['id'],'mentions_story');
        $this->render('stories/stories',['storyGroups'=>array_values($groups),'contacts'=>$contacts,'user'=>$user,'mentionLimit'=>$mentionLimit]);
    }

    public function view(): void
    {
        $user=$this->requireAuth();$db=Database::connection();StoryService::purgeExpired($db);
        $ownerId=max(0,(int)($_GET['owner']??$user['id']));
        $stories=$this->visibleStories($db,(int)$user['id'],$ownerId);
        $requestedId=(int)($_GET['id']??0);
        if($requestedId>0){$startIndex=null;foreach($stories as $index=>$story){if((int)$story['id']===$requestedId){$startIndex=$index;break;}}if($startIndex!==null)$stories=array_slice($stories,$startIndex);}
        if(!$stories){$this->flash('Cette story n’est plus disponible.','notice');$this->redirect('stories');}
        if((int)$stories[0]['utilisateur_id']!==(int)$user['id']&&$this->recordView($db,(int)$stories[0]['id'],(int)$user['id']))$stories[0]['nombre_vues']=(int)$stories[0]['nombre_vues']+1;
        $viewsByStory=[];
        if($ownerId===(int)$user['id']){$ids=array_map(static fn(array $story):int=>(int)$story['id'],$stories);$viewsByStory=$this->storyViewsForIds($db,$ids);}
        $items=[];
        $storyTags=$this->attachStoryIdentifications($db,$stories,(int)$user['id']);
        foreach($stories as $story){$items[]=['id'=>(int)$story['id'],'type'=>$story['type_contenu'],'content'=>$story['contenu'],'caption'=>$story['legende'],'color'=>$story['couleur_fond'],'decoration'=>$story['decoration'],'created'=>date('H:i',strtotime($story['cree_le'])),'owner'=>$story['nom_affiche']?:$story['pseudonyme'],'pseudo'=>$story['pseudonyme'],'avatar'=>profile_avatar_url(['id'=>(int)$story['utilisateur_id'],'avatar'=>$story['avatar']]),'isOwner'=>(int)$story['utilisateur_id']===(int)$user['id'],'media'=>$story['media_key']?route('story-media',['id'=>$story['id']]):null,'reaction'=>$story['ma_reaction'],'views'=>(int)$story['nombre_vues'],'reactions'=>(int)$story['nombre_reactions'],'viewers'=>$viewsByStory[(int)$story['id']]??[],'identifications'=>$storyTags[(int)$story['id']]??[]];}
        $this->render('stories/story-view',['items'=>$items,'views'=>$items[0]['viewers'],'user'=>$user,'currentStoryId'=>(int)$stories[0]['id']]);
    }

    public function media(): never
    {
        $user=$this->requireAuth();$db=Database::connection();$story=$this->visibleStoryById($db,(int)$user['id'],(int)($_GET['id']??0));
        if(!$story||!$story['media_key']||!$story['media_mime']){$this->notFound();exit;}
        $path=MediaStorage::path($story['media_key'],$story['media_mime'],'stories');
        if(!$path){http_response_code(404);exit;}
        $this->stream($path,$story['media_mime']);
    }

    public function action(): void
    {
        $this->verifyCsrf();$user=$this->requireAuth();$db=Database::connection();$action=(string)($_POST['action']??'');$userId=(int)$user['id'];
        if($action==='creer'){$this->create($db,$user);}
        if($action==='supprimer'){$this->delete($db,$userId,(int)($_POST['id']??0));}
        if($action==='vue'){$story=$this->visibleStoryById($db,$userId,(int)($_POST['story_id']??0));if(!$story){$this->respond(['ok'=>false,'message'=>'Cette story n’est plus disponible.'],404);}if((int)$story['utilisateur_id']!==$userId)$this->recordView($db,(int)$story['id'],$userId);$this->respond(['ok'=>true]);}
        if($action==='reaction'){$this->react($db,$user,(int)($_POST['story_id']??0),(string)($_POST['emoji']??''));}
        if($action==='repondre'){$this->reply($db,$user,(int)($_POST['story_id']??0));}
        $this->flash('Action inconnue.','error');$this->redirect('stories');
    }

    private function create(PDO $db,array $user): never
    {
        StoryService::purgeExpired($db);$content=$this->input('contenu',1000);$caption=$this->input('legende',500);$requested=(string)($_POST['type_contenu']??'texte');$audience=(string)($_POST['audience']??'tout_le_monde');$color=(string)($_POST['couleur_fond']??self::COLORS[2]);$decoration=(string)($_POST['decoration']??'none');if(!in_array($decoration,['none','sparkles','hearts','confetti'],true))$decoration='none';
        if(!in_array($audience,['tout_le_monde','contacts','selectionnes','masquer'],true))$audience='tout_le_monde';
        if(!in_array($color,self::COLORS,true))$color=self::COLORS[2];
        $media=null;
        try{if(isset($_FILES['media']))$media=MediaStorage::save($_FILES['media'],'stories');}catch(\InvalidArgumentException|\RuntimeException $error){$this->flash($error->getMessage(),'error');$this->redirect('stories');}
        $type=$media?$media['type']:$requested;
        if($media&&in_array($requested,['image','video'],true)&&$media['type']!==$requested){MediaStorage::delete($media['key'],$media['mime'],'stories');$this->flash('Le fichier choisi ne correspond pas au format sélectionné.','error');$this->redirect('stories');}
        if($type==='audio'||$type==='file'){$media&&MediaStorage::delete($media['key'],$media['mime'],'stories');$this->flash('Une story accepte du texte, une photo ou une vidéo.','error');$this->redirect('stories');}
        if(!in_array($type,['texte','image','video'],true))$type=$media?($media['type']==='image'?'image':'video'):'texte';
        if(($type==='texte'&&mb_strlen($content)<1)||($type!=='texte'&&!$media)){if($media)MediaStorage::delete($media['key'],$media['mime'],'stories');$this->flash($type==='texte'?'Écris un texte avant de publier.':'Choisis une photo ou une vidéo.','error');$this->redirect('stories');}
        $selected=array_values(array_unique(array_filter(array_map('intval',is_array($_POST['audience_users']??null)?$_POST['audience_users']:[]),static fn(int $id):bool=>$id>0&&$id!==(int)$user['id'])));
        if(in_array($audience,['selectionnes','masquer'],true)){$contacts=ChatService::contacts($db,(int)$user['id'],'',100);$allowed=array_map(static fn(array $row):int=>(int)$row['id'],$contacts);$selected=array_values(array_intersect($selected,$allowed));if($audience==='selectionnes'&&!$selected){if($media)MediaStorage::delete($media['key'],$media['mime'],'stories');$this->flash('Choisis au moins un contact autorisé pour cette story.','error');$this->redirect('stories');}}
        $targets=is_array($_POST['identifies']??null)?$_POST['identifies']:[];$db->beginTransaction();
        try{$stmt=$db->prepare('INSERT INTO stories (utilisateur_id,type_contenu,contenu,media_key,media_mime,media_name,legende,audience,couleur_fond,decoration,expire_le) VALUES (?,?,?,?,?,?,?,?,?,?,DATE_ADD(NOW(),INTERVAL 24 HOUR))');$stmt->execute([(int)$user['id'],$type==='texte'?'texte':$type,$content,$media['key']??null,$media['mime']??null,$media['name']??null,$caption?:null,$audience,$color,$decoration]);$storyId=(int)$db->lastInsertId();if($selected){$add=$db->prepare('INSERT INTO story_audience_users (story_id,utilisateur_id,regle) VALUES (?,?,?)');foreach($selected as $target)$add->execute([$storyId,$target,$audience==='selectionnes'?'autorise':'masque']);}$identifications=IdentificationService::store($db,(int)$user['id'],'story',$storyId,$targets,$content.' '.$caption,$audience);$db->commit();}
        catch(\DomainException $error){if($db->inTransaction())$db->rollBack();if($media)MediaStorage::delete($media['key'],$media['mime'],'stories');$this->flash($error->getMessage(),'error');$this->redirect('stories');}
        catch(\Throwable $error){if($db->inTransaction())$db->rollBack();if($media)MediaStorage::delete($media['key'],$media['mime'],'stories');throw $error;}
        IdentificationService::notify($db,(int)$user['id'],'story',$storyId,$identifications);$this->notifyContacts($db,$storyId,(int)$user['id'],$audience,$selected);
        $this->flash('Ta story est publiée et disparaîtra dans 24 heures.');$this->redirect('stories');
    }

    private function delete(PDO $db,int $userId,int $storyId): never
    {
        $stmt=$db->prepare('SELECT media_key,media_mime FROM stories WHERE id=? AND utilisateur_id=?');$stmt->execute([$storyId,$userId]);$media=$stmt->fetch();if(!$media){$this->flash('Cette story ne t’appartient pas ou a expiré.','error');$this->redirect('stories');}$db->prepare('DELETE FROM stories WHERE id=? AND utilisateur_id=?')->execute([$storyId,$userId]);MediaStorage::delete($media['media_key']?:null,$media['media_mime']?:null,'stories');$this->flash('Story supprimée.');$this->redirect('stories');
    }

    private function react(PDO $db,array $user,int $storyId,string $emoji): never
    {
        if(!in_array($emoji,self::REACTIONS,true)){$this->flash('Réaction non disponible.','error');$this->redirect('stories');}$story=$this->visibleStoryById($db,(int)$user['id'],$storyId);if(!$story){$this->flash('Cette story n’est plus disponible.','error');$this->redirect('stories');}$db->prepare('INSERT INTO reactions_stories (story_id,utilisateur_id,emoji) VALUES (?,?,?) ON DUPLICATE KEY UPDATE emoji=VALUES(emoji),cree_le=NOW()')->execute([$storyId,$user['id'],$emoji]);$count=$db->prepare('SELECT COUNT(*) FROM reactions_stories WHERE story_id=?');$count->execute([$storyId]);$total=(int)$count->fetchColumn();if((int)$story['utilisateur_id']!==(int)$user['id'])NotificationService::create((int)$story['utilisateur_id'],'reaction_story','stories','Nouvelle réaction à ta story',$emoji.' réagit à ta story.','?r=story-view&owner='.(int)$story['utilisateur_id'].'&id='.$storyId,$storyId);if($this->wantsJson())$this->respond(['ok'=>true,'reaction'=>$emoji,'total'=>$total]);$this->flash('Réaction envoyée.');$this->redirect('story-view',['owner'=>(int)$story['utilisateur_id'],'id'=>$storyId]);
    }

    private function reply(PDO $db,array $user,int $storyId): never
    {
        $text=$this->input('contenu',1000);$story=$this->visibleStoryById($db,(int)$user['id'],$storyId);if(!$story||mb_strlen($text)<1){$this->flash('Cette story ou ta réponse n’est plus disponible.','error');$this->redirect('stories');}$ownerId=(int)$story['utilisateur_id'];if($ownerId===(int)$user['id']){$this->flash('Tu ne peux pas répondre à ta propre story.','notice');$this->redirect('story-view',['owner'=>$ownerId]);}
        try{$conversationId=ChatService::getOrCreateDirect($db,(int)$user['id'],$ownerId);}catch(\InvalidArgumentException $error){$this->flash($error->getMessage(),'error');$this->redirect('stories');}
        $db->beginTransaction();try{$db->prepare("INSERT INTO chat_messages (conversation_id,expediteur_id,type_contenu,contenu,story_id) VALUES (?,?,'reponse_story',?,?)")->execute([$conversationId,$user['id'],$text,$storyId]);$messageId=(int)$db->lastInsertId();$db->prepare('INSERT INTO chat_message_reads (message_id,utilisateur_id,distribue_le,lu_le) VALUES (?,?,NOW(),NOW())')->execute([$messageId,$user['id']]);$db->prepare('UPDATE conversations SET derniere_activite_le=NOW() WHERE id=?')->execute([$conversationId]);$db->commit();}catch(\Throwable $error){if($db->inTransaction())$db->rollBack();throw $error;}
        NotificationService::create($ownerId,'message','nouveaux_messages','Réponse à ta story','Quelqu’un a répondu à ta story.','?r=chat&c='.$conversationId,$messageId);$this->redirect('chat',['c'=>$conversationId]);
    }

    private function visibleStories(PDO $db,int $viewerId,?int $ownerId=null): array
    {
        $select='SELECT s.id,s.utilisateur_id,s.type_contenu,s.contenu,s.media_key,s.media_mime,s.media_name,s.legende,s.audience,s.couleur_fond,s.decoration,s.cree_le,s.expire_le,u.pseudonyme,p.nom_affiche,p.avatar,EXISTS(SELECT 1 FROM vues_stories v WHERE v.story_id=s.id AND v.utilisateur_id=?) AS deja_vue,(SELECT COUNT(*) FROM vues_stories v WHERE v.story_id=s.id) AS nombre_vues,(SELECT COUNT(*) FROM reactions_stories r WHERE r.story_id=s.id) AS nombre_reactions,(SELECT r.emoji FROM reactions_stories r WHERE r.story_id=s.id AND r.utilisateur_id=? LIMIT 1) AS ma_reaction FROM stories s JOIN utilisateurs u ON u.id=s.utilisateur_id JOIN profils p ON p.utilisateur_id=s.utilisateur_id';
        $sql=$select.' WHERE s.expire_le>NOW() AND '.$this->visibilityClause();$params=array_fill(0,8,$viewerId);
        if($ownerId!==null){$sql.=' AND s.utilisateur_id=?';$params[]=$ownerId;}
        $sql.=' ORDER BY s.utilisateur_id,s.cree_le ASC LIMIT '.($ownerId===null?'100':'40');$stmt=$db->prepare($sql);$stmt->execute($params);return $stmt->fetchAll();
    }

    private function visibleStoryById(PDO $db,int $viewerId,int $storyId): ?array
    {
        if($storyId<1)return null;$sql='SELECT s.id,s.utilisateur_id,s.media_key,s.media_mime,s.type_contenu,s.contenu,s.cree_le,s.expire_le FROM stories s WHERE s.id=? AND s.expire_le>NOW() AND '.$this->visibilityClause();$stmt=$db->prepare($sql);$stmt->execute(array_merge([$storyId],array_fill(0,6,$viewerId)));return $stmt->fetch()?:null;
    }

    private function visibilityClause(): string
    {
        return "(s.utilisateur_id=? OR s.audience='tout_le_monde' OR (s.audience='contacts' AND EXISTS (SELECT 1 FROM conversations c JOIN conversation_participants mine ON mine.conversation_id=c.id AND mine.utilisateur_id=? AND mine.quitte_le IS NULL JOIN conversation_participants owner ON owner.conversation_id=c.id AND owner.utilisateur_id=s.utilisateur_id AND owner.quitte_le IS NULL WHERE c.type='direct')) OR (s.audience='selectionnes' AND EXISTS (SELECT 1 FROM story_audience_users au WHERE au.story_id=s.id AND au.utilisateur_id=? AND au.regle='autorise')) OR (s.audience='masquer' AND NOT EXISTS (SELECT 1 FROM story_audience_users au WHERE au.story_id=s.id AND au.utilisateur_id=? AND au.regle='masque'))) AND NOT EXISTS (SELECT 1 FROM blocages b WHERE (b.utilisateur_id=? AND b.utilisateur_bloque_id=s.utilisateur_id) OR (b.utilisateur_id=s.utilisateur_id AND b.utilisateur_bloque_id=?))";
    }

    private function recordView(PDO $db,int $storyId,int $viewerId): bool
    {
        $stmt=$db->prepare('INSERT IGNORE INTO vues_stories (story_id,utilisateur_id) VALUES (?,?)');$stmt->execute([$storyId,$viewerId]);return $stmt->rowCount()>0;
    }

    private function attachStoryIdentifications(PDO $db,array $stories,int $viewerId): array
    {
        if(!$stories)return [];$ids=array_map(static fn(array $story):int=>(int)$story['id'],$stories);$in=implode(',',array_fill(0,count($ids),'?'));$stmt=$db->prepare("SELECT i.id,i.story_id,i.utilisateur_id,i.statut,u.pseudonyme,p.nom_affiche,p.avatar FROM identifications i JOIN utilisateurs u ON u.id=i.utilisateur_id LEFT JOIN profils p ON p.utilisateur_id=u.id WHERE i.story_id IN ($in) AND (i.statut='approuvee' OR (i.statut='en_attente' AND (i.auteur_id=? OR i.utilisateur_id=?))) ORDER BY i.cree_le");$stmt->execute(array_merge($ids,[$viewerId,$viewerId]));$map=[];foreach($stmt->fetchAll() as $row)$map[(int)$row['story_id']][]=$row;return $map;
    }

    private function storyViewsForIds(PDO $db,array $storyIds): array
    {
        if(!$storyIds)return [];$in=implode(',',array_fill(0,count($storyIds),'?'));$stmt=$db->prepare('SELECT v.story_id,u.pseudonyme,p.nom_affiche,p.avatar,v.vue_le FROM vues_stories v JOIN utilisateurs u ON u.id=v.utilisateur_id JOIN profils p ON p.utilisateur_id=v.utilisateur_id WHERE v.story_id IN ('.$in.') ORDER BY v.vue_le DESC');$stmt->execute($storyIds);$map=[];foreach($stmt->fetchAll() as $row){$id=(int)$row['story_id'];if(count($map[$id]??[])>=100)continue;$map[$id][]=['pseudonyme'=>$row['pseudonyme'],'nom_affiche'=>$row['nom_affiche'],'avatar'=>$row['avatar'],'vue_le'=>$row['vue_le'],'viewed'=>date('j M · H:i',strtotime($row['vue_le']))];}return $map;
    }

    private function notifyContacts(PDO $db,int $storyId,int $ownerId,string $audience,array $selected): void
    {
        foreach(ChatService::contacts($db,$ownerId,'',100) as $contact){$id=(int)$contact['id'];if($audience==='selectionnes'&&!in_array($id,$selected,true))continue;if($audience==='masquer'&&in_array($id,$selected,true))continue;NotificationService::create($id,'story','stories','Une nouvelle story',($contact['nom_affiche']?:$contact['pseudonyme']).' a partagé une story.','?r=story-view&owner='.$ownerId,$storyId);RealtimeService::publishUser($id,'story:new',['id'=>$storyId,'ownerId'=>$ownerId,'url'=>'?r=story-view&owner='.$ownerId]);}
    }

    private function stream(string $path,string $mime): never
    {
        $size=(int)filesize($path);$start=0;$end=$size-1;$range=(string)($_SERVER['HTTP_RANGE']??'');
        if($range!==''&&preg_match('/bytes=(\d*)-(\d*)/',$range,$matches)){$start=$matches[1]===''?max(0,$size-(int)$matches[2]):(int)$matches[1];$end=$matches[2]===''?$end:min($end,(int)$matches[2]);if($start>$end||$start>=$size){http_response_code(416);header('Content-Range: bytes */'.$size);exit;}http_response_code(206);header("Content-Range: bytes $start-$end/$size");}
        header('Content-Type: '.$mime);header('Content-Length: '.($end-$start+1));header('Accept-Ranges: bytes');header('Content-Disposition: inline; filename="story-media"');header('Cache-Control: private, max-age=60');header('X-Content-Type-Options: nosniff');header('Cross-Origin-Resource-Policy: same-origin');$handle=fopen($path,'rb');if(!$handle){http_response_code(404);exit;}fseek($handle,$start);$remaining=$end-$start+1;while($remaining>0&&!feof($handle)){$chunk=fread($handle,min(8192,$remaining));if($chunk===false||$chunk==='')break;echo $chunk;$remaining-=strlen($chunk);}fclose($handle);exit;
    }

    private function respond(array $data,int $status=200): never
    {
        http_response_code($status);header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE);exit;
    }

    private function wantsJson(): bool { return str_contains((string)($_SERVER['HTTP_ACCEPT']??''),'application/json')||strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH']??''))==='xmlhttprequest'; }
}
