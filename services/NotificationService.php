<?php
declare(strict_types=1);

namespace SecretMe\Services;

use SecretMe\Core\Database;
use SecretMe\Services\RealtimeService;

final class NotificationService
{
    public static function create(int $userId,string $type,string $category,string $title,string $content,string $url,?int $referenceId=null): void
    {
        $db=Database::connection();
        $preference=$db->prepare('SELECT active FROM preferences_notifications WHERE utilisateur_id=? AND categorie=?');$preference->execute([$userId,$category]);$active=$preference->fetchColumn();
        if($active!==false&&(int)$active===0)return;
        $stmt=$db->prepare('INSERT INTO notifications (utilisateur_id,type,titre,contenu,url,reference_id) VALUES (?,?,?,?,?,?)');$stmt->execute([$userId,$type,$title,$content,$url,$referenceId]);$notificationId=(int)$db->lastInsertId();
        RealtimeService::publishUser($userId,'notification:new',['id'=>$notificationId,'type'=>$type,'title'=>$title,'url'=>$url,'created'=>date(DATE_ATOM)]);
        PushService::sendToUser($userId, $title, $url, $notificationId);
    }
}
