<?php
declare(strict_types=1);

namespace SecretMe\Controllers;

use DateTimeImmutable;
use PDO;
use SecretMe\Core\Controller;
use SecretMe\Core\Database;
use SecretMe\Services\RealtimeService;

final class ActivitiesController extends Controller
{
    public function index(): void
    {
        $user = $this->requireAuth();
        $stmt = Database::connection()->prepare(
            'SELECT e.id,e.titre,e.type,e.description,e.date_evenement,e.jour_anniversaire,e.mois_anniversaire,e.heure,e.lieu,e.budget_estime,e.participants_max,e.calendrier_id,c.nom AS calendrier,
                    (SELECT COUNT(*) FROM participations_evenements pe WHERE pe.evenement_id=e.id AND pe.reponse=\'oui\') AS participants,
                    (SELECT COUNT(*) FROM participations_evenements pe WHERE pe.evenement_id=e.id AND pe.utilisateur_id=? AND pe.reponse=\'oui\') AS inscrit
             FROM evenements e LEFT JOIN calendriers c ON c.id=e.calendrier_id
             WHERE e.statut=\'publie\' AND (e.visibilite=\'publique\' OR e.createur_id=? OR e.calendrier_id IN (SELECT calendrier_id FROM membres_calendriers WHERE utilisateur_id=?))'
        );
        $stmt->execute([$user['id'],$user['id'],$user['id']]);
        $events = $this->sortUpcoming($stmt->fetchAll());
        $this->render('activities/activities', compact('events'));
    }

    public function show(): void
    {
        $user = $this->requireAuth();
        $db = Database::connection();
        $id = (int) ($_GET['id'] ?? 0);
        $stmt = $db->prepare('SELECT e.*,c.nom AS calendrier,u.pseudonyme,p.nom_affiche FROM evenements e LEFT JOIN calendriers c ON c.id=e.calendrier_id JOIN utilisateurs u ON u.id=e.createur_id LEFT JOIN profils p ON p.utilisateur_id=u.id WHERE e.id=? AND e.statut=\'publie\' LIMIT 1');
        $stmt->execute([$id]);
        $event = $stmt->fetch();
        if (!$event || !$this->canSee($event,$user)) { $this->flash('Cette activité n’est pas accessible.','error'); $this->redirect('activities'); }
        $participant = $db->prepare('SELECT reponse FROM participations_evenements WHERE evenement_id=? AND utilisateur_id=?');
        $participant->execute([$id,$user['id']]);
        $myResponse = $participant->fetchColumn() ?: '';
        $members = $db->prepare('SELECT pe.reponse,u.pseudonyme,p.nom_affiche FROM participations_evenements pe JOIN utilisateurs u ON u.id=pe.utilisateur_id LEFT JOIN profils p ON p.utilisateur_id=u.id WHERE pe.evenement_id=? ORDER BY FIELD(pe.reponse,\'oui\',\'peut_etre\',\'non\'),pe.repondu_le LIMIT 80');
        $members->execute([$id]);
        $participants = $members->fetchAll();
        $discussionStmt = $db->prepare('SELECT d.contenu,d.cree_le,u.pseudonyme,p.nom_affiche FROM discussions_evenements d JOIN utilisateurs u ON u.id=d.utilisateur_id LEFT JOIN profils p ON p.utilisateur_id=u.id WHERE d.evenement_id=? ORDER BY d.cree_le DESC LIMIT 40');
        $discussionStmt->execute([$id]);
        $discussion = array_reverse($discussionStmt->fetchAll());
        $tab = (string) ($_GET['tab'] ?? 'details');
        if (!in_array($tab,['details','participants','discussion'],true)) $tab='details';
        $this->render('activities/activity-detail', compact('event','myResponse','participants','discussion','tab'));
    }

    public function action(): void
    {
        $this->verifyCsrf();
        $user = $this->requireAuth();
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'creer') { $this->createEvent($user); return; }
        if ($action === 'repondre') { $this->respond($user); return; }
        if ($action === 'discuter') { $this->postMessage($user); return; }
        $this->flash('Action inconnue.','error');
        $this->redirect('activities');
    }

    private function createEvent(array $user): void
    {
        $title = $this->input('titre',120);
        $type = (string) ($_POST['type'] ?? 'sortie');
        $description = $this->input('description',1000);
        $calendarId = (int) ($_POST['calendrier_id'] ?? 0);
        $allowedTypes = ['anniversaire','sortie','celebration','autre'];
        if (mb_strlen($title)<3 || !in_array($type,$allowedTypes,true)) { $this->flash('Ajoute un titre et un type d’événement valide.','error'); $this->redirect($calendarId?'calendar':'activities',$calendarId?['id'=>$calendarId]:[]); }
        if ($calendarId && !$this->canEditCalendar($calendarId,(int)$user['id'])) { $this->flash('Tu n’as pas les droits pour ajouter un événement à ce calendrier.','error'); $this->redirect('moments'); }

        $date = null; $birthdayDay = null; $birthdayMonth = null;
        if ($type === 'anniversaire') {
            $birthdayDay = (int) ($_POST['jour_anniversaire'] ?? 0);
            $birthdayMonth = (int) ($_POST['mois_anniversaire'] ?? 0);
            if (!checkdate($birthdayMonth,$birthdayDay,2024)) { $this->flash('Choisis un jour et un mois valides pour cet anniversaire.','error'); $this->redirect($calendarId?'calendar':'activities',$calendarId?['id'=>$calendarId]:[]); }
        } else {
            $dateInput = trim((string) ($_POST['date_evenement'] ?? ''));
            $timeInput = trim((string) ($_POST['heure'] ?? ''));
            $dateObject = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $dateInput.' '.($timeInput ?: '12:00'));
            $dateErrors = DateTimeImmutable::getLastErrors();
            if (!$dateObject || (is_array($dateErrors) && ($dateErrors['warning_count'] || $dateErrors['error_count'])) || $dateObject < new DateTimeImmutable('today')) {
                $this->flash('Choisis une date future pour cette activité.','error');
                $this->redirect($calendarId?'calendar':'activities',$calendarId?['id'=>$calendarId]:[]);
            }
            $date = $dateObject->format('Y-m-d H:i:s');
        }

        $budgetInput = trim((string) ($_POST['budget_estime'] ?? ''));
        $budget = $budgetInput === '' ? null : (is_numeric($budgetInput) && (float)$budgetInput >= 0 && (float)$budgetInput <= 100000000 ? (float)$budgetInput : false);
        $maxInput = (int) ($_POST['participants_max'] ?? 0);
        if ($budget === false || $maxInput < 0 || $maxInput > 500) { $this->flash('Vérifie le budget et la limite de participants.','error'); $this->redirect($calendarId?'calendar':'activities',$calendarId?['id'=>$calendarId]:[]); }
        $location = $this->input('lieu',180);
        $visibility = $calendarId ? 'calendrier' : 'publique';
        $stmt = Database::connection()->prepare('INSERT INTO evenements (createur_id,calendrier_id,titre,type,description,date_evenement,jour_anniversaire,mois_anniversaire,heure,lieu,budget_estime,participants_max,visibilite) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $stmt->execute([$user['id'],$calendarId?:null,$title,$type,$description,$date,$birthdayDay,$birthdayMonth,($type==='anniversaire'||empty($_POST['heure']))?null:$_POST['heure'],$location?:null,$budget,$maxInput?:null,$visibility]);
        $eventId = (int) Database::connection()->lastInsertId();
        Database::connection()->prepare('INSERT INTO participations_evenements (evenement_id,utilisateur_id,reponse) VALUES (?, ?, \'oui\')')->execute([$eventId,$user['id']]);
        $this->publishEventUpdate(Database::connection(),$eventId,$calendarId,(int)$user['id'],'activity:new');
        $this->flash($type==='anniversaire'?'La date d’anniversaire est ajoutée au calendrier.':'Ton activité est publiée.');
        $this->redirect($calendarId?'calendar':'activity',$calendarId?['id'=>$calendarId]:['id'=>$eventId]);
    }

    private function respond(array $user): void
    {
        $id = (int) ($_POST['evenement_id'] ?? 0);
        $answer = (string) ($_POST['reponse'] ?? '');
        if (!in_array($answer,['oui','peut_etre','non'],true)) { $this->flash('Choisis une réponse.','error'); $this->redirect('activity',['id'=>$id]); }
        $db = Database::connection();
        $db->beginTransaction();
        try {
            $stmt = $db->prepare('SELECT id,calendrier_id,createur_id,visibilite,participants_max FROM evenements WHERE id=? AND statut=\'publie\' FOR UPDATE');
            $stmt->execute([$id]);
            $event = $stmt->fetch();
            if (!$event || !$this->canSee($event,$user)) { $db->rollBack(); $this->flash('Cette activité n’est pas accessible.','error'); $this->redirect('activities'); }
            if ($answer === 'oui' && $event['participants_max']) {
                $count = $db->prepare('SELECT COUNT(*) FROM participations_evenements WHERE evenement_id=? AND reponse=\'oui\'');
                $count->execute([$id]);
                $current = $db->prepare('SELECT reponse FROM participations_evenements WHERE evenement_id=? AND utilisateur_id=?');
                $current->execute([$id,$user['id']]);
                if ((int)$count->fetchColumn() >= (int)$event['participants_max'] && $current->fetchColumn() !== 'oui') { $db->rollBack(); $this->flash('Cette sortie affiche déjà complet.','error'); $this->redirect('activity',['id'=>$id]); }
            }
            $db->prepare('INSERT INTO participations_evenements (evenement_id,utilisateur_id,reponse) VALUES (?,?,?) ON DUPLICATE KEY UPDATE reponse=VALUES(reponse),repondu_le=NOW()')->execute([$id,$user['id'],$answer]);
            $db->commit();
        } catch (\Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
        $this->publishEventUpdate($db,$id,(int)($event['calendrier_id']??0),(int)$user['id'],'activity:update');
        $this->flash(match($answer){'oui'=>'Ta participation est confirmée.','peut_etre'=>'Ta réponse « peut-être » est enregistrée.',default=>'Ta réponse est mise à jour.'});
        $this->redirect('activity',['id'=>$id,'tab'=>'participants']);
    }

    private function postMessage(array $user): void
    {
        $id=(int)($_POST['evenement_id']??0);$content=$this->input('contenu',800);
        $stmt=Database::connection()->prepare('SELECT e.id,e.calendrier_id,e.createur_id,e.visibilite FROM evenements e WHERE e.id=? AND e.statut=\'publie\'');$stmt->execute([$id]);$event=$stmt->fetch();
        if(!$event||!$this->canSee($event,$user)){$this->flash('Cette discussion n’est pas accessible.','error');$this->redirect('activities');}
        if(mb_strlen($content)<1){$this->flash('Écris un message avant de l’envoyer.','error');$this->redirect('activity',['id'=>$id,'tab'=>'discussion']);}
        Database::connection()->prepare('INSERT INTO discussions_evenements (evenement_id,utilisateur_id,contenu) VALUES (?,?,?)')->execute([$id,$user['id'],$content]);
        $this->publishEventUpdate(Database::connection(),$id,(int)($event['calendrier_id']??0),(int)$user['id'],'activity:update');
        $this->redirect('activity',['id'=>$id,'tab'=>'discussion']);
    }

    private function publishEventUpdate(PDO $db,int $eventId,int $calendarId,int $senderId,string $eventName): void
    {
        $payload=['eventId'=>$eventId,'calendarId'=>$calendarId?:null,'senderId'=>$senderId,'url'=>'?r=activity&id='.$eventId];
        if($calendarId>0){$stmt=$db->prepare('SELECT utilisateur_id FROM membres_calendriers WHERE calendrier_id=? AND utilisateur_id<>?');$stmt->execute([$calendarId,$senderId]);foreach($stmt->fetchAll(PDO::FETCH_COLUMN) as $userId)RealtimeService::publishUser((int)$userId,$eventName,$payload);return;}
        RealtimeService::publishFeed($eventName,$payload);
    }

    private function canSee(array $event,array $user): bool
    {
        if (($event['visibilite']??'publique')==='publique' || (int)$event['createur_id']===(int)$user['id']) return true;
        if (empty($event['calendrier_id'])) return false;
        $stmt=Database::connection()->prepare('SELECT 1 FROM membres_calendriers WHERE calendrier_id=? AND utilisateur_id=?');$stmt->execute([$event['calendrier_id'],$user['id']]);
        return (bool)$stmt->fetchColumn();
    }

    private function canEditCalendar(int $calendarId,int $userId): bool
    {
        $stmt=Database::connection()->prepare('SELECT 1 FROM membres_calendriers WHERE calendrier_id=? AND utilisateur_id=? AND role IN (\'createur\',\'administrateur\',\'editeur\')');$stmt->execute([$calendarId,$userId]);
        return (bool)$stmt->fetchColumn();
    }

    private function sortUpcoming(array $events): array
    {
        $today = new DateTimeImmutable('today');
        foreach($events as &$event){
            if($event['type']==='anniversaire'&&$event['jour_anniversaire']&&$event['mois_anniversaire']){$year=(int)date('Y');$timestamp=mktime(12,0,0,(int)$event['mois_anniversaire'],(int)$event['jour_anniversaire'],$year);if($timestamp<$today->getTimestamp())$timestamp=mktime(12,0,0,(int)$event['mois_anniversaire'],(int)$event['jour_anniversaire'],$year+1);$event['date_affichee']=french_short_date($timestamp);$event['tri_date']=$timestamp;}
            else{$timestamp=$event['date_evenement']?(int)strtotime((string)$event['date_evenement']):PHP_INT_MAX;$event['date_affichee']=$timestamp===PHP_INT_MAX?'Date à définir':french_short_date($timestamp);$event['tri_date']=$timestamp;}
        }unset($event);
        usort($events,static fn(array $a,array $b):int=>$a['tri_date']<=>$b['tri_date']);
        return array_slice(array_values(array_filter($events,static fn(array $event):bool=>$event['tri_date']>=$today->getTimestamp())),0,30);
    }
}
