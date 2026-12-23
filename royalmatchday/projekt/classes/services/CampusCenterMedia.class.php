<?php

final class CampusCenterMedia {
    public static function sites(DbConnection $db,int $club,bool $public): array {
        $filter = $public ? ' AND S.public=1' : '';
        $coverFilter = $public ? ' AND M.public=1' : '';
        return CampusCenterService::rows($db,"SELECT S.*,
            (SELECT id FROM campus_v3_media M WHERE M.site_id=S.id AND M.club_id=S.club_id AND M.cover=1$coverFilter ORDER BY id DESC LIMIT 1) AS cover_id,
            (SELECT crop_x FROM campus_v3_media M WHERE M.site_id=S.id AND M.club_id=S.club_id AND M.cover=1$coverFilter ORDER BY id DESC LIMIT 1) AS crop_x,
            (SELECT crop_y FROM campus_v3_media M WHERE M.site_id=S.id AND M.club_id=S.club_id AND M.cover=1$coverFilter ORDER BY id DESC LIMIT 1) AS crop_y
            FROM campus_v3_site S WHERE S.club_id=$club$filter ORDER BY S.id");
    }

    public static function media(DbConnection $db,int $club,bool $public): array {
        $conditions = $public ? ' AND M.public=1 AND S.public=1' : '';
        return CampusCenterService::rows($db,"SELECT M.id,M.title,M.site_id,M.building_type,M.public,M.cover,M.crop_x,M.crop_y,S.name AS site_name,S.type
            FROM campus_v3_media M JOIN campus_v3_site S ON S.id=M.site_id AND S.club_id=M.club_id WHERE M.club_id=$club$conditions ORDER BY M.id DESC");
    }

    public static function saveSite(DbConnection $db,int $club,array $input,bool $admin=false): int {
        $site = self::integer($input['site_id'] ?? 0,0,PHP_INT_MAX,'Standort');
        $name = self::line($input['name'] ?? '',90,true);
        $location = self::line($input['place'] ?? '',120);
        $description = self::line($input['description'] ?? '',600);
        $type = $input['site_type'] ?? '';
        if (!is_string($type) || !isset(CampusCenterService::SITE_TYPES[$type])) throw new RuntimeException('Bitte wähle eine Standortart.');
        $data = ['name'=>$name,'place'=>$location,'description'=>$description,'type'=>$type,'public'=>!empty($input['public'])?1:0];
        if ($admin) {
            $asset = self::line($input['admin_image'] ?? '',180);
            if ($asset !== '' && (!preg_match('~^(?:img|uploads)/[a-zA-Z0-9_/-]+[.](?:png|jpe?g|webp)$~iD',$asset) ||
                !is_file(BASE_FOLDER.'/'.$asset))) throw new RuntimeException('Bitte gib den Pfad eines vorhandenen offiziellen Bildes an.');
            $data['admin_image']=$asset;
        }
        if ($site > 0) {
            self::site($db,$club,$site);
            $db->queryUpdate($data,'campus_v3_site','id=%d AND club_id=%d',[$site,$club]);
            return $site;
        }
        if (count(self::sites($db,$club,false)) >= 10) throw new RuntimeException('Pro Verein sind bis zu zehn Standorte möglich.');
        $db->queryInsert($data+['club_id'=>$club],'campus_v3_site');
        return (int)$db->getLastInsertedId();
    }

    public static function site(DbConnection $db,int $club,int $id): array {
        $site = CampusCenterService::rows($db,"SELECT * FROM campus_v3_site WHERE id=$id AND club_id=$club")[0] ?? null;
        if (!$site) throw new RuntimeException('Dieser Standort ist nicht verfügbar.');
        return $site;
    }

    public static function readImage(DbConnection $db,int $id,int $manager,bool $thumbnail): ?string {
        $column=$thumbnail ? 'thumb' : 'image';
        $row=CampusCenterService::rows($db,"SELECT M.$column AS bytes FROM campus_v3_media M
            JOIN campus_v3_site S ON S.id=M.site_id AND S.club_id=M.club_id
            JOIN verein V ON V.id=M.club_id AND V.status=1
            LEFT JOIN verein P ON P.id=V.parent_club_id AND V.is_reserve=1
            WHERE M.id=$id AND ((M.public=1 AND S.public=1) OR (COALESCE(P.user_id,V.user_id)=$manager AND $manager>0))")[0] ?? null;
        return $row['bytes'] ?? null;
    }

    public static function data(array $file): array {
        $max = max(1,min(20,(int)getConfig('campus_v3_max_image_mb',10))) * 1024 * 1024;
        if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '') ||
            ($file['size'] ?? 0)<1 || $file['size']>$max) throw new RuntimeException('Der Upload fehlt oder überschreitet die erlaubte Dateigröße.');
        $info = @getimagesize($file['tmp_name']);
        if (!in_array($info['mime'] ?? '',['image/jpeg','image/png','image/webp'],true) ||
            $info[0]<1 || $info[1]<1 || $info[0]*$info[1]>20000000) throw new RuntimeException('Erlaubt sind JPG, PNG und WebP bis 20 Megapixel.');
        if (!function_exists('imagewebp')) throw new RuntimeException('Für den Vereinsbild-Upload muss GD mit WebP-Unterstützung aktiv sein.');
        $source = @imagecreatefromstring(file_get_contents($file['tmp_name']));
        if (!$source) throw new RuntimeException('Die Bilddatei kann nicht gelesen werden.');
        $result = [];
        foreach ([1600,480] as $maximum) {
            $scale = min(1,$maximum/max($info[0],$info[1]));
            $width = max(1,(int)round($info[0]*$scale));
            $height = max(1,(int)round($info[1]*$scale));
            $image = imagecreatetruecolor($width,$height);
            imagealphablending($image,false);
            imagesavealpha($image,true);
            imagecopyresampled($image,$source,0,0,0,0,$width,$height,$info[0],$info[1]);
            ob_start();
            imagewebp($image,null,83);
            $bytes = ob_get_clean();
            imagedestroy($image);
            if (!$bytes) throw new RuntimeException('Das Bild konnte nicht komprimiert werden.');
            $result[]=$bytes;
        }
        imagedestroy($source);
        return $result;
    }

    public static function saveImage(DbConnection $db,int $club,array $input,?array $bytes): void {
        $site = self::integer($input['site_id'] ?? 0,1,PHP_INT_MAX,'Standort');
        self::site($db,$club,$site);
        $id = self::integer($input['image_id'] ?? 0,0,PHP_INT_MAX,'Bild');
        $type = self::line($input['building_type'] ?? '',32);
        if ($type !== '') {
            $catalog = CampusCenterService::catalog($db,$club,getNowAsTimestamp());
            if (empty($catalog['cards'][$type]['current']) || empty($catalog['cards'][$type]['allow_images'])) {
                throw new RuntimeException('Für dieses Gebäude sind derzeit keine individuellen Bilder zugelassen.');
            }
        }
        $cover = empty($input['cover']) ? 0 : 1;
        $public = empty($input['public']) ? 0 : 1;
        $title = self::line($input['title'] ?? '',90,true);
        $x = self::integer($input['crop_x'] ?? 50,0,100,'Horizontaler Bildausschnitt');
        $y = self::integer($input['crop_y'] ?? 50,0,100,'Vertikaler Bildausschnitt');
        $c = $db->connection;
        if ($id && !CampusCenterService::rows($db,"SELECT id FROM campus_v3_media WHERE id=$id AND club_id=$club")) {
            throw new RuntimeException('Das Bild gehört nicht zu diesem Verein.');
        }
        if (!$id && (!$bytes || count(self::media($db,$club,false)) >= max(1,min(40,(int)getConfig('campus_v3_max_images',12))))) {
            throw new RuntimeException('Bitte wähle ein Bild und beachte das Galerielimit.');
        }
        if ($cover) $db->queryUpdate(['cover'=>0],'campus_v3_media','club_id=%d AND site_id=%d',[$club,$site]);
        $meta = ['site_id'=>$site,'title'=>$title,'building_type'=>$type,'public'=>$public,'cover'=>$cover,'crop_x'=>$x,'crop_y'=>$y];
        if ($id) {
            $db->queryUpdate($meta,'campus_v3_media','club_id=%d AND id=%d',[$club,$id]);
            if (!$bytes) return;
            $stmt=$c->prepare('UPDATE campus_v3_media SET image=?,thumb=? WHERE club_id=? AND id=?');
            [$image,$thumb]=$bytes;
            $stmt->bind_param('ssii',$image,$thumb,$club,$id);
        } else {
            $stmt=$c->prepare('INSERT INTO campus_v3_media (site_id,title,building_type,public,cover,crop_x,crop_y,club_id,image,thumb) VALUES(?,?,?,?,?,?,?,?,?,?)');
            [$image,$thumb]=$bytes;
            $stmt->bind_param('issiiiiiss',$site,$title,$type,$public,$cover,$x,$y,$club,$image,$thumb);
        }
        $stmt->execute();
        $stmt->close();
    }

    public static function line(mixed $raw,int $length,bool $required=false): string {
        if (!is_string($raw) || !mb_check_encoding($raw,'UTF-8')) throw new RuntimeException('Ungültiger Text.');
        $value = trim($raw);
        if (($required && $value==='') || mb_strlen($value)>$length || preg_match('/[\x00-\x1f\x7f]/',$value)) throw new RuntimeException('Bitte prüfe die Textlänge und Eingabe.');
        return $value;
    }

    public static function integer(mixed $raw,int $min,int $max,string $name): int {
        $checked = filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min,'max_range'=>$max]]);
        if ($checked===false) throw new RuntimeException('Ungültiger Wert für ' . $name . '.');
        return $checked;
    }
}

