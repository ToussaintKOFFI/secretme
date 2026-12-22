<?php
declare(strict_types=1);

namespace SecretMe\Controllers;

use SecretMe\Core\Controller;
use SecretMe\Core\Database;
use SecretMe\Services\NotificationService;

final class RevealController extends Controller
{
    public function index(): void
    {
        $user=$this->requireAuth(); $db=Database::connection();
        $db->exec("UPDATE demandes_revelation SET statut='expiree' WHERE statut='en_attente' AND expire_le<=NOW()");
        $stmt=$db->prepare("SELECT d.*,m.contenu AS message,m.expediteur_id, CASE WHEN m.expediteur_id=? OR c.id IS NOT NULL THEN u.pseudonyme ELSE NULL END AS expediteur, CASE WHEN m.expediteur_id=? OR c.id IS NOT NULL THEN p.nom_affiche ELSE NULL END AS nom_expediteur FROM demandes_revelation d JOIN messages_anonymes m ON m.id=d.message_id LEFT JOIN utilisateurs u ON u.id=m.expediteur_id LEFT JOIN profils p ON p.utilisateur_id=u.id LEFT JOIN consentements_revelation c ON c.demande_id=d.id WHERE d.demandeur_id=? OR m.expediteur_id=? ORDER BY d.cree_le DESC");
        $stmt->execute([$user['id'],$user['id'],$user['id'],$user['id']]); $requests=$stmt->fetchAll();
        $this->render('reveals/reveals',compact('requests'));
    }
    public function request(): void
    {
        $this->verifyCsrf(); $user=$this->requireAuth(); $id=(int)($_POST['message_id']??0); $db=Database::connection();
        $stmt=$db->prepare('SELECT m.id,m.expediteur_id FROM messages_anonymes m JOIN abonnements a ON a.utilisateur_id=m.destinataire_id AND a.statut=\'actif\' AND a.date_fin>NOW() JOIN formules_abonnement f ON f.id=a.formule_id AND f.code=\'plus\' WHERE m.id=? AND m.destinataire_id=? AND m.est_signe=0 AND m.supprime_le IS NULL');
        $stmt->execute([$id,$user['id']]); $message=$stmt->fetch();
        if (!$message) { $this->flash('La révélation nécessite SecretMe Plus et le choix de l’expéditeur. Son identité ne sera jamais affichée sans accord.', 'error'); $this->redirect('message',['id'=>$id]); }
        if (!$message['expediteur_id']) { $this->flash('Cet expéditeur n’a pas de compte permettant de lui demander son accord. Son identité reste anonyme.', 'notice'); $this->redirect('message',['id'=>$id]); }
        $stmt=$db->prepare("SELECT COUNT(*) FROM demandes_revelation WHERE demandeur_id=? AND statut='en_attente' AND expire_le>NOW()");$stmt->execute([$user['id']]);if((int)$stmt->fetchColumn()>=3){$this->flash('Tu as déjà trois demandes en attente. Attends leur réponse avant d’en envoyer d’autres.','error');$this->redirect('message',['id'=>$id]);}
        $stmt=$db->prepare('SELECT COUNT(*) FROM demandes_revelation WHERE message_id=? AND demandeur_id=?'); $stmt->execute([$id,$user['id']]);
        if ((int)$stmt->fetchColumn()>0) { $this->flash('Une demande est déjà ouverte pour ce secret.', 'notice'); $this->redirect('message',['id'=>$id]); }
        $stmt=$db->prepare('INSERT INTO demandes_revelation (message_id,demandeur_id,statut,expire_le) VALUES (?,?,\'en_attente\',DATE_ADD(NOW(),INTERVAL 7 DAY))'); $stmt->execute([$id,$user['id']]); $requestId=(int)$db->lastInsertId();
        NotificationService::create((int)$message['expediteur_id'],'revelation','revelations','Une demande de révélation','Une personne te demande de signer ce secret. Tu peux accepter ou refuser.','?r=reveals');
        $this->flash('Demande envoyée. L’identité reste masquée tant que l’expéditeur n’a pas accepté.'); $this->redirect('reveals');
    }
    public function decide(): void
    {
        $this->verifyCsrf(); $user=$this->requireAuth(); $id=(int)($_POST['id']??0); $decision=(string)($_POST['decision']??'');
        if (!in_array($decision,['acceptee','refusee'],true)) { $this->flash('Choix invalide.', 'error'); $this->redirect('reveals'); }
        $db=Database::connection();
        $stmt=$db->prepare('SELECT d.id,d.message_id,m.expediteur_id FROM demandes_revelation d JOIN messages_anonymes m ON m.id=d.message_id WHERE d.id=? AND m.expediteur_id=? AND d.statut=\'en_attente\' AND d.expire_le>NOW()'); $stmt->execute([$id,$user['id']]); $request=$stmt->fetch();
        if (!$request) { $this->flash('Cette demande a expiré ou a déjà reçu une réponse.', 'error'); $this->redirect('reveals'); }
        $db->beginTransaction();
        try {
            $db->prepare('UPDATE demandes_revelation SET statut=?,reponse_expediteur=?,repondu_le=NOW() WHERE id=?')->execute([$decision,$decision,$id]);
            if ($decision==='acceptee') $db->prepare('INSERT INTO consentements_revelation (demande_id,utilisateur_id,identite_autorisee,preuve_consentement,cree_le) VALUES (?,?,\'pseudonyme,nom_affiche\',?,NOW())')->execute([$id,$user['id'],hash('sha256',random_bytes(32))]);
            $requester=$db->prepare('SELECT demandeur_id FROM demandes_revelation WHERE id=?'); $requester->execute([$id]); $recipient=(int)$requester->fetchColumn();
            $title=$decision==='acceptee'?'Identité partagée volontairement':'Demande de révélation refusée';
            $body=$decision==='acceptee'?'L’expéditeur a accepté de partager son pseudonyme.':'L’expéditeur a choisi de garder son anonymat.';
            NotificationService::create($recipient,'revelation','revelations',$title,$body,'?r=reveals');
            $db->commit();
        } catch (\Throwable $error) { $db->rollBack(); throw $error; }
        $this->flash($decision==='acceptee'?'Tu as partagé volontairement ton pseudonyme.':'Ton identité reste confidentielle.'); $this->redirect('reveals');
    }
}
