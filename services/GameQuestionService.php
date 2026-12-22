<?php
declare(strict_types=1);

namespace SecretMe\Services;

use DateTimeImmutable;
use PDO;

final class GameQuestionService
{
    public const CATEGORIES = ['couple','amitie','mixte'];

    public static function ensureDailyRotation(PDO $db): void
    {
        $settings=$db->query('SELECT heure_renouvellement,dernier_renouvellement FROM parametres_action_verite WHERE id=1')->fetch();
        if(!$settings)return;
        $now=new DateTimeImmutable('now');$today=$now->format('Y-m-d');
        if((string)$settings['dernier_renouvellement']===$today||$now->format('H:i:s')<(string)$settings['heure_renouvellement'])return;
        self::withRotationLock($db,function()use($db,$today,$now):void{
            $settings=$db->query('SELECT heure_renouvellement,dernier_renouvellement FROM parametres_action_verite WHERE id=1 FOR UPDATE')->fetch();
            if(!$settings||(string)$settings['dernier_renouvellement']===$today||$now->format('H:i:s')<(string)$settings['heure_renouvellement'])return;
            self::rotateInside($db,self::CATEGORIES,null,$today);
        });
    }

    public static function rotateAll(PDO $db,?int $adminId=null): array
    {
        return self::withRotationLock($db,fn():array=>self::rotateInside($db,self::CATEGORIES,$adminId,(new DateTimeImmutable('now'))->format('Y-m-d')));
    }

    public static function rotateCategories(PDO $db,array $categories,?int $adminId=null): array
    {
        $categories=array_values(array_intersect(self::CATEGORIES,array_unique($categories)));
        if(!$categories)return [];
        return self::withRotationLock($db,fn():array=>self::rotateInside($db,$categories,$adminId,null));
    }

    public static function availability(PDO $db): array
    {
        $counts=[];
        foreach(self::CATEGORIES as $category)$counts[$category]=['action'=>0,'verite'=>0,'paires'=>0];
        $rows=$db->query('SELECT categorie,type_prompt,COUNT(*) AS total FROM questions_action_verite WHERE actif=1 GROUP BY categorie,type_prompt')->fetchAll();
        foreach($rows as $row)$counts[$row['categorie']][$row['type_prompt']]=(int)$row['total'];
        foreach($counts as &$count)$count['paires']=min($count['action'],$count['verite']);
        unset($count);
        return $counts;
    }

    public static function currentOrganization(PDO $db,string $category): ?array
    {
        $stmt=$db->prepare('SELECT o.id,o.categorie,o.revision,o.cree_le,COUNT(q.numero) AS total FROM organisations_action_verite o LEFT JOIN questions_organisations_action_verite q ON q.organisation_id=o.id WHERE o.categorie=? GROUP BY o.id ORDER BY o.revision DESC LIMIT 1');
        $stmt->execute([$category]);$row=$stmt->fetch();return $row?:null;
    }

    public static function schedule(PDO $db): array
    {
        $settings=$db->query('SELECT heure_renouvellement,dernier_renouvellement FROM parametres_action_verite WHERE id=1')->fetch()?:['heure_renouvellement'=>'04:00:00','dernier_renouvellement'=>null];
        $now=new DateTimeImmutable('now');$time=substr((string)$settings['heure_renouvellement'],0,8);
        $next=$now->setTime((int)substr($time,0,2),(int)substr($time,3,2),(int)substr($time,6,2));
        if($now >= $next||(string)$settings['dernier_renouvellement']===$now->format('Y-m-d'))$next=$next->modify('+1 day');
        return ['time'=>$time,'last'=>$settings['dernier_renouvellement'],'next'=>$next->format('Y-m-d H:i:s')];
    }

    private static function withRotationLock(PDO $db,callable $callback): mixed
    {
        if((int)$db->query("SELECT GET_LOCK('secretme_action_verite_rotation',10)")->fetchColumn()!==1)throw new \RuntimeException('Une réorganisation est déjà en cours. Réessaie dans un instant.');
        try{return $callback();}finally{$db->query("SELECT RELEASE_LOCK('secretme_action_verite_rotation')");}
    }

    private static function rotateInside(PDO $db,array $categories,?int $adminId,?string $lastRotationDate): array
    {
        $db->beginTransaction();$created=[];
        try{
            $questions=$db->prepare('SELECT id,contenu FROM questions_action_verite WHERE categorie=? AND type_prompt=? AND actif=1 ORDER BY id');
            $revision=$db->prepare('SELECT COALESCE(MAX(revision),0)+1 FROM organisations_action_verite WHERE categorie=?');
            $insertOrg=$db->prepare('INSERT INTO organisations_action_verite (categorie,revision,cree_par) VALUES (?,?,?)');
            $insertSlot=$db->prepare('INSERT INTO questions_organisations_action_verite (organisation_id,numero,action_question_id,action_contenu,verite_question_id,verite_contenu) VALUES (?,?,?,?,?,?)');
            foreach($categories as $category){
                $questions->execute([$category,'action']);$actions=$questions->fetchAll();
                $questions->execute([$category,'verite']);$truths=$questions->fetchAll();
                shuffle($actions);shuffle($truths);$total=min(count($actions),count($truths));
                $revision->execute([$category]);$version=(int)$revision->fetchColumn();$insertOrg->execute([$category,$version,$adminId]);$organizationId=(int)$db->lastInsertId();
                for($i=0;$i<$total;$i++)$insertSlot->execute([$organizationId,$i+1,$actions[$i]['id'],$actions[$i]['contenu'],$truths[$i]['id'],$truths[$i]['contenu']]);
                $created[$category]=$total;
            }
            if($lastRotationDate!==null)$db->prepare('UPDATE parametres_action_verite SET dernier_renouvellement=? WHERE id=1')->execute([$lastRotationDate]);
            $db->commit();return $created;
        }catch(\Throwable $error){if($db->inTransaction())$db->rollBack();throw $error;}
    }
}
