<?php
declare(strict_types=1);

namespace SecretMe\Controllers;

use SecretMe\Core\Controller;
use SecretMe\Core\Database;
use SecretMe\Models\MessageModel;
use SecretMe\Services\NotificationService;

final class MessageController extends Controller
{
    public function inbox(): void
    {
        $user = $this->requireAuth();
        $filter = (string) ($_GET['filter'] ?? 'tous');
        if (!in_array($filter, ['tous','non_lus','lus','archives','favoris'], true)) $filter = 'tous';
        $search = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 80);
        $messages = (new MessageModel())->inbox((int) $user['id'], $filter, $search);
        $this->render('messages/inbox', compact('messages','filter','search'));
    }

    public function detail(): void
    {
        $user = $this->requireAuth(); $id = (int) ($_GET['id'] ?? 0);
        Database::connection()->exec("UPDATE demandes_revelation SET statut='expiree' WHERE statut='en_attente' AND expire_le<=NOW()");
        $message = (new MessageModel())->detail($id, (int) $user['id']);
        if (!$message) { http_response_code(404); $this->render('shared/not-found'); return; }
        if ($message['statut_lecture'] === 'non_lu') { $stmt = Database::connection()->prepare('UPDATE messages_anonymes SET statut_lecture=\'lu\',lu_le=NOW() WHERE id=? AND destinataire_id=?'); $stmt->execute([$id,$user['id']]); }
        $stmt = Database::connection()->prepare('SELECT id,statut FROM demandes_revelation WHERE message_id=? ORDER BY id DESC LIMIT 1'); $stmt->execute([$id]); $revelation = $stmt->fetch() ?: null;
        $this->render('messages/message-detail', compact('message','revelation'));
    }

    public function action(): void
    {
        $this->verifyCsrf(); $user = $this->requireAuth();
        $id=(int)($_POST['id']??0); $action=(string)($_POST['action']??''); $db=Database::connection();
        $stmt=$db->prepare('SELECT id,expediteur_id FROM messages_anonymes WHERE id=? AND destinataire_id=? AND supprime_le IS NULL'); $stmt->execute([$id,$user['id']]); $message=$stmt->fetch();
        if (!$message) { $this->flash('Ce message n’est plus disponible.', 'error'); $this->redirect('inbox'); }
        if ($action === 'repondre') {
            $content=$this->input('contenu',1000);
            if (mb_strlen($content)<1) { $this->flash('Écris une réponse avant de l’envoyer.', 'error'); $this->redirect('message',['id'=>$id]); }
            $stmt=$db->prepare('INSERT INTO reponses (message_id,utilisateur_id,contenu) VALUES (?,?,?)'); $stmt->execute([$id,$user['id'],$content]);
            if ($message['expediteur_id']) NotificationService::create((int)$message['expediteur_id'],'reponse','reponses','Nouvelle réponse','Une réponse a été ajoutée à ton secret.','?r=sent-message&id='.$id,$id);
            $this->flash('Ta réponse a été ajoutée.'); $this->redirect('message',['id'=>$id]);
        }
        if ($action==='favori' || $action==='archive') {
            $column=$action==='favori'?'est_favori':'est_archive'; $db->prepare("UPDATE messages_anonymes SET $column=1-$column WHERE id=? AND destinataire_id=?")->execute([$id,$user['id']]);
            $this->flash($action==='favori'?'Favori mis à jour.':'Archivage mis à jour.'); $this->redirect('message',['id'=>$id]);
        }
        if ($action==='supprimer') { $db->prepare('UPDATE messages_anonymes SET supprime_le=NOW() WHERE id=? AND destinataire_id=?')->execute([$id,$user['id']]); $this->flash('Le secret a été supprimé.'); $this->redirect('inbox'); }
        if ($action==='signaler') {
            $reason=$this->input('motif',500) ?: 'Contenu inapproprié';
            $db->prepare('INSERT INTO signalements (message_id,signaleur_id,motif,statut) VALUES (?,?,?,\'a_traiter\')')->execute([$id,$user['id'],$reason]);
            $this->flash('Le message a été signalé à la modération.'); $this->redirect('message',['id'=>$id]);
        }
        if($action==='bloquer'){
            if(!$message['expediteur_id']){$this->flash('Cet expéditeur n’a pas de compte associé à bloquer.','notice');$this->redirect('message',['id'=>$id]);}
            $db->prepare('INSERT IGNORE INTO blocages (utilisateur_id,utilisateur_bloque_id,raison) VALUES (?,?,?)')->execute([$user['id'],$message['expediteur_id'],'Blocage depuis un message reçu']);$this->flash('Cet expéditeur a été bloqué.');$this->redirect('message',['id'=>$id]);
        }
        if ($action==='reaction') {
            $emoji=(string)($_POST['emoji']??'💜'); if (!in_array($emoji,['💜','✨','🔥','🤍'],true)) $emoji='💜';
            $q=$db->prepare('SELECT id FROM reactions WHERE message_id=? AND utilisateur_id=?'); $q->execute([$id,$user['id']]); $found=$q->fetchColumn();
            if ($found) $db->prepare('UPDATE reactions SET emoji=? WHERE id=?')->execute([$emoji,$found]); else $db->prepare('INSERT INTO reactions (message_id,utilisateur_id,emoji) VALUES (?,?,?)')->execute([$id,$user['id'],$emoji]);
            if($message['expediteur_id'])NotificationService::create((int)$message['expediteur_id'],'reaction','reactions','Une réaction à ton secret','Une personne a réagi à ton message.','?r=sent-message&id='.$id,$id);
            $this->flash('Ta réaction a été enregistrée.'); $this->redirect('message',['id'=>$id]);
        }
        $this->flash('Action inconnue.', 'error'); $this->redirect('message',['id'=>$id]);
    }

    public function sentMessage(): void
    {
        $user=$this->requireAuth();$id=(int)($_GET['id']??0);$db=Database::connection();
        $stmt=$db->prepare("SELECT m.id,m.contenu,m.cree_le,m.signature_expediteur,m.est_signe,t.nom AS categorie,t.couleur,p.nom_affiche AS destinataire FROM messages_anonymes m JOIN types_verite t ON t.id=m.type_verite_id JOIN utilisateurs u ON u.id=m.destinataire_id LEFT JOIN profils p ON p.utilisateur_id=u.id WHERE m.id=? AND m.expediteur_id=? LIMIT 1");$stmt->execute([$id,$user['id']]);$message=$stmt->fetch();
        if(!$message){http_response_code(404);$this->notFound();return;}
        $stmt=$db->prepare('SELECT contenu,cree_le FROM reponses WHERE message_id=? ORDER BY cree_le ASC');$stmt->execute([$id]);$reponses=$stmt->fetchAll();
        $this->render('messages/sent-message',compact('message','reponses'));
    }
}
