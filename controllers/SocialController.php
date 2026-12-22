<?php
declare(strict_types=1);

namespace SecretMe\Controllers;

use SecretMe\Core\Controller;
use SecretMe\Core\Database;
use SecretMe\Services\IdentificationService;
use SecretMe\Services\RealtimeService;

final class SocialController extends Controller
{
    public function truths(): void
    {
        $user=$this->currentUser();$question=Database::connection()->prepare('SELECT id,question FROM questions_journalieres WHERE actif=1 AND date_debut<=CURDATE() AND date_fin>=CURDATE() ORDER BY date_debut DESC LIMIT 1');$question->execute();$question=$question->fetch()?:null;$answer=null;
        if($user&&$question){$stmt=Database::connection()->prepare('SELECT reponse,cree_le FROM participations_questions WHERE question_id=? AND utilisateur_id=?');$stmt->execute([$question['id'],$user['id']]);$answer=$stmt->fetch()?:null;}
        $this->render('social/truths',compact('user','question','answer'));
    }
    public function answerQuestion(): void
    {
        $this->verifyCsrf();$user=$this->requireAuth();$id=(int)($_POST['question_id']??0);$answer=$this->input('reponse',500);$public=isset($_POST['publique'])?1:0;
        if(mb_strlen($answer)<1){$this->flash('Écris une réponse avant de l’enregistrer.','error');$this->redirect('truths');}
        $db=Database::connection();$stmt=$db->prepare('SELECT id FROM questions_journalieres WHERE id=? AND actif=1 AND date_debut<=CURDATE() AND date_fin>=CURDATE()');$stmt->execute([$id]);
        if(!$stmt->fetchColumn()){$this->flash('Cette question n’est plus ouverte.','error');$this->redirect('truths');}
        $db->prepare('INSERT INTO participations_questions (question_id,utilisateur_id,reponse,publique) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE reponse=VALUES(reponse),publique=VALUES(publique)')->execute([$id,$user['id'],$answer,$public]);if($public)RealtimeService::publishFeed('truth:update',['questionId'=>$id,'senderId'=>(int)$user['id'],'url'=>'?r=truths']);$this->flash('Ta réponse est enregistrée.');$this->redirect('truths');
    }
    public function challenges(): void
    {
        $user=$this->requireAuth();$stmt=Database::connection()->prepare('SELECT d.id,d.titre,d.description,d.date_debut,d.date_fin,p.statut AS participation FROM defis d LEFT JOIN participations_defis p ON p.defi_id=d.id AND p.utilisateur_id=? WHERE d.actif=1 AND d.date_fin>=CURDATE() ORDER BY d.date_debut DESC LIMIT 30');$stmt->execute([$user['id']]);$items=$stmt->fetchAll();$this->render('social/challenges',compact('items'));
    }
    public function joinChallenge(): void
    {
        $this->verifyCsrf();$user=$this->requireAuth();$id=(int)($_POST['defi_id']??0);$db=Database::connection();$stmt=$db->prepare('SELECT id FROM defis WHERE id=? AND actif=1 AND date_debut<=CURDATE() AND date_fin>=CURDATE()');$stmt->execute([$id]);
        if(!$stmt->fetchColumn()){$this->flash('Ce défi n’est plus ouvert.','error');$this->redirect('challenges');}
        $db->prepare('INSERT IGNORE INTO participations_defis (defi_id,utilisateur_id,statut) VALUES (?,?,\'inscrit\')')->execute([$id,$user['id']]);$this->flash('Tu participes à ce défi.');$this->redirect('challenges');
    }
    public function posts(): void
    {
        $user=$this->requireAuth();$db=Database::connection();$stmt=$db->prepare('SELECT p.id,p.utilisateur_id,p.contenu,p.visibilite,p.cree_le,u.pseudonyme,pr.nom_affiche FROM publications p JOIN utilisateurs u ON u.id=p.utilisateur_id JOIN profils pr ON pr.utilisateur_id=u.id WHERE p.statut=\'publiee\' AND (p.utilisateur_id=? OR p.visibilite=\'publique\') ORDER BY p.cree_le DESC LIMIT 40');$stmt->execute([$user['id']]);$posts=$this->attachPublicationIdentifications($db,$stmt->fetchAll(),(int)$user['id']);$mentionLimit=\SecretMe\Services\FeatureQuotaService::limit($db,(int)$user['id'],'mentions_publication');$this->render('social/posts',compact('posts','user','mentionLimit'));
    }
    public function postAction(): void
    {
        $this->verifyCsrf();$user=$this->requireAuth();$db=Database::connection();$action=(string)($_POST['action']??'');
        if($action==='creer'){$content=$this->input('contenu',2000);$visibility=(string)($_POST['visibilite']??'publique');$targets=is_array($_POST['identifies']??null)?$_POST['identifies']:[];if(mb_strlen($content)<2||!in_array($visibility,['publique','privee'],true)){$this->flash('Écris une publication et choisis sa visibilité.','error');$this->redirect('posts');}
            $db->beginTransaction();try{$db->prepare('INSERT INTO publications (utilisateur_id,contenu,visibilite,statut) VALUES (?,?,?,\'publiee\')')->execute([$user['id'],$content,$visibility]);$postId=(int)$db->lastInsertId();$identifications=IdentificationService::store($db,(int)$user['id'],'publication',$postId,$targets,$content,$visibility);$db->commit();}catch(\DomainException $error){if($db->inTransaction())$db->rollBack();$this->flash($error->getMessage(),'error');$this->redirect('posts');}catch(\Throwable $error){if($db->inTransaction())$db->rollBack();throw $error;}
            IdentificationService::notify($db,(int)$user['id'],'publication',$postId,$identifications);if($visibility==='publique')RealtimeService::publishFeed('post:new',['id'=>$postId,'senderId'=>(int)$user['id'],'url'=>'?r=posts']);$this->flash('Publication partagée.');$this->redirect('posts');}
        if($action==='supprimer'){$db->prepare('UPDATE publications SET statut=\'supprimee\' WHERE id=? AND utilisateur_id=?')->execute([(int)($_POST['id']??0),$user['id']]);$this->flash('Publication supprimée.');$this->redirect('posts');}
        $this->flash('Action inconnue.','error');$this->redirect('posts');
    }

    private function attachPublicationIdentifications(\PDO $db,array $posts,int $viewerId): array
    {
        if(!$posts)return $posts;$ids=array_map(static fn(array $post):int=>(int)$post['id'],$posts);$in=implode(',',array_fill(0,count($ids),'?'));$stmt=$db->prepare("SELECT i.id,i.publication_id,i.utilisateur_id,i.statut,u.pseudonyme,p.nom_affiche,p.avatar FROM identifications i JOIN utilisateurs u ON u.id=i.utilisateur_id LEFT JOIN profils p ON p.utilisateur_id=u.id WHERE i.publication_id IN ($in) AND (i.statut='approuvee' OR (i.statut='en_attente' AND (i.auteur_id=? OR i.utilisateur_id=?))) ORDER BY i.cree_le");$stmt->execute(array_merge($ids,[$viewerId,$viewerId]));$tags=[];foreach($stmt->fetchAll() as $row)$tags[(int)$row['publication_id']][]=$row;foreach($posts as &$post)$post['identifications']=$tags[(int)$post['id']]??[];unset($post);return $posts;
    }

    public function polls(): void
    {
        $user=$this->requireAuth();$db=Database::connection();$stmt=$db->prepare('SELECT s.id,s.utilisateur_id,s.question,s.expire_le,s.cree_le,p.nom_affiche,EXISTS(SELECT 1 FROM reponses_sondages v WHERE v.sondage_id=s.id AND v.utilisateur_id=?) AS a_vote FROM sondages s JOIN profils p ON p.utilisateur_id=s.utilisateur_id WHERE s.expire_le IS NULL OR s.expire_le>NOW() ORDER BY s.cree_le DESC LIMIT 40');$stmt->execute([$user['id']]);$polls=$stmt->fetchAll();
        $options=$db->prepare('SELECT o.id,o.texte,(SELECT COUNT(*) FROM reponses_sondages v WHERE v.option_id=o.id) AS votes FROM options_sondages o WHERE o.sondage_id=? ORDER BY o.ordre');foreach($polls as &$poll){$options->execute([$poll['id']]);$poll['options']=$options->fetchAll();$poll['total']=array_sum(array_map(static fn($option)=>(int)$option['votes'],$poll['options']));}unset($poll);
        $this->render('social/polls',compact('polls','user'));
    }
    public function pollAction(): void
    {
        $this->verifyCsrf();$user=$this->requireAuth();$db=Database::connection();$action=(string)($_POST['action']??'');
        if($action==='creer'){$question=$this->input('question',240);$choices=array_values(array_filter(array_map(static fn($v)=>mb_substr(trim((string)$v),0,120),$_POST['options']??[]),static fn($v)=>$v!==''));if(mb_strlen($question)<4||count($choices)<2||count($choices)>4){$this->flash('Une question et deux à quatre choix sont nécessaires.','error');$this->redirect('polls');}$db->beginTransaction();try{$db->prepare('INSERT INTO sondages (utilisateur_id,question,expire_le) VALUES (?,?,DATE_ADD(NOW(),INTERVAL 7 DAY))')->execute([$user['id'],$question]);$id=(int)$db->lastInsertId();$add=$db->prepare('INSERT INTO options_sondages (sondage_id,texte,ordre) VALUES (?,?,?)');foreach($choices as $index=>$choice)$add->execute([$id,$choice,$index+1]);$db->commit();}catch(\Throwable $error){$db->rollBack();throw $error;}RealtimeService::publishFeed('poll:update',['pollId'=>$id,'senderId'=>(int)$user['id'],'url'=>'?r=polls']);$this->flash('Sondage publié pour 7 jours.');$this->redirect('polls');}
        if($action==='voter'){$pollId=(int)($_POST['sondage_id']??0);$optionId=(int)($_POST['option_id']??0);$check=$db->prepare('SELECT s.id FROM sondages s JOIN options_sondages o ON o.sondage_id=s.id WHERE s.id=? AND o.id=? AND s.utilisateur_id<>? AND (s.expire_le IS NULL OR s.expire_le>NOW())');$check->execute([$pollId,$optionId,$user['id']]);if(!$check->fetchColumn()){$this->flash('Ce choix n’est plus disponible.','error');$this->redirect('polls');}$prior=$db->prepare('SELECT id FROM reponses_sondages WHERE sondage_id=? AND utilisateur_id=?');$prior->execute([$pollId,$user['id']]);if($prior->fetchColumn()){$this->flash('Tu as déjà répondu à ce sondage.','notice');$this->redirect('polls');}$db->prepare('INSERT INTO reponses_sondages (sondage_id,option_id,utilisateur_id) VALUES (?,?,?)')->execute([$pollId,$optionId,$user['id']]);RealtimeService::publishFeed('poll:update',['pollId'=>$pollId,'senderId'=>(int)$user['id'],'url'=>'?r=polls']);$this->flash('Ton vote a été enregistré.');$this->redirect('polls');}
        $this->flash('Action inconnue.','error');$this->redirect('polls');
    }
}
