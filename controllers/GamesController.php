<?php
declare(strict_types=1);

namespace SecretMe\Controllers;

use PDO;
use SecretMe\Core\Controller;
use SecretMe\Core\Database;
use SecretMe\Services\GameQuestionService;
use SecretMe\Services\RealtimeService;

final class GamesController extends Controller
{
    private const MODES=[
        'action_verite'=>['Action ou Vérité ?','Choisis un numéro, puis laisse la personne suivante choisir Action ou Vérité.'],
        'connais_mieux'=>['Qui me connaît le mieux ?','Découvre ce que tes amis savent de tes préférences.'],
        'deux_verites'=>['Deux vérités et un mensonge','Partage trois affirmations et invite le groupe à deviner.'],
        'devine_qui'=>['Devine qui ?','Donne des indices légers et laisse le groupe deviner.'],
    ];
    private const CATEGORIES=['couple'=>'Couple','amitie'=>'Amitié','mixte'=>'Mixte'];

    public function index(): void
    {
        $user=$this->requireAuth();$db=Database::connection();GameQuestionService::ensureDailyRotation($db);$id=max(0,(int)($_GET['id']??0));
        $game=null;$members=[];$turns=[];$currentTurn=null;$usedNumbers=[];$gridTotal=0;$myOrder=0;$currentName='';$selectorName='';$targetName='';$availability=GameQuestionService::availability($db);
        if($id){
            $stmt=$db->prepare('SELECT g.*,mine.ordre AS mon_ordre,cu.pseudonyme AS createur_pseudo,cp.nom_affiche AS createur_nom,turnp.pseudonyme AS tour_pseudo,turnprof.nom_affiche AS tour_nom FROM parties_jeux g JOIN participants_jeux mine ON mine.partie_id=g.id AND mine.utilisateur_id=? JOIN utilisateurs cu ON cu.id=g.createur_id LEFT JOIN profils cp ON cp.utilisateur_id=cu.id LEFT JOIN utilisateurs turnp ON turnp.id=g.participant_actuel_id LEFT JOIN profils turnprof ON turnprof.utilisateur_id=turnp.id WHERE g.id=? LIMIT 1');
            $stmt->execute([$user['id'],$id]);$game=$stmt->fetch();if(!$game){$this->flash('Cette partie ne t’est pas accessible.','error');$this->redirect('games');}
            $myOrder=(int)$game['mon_ordre'];$currentName=$game['tour_nom']?:$game['tour_pseudo']?:'';
            $memberStmt=$db->prepare('SELECT pj.utilisateur_id,pj.ordre,pj.score,u.pseudonyme,p.nom_affiche FROM participants_jeux pj JOIN utilisateurs u ON u.id=pj.utilisateur_id LEFT JOIN profils p ON p.utilisateur_id=u.id WHERE pj.partie_id=? ORDER BY pj.ordre');$memberStmt->execute([$id]);$members=$memberStmt->fetchAll();
            $turnStmt=$db->prepare('SELECT t.*,u.pseudonyme,p.nom_affiche,chosen.pseudonyme AS choisi_pseudo,chosen_profile.nom_affiche AS choisi_nom FROM tours_jeux t JOIN utilisateurs u ON u.id=t.utilisateur_id LEFT JOIN profils p ON p.utilisateur_id=u.id LEFT JOIN utilisateurs chosen ON chosen.id=t.choisi_par_id LEFT JOIN profils chosen_profile ON chosen_profile.utilisateur_id=chosen.id WHERE t.partie_id=? ORDER BY t.id DESC LIMIT 40');$turnStmt->execute([$id]);$turns=array_reverse($turnStmt->fetchAll());
            $activeStmt=$db->prepare("SELECT t.*,u.pseudonyme,p.nom_affiche,chosen.pseudonyme AS choisi_pseudo,chosen_profile.nom_affiche AS choisi_nom FROM tours_jeux t JOIN utilisateurs u ON u.id=t.utilisateur_id LEFT JOIN profils p ON p.utilisateur_id=u.id LEFT JOIN utilisateurs chosen ON chosen.id=t.choisi_par_id LEFT JOIN profils chosen_profile ON chosen_profile.utilisateur_id=chosen.id WHERE t.partie_id=? AND t.statut='en_cours' ORDER BY t.id DESC LIMIT 1");$activeStmt->execute([$id]);$currentTurn=$activeStmt->fetch()?:null;
            $selectorName=$currentTurn?($currentTurn['choisi_nom']?:$currentTurn['choisi_pseudo']?:''):$currentName;$targetName=$currentTurn?($currentTurn['nom_affiche']?:$currentTurn['pseudonyme']?:''):'';
            if($game['mode']==='action_verite'&&!empty($game['organisation_id'])){$org=$db->prepare('SELECT COUNT(*) FROM questions_organisations_action_verite WHERE organisation_id=?');$org->execute([$game['organisation_id']]);$gridTotal=(int)$org->fetchColumn();$used=$db->prepare('SELECT numero_selectionne FROM tours_jeux WHERE partie_id=? AND numero_selectionne IS NOT NULL');$used->execute([$id]);$usedNumbers=array_map('intval',$used->fetchAll(PDO::FETCH_COLUMN));}
        }
        $list=$db->prepare("SELECT g.id,g.titre,g.mode,g.categorie,g.format_partie,g.code_invitation,g.statut,g.cree_le,COUNT(pj.utilisateur_id) AS joueurs FROM parties_jeux g JOIN participants_jeux me ON me.partie_id=g.id AND me.utilisateur_id=? LEFT JOIN participants_jeux pj ON pj.partie_id=g.id WHERE g.statut<>'terminee' GROUP BY g.id ORDER BY g.cree_le DESC LIMIT 10");$list->execute([$user['id']]);$games=$list->fetchAll();
        $this->render('games/games',compact('user','game','members','turns','currentTurn','usedNumbers','gridTotal','availability','myOrder','currentName','selectorName','targetName','games'));
    }

    public function action(): void
    {
        $this->verifyCsrf();$user=$this->requireAuth();$action=(string)($_POST['action']??'');
        match($action){'creer'=>$this->create($user),'rejoindre'=>$this->join($user),'demarrer'=>$this->start($user),'tirer'=>$this->drawPrompt($user),'choisir_type'=>$this->chooseType($user),'repondre'=>$this->finishTurn($user,'repondu'),'action_faite'=>$this->finishTurn($user,'action_faite'),'passer'=>$this->finishTurn($user,'passe'),'refuser'=>$this->finishTurn($user,'refuse'),'terminer'=>$this->closeGame($user),default=>$this->unknown()};
    }

    private function create(array $user): never
    {
        $mode=(string)($_POST['mode']??'action_verite');if(!isset(self::MODES[$mode]))$mode='action_verite';$category=(string)($_POST['categorie']??'mixte');$format=(string)($_POST['format_partie']??'duel');
        if(!isset(self::CATEGORIES[$category]))$category='mixte';if(!in_array($format,['duel','groupe'],true))$format='duel';$db=Database::connection();GameQuestionService::ensureDailyRotation($db);$organization=null;
        if($mode==='action_verite'){$organization=GameQuestionService::currentOrganization($db,$category);if(!$organization||(int)$organization['total']<1){$this->flash('Cette catégorie n’a pas encore de paire Action et Vérité active. Ajoute tes questions dans le panel administrateur.','notice');$this->redirect('games');}}
        $title=self::MODES[$mode][0];$db->beginTransaction();
        try{$code=strtoupper(substr(bin2hex(random_bytes(5)),0,10));$db->prepare('INSERT INTO parties_jeux (createur_id,titre,mode,categorie,format_partie,organisation_id,code_invitation,participant_actuel_id) VALUES (?,?,?,?,?,?,?,?)')->execute([$user['id'],$title,$mode,$category,$format,$organization['id']??null,$code,$user['id']]);$id=(int)$db->lastInsertId();$db->prepare('INSERT INTO participants_jeux (partie_id,utilisateur_id,ordre) VALUES (?,?,1)')->execute([$id,$user['id']]);$db->commit();}
        catch(\Throwable $error){if($db->inTransaction())$db->rollBack();throw $error;}
        $this->flash('La salle est créée. Partage le code pour inviter tes amis.');$this->redirect('games',['id'=>$id]);
    }

    private function join(array $user): never
    {
        $code=strtoupper(preg_replace('/[^A-Z0-9]/','',(string)($_POST['code_invitation']??''))??'');$db=Database::connection();$db->beginTransaction();
        try{$stmt=$db->prepare('SELECT id,statut,format_partie FROM parties_jeux WHERE code_invitation=? FOR UPDATE');$stmt->execute([$code]);$game=$stmt->fetch();if(!$game||$game['statut']!=='ouverte'){$db->rollBack();$this->flash('Ce code est invalide ou la partie a déjà commencé.','error');$this->redirect('games');}
            $member=$db->prepare('SELECT 1 FROM participants_jeux WHERE partie_id=? AND utilisateur_id=?');$member->execute([$game['id'],$user['id']]);$alreadyMember=(bool)$member->fetchColumn();
            if(!$alreadyMember){$count=$db->prepare('SELECT COUNT(*) FROM participants_jeux WHERE partie_id=?');$count->execute([$game['id']]);$current=(int)$count->fetchColumn();$maximum=$game['format_partie']==='duel'?2:8;if($current >= $maximum){$db->rollBack();$this->flash('Cette salle a atteint sa capacité maximale.','error');$this->redirect('games');}$order=$current+1;$db->prepare('INSERT INTO participants_jeux (partie_id,utilisateur_id,ordre) VALUES (?,?,?)')->execute([$game['id'],$user['id'],$order]);$current++;}
            if($game['format_partie']==='duel'&&$current>=2)$db->prepare("UPDATE parties_jeux SET statut='en_cours',demarree_le=NOW() WHERE id=? AND statut='ouverte'")->execute([$game['id']]);$db->commit();}
        catch(\Throwable $error){if($db->inTransaction())$db->rollBack();throw $error;}
        $this->publishGameUpdate($db,(int)$game['id'],(int)$user['id']);$this->flash('Tu as rejoint la partie.');$this->redirect('games',['id'=>(int)$game['id']]);
    }

    private function start(array $user): never
    {
        $id=(int)($_POST['partie_id']??0);$db=Database::connection();$db->beginTransaction();
        try{$stmt=$db->prepare('SELECT g.statut,g.format_partie,g.createur_id FROM parties_jeux g JOIN participants_jeux p ON p.partie_id=g.id AND p.utilisateur_id=? WHERE g.id=? FOR UPDATE');$stmt->execute([$user['id'],$id]);$game=$stmt->fetch();$count=$db->prepare('SELECT COUNT(*) FROM participants_jeux WHERE partie_id=?');$count->execute([$id]);$players=(int)$count->fetchColumn();
            if(!$game||(int)$game['createur_id']!==(int)$user['id']||$game['statut']!=='ouverte'||$game['format_partie']!=='groupe'||$players<3){$db->rollBack();$this->flash('Le créateur peut lancer un groupe à partir de trois joueurs inscrits.','notice');$this->redirect('games',['id'=>$id]);}
            $db->prepare("UPDATE parties_jeux SET statut='en_cours',demarree_le=NOW() WHERE id=?")->execute([$id]);$db->commit();}
        catch(\Throwable $error){if($db->inTransaction())$db->rollBack();throw $error;}
        $this->publishGameUpdate($db,$id,(int)$user['id']);$this->flash('La partie commence. Le premier joueur peut choisir un numéro.');$this->redirect('games',['id'=>$id]);
    }

    private function drawPrompt(array $user): never
    {
        $gameId=(int)($_POST['partie_id']??0);$db=Database::connection();$game=$this->loadTurnGame($db,$gameId,(int)$user['id']);
        if(!$game||$game['statut']!=='en_cours'||(int)$game['participant_actuel_id']!==(int)$user['id']){$this->flash('Ce n’est pas ton tour de choisir.','notice');$this->redirect('games',['id'=>$gameId]);}
        if($game['mode']==='action_verite'){
            if(empty($game['organisation_id'])){$this->flash('Cette ancienne partie doit être remplacée pour utiliser la nouvelle grille numérotée.','notice');$this->redirect('games',['id'=>$gameId]);}
            $this->selectNumber($db,$game,$user);
        }
        $active=$db->prepare("SELECT id FROM tours_jeux WHERE partie_id=? AND statut='en_cours' LIMIT 1");$active->execute([$gameId]);if($active->fetchColumn()){$this->flash('Termine ou passe cette manche avant d’en lancer une autre.','notice');$this->redirect('games',['id'=>$gameId]);}
        $mode=(string)$game['mode'];$banks=[
            'connais_mieux'=>['question'=>['Quel plat te met toujours de bonne humeur ?','Quelle destination aimerais-tu découvrir ?','Quel est ton meilleur souvenir de vacances ?','Quel passe-temps voudrais-tu essayer ?']],
            'deux_verites'=>['affirmations'=>['Partage trois affirmations : deux vraies et une fausse. Les autres peuvent deviner dans la discussion.','Raconte trois petits faits sur toi : deux vrais, un inventé.']],
            'devine_qui'=>['indice'=>['Choisis un joueur et donne trois indices légers pour le faire deviner.','Pense à un personnage connu et donne un indice à la fois.']],
        ];
        $modeBank=$banks[$mode]??[];$type=array_key_first($modeBank);$prompts=$type===null?[]:$modeBank[$type];if(!$prompts){$this->flash('Ce mode n’est pas disponible.','error');$this->redirect('games',['id'=>$gameId]);}$prompt=$prompts[random_int(0,count($prompts)-1)];
        $db->prepare('INSERT INTO tours_jeux (partie_id,utilisateur_id,type_tour,question) VALUES (?,?,?,?)')->execute([$gameId,$user['id'],$type,$prompt]);$this->publishGameUpdate($db,$gameId,(int)$user['id']);$this->redirect('games',['id'=>$gameId]);
    }

    private function selectNumber(PDO $db,array $game,array $user): never
    {
        $gameId=(int)$game['id'];$number=(int)($_POST['numero']??0);$db->beginTransaction();
        try{$locked=$this->loadTurnGame($db,$gameId,(int)$user['id'],true);if(!$locked||$locked['statut']!=='en_cours'||(int)$locked['participant_actuel_id']!==(int)$user['id']||empty($locked['organisation_id'])){$db->rollBack();$this->flash('Ce n’est plus ton tour de choisir un numéro.','notice');$this->redirect('games',['id'=>$gameId]);}
            $active=$db->prepare("SELECT id FROM tours_jeux WHERE partie_id=? AND statut='en_cours' LIMIT 1 FOR UPDATE");$active->execute([$gameId]);if($active->fetchColumn()){$db->rollBack();$this->flash('Une manche est déjà en cours.','notice');$this->redirect('games',['id'=>$gameId]);}
            $slot=$db->prepare('SELECT numero FROM questions_organisations_action_verite WHERE organisation_id=? AND numero=?');$slot->execute([$locked['organisation_id'],$number]);if(!$slot->fetchColumn()){$db->rollBack();$this->flash('Choisis un numéro affiché dans cette grille.','error');$this->redirect('games',['id'=>$gameId]);}
            $used=$db->prepare('SELECT id FROM tours_jeux WHERE partie_id=? AND numero_selectionne=? LIMIT 1');$used->execute([$gameId,$number]);if($used->fetchColumn()){$db->rollBack();$this->flash('Ce numéro a déjà été utilisé dans cette partie. Choisis-en un autre.','notice');$this->redirect('games',['id'=>$gameId]);}
            $players=$db->prepare('SELECT utilisateur_id FROM participants_jeux WHERE partie_id=? ORDER BY ordre');$players->execute([$gameId]);$ids=array_map('intval',$players->fetchAll(PDO::FETCH_COLUMN));$index=array_search((int)$user['id'],$ids,true);if($index===false||count($ids)<2){$db->rollBack();$this->flash('Il faut au moins deux joueurs pour lancer une manche.','notice');$this->redirect('games',['id'=>$gameId]);}$target=$ids[($index+1)%count($ids)];
            $db->prepare("INSERT INTO tours_jeux (partie_id,utilisateur_id,numero_selectionne,choisi_par_id,type_tour,question,statut) VALUES (?,?,?,?, 'choix_type','En attente du choix Action ou Vérité.','en_cours')")->execute([$gameId,$target,$number,$user['id']]);$db->commit();}
        catch(\Throwable $error){if($db->inTransaction())$db->rollBack();if((string)$error->getCode()==='23000'){$this->flash('Ce numéro vient d’être choisi par une autre personne. Actualise la grille et choisis-en un autre.','notice');$this->redirect('games',['id'=>$gameId]);}throw $error;}
        $this->publishGameUpdate($db,$gameId,(int)$user['id']);$this->redirect('games',['id'=>$gameId]);
    }

    private function chooseType(array $user): never
    {
        $gameId=(int)($_POST['partie_id']??0);$turnId=(int)($_POST['tour_id']??0);$type=(string)($_POST['type_prompt']??'');if(!in_array($type,['action','verite'],true)){$this->flash('Choisis Action ou Vérité.','error');$this->redirect('games',['id'=>$gameId]);}$db=Database::connection();$db->beginTransaction();
        try{$game=$this->loadTurnGame($db,$gameId,(int)$user['id'],true);$turn=$db->prepare("SELECT id,numero_selectionne FROM tours_jeux WHERE id=? AND partie_id=? AND utilisateur_id=? AND statut='en_cours' AND type_tour='choix_type' FOR UPDATE");$turn->execute([$turnId,$gameId,$user['id']]);$pending=$turn->fetch();
            if(!$game||$game['statut']!=='en_cours'||!$pending||empty($game['organisation_id'])){$db->rollBack();$this->flash('Cette sélection n’est plus disponible.','notice');$this->redirect('games',['id'=>$gameId]);}
            $column=$type==='action'?'action_contenu':'verite_contenu';$questionColumn=$type==='action'?'action_question_id':'verite_question_id';$slot=$db->prepare('SELECT '.$column.' AS contenu,'.$questionColumn.' AS question_id FROM questions_organisations_action_verite WHERE organisation_id=? AND numero=?');$slot->execute([$game['organisation_id'],$pending['numero_selectionne']]);$question=$slot->fetch();if(!$question){$db->rollBack();$this->flash('La question de cette grille n’est plus disponible.','error');$this->redirect('games',['id'=>$gameId]);}
            $db->prepare('UPDATE tours_jeux SET type_tour=?,question=?,question_id=? WHERE id=?')->execute([$type,$question['contenu'],$question['question_id'],$turnId]);$db->commit();}
        catch(\Throwable $error){if($db->inTransaction())$db->rollBack();throw $error;}
        $this->publishGameUpdate($db,$gameId,(int)$user['id']);$this->redirect('games',['id'=>$gameId]);
    }

    private function finishTurn(array $user,string $decision): never
    {
        $gameId=(int)($_POST['partie_id']??0);$turnId=(int)($_POST['tour_id']??0);$response=trim((string)($_POST['reponse']??''));$db=Database::connection();$db->beginTransaction();
        try{$game=$this->loadTurnGame($db,$gameId,(int)$user['id'],true);$turnStmt=$db->prepare("SELECT id,type_tour,numero_selectionne FROM tours_jeux WHERE id=? AND partie_id=? AND utilisateur_id=? AND statut='en_cours' FOR UPDATE");$turnStmt->execute([$turnId,$gameId,$user['id']]);$turn=$turnStmt->fetch();
            if(!$game||$game['statut']!=='en_cours'||!$turn||($game['mode']==='action_verite'&&!empty($game['organisation_id'])&&$turn['type_tour']==='choix_type')){$db->rollBack();$this->flash('Cette manche n’est plus active.','notice');$this->redirect('games',['id'=>$gameId]);}
            if($game['mode']==='action_verite'&&!empty($game['organisation_id'])){
                if($decision==='repondu'&&($turn['type_tour']!=='verite'||mb_strlen($response)<1)){$db->rollBack();$this->flash('Écris ta réponse avant de la valider.','error');$this->redirect('games',['id'=>$gameId]);}
                if($decision==='action_faite'&&$turn['type_tour']!=='action'){$db->rollBack();$this->flash('Cette manche ne contient pas de défi à confirmer.','error');$this->redirect('games',['id'=>$gameId]);}
                $answer=match($decision){'repondu'=>$response,'action_faite'=>$response?:null,default=>null};$done=$decision==='action_faite'?1:($turn['type_tour']==='action'?0:null);
                $db->prepare('UPDATE tours_jeux SET reponse=?,action_accomplie=?,decision=?,statut=?,termine_le=NOW() WHERE id=?')->execute([$answer,$done,$decision,$decision==='passe'||$decision==='refuse'?'passe':'termine',$turnId]);
                $remaining=$db->prepare('SELECT COUNT(*) FROM questions_organisations_action_verite q WHERE q.organisation_id=? AND NOT EXISTS (SELECT 1 FROM tours_jeux t WHERE t.partie_id=? AND t.numero_selectionne=q.numero)');$remaining->execute([$game['organisation_id'],$gameId]);$count=(int)$remaining->fetchColumn();
                $nextUser=(int)$user['id'];if($count===0)$db->prepare("UPDATE parties_jeux SET statut='terminee',participant_actuel_id=NULL WHERE id=?")->execute([$gameId]);else$db->prepare('UPDATE parties_jeux SET participant_actuel_id=? WHERE id=?')->execute([$nextUser,$gameId]);
            }else{
                if($decision==='repondu'&&mb_strlen($response)<1){$db->rollBack();$this->flash('Ajoute ta réponse ou passe la question.','error');$this->redirect('games',['id'=>$gameId]);}
                $db->prepare('UPDATE tours_jeux SET reponse=?,statut=?,termine_le=NOW() WHERE id=?')->execute([$decision==='repondu'?$response:null,$decision==='passe'?'passe':'termine',$turnId]);$order=$db->prepare('SELECT ordre FROM participants_jeux WHERE partie_id=? AND utilisateur_id=?');$order->execute([$gameId,$user['id']]);$currentOrder=(int)$order->fetchColumn();$next=$db->prepare('SELECT utilisateur_id FROM participants_jeux WHERE partie_id=? AND ordre>? ORDER BY ordre LIMIT 1');$next->execute([$gameId,$currentOrder]);$nextUser=$next->fetchColumn();if(!$nextUser){$first=$db->prepare('SELECT utilisateur_id FROM participants_jeux WHERE partie_id=? ORDER BY ordre LIMIT 1');$first->execute([$gameId]);$nextUser=$first->fetchColumn();}$db->prepare('UPDATE parties_jeux SET participant_actuel_id=? WHERE id=?')->execute([$nextUser,$gameId]);
            }
            $db->commit();}
        catch(\Throwable $error){if($db->inTransaction())$db->rollBack();throw $error;}
        $this->publishGameUpdate($db,$gameId,(int)$user['id']);$message=match($decision){'action_faite'=>'Défi confirmé. Le prochain tour est lancé.','passe'=>'La manche est passée sans pénalité.','refuse'=>'Ton refus est enregistré, sans pénalité.',default=>'Ta réponse est enregistrée.'};$this->flash($message);$this->redirect('games',['id'=>$gameId]);
    }

    private function closeGame(array $user): never
    {
        $id=(int)($_POST['partie_id']??0);$stmt=Database::connection()->prepare("UPDATE parties_jeux SET statut='terminee' WHERE id=? AND createur_id=? AND statut<>'terminee'");$stmt->execute([$id,$user['id']]);if($stmt->rowCount())$this->publishGameUpdate(Database::connection(),$id,(int)$user['id']);$this->flash($stmt->rowCount()?'La partie est terminée.':'Seul le créateur peut terminer cette partie.',$stmt->rowCount()?'success':'error');$this->redirect('games');
    }

    private function loadTurnGame(PDO $db,int $gameId,int $userId,bool $lock=false): array|false
    {
        $stmt=$db->prepare('SELECT g.id,g.mode,g.categorie,g.format_partie,g.organisation_id,g.statut,g.participant_actuel_id FROM parties_jeux g JOIN participants_jeux p ON p.partie_id=g.id AND p.utilisateur_id=? WHERE g.id=?'.($lock?' FOR UPDATE':''));$stmt->execute([$userId,$gameId]);return $stmt->fetch();
    }

    private function publishGameUpdate(PDO $db,int $gameId,int $senderId): void
    {
        $stmt=$db->prepare('SELECT utilisateur_id FROM participants_jeux WHERE partie_id=? AND utilisateur_id<>?');$stmt->execute([$gameId,$senderId]);foreach($stmt->fetchAll(PDO::FETCH_COLUMN) as $userId)RealtimeService::publishUser((int)$userId,'game:update',['gameId'=>$gameId,'senderId'=>$senderId,'url'=>'?r=games&id='.$gameId]);
    }

    private function unknown(): never { $this->flash('Action inconnue.','error');$this->redirect('games'); }
}
