<?php

final class ExternalPlayerIdentityService {
    public static function displayName(?string $nickname,?string $first,?string $last): string {
        $clean=static fn(?string $part):string=>preg_replace('/(?:^|\s+)[\-–—]+$/u','',trim((string)$part))??'';
        return $clean($nickname) ?: trim($clean($first).' '.$clean($last));
    }
    public static function ready(DbConnection $db): bool {
        static $known;
        $known??=new WeakMap();
        if (!isset($known[$db->connection])) {
            $known[$db->connection]=ImportGovernanceService::tableExists($db,'external_import_mapping');
        }
        return $known[$db->connection];
    }

    public static function supportsFullName(DbConnection $db): bool {
        static $cache;
        $cache??=new WeakMap();
        return $cache[$db->connection]??=(bool)TrainingCenterService::rows($db,"SHOW COLUMNS FROM spieler LIKE 'identity_full_name'");
    }

    public static function lock(DbConnection $db,callable $action) {
        $name="'blueprint:player-identity:".substr((string)TrainingCenterService::rows($db,"SELECT SHA2(DATABASE(),256) AS db")[0]['db'],0,32)."'";
        if ((int)(TrainingCenterService::rows($db,"SELECT GET_LOCK($name,5) AS locked")[0]['locked']??0)!==1) {
            throw new RuntimeException('Ein anderer Identitätsabgleich läuft. Bitte erneut versuchen.');
        }
        try {
            return $action();
        } finally {
            TrainingCenterService::rows($db,"SELECT RELEASE_LOCK($name)");
        }
    }

    private static function tokens(string $name): array {
        $name=mb_strtolower($name);
        $latin=strtr($name,['ß'=>'ss','ł'=>'l','ø'=>'o','đ'=>'d','æ'=>'ae','œ'=>'oe','ı'=>'i']);
        if (class_exists('Normalizer')) {
            $latin=Normalizer::normalize($latin,Normalizer::FORM_D)?:$latin;
            $latin=preg_replace('/\p{Mn}+/u','',$latin);
        } else {
            $latin=preg_replace(
                ['/\p{Mn}+/u','/[àáâãäåāăą]/u','/[çćĉċč]/u','/[ď]/u','/[èéêëēĕėęě]/u','/[ğģ]/u','/[ìíîïīĭį]/u',
                    '/[ĺļľ]/u','/[ñńņň]/u','/[òóôõöōŏő]/u','/[ŕŗř]/u','/[śŝşšș]/u','/[ţťț]/u','/[ùúûüūŭůűų]/u',
                    '/[ýÿŷ]/u','/[źżž]/u'],
                ['','a','c','d','e','g','i','l','n','o','r','s','t','u','y','z'],$latin);
        }
        return preg_split('/[^\p{L}\p{N}]+/u',$latin,-1,PREG_SPLIT_NO_EMPTY)?:[];
    }

    private static function numericId($value): int {
        return (is_int($value) || (is_string($value) && ctype_digit($value)))
            && $value>0 && $value<=4294967295?(int)$value:0;
    }

    public static function transfermarktIdFromUrl(string $url): int {
        $host=strtolower((string)parse_url($url,PHP_URL_HOST));
        $path=(string)parse_url($url,PHP_URL_PATH);
        return preg_match('/^(?:www\.)?transfermarkt\.(de|com|co\.uk|es|fr|it|nl|pt|pl|at|ch|com\.tr)$/D',$host)
            && preg_match('#/spieler/(\d+)(?:/|$)#D',$path,$matches)?self::numericId($matches[1]):0;
    }

    public static function sameName(string $left,string $right): bool {
        $tokens=self::tokens($left);
        return $tokens!==[] && $tokens===self::tokens($right);
    }

    public static function isNameVariant(string $left,string $right): bool {
        $a=self::tokens($left);
        $b=self::tokens($right);
        if (!$a || !$b || $a===$b) return false;
        if (count($a)>count($b)) [$a,$b]=[$b,$a];
        if (count($a)<count($b)) return mb_strlen($a[0])>=4 && $a===array_slice($b,0,count($a));
        if (count($a)<2 || array_slice($a,1)!==array_slice($b,1)) return false;
        [$short,$long]=mb_strlen($a[0])<=mb_strlen($b[0])?[$a[0],$b[0]]:[$b[0],$a[0]];
        return mb_strlen($short)>=4 && str_starts_with($long,$short);
    }

    public static function nationKey(string $nation): string {
        $key=implode(' ',self::tokens($nation));
        return match($key) {
            'esp','es','spain','spanien','espana'=>'es',
            'eng','gb eng','england'=>'eng',
            'fra','fr','france','frankreich'=>'fr',
            'nor','no','norway','norwegen','norge'=>'no',
            'bra','br','brazil','brasil','brasilien'=>'br',
            'ger','deu','de','germany','deutschland'=>'de',
            'sco','gb sct','scotland','schottland'=>'sco',
            'ned','nl','netherlands','niederlande'=>'nl',
            'por','pt','portugal'=>'pt',
            'ita','it','italy','italien','italia'=>'it',
            'arg','ar','argentina','argentinien'=>'ar',
            'can','ca','canada','kanada'=>'ca',
            'tur','tr','turkey','turkei','turkiye'=>'tr',
            'col','co','colombia','kolumbien'=>'co',
            'civ','ci','ivory coast','cote d ivoire','elfenbeinkuste'=>'ci',
            'pol','pl','poland','polen','polska'=>'pl',
            'bel','be','belgium','belgien','belgie','belgique'=>'be',
            'rou','ro','romania','rumanien'=>'ro',
            default=>$key,
        };
    }

    public static function nameMatch(string $left,string $right): int {
        $a=self::tokens($left);$b=self::tokens($right);
        if (!$a || !$b) return 0;
        if ($a===$b && count($a)>=2 && mb_strlen($a[0])>=2 && mb_strlen(end($a))>=2) return 3;
        if (count($a)>=2 && count($b)>=2) {
            $sortedA=$a;$sortedB=$b;
            sort($sortedA,SORT_STRING);sort($sortedB,SORT_STRING);
            if ($sortedA===$sortedB && !array_filter($a,static fn($word)=>mb_strlen($word)<2)) return 3;
            if ($a[0]===$b[0] && end($a)===end($b) && mb_strlen($a[0])>=2 && mb_strlen(end($a))>=2
                && min(count($a),count($b))===2) return 2;
            if (end($a)===end($b) && mb_substr($a[0],0,1)===mb_substr($b[0],0,1)) return 1;
        }
        return $a===$b?1:0;
    }

    public static function byInternal(DbConnection $db,string $scope,int $id): ?array {
        if ($id<1 || !in_array($scope,['player','youthplayer'],true)) return null;
        $table=$scope==='player'?'spieler':'youthplayer';
        $row=TrainingCenterService::rows($db,"SELECT * FROM $table WHERE id=$id")[0]??null;
        if (!$row) return null;
        $name=trim(($row[$scope==='player'?'vorname':'firstname']??'').' '.($row[$scope==='player'?'nachname':'lastname']??''));
        $tm=(int)($row['transfermarkt_player_id']??0);
        if (!$tm) {
            $ids=TrainingCenterService::rows($db,"SELECT external_id FROM external_import_mapping
                WHERE source='transfermarkt' AND entity_type='player' AND internal_type='$scope' AND internal_id=$id ORDER BY id LIMIT 2");
            if (count($ids)===1) $tm=self::numericId($ids[0]['external_id']);
        }
        return ['scope'=>$scope,'id'=>$id,'name'=>$name,'tm'=>$tm,'row'=>$row];
    }

    public static function byTransfermarkt(DbConnection $db,int $tm): array {
        if ($tm<1) return [];
        $candidate=[];
        foreach (TrainingCenterService::rows($db,"SELECT id FROM spieler WHERE transfermarkt_player_id=$tm LIMIT 4") as $row) {
            $candidate['player:'.$row['id']]=self::byInternal($db,'player',(int)$row['id']);
        }
        foreach (TrainingCenterService::rows($db,"SELECT internal_type,internal_id FROM external_import_mapping
            WHERE source='transfermarkt' AND entity_type='player' AND external_id='$tm' AND internal_id>0 LIMIT 4") as $row) {
            $found=self::byInternal($db,$row['internal_type'],(int)$row['internal_id']);
            if ($found && ($found['tm']===0 || $found['tm']===$tm)) $candidate[$found['scope'].':'.$found['id']]=$found;
        }
        return array_values(array_filter($candidate));
    }

    public static function birthCandidates(DbConnection $db,string $name,string $birthday): array {
        if (!GamePlayerDevelopmentService::birthday($birthday) || $name==='') return [];
        $candidates=[];
        foreach (['player'=>['spieler','vorname','nachname'],'youthplayer'=>['youthplayer','firstname','lastname']] as $scope=>[$table,$first,$last]) {
            foreach (TrainingCenterService::rows($db,"SELECT * FROM $table WHERE geburtstag='$birthday'") as $row) {
                $score=max(self::nameMatch($name,trim($row[$first].' '.$row[$last])),
                    self::nameMatch($name,(string)($row['kunstname']??'')),
                    self::nameMatch($name,(string)($row['identity_full_name']??'')));
                if ($score && ($candidate=self::byInternal($db,$scope,(int)$row['id']))) $candidates[]=$candidate+['score'=>$score];
            }
        }
        return $candidates;
    }

    public static function resolve(DbConnection $db,array $profile,int $tm=0): array {
        $id=(int)$profile['id'];
        $bound=TrainingCenterService::rows($db,"SELECT internal_type,internal_id FROM external_import_mapping
            WHERE source='sofascore' AND entity_type='player' AND external_id='$id' AND internal_id>0");
        $results=[];
        foreach ($bound as $mapping) {
            $found=self::byInternal($db,$mapping['internal_type'],(int)$mapping['internal_id']);
            if ($found) $results[$found['scope'].':'.$found['id']]=$found;
        }
        foreach (self::byTransfermarkt($db,$tm) as $found) $results[$found['scope'].':'.$found['id']]=$found;
        if (count($results)>1) return ['status'=>'conflict','candidates'=>array_values($results),'player'=>null];
        if ($results) return ['status'=>'linked','candidates'=>[],'player'=>reset($results)];
        $candidates=self::birthCandidates($db,$profile['name'],$profile['birthday']);
        if (count($candidates)===1 && $candidates[0]['score']>=2 && (!$tm || !$candidates[0]['tm'] || $tm===$candidates[0]['tm'])) {
            return ['status'=>'matched','candidates'=>[],'player'=>$candidates[0]];
        }
        return ['status'=>$candidates?'conflict':'unmapped','candidates'=>$candidates,'player'=>null];
    }

    public static function bind(DbConnection $db,string $source,int $external,string $scope,int $player): void {
        if (!in_array($source,['sofascore','transfermarkt'],true) || !in_array($scope,['player','youthplayer'],true)
            || $external<1 || $player<1) throw new InvalidArgumentException('Ungültige Spielerzuordnung.');
        // A deleted player may leave its source mapping behind. Release only mappings
        // for this external ID whose target row is demonstrably absent.
        if ($source==='transfermarkt') {
            TrainingCenterService::query($db,"UPDATE external_import_mapping M
                LEFT JOIN spieler P ON M.internal_type='player' AND P.id=M.internal_id
                LEFT JOIN youthplayer Y ON M.internal_type='youthplayer' AND Y.id=M.internal_id
                SET M.internal_id=0,M.updated_at=".time()."
                WHERE M.source='transfermarkt' AND M.entity_type='player' AND M.external_id='$external'
                AND M.internal_id>0 AND ((M.internal_type='player' AND P.id IS NULL)
                    OR (M.internal_type='youthplayer' AND Y.id IS NULL))");
        }
        $existing=TrainingCenterService::rows($db,"SELECT internal_type,internal_id,external_id FROM external_import_mapping
            WHERE source='$source' AND entity_type='player' AND (external_id='$external'
                OR (internal_type='$scope' AND internal_id=$player)) AND internal_id>0");
        foreach ($existing as $mapping) {
            if ($mapping['internal_type']!==$scope || (int)$mapping['internal_id']!==$player || (int)$mapping['external_id']!==$external) {
                throw new InvalidArgumentException('Die externe Kennung oder der Spieler ist bereits anders verknüpft.');
            }
        }
        if ($existing) return;
        $now=time();
        TrainingCenterService::query($db,"INSERT INTO external_import_mapping
            (source,entity_type,external_id,internal_type,internal_id,confidence,created_at,updated_at)
            VALUES('$source','player','$external','$scope',$player,100,$now,$now)
            ON DUPLICATE KEY UPDATE internal_id=VALUES(internal_id),updated_at=VALUES(updated_at)");
    }

    public static function sofascoreConflict(DbConnection $db,int $id,int $tm,?array $player): bool {
        if ($tm && TrainingCenterService::rows($db,"SELECT id FROM sofascore_player WHERE transfermarkt_id=$tm AND id<>$id")) return true;
        if (!$player) return false;
        $scope=$player['scope'];$targetId=$player['id'];
        return (bool)TrainingCenterService::rows($db,"SELECT id FROM external_import_mapping
            WHERE source='sofascore' AND entity_type='player' AND external_id<>'$id'
                AND internal_type='$scope' AND internal_id=$targetId");
    }

    public static function identifyTransfermarkt(DbConnection $db,int $tm,string $name,string $birth): array {
        if ($tm<1) return ['status'=>'conflict','player'=>null];
        $known=self::byTransfermarkt($db,$tm);
        if (count($known)>1) return ['status'=>'conflict','player'=>null];
        $match=$known[0]??null;
        if (!$match) {
            $same=self::birthCandidates($db,$name,$birth);
            if (count($same)>1 || ($same && ($same[0]['score']<2 || ($same[0]['tm'] && $same[0]['tm']!==$tm)))) {
                return ['status'=>'conflict','player'=>null];
            }
            $match=$same[0]??null;
        }
        return ['status'=>$match?'existing':'unmapped','player'=>$match];
    }

    public static function transfermarktImport(DbConnection $db,int $tm,string $name,string $birth,string $scope,callable $create,?array $fmOptions=null,array $source=[]): array {
        if ($tm<1 || !self::ready($db)) {
            return TrainingCenterService::atomic($db,static function()use($db,$create,$name,$birth,$scope,$fmOptions) {
                $id=(int)$create();
                $issue=null;
                $initialized=$id>0 && PlayerDataEngineService::onTransfermarkt($db,0,$name,$birth,$scope,$id,true,$fmOptions,$issue);
                return ['id'=>$id,'status'=>'created','fm_initialized'=>$initialized,'attribute_issue'=>$issue];
            });
        }
        try {
            return self::lock($db,static function() use($db,$tm,$name,$birth,$scope,$create,$fmOptions,$source) {
                return TrainingCenterService::atomic($db,static function() use($db,$tm,$name,$birth,$scope,$create,$fmOptions,$source) {
                    $resolution=self::identifyTransfermarkt($db,$tm,$name,$birth);
                    if ($resolution['status']==='conflict') return ['id'=>0,'status'=>'conflict',
                        'reason'=>'Mehrdeutige vorhandene Spieleridentität (Transfermarkt-ID, Name oder Geburtsdatum).'];
                    $match=$resolution['player'];
                    $id=$match?(int)$match['id']:(int)$create();
                    $internalScope=$match['scope']??$scope;
                    if ($id<1) throw new RuntimeException('Spieler konnte nicht gespeichert werden.');
                    self::bind($db,'transfermarkt',$tm,$internalScope,$id);
                    $sourceDetails=array_filter(array_intersect_key($source,array_flip([
                        'nations','transfermarkt_contract_end','transfermarkt_loan_note',
                    ])));
                    if ($sourceDetails) {
                        RmdSpotlightService::query($db,"UPDATE external_import_mapping
                            SET payload_json=JSON_MERGE_PATCH(COALESCE(payload_json,'{}'),?)
                            WHERE source='transfermarkt' AND entity_type='player' AND external_id=?
                            AND internal_type=? AND internal_id=?",[
                                json_encode($sourceDetails,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),(string)$tm,$internalScope,$id
                            ]);
                    }
                    $issue=null;
                    $fmInitialized=PlayerDataEngineService::onTransfermarkt($db,$tm,$name,$birth,$internalScope,$id,!$match,$fmOptions,$issue);
                    return ['id'=>$id,'scope'=>$internalScope,'status'=>$match?'existing':'created','fm_initialized'=>$fmInitialized,
                        'attribute_issue'=>$issue];
                });
            });
        } catch (InvalidArgumentException $error) {
            return ['id'=>0,'status'=>'conflict','reason'=>$error->getMessage()];
        }
    }

    public static function move(DbConnection $db,int $oldId,int $newId,bool $toYouth): void {
        if (!self::ready($db)) return;
        [$from,$to]=$toYouth?['player','youthplayer']:['youthplayer','player'];
        TrainingCenterService::query($db,"UPDATE external_import_mapping SET internal_type='$to',internal_id=$newId
            WHERE entity_type='player' AND source='transfermarkt' AND internal_type='$from' AND internal_id=$oldId");
    }
}
