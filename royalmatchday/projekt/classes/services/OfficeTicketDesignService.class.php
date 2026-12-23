<?php
/** Shared ticket assets; dynamic match information always remains HTML. */
final class OfficeTicketDesignService {
    public const MIGRATION = '202611180002';
    public static function migrate($db): void {
        $sql=file_get_contents(dirname(__DIR__,2).'/install/migrations/202611180002_office_ticket_design.sql');
        if(!$db->connection->query($sql))throw new RuntimeException('Ticketmigration fehlgeschlagen.');
    }
    public static function rows($db,array $ids): array {
        $ids=array_values(array_unique(array_filter(array_map('intval',$ids),static fn($id)=>$id>0)));
        if(!$ids)return [];
        try{$r=$db->connection->query('SELECT club_id,variant,picture FROM office_ticket_design WHERE club_id IN ('.implode(',',$ids).')');if(!$r)return [];return array_column($r->fetch_all(MYSQLI_ASSOC),null,'club_id');}
        catch(Throwable $error){return [];}
    }
    public static function imagePath(string $folder,string $file,string $context=''): string {
        if($file===''||str_contains($file,'/')||str_contains($file,'\\')||!preg_match('/\.(png|jpe?g|webp|gif)$/iD',$file))return '';
        return rtrim($context,'/').'/uploads/'.$folder.'/'.rawurlencode($file);
    }
    public static function background(array $design,string $stadiumPicture,string $context=''): string {
        $variant=$design['variant']??($stadiumPicture!==''?'stadium':'standard');
        if($variant==='custom'){
            $file=(string)($design['picture']??'');
            if(preg_match('/^[a-f0-9]{32}\.(webp|jpg)$/D',$file)&&is_file(dirname(__DIR__,2).'/uploads/office-tickets/'.$file))return self::imagePath('office-tickets',$file,$context);
        }
        if($variant!=='standard'&&$stadiumPicture!==''){
            $path=self::imagePath('stadium',$stadiumPicture,$context);
            if($path!=='')return $path;
        }
        return rtrim($context,'/').'/img/assets/stadium/asset_stadium_default_large_night.webp';
    }
    /** Validate pixels as well as MIME/size, then re-encode; never keep executable upload bytes. */
    public static function upload(array $file): string {
        if(($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||!is_uploaded_file($file['tmp_name']??'')||(int)($file['size']??0)>5242880)throw new InvalidArgumentException('Bitte ein Bild mit maximal 5 MB hochladen.');
        $tmp=$file['tmp_name'];$mime=(new finfo(FILEINFO_MIME_TYPE))->file($tmp);$size=@getimagesize($tmp);
        if(!in_array($mime,['image/jpeg','image/png','image/webp'],true)||!$size)throw new InvalidArgumentException('Erlaubt sind echte JPG-, PNG- und WebP-Bilder.');
        [$w,$h]=$size;
        if($w<800||$h<240||$w>4800||$h>2400||$w*$h>10000000||$w/$h<1.5||$w/$h>5)throw new InvalidArgumentException('Bildformat: mindestens 800 × 240, höchstens 4800 × 2400 Pixel; Seitenverhältnis 1,5:1 bis 5:1.');
        if(!function_exists('imagecreatefromstring'))throw new RuntimeException('Die GD-Bilderweiterung wird für sichere Ticketuploads benötigt.');
        $image=@imagecreatefromstring(file_get_contents($tmp));if(!$image)throw new InvalidArgumentException('Das Bild konnte nicht gelesen werden.');
        $dir=dirname(__DIR__,2).'/uploads/office-tickets';
        if(!is_dir($dir)&&!mkdir($dir,0755,true))throw new RuntimeException('Ticketverzeichnis nicht beschreibbar.');
        $webp=function_exists('imagewebp');$name=bin2hex(random_bytes(16)).($webp?'.webp':'.jpg');
        $ok=$webp?imagewebp($image,$dir.'/'.$name,88):imagejpeg($image,$dir.'/'.$name,88);imagedestroy($image);
        if(!$ok){self::removeFile($name);throw new RuntimeException('Ticketbild konnte nicht gespeichert werden.');}
        return $name;
    }
    public static function save($db,int $clubId,string $variant,?array $file,int $adminId,bool $reset=false): void {
        if($clubId<1||!in_array($variant,['standard','stadium','custom'],true))throw new InvalidArgumentException('Verein und gültige Ticketvariante auswählen.');
        $check=$db->connection->prepare('SELECT id FROM verein WHERE id=?');$check->bind_param('i',$clubId);$check->execute();$exists=$check->get_result()->fetch_assoc();$check->close();if(!$exists)throw new InvalidArgumentException('Verein nicht gefunden.');
        $old=self::rows($db,[$clubId])[$clubId]??[];$newFile='';$picture=(string)($old['picture']??'');
        if($reset){$variant='standard';$picture='';}
        elseif($file&&($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){$newFile=self::upload($file);$picture=$newFile;}
        if($variant==='custom'&&($picture===''||!is_file(dirname(__DIR__,2).'/uploads/office-tickets/'.$picture)))throw new InvalidArgumentException('Für ein individuelles Ticket bitte zuerst ein Bild hochladen.');
        try{
            $s=$db->connection->prepare('INSERT INTO office_ticket_design(club_id,variant,picture,updated_by,updated_at) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE variant=VALUES(variant),picture=VALUES(picture),updated_by=VALUES(updated_by),updated_at=VALUES(updated_at)');
            if(!$s)throw new RuntimeException('Ticketmigration '.self::MIGRATION.' fehlt.');$now=time();$s->bind_param('issii',$clubId,$variant,$picture,$adminId,$now);$s->execute();$s->close();
        }catch(Throwable $error){if($newFile!=='')self::removeFile($newFile);throw $error;}
        if(($reset||$newFile!=='')&&!empty($old['picture'])&&$old['picture']!==$picture)self::removeFile((string)$old['picture']);
    }
    private static function removeFile(string $file): void {
        if(!preg_match('/^[a-f0-9]{32}\.(webp|jpg)$/D',$file))return;
        $base=dirname(__DIR__,2).'/uploads/office-tickets';$target=$base.'/'.$file;
        if(is_file($target)&&!is_link($target))unlink($target);
    }
}
