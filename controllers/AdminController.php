<?php
declare(strict_types=1);

namespace SecretMe\Controllers;

use SecretMe\Core\Controller;
use SecretMe\Core\Database;

final class AdminController extends Controller
{
    public function index(): void
    {
        $admin=$this->requireAuth(); if (($admin['role']??'')!=='administrateur') { http_response_code(403); $this->render('shared/forbidden'); return; }
        $db=Database::connection();
        $stats=['utilisateurs'=>(int)$db->query('SELECT COUNT(*) FROM utilisateurs')->fetchColumn(),'messages'=>(int)$db->query('SELECT COUNT(*) FROM messages_anonymes')->fetchColumn(),'signalements'=>(int)$db->query('SELECT COUNT(*) FROM signalements WHERE statut=\'a_traiter\'')->fetchColumn(),'abonnements'=>(int)$db->query('SELECT COUNT(*) FROM abonnements WHERE statut=\'actif\' AND date_fin>NOW()')->fetchColumn()];
        $reports=$db->query('SELECT s.id,s.motif,s.statut,s.cree_le,m.contenu FROM signalements s JOIN messages_anonymes m ON m.id=s.message_id ORDER BY s.cree_le DESC LIMIT 30')->fetchAll();
        $quotas=$db->query('SELECT q.formule_code,q.fonctionnalite,q.limite,q.active,f.nom FROM feature_quotas q JOIN formules_abonnement f ON f.code=q.formule_code ORDER BY f.ordre,q.fonctionnalite')->fetchAll();
        $identificationReports=$db->query("SELECT r.id,r.motif,r.cree_le,reporter.pseudonyme AS reporter_pseudo,author.pseudonyme AS author_pseudo,target.pseudonyme AS target_pseudo,CASE WHEN i.publication_id IS NOT NULL THEN 'publication' ELSE 'Story' END AS content_type FROM signalements_identifications r JOIN identifications i ON i.id=r.identification_id JOIN utilisateurs reporter ON reporter.id=r.signaleur_id JOIN utilisateurs author ON author.id=i.auteur_id JOIN utilisateurs target ON target.id=i.utilisateur_id WHERE r.statut='a_traiter' ORDER BY r.cree_le DESC LIMIT 30")->fetchAll();
        $featureStats=['mentions'=>(int)$db->query("SELECT COUNT(*) FROM identifications WHERE statut IN ('approuvee','en_attente')")->fetchColumn(),'pins'=>(int)$db->query('SELECT COUNT(*) FROM conversations_epinglees')->fetchColumn(),'reports'=>(int)$db->query("SELECT COUNT(*) FROM signalements_identifications WHERE statut='a_traiter'")->fetchColumn()];
        $this->render('admin/admin',compact('stats','reports','quotas','identificationReports','featureStats'));
    }
    public function moderate(): void
    {
        $this->verifyCsrf(); $admin=$this->requireAuth(); if (($admin['role']??'')!=='administrateur') { http_response_code(403); exit('Accès refusé'); }
        $id=(int)($_POST['id']??0); $action=(string)($_POST['action']??'');
        if (!in_array($action,['masque','rejete'],true)) { $this->flash('Action inconnue.','error'); $this->redirect('admin'); }
        $db=Database::connection();$stmt=$db->prepare('SELECT message_id FROM signalements WHERE id=? AND statut=\'a_traiter\'');$stmt->execute([$id]);$messageId=$stmt->fetchColumn();
        if(!$messageId){$this->flash('Ce signalement a déjà été traité.','notice');$this->redirect('admin');}
        $db->beginTransaction();
        try{$status=$action==='masque'?'traite':'rejete';$db->prepare('UPDATE signalements SET statut=? WHERE id=?')->execute([$status,$id]);if($action==='masque')$db->prepare('UPDATE messages_anonymes SET supprime_le=NOW() WHERE id=?')->execute([$messageId]);$db->prepare('INSERT INTO historiques_moderation (administrateur_id,signalement_id,action,raison) VALUES (?,?,?,?)')->execute([$admin['id'],$id,$action,$action==='masque'?'Message masqué après examen':'Signalement clos sans retrait']);$db->commit();}
        catch(\Throwable $error){$db->rollBack();throw $error;}
        $this->flash('Signalement mis à jour.'); $this->redirect('admin');
    }

    public function configureQuotas(): void
    {
        $this->verifyCsrf();$admin=$this->requireAuth();if(($admin['role']??'')!=='administrateur'){http_response_code(403);exit('Accès refusé');}
        $features=['mentions_publication','mentions_story','conversations_epinglees'];$db=Database::connection();$plans=$db->query('SELECT code FROM formules_abonnement WHERE actif=1')->fetchAll(\PDO::FETCH_COLUMN);$limits=is_array($_POST['limite']??null)?$_POST['limite']:[];$active=is_array($_POST['active']??null)?$_POST['active']:[];
        foreach($plans as $plan){foreach($features as $feature){$raw=$limits[$plan][$feature]??null;if(!is_scalar($raw)||filter_var($raw,FILTER_VALIDATE_INT)===false||(int)$raw<0||(int)$raw>1000){$this->flash('Chaque quota doit être un nombre entier entre 0 et 1 000.','error');$this->redirect('admin');}}}
        $db->beginTransaction();
        try{$update=$db->prepare('UPDATE feature_quotas SET limite=?,active=? WHERE formule_code=? AND fonctionnalite=?');foreach($plans as $plan)foreach($features as $feature)$update->execute([(int)$limits[$plan][$feature],isset($active[$plan][$feature])?1:0,$plan,$feature]);$db->commit();}
        catch(\Throwable $error){if($db->inTransaction())$db->rollBack();throw $error;}
        $this->flash('Les limites des fonctionnalités ont été mises à jour.');$this->redirect('admin');
    }

    public function moderateIdentification(): void
    {
        $this->verifyCsrf();$admin=$this->requireAuth();if(($admin['role']??'')!=='administrateur'){http_response_code(403);exit('Accès refusé');}
        $id=(int)($_POST['id']??0);$action=(string)($_POST['action']??'');if(!in_array($action,['masque','rejete'],true)){$this->flash('Action inconnue.','error');$this->redirect('admin');}
        $db=Database::connection();$db->beginTransaction();
        try{$stmt=$db->prepare("SELECT identification_id FROM signalements_identifications WHERE id=? AND statut='a_traiter' FOR UPDATE");$stmt->execute([$id]);$identificationId=(int)$stmt->fetchColumn();if(!$identificationId){$db->rollBack();$this->flash('Ce signalement a déjà été traité.','notice');$this->redirect('admin');}$reportStatus=$action==='masque'?'traite':'rejete';$db->prepare('UPDATE signalements_identifications SET statut=? WHERE id=?')->execute([$reportStatus,$id]);if($action==='masque')$db->prepare("UPDATE identifications SET statut='retiree' WHERE id=?")->execute([$identificationId]);$db->commit();}
        catch(\Throwable $error){if($db->inTransaction())$db->rollBack();throw $error;}
        $this->flash('Signalement d’identification mis à jour.');$this->redirect('admin');
    }
}
