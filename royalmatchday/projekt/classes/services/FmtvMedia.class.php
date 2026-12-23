<?php

final class FmtvMedia {
    public const THEMES=['auto'=>'Automatisch','royal'=>'Royal Matchday','gold'=>'DFB-Pokal','blue'=>'Champions League',
        'orange'=>'Europa League','green'=>'Conference League'];
    public const REVEALS=['auto'=>'Automatisch','ball'=>'Kugel','paper'=>'Papierzettel','combined'=>'Kugel und Papierzettel','wall'=>'Digitale Studiowand'];

    public static function ready(DbConnection $db): bool {
        static $available=[];
        $key=spl_object_id($db->connection);
        return $available[$key]??=count(FmtvService::rows($db,"SELECT TABLE_NAME FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('fmtv_media_profile','fmtv_media_show')"))===2;
    }

    public static function international(): array {
        return [
            (string)getConfig('intcomp_cl_name','Champions League')=>'cl',
            (string)getConfig('intcomp_el_name','Europa League')=>'el',
            (string)getConfig('intcomp_ecl_name','Conference League')=>'ecl',
            (string)getConfig('intcomp_supercup_name','Super Cup')=>'sc',
        ];
    }

    public static function studioPack(): array {
        static $pack;
        if ($pack!==null) return $pack;
        $file=BASE_FOLDER.'/media/fmtv/pack-v1/manifest.json';
        return $pack=is_file($file)?(json_decode(file_get_contents($file),true)??[]):[];
    }

    public static function studioId(string $competition): ?string {
        $international=match(self::international()[$competition]??null) {
            'cl'=>'champions-league','el'=>'europa-league','ecl'=>'conference-league',default=>null,
        };
        if ($international!==null) return $international;
        // Cup editions can include a season or the Teststudio suffix.
        $name=trim(preg_replace('~\s*(?:\(Studiotest\)|\d{4}(?:\s*[/–-]\s*\d{2,4})?)\s*$~iu','',$competition));
        $normalized=mb_strtolower($name);
        foreach (self::studioPack()['competitions']??[] as $studio) {
            if (mb_strtolower($studio['name'])===$normalized || ($studio['land']!=='International' &&
                mb_strtolower('Nationaler Pokal '.$studio['land'])===$normalized)) return $studio['id'];
        }
        $aliases=[
            'dfb pokal'=>'dfb-pokal',
            'knvb-pokal'=>'knvb-beker','knvb beker'=>'knvb-beker','eurojackpot knvb beker'=>'knvb-beker','toto knvb beker'=>'knvb-beker',
            'öfb pokal'=>'oefb-cup','öfb-pokal'=>'oefb-cup','uniqa öfb cup'=>'oefb-cup','schweizer pokal'=>'schweizer-cup',
            'emirates fa cup'=>'fa-cup','coupe de france crédit agricole'=>'coupe-de-france','coppa italia frecciarossa'=>'coppa-italia',
            'copa del rey mapfre'=>'copa-del-rey','ziraat türkiye kupası'=>'turkiye-kupasi','türkiye kupasi'=>'turkiye-kupasi',
            'taca de portugal'=>'taca-de-portugal','taça de portugal generali tranquilidade'=>'taca-de-portugal',
            'türkei-pokal'=>'turkiye-kupasi',
        ];
        return $aliases[mb_strtolower($name)]??null;
    }

    public static function artwork(DbConnection $db,string $competition): array {
        $code=self::international()[$competition]??null;
        $studio=self::studioId($competition);
        $logos=[];
        $trophy=$code!==null?InternationalCompetitionModel::getCompetitionTrophyPath($code):'';
        if ($code!==null) {
            $configured=InternationalCompetitionModel::getCompetitionLogoPath($code);
            if ($configured!=='' && $configured!==$trophy) $logos[]=$configured;
        } else {
            $cups=FmtvService::rows($db,"SELECT name,logo FROM cup WHERE COALESCE(logo,'')<>''
                ORDER BY TRIM(name)=? DESC, IF(archived='1',1,0),id DESC",[$competition]);
            foreach ($cups as $cup) {
                if (self::sameCompetition($competition,$studio,$cup['name'])) $logos[]=self::uploadedLogo('cup',$cup['logo']);
            }
        }
        try {
            $uploads=FmtvService::rows($db,"SELECT name,match_type,logo FROM competition_logo WHERE COALESCE(logo,'')<>''");
            foreach ($uploads as $upload) {
                $type=strtolower(trim($upload['match_type']));
                if (($code!==null && $type===$code) || self::sameCompetition($competition,$studio,$upload['name'])) {
                    $logos[]=self::uploadedLogo('competitionlogo',$upload['logo']);
                }
            }
        } catch (Throwable $e) {
            // Older databases may not have the shared logo table.
        }
        foreach (self::studioPack()['competitions']??[] as $entry) {
            if ($entry['id']!==$studio) continue;
            if (!empty($entry['sendelogo'])) array_unshift($logos,$entry['sendelogo']);
            $logos=array_merge($logos,$entry['projektlogos']??[]);
            break;
        }
        $logos=array_values(array_unique($logos));
        return ['logo'=>$logos[0]??'','logos'=>$logos,'trophy'=>$trophy];
    }

    private static function sameCompetition(string $competition,?string $studio,?string $name): bool {
        return $name!==null && (mb_strtolower(trim($name))===mb_strtolower(trim($competition)) ||
            ($studio!==null && self::studioId($name)===$studio));
    }

    private static function uploadedLogo(string $directory,string $file): string {
        $path=str_replace(chr(92),'/',trim($file));
        if (preg_match('~^/?(?:img/|uploads/(?:cup|competitionlogo)/)~',$path) && !str_contains($path,'..')) {
            return implode('/',array_map('rawurlencode',explode('/',$path)));
        }
        return 'uploads/'.$directory.'/'.rawurlencode(basename($path));
    }

    public static function logoLayout(DbConnection $db,?string $studioId): ?array {
        if (!$studioId || !self::ready($db)) return null;
        $row=FmtvService::rows($db,'SELECT profile FROM fmtv_media_profile WHERE competition=?',['@studio-layout/'.$studioId])[0]??null;
        return $row ? json_decode($row['profile'],true,16,JSON_THROW_ON_ERROR) : null;
    }

    public static function saveLogoLayout(DbConnection $db,string $studioId,?array $input): void {
        $studio=null;
        foreach (self::studioPack()['competitions']??[] as $entry) {
            if ($entry['id']===$studioId) { $studio=$entry; break; }
        }
        if (empty($studio['position_logo'])) throw new InvalidArgumentException('Bitte ein Wettbewerbsstudio auswählen.');
        $key='@studio-layout/'.$studioId;
        if ($input===null) {
            FmtvService::rows($db,'DELETE FROM fmtv_media_profile WHERE competition=?',[$key]);
            return;
        }
        $layout=[];
        foreach (['x'=>1600,'y'=>900,'scale'=>250] as $field=>$max) {
            $value=filter_var($input[$field]??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>$field==='scale'?35:0,'max_range'=>$max]]);
            if ($value===false) throw new InvalidArgumentException('Die Logo-Position oder Größe ist ungültig.');
            $layout[$field]=$value;
        }
        [$width,$height]=$studio['position_logo']['max'];
        $halfWidth=(int)ceil($width*$layout['scale']/200);
        $halfHeight=(int)ceil($height*$layout['scale']/200);
        $layout['x']=max($halfWidth,min(1600-$halfWidth,$layout['x']));
        $layout['y']=max($halfHeight,min(900-$halfHeight,$layout['y']));
        $moderator=$input['moderator']??self::logoLayout($db,$studioId)['moderator']??null;
        if ($moderator!==null) {
            $mx=filter_var($moderator['x']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>1600]]);
            $my=filter_var($moderator['y']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>900]]);
            if ($mx===false || $my===false) throw new InvalidArgumentException('Die Moderatorposition ist ungültig.');
            [$modWidth,$modHeight]=self::studioPack()['anordnung_vorschau']['moderator']['max'];
            $edge=(int)ceil($modWidth/2);
            $layout['moderator']=['x'=>max($edge,min(1600-$edge,$mx)),'y'=>max($modHeight,$my)];
        }
        FmtvService::rows($db,'INSERT INTO fmtv_media_profile (competition,profile) VALUES (?,?)
            ON DUPLICATE KEY UPDATE profile=VALUES(profile)',[$key,json_encode($layout,JSON_THROW_ON_ERROR)]);
    }

    public static function options(array $input): array {
        return [
            'theme'=>self::enum($input['theme']??null,self::THEMES),
            'reveal'=>self::enum($input['reveal']??null,self::REVEALS),
            'presenter'=>(bool)($input['presenter']??true),
            'voice'=>(bool)($input['voice']??true),
            'music'=>(bool)($input['music']??true),
            'gif'=>(bool)($input['gif']??true),
            'replay'=>(bool)($input['replay']??true),
        ];
    }

    private static function enum(mixed $value,array $options): string {
        return is_string($value)&&isset($options[$value])?$value:'auto';
    }

    public static function profiles(DbConnection $db): array {
        if (!self::ready($db)) return [];
        $profiles=[];
        foreach (FmtvService::rows($db,"SELECT competition,profile FROM fmtv_media_profile WHERE competition NOT LIKE '@studio-layout/%'") as $row) {
            $profiles[$row['competition']]=json_decode($row['profile'],true,16,JSON_THROW_ON_ERROR);
        }
        return $profiles;
    }

    public static function resolve(DbConnection $db,array $show,array $input=[]): array {
        $competition=$show['competition'];
        $profiles=self::profiles($db);
        $profile=self::options(($profiles[$competition]??[])+($profiles['']??[]));
        if ($profile['theme']==='auto' && ($studio=self::studioId($competition))!==null) $profile['pack']=$studio;
        if ($profile['theme']==='auto') {
            $profile['theme']=match(self::international()[$competition]??null) {
                'cl','sc'=>'blue',
                'el'=>'orange',
                'ecl'=>'green',
                default=>preg_match('/^DFB[- ]Pokal/i',$competition)||
                    FmtvService::rows($db,"SELECT id FROM cup WHERE TRIM(name)=? LIMIT 1",[$competition])
                    ?'gold':'royal',
            };
        }
        if ($profile['reveal']==='auto') $profile['reveal']=$show['format']==='league'?'wall':'combined';
        if ($show['mode']!=='official') {
            $profile['voice']=$profile['voice']&&($input['voice']??'1')==='1';
            $profile['music']=$profile['music']&&($input['music']??'1')==='1';
            $profile['effects']=($input['effects']??'1')==='1';
            $profile['format']=($input['media']??'')==='gif'&&$profile['gif']?'gif':'video';
        }
        $profile['version']=2;
        $profile['studio']=1;
        return $profile;
    }

    public static function pin(DbConnection $db,array $show,array $input=[]): void {
        if (!self::ready($db)) return;
        $profile=self::resolve($db,$show,$input);
        if ($show['mode']==='official'&&!$profile['replay'])
            FmtvService::rows($db,'UPDATE fmtv_show SET replay=0 WHERE id=?',[(int)$show['id']]);
        FmtvService::rows($db,'INSERT INTO fmtv_media_show (show_id,profile) VALUES (?,?)',
            [(int)$show['id'],json_encode($profile,JSON_THROW_ON_ERROR)]);
    }

    public static function forShow(DbConnection $db,int $id): ?array {
        if (!self::ready($db)) return null;
        $profile=FmtvService::rows($db,'SELECT profile FROM fmtv_media_show WHERE show_id=?',[$id])[0]['profile']??null;
        return $profile===null?null:json_decode($profile,true,16,JSON_THROW_ON_ERROR);
    }
}