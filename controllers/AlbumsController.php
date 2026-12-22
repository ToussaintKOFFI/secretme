<?php
declare(strict_types=1);

namespace SecretMe\Controllers;

use DateTimeImmutable;
use InvalidArgumentException;
use RuntimeException;
use SecretMe\Core\Controller;
use SecretMe\Core\Database;
use SecretMe\Services\RealtimeService;

final class AlbumsController extends Controller
{
    private const MAX_PHOTO_BYTES = 6291456;
    private const PHOTO_TYPES = ['image/jpeg','image/png','image/webp'];

    public function index(): void
    {
        $user=$this->requireAuth();$db=Database::connection();
        $calendars=$db->prepare('SELECT c.id,c.nom FROM calendriers c JOIN membres_calendriers mc ON mc.calendrier_id=c.id WHERE mc.utilisateur_id=? AND mc.role IN (\'createur\',\'administrateur\',\'editeur\') ORDER BY c.nom');$calendars->execute([$user['id']]);$calendars=$calendars->fetchAll();
        $stmt=$db->prepare('SELECT a.id,a.titre,a.description,a.cree_le,c.nom AS calendrier,COUNT(s.id) AS souvenirs,
                (SELECT s2.id FROM souvenirs_albums s2 WHERE s2.album_id=a.id AND s2.media_fichier IS NOT NULL ORDER BY s2.cree_le DESC LIMIT 1) AS couverture
            FROM albums a JOIN calendriers c ON c.id=a.calendrier_id JOIN membres_calendriers mc ON mc.calendrier_id=c.id AND mc.utilisateur_id=? LEFT JOIN souvenirs_albums s ON s.album_id=a.id GROUP BY a.id ORDER BY a.modifie_le DESC');$stmt->execute([$user['id']]);$albums=$stmt->fetchAll();
        $this->render('albums/albums',compact('calendars','albums'));
    }

    public function show(): void
    {
        $user=$this->requireAuth();$db=Database::connection();$id=(int)($_GET['id']??0);
        $stmt=$db->prepare('SELECT a.id,a.calendrier_id,a.createur_id,a.titre,a.description,c.nom AS calendrier FROM albums a JOIN calendriers c ON c.id=a.calendrier_id JOIN membres_calendriers mc ON mc.calendrier_id=c.id AND mc.utilisateur_id=? WHERE a.id=? LIMIT 1');$stmt->execute([$user['id'],$id]);$album=$stmt->fetch();
        if(!$album){$this->flash('Cet album ne t’est pas accessible.','error');$this->redirect('albums');}
        $memories=$db->prepare('SELECT s.id,s.titre,s.contenu,s.date_souvenir,s.lieu,s.media_fichier,s.cree_le,u.pseudonyme,p.nom_affiche FROM souvenirs_albums s JOIN utilisateurs u ON u.id=s.utilisateur_id LEFT JOIN profils p ON p.utilisateur_id=u.id WHERE s.album_id=? ORDER BY COALESCE(s.date_souvenir,DATE(s.cree_le)) DESC,s.cree_le DESC');$memories->execute([$id]);$memories=$memories->fetchAll();
        $this->render('albums/album',compact('album','memories'));
    }

    public function photo(): void
    {
        $user=$this->requireAuth();$db=Database::connection();$id=(int)($_GET['souvenir']??0);
        $stmt=$db->prepare('SELECT s.media_fichier,s.media_type,s.media_octets FROM souvenirs_albums s JOIN albums a ON a.id=s.album_id JOIN membres_calendriers mc ON mc.calendrier_id=a.calendrier_id AND mc.utilisateur_id=? WHERE s.id=? LIMIT 1');$stmt->execute([$user['id'],$id]);$photo=$stmt->fetch();
        if(!$photo||!preg_match('/\A[a-f0-9]{48}\z/i',(string)$photo['media_fichier'])||!in_array($photo['media_type'],self::PHOTO_TYPES,true)){$this->notFound();return;}
        $path=dirname(__DIR__).'/storage/albums/'.$photo['media_fichier'];
        if(!is_file($path)){http_response_code(404);exit;}
        header('Content-Type: '.$photo['media_type']);header('Content-Length: '.(int)$photo['media_octets']);header('Cache-Control: private, no-store, max-age=0');header('Content-Disposition: inline; filename="souvenir"');
        readfile($path);exit;
    }

    public function action(): void
    {
        $this->verifyCsrf();$user=$this->requireAuth();$action=(string)($_POST['action']??'');$db=Database::connection();
        if($action==='creer_album'){
            $calendarId=(int)($_POST['calendrier_id']??0);$title=$this->input('titre',120);$description=$this->input('description',500);$allowed=$db->prepare('SELECT 1 FROM membres_calendriers WHERE calendrier_id=? AND utilisateur_id=? AND role IN (\'createur\',\'administrateur\',\'editeur\')');$allowed->execute([$calendarId,$user['id']]);
            if(!$allowed->fetchColumn()||mb_strlen($title)<2){$this->flash('Choisis un calendrier où tu peux ajouter un album et donne-lui un nom.','error');$this->redirect('albums');}
            $db->prepare('INSERT INTO albums (calendrier_id,createur_id,titre,description) VALUES (?,?,?,?)')->execute([$calendarId,$user['id'],$title,$description]);$id=(int)$db->lastInsertId();$this->publishAlbumUpdate($db,$id,$calendarId,(int)$user['id']);$this->flash('Ton album est créé. Ajoute le premier souvenir.');$this->redirect('album',['id'=>$id]);
        }
        if($action==='ajouter_souvenir'){
            $albumId=(int)($_POST['album_id']??0);$title=$this->input('titre',120);$content=$this->input('contenu',1000);$place=$this->input('lieu',180);$date=trim((string)($_POST['date_souvenir']??''));
            $allowed=$db->prepare('SELECT a.id,a.calendrier_id FROM albums a JOIN membres_calendriers mc ON mc.calendrier_id=a.calendrier_id WHERE a.id=? AND mc.utilisateur_id=?');$allowed->execute([$albumId,$user['id']]);$album=$allowed->fetch();
            if(!$album||mb_strlen($title)<2){$this->flash('Vérifie le titre et l’accès à cet album.','error');$this->redirect('album',['id'=>$albumId]);}
            $dateValue=null;
            if($date!==''){$parsed=DateTimeImmutable::createFromFormat('!Y-m-d',$date);$errors=DateTimeImmutable::getLastErrors();if(!$parsed||(is_array($errors)&&($errors['warning_count']||$errors['error_count']))){$this->flash('La date du souvenir n’est pas valide.','error');$this->redirect('album',['id'=>$albumId]);}$dateValue=$parsed->format('Y-m-d');}
            $media=null;
            if(isset($_FILES['photo'])&&$_FILES['photo']['error']!==UPLOAD_ERR_NO_FILE){
                try{$media=$this->storePhoto($_FILES['photo']);}
                catch(InvalidArgumentException|RuntimeException $error){$this->flash($error->getMessage(),'error');$this->redirect('album',['id'=>$albumId]);}
            }
            try{$db->prepare('INSERT INTO souvenirs_albums (album_id,utilisateur_id,titre,contenu,date_souvenir,lieu,media_fichier,media_type,media_octets) VALUES (?,?,?,?,?,?,?,?,?)')->execute([$albumId,$user['id'],$title,$content,$dateValue,$place?:null,$media['key']??null,$media['type']??null,$media['bytes']??null]);}
            catch(\Throwable $error){if($media&&is_file($media['path']))unlink($media['path']);throw $error;}
            $this->publishAlbumUpdate($db,$albumId,(int)$album['calendrier_id'],(int)$user['id']);
            $this->flash($media?'Le souvenir et sa photo sont ajoutés à l’album.':'Le souvenir est ajouté à l’album.');$this->redirect('album',['id'=>$albumId]);
        }
        $this->flash('Action inconnue.','error');$this->redirect('albums');
    }

    private function publishAlbumUpdate($db,int $albumId,int $calendarId,int $senderId): void
    {
        $stmt=$db->prepare('SELECT utilisateur_id FROM membres_calendriers WHERE calendrier_id=? AND utilisateur_id<>?');$stmt->execute([$calendarId,$senderId]);
        foreach($stmt->fetchAll(\PDO::FETCH_COLUMN) as $userId)RealtimeService::publishUser((int)$userId,'album:update',['albumId'=>$albumId,'calendarId'=>$calendarId,'senderId'=>$senderId,'url'=>'?r=album&id='.$albumId]);
    }

    private function storePhoto(array $upload): array
    {
        if(($upload['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||!is_uploaded_file((string)($upload['tmp_name']??'')))throw new InvalidArgumentException('La photo n’a pas pu être reçue. Réessaie avec un fichier plus petit.');
        $bytes=(int)($upload['size']??0);if($bytes<1||$bytes>self::MAX_PHOTO_BYTES)throw new InvalidArgumentException('Choisis une photo de 6 Mo maximum.');
        $finfo=new \finfo(FILEINFO_MIME_TYPE);$mime=$finfo->file((string)$upload['tmp_name']);$image=@getimagesize((string)$upload['tmp_name']);
        if(!in_array($mime,self::PHOTO_TYPES,true)||!$image||!in_array($image['mime']??'',self::PHOTO_TYPES,true)||($image['mime']??'')!==$mime)throw new InvalidArgumentException('Formats acceptés : JPEG, PNG ou WebP.');
        if((int)$image[0]>7000||(int)$image[1]>7000||(int)$image[0]*(int)$image[1]>40000000)throw new InvalidArgumentException('Cette image est trop grande en dimensions.');
        $directory=dirname(__DIR__).'/storage/albums';if(!is_dir($directory)&&!mkdir($directory,0770,true)&&!is_dir($directory))throw new RuntimeException('Le dossier sécurisé des photos ne peut pas être créé.');
        $key=bin2hex(random_bytes(24));$path=$directory.'/'.$key;
        if(!move_uploaded_file((string)$upload['tmp_name'],$path))throw new RuntimeException('La photo n’a pas pu être enregistrée. Vérifie les droits du dossier du projet.');
        return ['key'=>$key,'type'=>$mime,'bytes'=>$bytes,'path'=>$path];
    }
}
