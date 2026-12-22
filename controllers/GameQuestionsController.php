<?php
declare(strict_types=1);

namespace SecretMe\Controllers;

use PDO;
use PDOException;
use SecretMe\Core\Controller;
use SecretMe\Core\Database;
use SecretMe\Services\GameQuestionService;
use SimpleXMLElement;
use ZipArchive;

final class GameQuestionsController extends Controller
{
    private const LABELS=['couple'=>'Couple','amitie'=>'Amitié','mixte'=>'Mixte'];

    public function index(): void
    {
        $admin=$this->admin();$db=Database::connection();GameQuestionService::ensureDailyRotation($db);
        $category=(string)($_GET['categorie']??'toutes');if($category!=='toutes'&&!in_array($category,GameQuestionService::CATEGORIES,true))$category='toutes';
        $type=(string)($_GET['type']??'tous');if(!in_array($type,['tous','action','verite'],true))$type='tous';
        $search=trim(mb_substr((string)($_GET['q']??''),0,120));$page=max(1,(int)($_GET['page']??1));$perPage=50;
        $where=[];$params=[];if($category!=='toutes'){$where[]='categorie=?';$params[]=$category;}if($type!=='tous'){$where[]='type_prompt=?';$params[]=$type;}if($search!==''){$where[]='contenu LIKE ?';$params[]='%'.addcslashes($search,'%_\\').'%';}
        $filterSql=$where?' WHERE '.implode(' AND ',$where):'';$count=$db->prepare('SELECT COUNT(*) FROM questions_action_verite'.$filterSql);$count->execute($params);$total=(int)$count->fetchColumn();$offset=($page-1)*$perPage;
        $list=$db->prepare('SELECT * FROM questions_action_verite'.$filterSql.' ORDER BY categorie,type_prompt,id DESC LIMIT '.$perPage.' OFFSET '.$offset);$list->execute($params);$questions=$list->fetchAll();
        $summary=$db->query("SELECT COUNT(*) AS total,SUM(actif=1) AS actives,SUM(actif=0) AS inactives,SUM(type_prompt='action') AS actions,SUM(type_prompt='verite') AS verites FROM questions_action_verite")->fetch();
        $categoryStats=$db->query("SELECT categorie,COUNT(*) AS total,SUM(actif=1) AS actives,SUM(type_prompt='action' AND actif=1) AS actions,SUM(type_prompt='verite' AND actif=1) AS verites FROM questions_action_verite GROUP BY categorie")->fetchAll();
        $byCategory=[];foreach($categoryStats as $row)$byCategory[$row['categorie']]=$row;
        $availability=GameQuestionService::availability($db);$schedule=GameQuestionService::schedule($db);$editId=max(0,(int)($_GET['modifier']??0));$editing=null;
        if($editId){$stmt=$db->prepare('SELECT * FROM questions_action_verite WHERE id=?');$stmt->execute([$editId]);$editing=$stmt->fetch()?:null;}
        $importErrors=$_SESSION['game_import_errors']??[];unset($_SESSION['game_import_errors']);
        $this->render('game-questions/admin-games',compact('admin','category','type','search','page','perPage','total','questions','summary','byCategory','availability','schedule','editing','importErrors'));
    }

    public function action(): void
    {
        $this->verifyCsrf();$admin=$this->admin();$db=Database::connection();GameQuestionService::ensureDailyRotation($db);$action=(string)($_POST['action']??'');$id=max(0,(int)($_POST['id']??0));
        if($action==='horaire'){$time=(string)($_POST['heure_renouvellement']??'');if(!preg_match('/\A(?:[01]\d|2[0-3]):[0-5]\d\z/',$time)){$this->flash('Choisis une heure valide au format HH:MM.','error');$this->redirect('game-questions');}$stmt=$db->prepare('UPDATE parametres_action_verite SET heure_renouvellement=?,modifie_par=? WHERE id=1');$stmt->execute([$time.':00',$admin['id']]);$this->flash('L’heure quotidienne de réorganisation est enregistrée.');$this->redirect('game-questions');}
        if($action==='enregistrer'){$this->saveQuestion($db,$admin,$id);}
        if(in_array($action,['activer','desactiver','supprimer'],true)){$this->manageQuestion($db,$admin,$id,$action);}
        $this->flash('Action inconnue.','error');$this->redirect('game-questions');
    }

    public function renew(): void
    {
        $this->verifyCsrf();$admin=$this->admin();$created=GameQuestionService::rotateAll(Database::connection(),(int)$admin['id']);$summary=[];
        foreach(self::LABELS as $category=>$label)$summary[]=$label.' : '.(int)($created[$category]??0).' paire(s)';
        $this->flash('Nouvelle organisation créée. '.implode(' · ',$summary));$this->redirect('game-questions');
    }

    public function import(): void
    {
        $this->verifyCsrf();$admin=$this->admin();$db=Database::connection();GameQuestionService::ensureDailyRotation($db);$file=$_FILES['fichier']??null;
        if(!$file||!is_array($file)||($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||empty($file['tmp_name'])||!is_uploaded_file((string)$file['tmp_name'])){$this->flash('Choisis un fichier CSV ou Excel valide.','error');$this->redirect('game-questions');}
        if((int)($file['size']??0)>5_000_000){$this->flash('Le fichier dépasse la limite de 5 Mo.','error');$this->redirect('game-questions');}
        $extension=strtolower(pathinfo((string)($file['name']??''),PATHINFO_EXTENSION));
        try{$rows=match($extension){'csv'=>$this->readCsv((string)$file['tmp_name']),'xlsx'=>$this->readXlsx((string)$file['tmp_name']),default=>throw new \InvalidArgumentException('Le fichier doit être au format CSV ou XLSX.')};}
        catch(\Throwable $error){$this->flash($error->getMessage(),'error');$this->redirect('game-questions');}
        if(count($rows)>3000){$this->flash('Un import est limité à 3 000 lignes à la fois.','error');$this->redirect('game-questions');}
        [$questions,$errors]=$this->validateRows($rows,$db);
        if($errors){$_SESSION['game_import_errors']=array_slice($errors,0,30);$this->flash('Import annulé : corrige les lignes signalées avant de recommencer.','error');$this->redirect('game-questions');}
        if(!$questions){$this->flash('Le fichier ne contient aucune question à importer.','notice');$this->redirect('game-questions');}
        $db->beginTransaction();
        try{$insert=$db->prepare('INSERT INTO questions_action_verite (categorie,type_prompt,contenu,empreinte,actif) VALUES (?,?,?,?,?)');foreach($questions as $question)$insert->execute([$question['categorie'],$question['type_prompt'],$question['contenu'],$question['empreinte'],$question['actif']]);$db->commit();}
        catch(PDOException $error){if($db->inTransaction())$db->rollBack();if((string)$error->getCode()==='23000'){$this->flash('Import annulé : une question existe déjà dans cette catégorie et ce type.','error');$this->redirect('game-questions');}throw $error;}
        GameQuestionService::rotateCategories($db,array_column($questions,'categorie'),(int)$admin['id']);$this->flash(count($questions).' question(s) importée(s). Les nouvelles grilles sont prêtes pour les prochaines parties.');$this->redirect('game-questions');
    }

    private function saveQuestion(PDO $db,array $admin,int $id): never
    {
        $category=(string)($_POST['categorie']??'');$type=(string)($_POST['type_prompt']??'');$content=trim((string)($_POST['contenu']??''));$active=isset($_POST['actif'])?1:0;
        if(!in_array($category,GameQuestionService::CATEGORIES,true)||!in_array($type,['action','verite'],true)||mb_strlen($content)<3||mb_strlen($content)>1000){$this->flash('Choisis une catégorie, un type et un contenu de 3 à 1 000 caractères.','error');$this->redirect('game-questions',$id?['modifier'=>$id]:[]);}
        $fingerprint=self::fingerprint($content);$duplicate=$db->prepare('SELECT id FROM questions_action_verite WHERE categorie=? AND type_prompt=? AND empreinte=? AND id<>? LIMIT 1');$duplicate->execute([$category,$type,$fingerprint,$id]);
        if($duplicate->fetchColumn()){$this->flash('Une question identique existe déjà dans cette catégorie et ce type.','error');$this->redirect('game-questions',$id?['modifier'=>$id]:[]);}
        $affected=[$category];
        if($id){$old=$db->prepare('SELECT categorie FROM questions_action_verite WHERE id=?');$old->execute([$id]);$oldCategory=$old->fetchColumn();if(!$oldCategory){$this->flash('Cette question n’existe plus.','error');$this->redirect('game-questions');}$affected[]=(string)$oldCategory;$db->prepare('UPDATE questions_action_verite SET categorie=?,type_prompt=?,contenu=?,empreinte=?,actif=? WHERE id=?')->execute([$category,$type,$content,$fingerprint,$active,$id]);}
        else $db->prepare('INSERT INTO questions_action_verite (categorie,type_prompt,contenu,empreinte,actif) VALUES (?,?,?,?,?)')->execute([$category,$type,$content,$fingerprint,$active]);
        GameQuestionService::rotateCategories($db,$affected,(int)$admin['id']);$this->flash($id?'Question mise à jour.':'Question ajoutée. Les nouvelles grilles sont prêtes pour les prochaines parties.');$this->redirect('game-questions',['categorie'=>$category]);
    }

    private function manageQuestion(PDO $db,array $admin,int $id,string $action): never
    {
        $stmt=$db->prepare('SELECT categorie FROM questions_action_verite WHERE id=?');$stmt->execute([$id]);$category=$stmt->fetchColumn();if(!$category){$this->flash('Cette question n’existe plus.','error');$this->redirect('game-questions');}
        if($action==='supprimer'){$used=$db->prepare('SELECT 1 FROM questions_organisations_action_verite WHERE action_question_id=? OR verite_question_id=? LIMIT 1');$used->execute([$id,$id]);if($used->fetchColumn()){$db->prepare('UPDATE questions_action_verite SET actif=0 WHERE id=?')->execute([$id]);$message='Cette question figure dans une ancienne grille : elle a été désactivée pour préserver les parties enregistrées.';}else{$db->prepare('DELETE FROM questions_action_verite WHERE id=?')->execute([$id]);$message='Question supprimée.';}}
        else{$active=$action==='activer'?1:0;$db->prepare('UPDATE questions_action_verite SET actif=? WHERE id=?')->execute([$active,$id]);$message=$active?'Question activée.':'Question désactivée.';}
        GameQuestionService::rotateCategories($db,[(string)$category],(int)$admin['id']);$this->flash($message);$this->redirect('game-questions',['categorie'=>$category]);
    }

    private function validateRows(array $rows,PDO $db): array
    {
        if(!$rows)return [[],['Le fichier est vide.']];$header=array_map(self::normalizeHeader(...),array_shift($rows));
        $categoryColumn=self::headerIndex($header,['categorie','category']);$typeColumn=self::headerIndex($header,['type','type_prompt']);$contentColumn=self::headerIndex($header,['contenu','question','defi','question_ou_defi']);$activeColumn=self::headerIndex($header,['actif','active','statut']);
        if($categoryColumn===null||$typeColumn===null||$contentColumn===null)return [[],['Colonnes requises : categorie, type, contenu. La colonne actif est facultative.']];
        $exists=$db->prepare('SELECT 1 FROM questions_action_verite WHERE categorie=? AND type_prompt=? AND empreinte=? LIMIT 1');$questions=[];$errors=[];$seen=[];
        foreach($rows as $index=>$row){$line=$index+2;if(!is_array($row)||!array_filter($row,static fn($value):bool=>trim((string)$value)!==''))continue;
            $category=self::normalizeCategory((string)($row[$categoryColumn]??''));$type=self::normalizeType((string)($row[$typeColumn]??''));$content=trim(preg_replace('/\s+/u',' ',(string)($row[$contentColumn]??''))??'');$active=$activeColumn===null?1:self::normalizeActive((string)($row[$activeColumn]??''));
            if($category===null){$errors[]="Ligne $line : catégorie inconnue.";continue;}if($type===null){$errors[]="Ligne $line : type attendu, Action ou Vérité.";continue;}if(mb_strlen($content)<3||mb_strlen($content)>1000){$errors[]="Ligne $line : le contenu doit compter de 3 à 1 000 caractères.";continue;}if($active===null){$errors[]="Ligne $line : statut actif/inactif invalide.";continue;}
            $hash=self::fingerprint($content);$key=$category.'|'.$type.'|'.$hash;if(isset($seen[$key])){$errors[]="Ligne $line : doublon avec la ligne {$seen[$key]}.";continue;}$seen[$key]=$line;$exists->execute([$category,$type,$hash]);if($exists->fetchColumn()){$errors[]="Ligne $line : une question identique est déjà enregistrée.";continue;}
            $questions[]=['categorie'=>$category,'type_prompt'=>$type,'contenu'=>$content,'empreinte'=>$hash,'actif'=>$active];
        }
        return $errors?[[],$errors]:[$questions,[]];
    }

    private function readCsv(string $path): array
    {
        $handle=fopen($path,'rb');if(!$handle)throw new \InvalidArgumentException('Le fichier CSV ne peut pas être lu.');$delimiters=[';',',',"\t"];$best=';';$maxColumns=0;
        foreach($delimiters as $delimiter){rewind($handle);$line=fgetcsv($handle,0,$delimiter,'"','');$count=is_array($line)?count($line):0;if($count>$maxColumns){$maxColumns=$count;$best=$delimiter;}}
        rewind($handle);$rows=[];while(($line=fgetcsv($handle,0,$best,'"',''))!==false){if(isset($line[0])&&str_starts_with((string)$line[0],"\xEF\xBB\xBF"))$line[0]=substr((string)$line[0],3);$rows[]=$line;}fclose($handle);return $rows;
    }

    private function readXlsx(string $path): array
    {
        if(!class_exists(ZipArchive::class))throw new \InvalidArgumentException('L’extension PHP ZipArchive est requise pour importer un fichier Excel.');$zip=new ZipArchive();if($zip->open($path)!==true)throw new \InvalidArgumentException('Le fichier Excel est illisible.');
        try{$sheet=$zip->getFromName('xl/worksheets/sheet1.xml');if($sheet===false)throw new \InvalidArgumentException('Le classeur ne contient pas de première feuille lisible.');$namespace='http://schemas.openxmlformats.org/spreadsheetml/2006/main';$shared=[];$sharedXml=$zip->getFromName('xl/sharedStrings.xml');
            if($sharedXml!==false){$strings=self::parseXml($sharedXml);$strings->registerXPathNamespace('x',$namespace);foreach($strings->xpath('//x:si')?:[] as $item)$shared[]=implode('',array_map('strval',$item->xpath('.//x:t')?:[]));}
            $xml=self::parseXml($sheet);$xml->registerXPathNamespace('x',$namespace);$rows=[];
            foreach($xml->xpath('//x:sheetData/x:row')?:[] as $rowXml){$row=[];foreach($rowXml->xpath('x:c')?:[] as $cell){$attributes=$cell->attributes();$reference=(string)($attributes['r']??'');if(!preg_match('/\A([A-Z]+)/',$reference,$match))continue;$column=0;foreach(str_split($match[1]) as $letter)$column=$column*26+ord($letter)-64;$column--;$kind=(string)($attributes['t']??'');$value='';$valueNode=$cell->xpath('x:v');if($kind==='s'&&$valueNode)$value=$shared[(int)(string)$valueNode[0]]??'';elseif($kind==='inlineStr')$value=implode('',array_map('strval',$cell->xpath('x:is//x:t')?:[]));elseif($valueNode)$value=(string)$valueNode[0];$row[$column]=$value;}
                if($row){$max=max(array_keys($row));$rows[]=array_map(static fn(int $i):string=>(string)($row[$i]??''),range(0,$max));}else $rows[]=[];}
            return $rows;
        }finally{$zip->close();}
    }

    private static function parseXml(string $xml): SimpleXMLElement
    {
        $parsed=simplexml_load_string($xml,SimpleXMLElement::class,LIBXML_NONET|LIBXML_NOBLANKS);if(!$parsed)throw new \InvalidArgumentException('Le fichier Excel contient une feuille XML invalide.');return $parsed;
    }

    private static function normalizeHeader(string $header): string
    {
        $header=mb_strtolower(trim($header));$header=strtr($header,['é'=>'e','è'=>'e','ê'=>'e','ë'=>'e','à'=>'a','â'=>'a','ä'=>'a','î'=>'i','ï'=>'i','ô'=>'o','ö'=>'o','ù'=>'u','û'=>'u','ü'=>'u','ç'=>'c']);return trim(preg_replace('/[^a-z0-9]+/','_', $header)??'','_');
    }

    private static function headerIndex(array $header,array $aliases): ?int
    {
        foreach($header as $index=>$name)if(in_array($name,$aliases,true))return (int)$index;return null;
    }

    private static function normalizeCategory(string $value): ?string
    {
        return match(self::normalizeHeader($value)){'couple'=>'couple','amitie','amities'=>'amitie','mixte'=>'mixte',default=>null};
    }

    private static function normalizeType(string $value): ?string
    {
        return match(self::normalizeHeader($value)){'action'=>'action','verite','truth'=>'verite',default=>null};
    }

    private static function normalizeActive(string $value): ?int
    {
        return match(self::normalizeHeader($value)){'1','oui','yes','actif','active',''=>1,'0','non','no','inactif','inactive','desactive','desactivee'=>0,default=>null};
    }

    private static function fingerprint(string $content): string
    {
        $normalized=mb_strtolower(trim(preg_replace('/\s+/u',' ',$content)??$content),'UTF-8');return hash('sha256',$normalized);
    }

    private function admin(): array
    {
        $user=$this->requireAuth();if(($user['role']??'')!=='administrateur'){http_response_code(403);$this->render('shared/forbidden');exit;}return $user;
    }
}
