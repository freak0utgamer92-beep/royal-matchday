<?php

final class FmtvAwardPortrait {
    public const MIGRATION = '202612030003';
    private const MAX_BYTES = 8 * 1024 * 1024;
    private const PAGE_SIZE = 25;

    public static function ready(DbConnection $db): bool {
        static $ready;
        $ready??=new WeakMap();
        if (isset($ready[$db->connection])) return true;
        if (!DatabaseMigrationService::isMigrationApplied($db,self::MIGRATION)) return false;
        return $ready[$db->connection]=true;
    }

    public static function deadlines(DbConnection $db): array {
        if (!self::ready($db) || !RmdAwardCeremony::ready($db)) return [];
        $now=getNowAsTimestamp();
        return FmtvService::rows($db,"SELECT C.title,C.league_id,S.scheduled_at,
            GREATEST(0,S.scheduled_at-172800) AS photo_due FROM rmd_ceremony C
            JOIN fmtv_show S ON S.id=C.show_id AND S.status='scheduled'
            WHERE S.scheduled_at>? AND S.scheduled_at<=? ORDER BY S.scheduled_at,C.id",[$now,$now+14*86400]);
    }

    public static function releasedNominees(DbConnection $db,bool $missingOnly=false): array {
        if (!self::ready($db)||!RmdAwardRatings::ready($db)||!RmdHybridAwards::ready($db)) return [];
        $now=getNowAsTimestamp();
        $categories=array_keys(RmdRatedLeagueVoting::CATEGORIES);
        $placeholders=implode(',',array_fill(0,count($categories),'?'));
        $missing=$missingOnly?' AND NOT EXISTS (SELECT 1 FROM fmtv_award_portrait A WHERE A.player_id=N.player_id)':'';
        return array_map('intval',array_column(FmtvService::rows($db,"SELECT DISTINCT N.player_id
            FROM rmd_award_ballot B JOIN rmd_award_ranked_setup S ON S.ballot_id=B.id
            JOIN JSON_TABLE(S.candidates,'$[*]' COLUMNS (player_id INT PATH '$.player_id')) N
            WHERE B.released=1 AND B.starts_at<=? AND
            (B.publish_at>=? OR EXISTS (SELECT 1 FROM rmd_award_gala G JOIN fmtv_show F ON F.id=G.show_id
                WHERE G.ballot_id=B.id AND F.status='scheduled'))
            AND B.category IN ($placeholders) AND N.player_id>0 $missing",[$now,$now,...$categories]),'player_id'));
    }

    public static function roster(DbConnection $db,int $league,string $search,bool $missing,bool $nominees,int $page): array {
        $known=$nominees?self::releasedNominees($db):[];
        $name="COALESCE(NULLIF(TRIM(P.kunstname),''),TRIM(CONCAT_WS(' ',P.vorname,P.nachname)))";
        $from=" FROM spieler P LEFT JOIN verein V ON V.id=P.verein_id
            LEFT JOIN fmtv_award_portrait A ON A.player_id=P.id WHERE $name<>''";
        $args=[];
        if ($league) {
            $from.=" AND V.liga_id=? AND V.is_reserve=0 AND V.nationalteam='0'";
            $args[]=$league;
        }
        if ($missing) $from.=' AND A.player_id IS NULL';
        if ($nominees) $from.=' AND P.id IN ('.($known?implode(',',$known):'0').')';
        if ($search!=='') {
            $from.=" AND ($name LIKE ? ESCAPE '!' OR CONCAT_WS(' ',P.vorname,P.nachname) LIKE ? ESCAPE '!' OR V.name LIKE ? ESCAPE '!')";
            $term='%'.strtr($search,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
            array_push($args,$term,$term,$term);
        }
        $count=(int)FmtvService::rows($db,'SELECT COUNT(*) AS n'.$from,$args)[0]['n'];
        $pages=max(1,(int)ceil($count/self::PAGE_SIZE));
        $page=max(1,min($page,$pages));
        $offset=($page-1)*self::PAGE_SIZE;
        $players=FmtvService::rows($db,"SELECT P.id,$name AS name,V.name AS club,A.token".$from.
            ' ORDER BY name,P.id LIMIT '.self::PAGE_SIZE.' OFFSET '.$offset,$args);
        return compact('players','count','page','pages');
    }

    public static function save(DbConnection $db,int $player,array $upload,int $admin): void {
        if (!self::ready($db)) throw new InvalidArgumentException('Bitte zuerst die Award-Foto-Migration anwenden.');
        if (!FmtvService::rows($db,'SELECT id FROM spieler WHERE id=?',[$player])) throw new InvalidArgumentException('Spieler nicht gefunden.');
        $tmp=$upload['tmp_name']??null;
        if (($upload['error']??null)!==UPLOAD_ERR_OK || !is_string($tmp) || !is_uploaded_file($tmp)
            || filesize($tmp)>self::MAX_BYTES) {
            throw new InvalidArgumentException('Bitte ein Bild mit höchstens 8 MB vom PC auswählen.');
        }
        if (!function_exists('imagewebp')) throw new InvalidArgumentException('Für Award-Fotos muss PHP GD mit WebP-Unterstützung aktiv sein.');
        $info=@getimagesize($tmp);
        if (!$info || !in_array($info[2],[IMAGETYPE_JPEG,IMAGETYPE_PNG,IMAGETYPE_WEBP],true)
            || min($info[0],$info[1])<1 || $info[0]*$info[1]>16000000) {
            throw new InvalidArgumentException('Erlaubt sind JPEG, PNG und WebP mit bis zu 16 Megapixeln.');
        }
        $source=@imagecreatefromstring(file_get_contents($tmp));
        if (!$source) throw new InvalidArgumentException('Das Bild konnte nicht geöffnet werden.');
        $orientation=$info[2]===IMAGETYPE_JPEG&&function_exists('exif_read_data')
            ? (int)((@exif_read_data($tmp)?:[])['Orientation']??1) : 1;
        if (in_array($orientation,[2,4,5,7],true)) {
            imageflip($source,$orientation===4?IMG_FLIP_VERTICAL:IMG_FLIP_HORIZONTAL);
        }
        $angle=match($orientation) {3=>180,5,8=>90,6,7=>-90,default=>0};
        if ($angle) {
            $rotated=imagerotate($source,$angle,0);
            if (!$rotated) throw new InvalidArgumentException('Das Bild konnte nicht ausgerichtet werden.');
            $source=$rotated;
        }
        $width=imagesx($source);
        $height=imagesy($source);
        $scale=min(1,1440/max($width,$height));
        $w=max(1,(int)round($width*$scale));
        $h=max(1,(int)round($height*$scale));
        $image=imagecreatetruecolor($w,$h);
        imagealphablending($image,false);
        imagesavealpha($image,true);
        imagecopyresampled($image,$source,0,0,0,0,$w,$h,$width,$height);
        ob_start();
        try {
            if (!imagewebp($image,null,86)) throw new RuntimeException('Das Bild konnte nicht gespeichert werden.');
            $encoded=ob_get_contents();
        } finally { ob_end_clean(); }
        if (!is_string($encoded)||!str_starts_with($encoded,'RIFF')||substr($encoded,8,4)!=='WEBP') {
            throw new RuntimeException('Das Bild konnte nicht gespeichert werden.');
        }
        FmtvService::rows($db,'INSERT INTO fmtv_award_portrait (player_id,token,image,saved_at,saved_by) VALUES (?,?,?,?,?)
            ON DUPLICATE KEY UPDATE token=VALUES(token),image=VALUES(image),saved_at=VALUES(saved_at),saved_by=VALUES(saved_by)',
            [$player,bin2hex(random_bytes(24)),$encoded,getNowAsTimestamp(),$admin]);
    }

    public static function apply(DbConnection $db,array &$events): void {
        if (!$events || !self::ready($db)) return;
        $people=[];
        foreach ($events as &$event) {
            $payload=&$event['payload'];
            if (isset($payload['profile']['player_id'])) $people[]=&$payload['profile'];
            foreach (['nominees','ranking'] as $key) {
                if (!isset($payload[$key])) continue;
                foreach ($payload[$key] as &$person) {
                    if (isset($person['player_id'])) $people[]=&$person;
                }
                unset($person);
            }
            if (isset($payload['lineup'])) {
                foreach ($payload['lineup'] as &$line) {
                    foreach ($line as &$slot) {
                        if (isset($slot['player']['player_id'])) $people[]=&$slot['player'];
                    }
                    unset($slot);
                }
                unset($line);
            }
            if (isset($payload['bench'])) {
                foreach ($payload['bench'] as &$person) {
                    if (isset($person['player_id'])) $people[]=&$person;
                }
                unset($person);
            }
        }
        unset($event,$payload);
        $ids=array_values(array_unique(array_filter(array_map('intval',array_column($people,'player_id')))));
        if (!$ids) return;
        $tokens=[];
        foreach (array_chunk($ids,300) as $chunk) {
            $tokens+=array_column(FmtvService::rows($db,'SELECT player_id,token FROM fmtv_award_portrait WHERE player_id IN ('.implode(',',$chunk).')'),'token','player_id');
        }
        foreach ($people as &$person) {
            $token=$tokens[(int)$person['player_id']]??null;
            if ($token) $person['award_portrait']=$token;
        }
        unset($person);
    }
}
