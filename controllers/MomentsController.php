<?php
declare(strict_types=1);

namespace SecretMe\Controllers;

use DateTimeImmutable;
use SecretMe\Core\Controller;
use SecretMe\Core\Database;
use SecretMe\Services\RealtimeService;

final class MomentsController extends Controller
{
    public function index(): void
    {
        $user = $this->requireAuth();
        $stmt = Database::connection()->prepare(
            'SELECT c.id,c.nom,c.description,c.type,c.code_invitation,c.cree_le,
                    COUNT(DISTINCT mc2.utilisateur_id) AS membres,
                    COUNT(DISTINCT e.id) AS evenements
             FROM calendriers c
             JOIN membres_calendriers mc ON mc.calendrier_id=c.id AND mc.utilisateur_id=?
             LEFT JOIN membres_calendriers mc2 ON mc2.calendrier_id=c.id
             LEFT JOIN evenements e ON e.calendrier_id=c.id AND e.statut=\'publie\'
             GROUP BY c.id ORDER BY c.modifie_le DESC LIMIT 30'
        );
        $stmt->execute([$user['id']]);
        $calendars = $stmt->fetchAll();
        $this->render('moments/moments', compact('calendars'));
    }

    public function create(): void
    {
        $this->verifyCsrf();
        $user = $this->requireAuth();
        $name = $this->input('nom', 100);
        $description = $this->input('description', 500);
        $type = (string) ($_POST['type'] ?? 'amis');
        if (mb_strlen($name) < 2 || !in_array($type, ['famille','amis','couple','promotion','communaute','autre'], true)) {
            $this->flash('Donne un nom à ton calendrier et choisis son type.','error');
            $this->redirect('moments');
        }

        $db = Database::connection();
        $db->beginTransaction();
        try {
            $code = strtoupper(bin2hex(random_bytes(6)));
            $db->prepare('INSERT INTO calendriers (createur_id,nom,description,type,code_invitation) VALUES (?,?,?,?,?)')->execute([$user['id'],$name,$description,$type,$code]);
            $calendarId = (int) $db->lastInsertId();
            $db->prepare('INSERT INTO membres_calendriers (calendrier_id,utilisateur_id,role) VALUES (?,?,\'createur\')')->execute([$calendarId,$user['id']]);
            $db->commit();
        } catch (\Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
        $this->flash('Ton calendrier est prêt. Tu peux partager son code d’invitation.');
        $this->redirect('calendar',['id'=>$calendarId]);
    }

    public function join(): void
    {
        $this->verifyCsrf();
        $user = $this->requireAuth();
        $code = strtoupper(preg_replace('/[^A-Z0-9]/', '', (string) ($_POST['code_invitation'] ?? '')) ?? '');
        $stmt = Database::connection()->prepare('SELECT id FROM calendriers WHERE code_invitation=? LIMIT 1');
        $stmt->execute([$code]);
        $calendarId = $stmt->fetchColumn();
        if (!$calendarId) { $this->flash('Ce code d’invitation est introuvable.','error'); $this->redirect('moments'); }
        Database::connection()->prepare('INSERT IGNORE INTO membres_calendriers (calendrier_id,utilisateur_id,role) VALUES (?,?,\'lecteur\')')->execute([$calendarId,$user['id']]);
        $this->publishCalendarUpdate(Database::connection(),(int)$calendarId,(int)$user['id']);
        $this->flash('Tu as rejoint le calendrier.');
        $this->redirect('calendar',['id'=>(int)$calendarId]);
    }

    public function show(): void
    {
        $user = $this->requireAuth();
        $db = Database::connection();
        $id = (int) ($_GET['id'] ?? 0);
        $membership = $db->prepare('SELECT c.id,c.createur_id,c.nom,c.description,c.type,c.code_invitation,mc.role FROM calendriers c JOIN membres_calendriers mc ON mc.calendrier_id=c.id WHERE c.id=? AND mc.utilisateur_id=? LIMIT 1');
        $membership->execute([$id,$user['id']]);
        $calendar = $membership->fetch();
        if (!$calendar) { $this->flash('Ce calendrier ne t’est pas accessible.','error'); $this->redirect('moments'); }

        $tab = (string) ($_GET['tab'] ?? 'evenements');
        if (!in_array($tab,['evenements','membres','parametres'],true)) $tab='evenements';
        $events = [];
        $members = [];
        if ($tab === 'evenements') {
            $stmt = $db->prepare('SELECT e.id,e.titre,e.type,e.description,e.date_evenement,e.jour_anniversaire,e.mois_anniversaire,e.heure,e.lieu,e.budget_estime,e.participants_max,
                    (SELECT COUNT(*) FROM participations_evenements pe WHERE pe.evenement_id=e.id AND pe.reponse=\'oui\') AS participants
                FROM evenements e WHERE e.calendrier_id=? AND e.statut=\'publie\'');
            $stmt->execute([$id]);
            $events = $this->sortUpcoming($stmt->fetchAll());
        } elseif ($tab === 'membres') {
            $stmt = $db->prepare('SELECT u.id,u.pseudonyme,p.nom_affiche,mc.role,mc.rejoint_le FROM membres_calendriers mc JOIN utilisateurs u ON u.id=mc.utilisateur_id LEFT JOIN profils p ON p.utilisateur_id=u.id WHERE mc.calendrier_id=? ORDER BY FIELD(mc.role,\'createur\',\'administrateur\',\'editeur\',\'lecteur\'),mc.rejoint_le');
            $stmt->execute([$id]);
            $members = $stmt->fetchAll();
        }
        $this->render('moments/calendar', compact('calendar','events','members','tab'));
    }

    public function rename(): void
    {
        $this->verifyCsrf();
        $user = $this->requireAuth();
        $id = (int) ($_POST['calendrier_id'] ?? 0);
        $name = $this->input('nom',100);
        if (mb_strlen($name)<2) { $this->flash('Le nom doit contenir au moins deux caractères.','error'); $this->redirect('calendar',['id'=>$id,'tab'=>'parametres']); }
        $stmt = Database::connection()->prepare('UPDATE calendriers SET nom=?,description=? WHERE id=? AND createur_id=?');
        $stmt->execute([$name,$this->input('description',500),$id,$user['id']]);
        if (!$stmt->rowCount()) {
            $check=Database::connection()->prepare('SELECT id FROM calendriers WHERE id=? AND createur_id=?');$check->execute([$id,$user['id']]);
            if (!$check->fetchColumn()) { $this->flash('Seul le créateur peut modifier ce calendrier.','error'); $this->redirect('calendar',['id'=>$id,'tab'=>'parametres']); }
        }
        $this->publishCalendarUpdate(Database::connection(),$id,(int)$user['id']);
        $this->flash('Les paramètres du calendrier sont enregistrés.');
        $this->redirect('calendar',['id'=>$id,'tab'=>'parametres']);
    }

    private function publishCalendarUpdate($db,int $calendarId,int $senderId): void
    {
        $stmt=$db->prepare('SELECT utilisateur_id FROM membres_calendriers WHERE calendrier_id=? AND utilisateur_id<>?');$stmt->execute([$calendarId,$senderId]);
        foreach($stmt->fetchAll(\PDO::FETCH_COLUMN) as $userId)RealtimeService::publishUser((int)$userId,'calendar:update',['calendarId'=>$calendarId,'senderId'=>$senderId,'url'=>'?r=calendar&id='.$calendarId]);
    }

    private function sortUpcoming(array $events): array
    {
        $today = new DateTimeImmutable('today');
        foreach ($events as &$event) {
            if ($event['type'] === 'anniversaire' && $event['jour_anniversaire'] && $event['mois_anniversaire']) {
                $year = (int) date('Y');
                $timestamp = mktime(12,0,0,(int)$event['mois_anniversaire'],(int)$event['jour_anniversaire'],$year);
                if ($timestamp < $today->getTimestamp()) $timestamp = mktime(12,0,0,(int)$event['mois_anniversaire'],(int)$event['jour_anniversaire'],$year+1);
                $event['date_affichee'] = french_short_date($timestamp);
                $event['tri_date'] = $timestamp;
            } else {
                $timestamp = $event['date_evenement'] ? (int) strtotime((string)$event['date_evenement']) : PHP_INT_MAX;
                $event['date_affichee'] = $timestamp === PHP_INT_MAX ? 'Date à définir' : french_short_date($timestamp);
                $event['tri_date'] = $timestamp;
            }
        }
        unset($event);
        usort($events, static fn (array $a,array $b): int => $a['tri_date'] <=> $b['tri_date']);
        return array_slice(array_values(array_filter($events, static fn (array $event): bool => $event['tri_date'] >= $today->getTimestamp())),0,30);
    }
}
