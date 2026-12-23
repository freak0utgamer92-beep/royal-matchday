<?php

final class FmtvTestStudio {
    private const ROUNDS=['Qualifikation'=>16,'1. Runde'=>32,'2. Runde'=>32,'Achtelfinale'=>16,
        'Play-offs'=>16,'Viertelfinale'=>8,'Halbfinale'=>4,'Finale'=>2,'Ligaphase'=>36];

    public static function options(DbConnection $db,bool $admin,string $search='',string $competition='',string $round=''): array {
        if (!$admin || empty(FmtvService::settings($db)['test_studio'])) throw new InvalidArgumentException('Das Teststudio ist nicht freigegeben.');
        if ($search!=='') {
            $term=mb_substr(trim($search),0,80);
            if (mb_strlen($term)<2) return ['clubs'=>[]];
            return ['clubs'=>FmtvService::rows($db,
                "SELECT id,name,bild crest FROM verein WHERE nationalteam='0' AND is_reserve=0
                AND INSTR(LOWER(name),LOWER(?))>0 ORDER BY name,id LIMIT 12",[$term])];
        }
        $competitions=self::competitions($db);
        if ($competition!=='') {
            if (!isset($competitions[$competition])) throw new InvalidArgumentException('Dieser Wettbewerb steht nicht zur Verfügung.');
            $format=$round==='Ligaphase'?'league':'knockout';
            $profile=FmtvMedia::resolve($db,['competition'=>$competition,'format'=>$format,'mode'=>'private']);
            return ['format'=>$format,'profile'=>$profile,'logo_layout'=>FmtvMedia::logoLayout($db,$profile['pack']??null),
                ...FmtvMedia::artwork($db,$competition)];
        }
        return ['competitions'=>$competitions,'rounds'=>array_keys(self::ROUNDS),'media'=>FmtvMedia::ready($db)];
    }

    public static function competitions(DbConnection $db): array {
        $names=FmtvMedia::international();
        foreach (FmtvService::rows($db,"SELECT DISTINCT TRIM(name) name FROM cup
            WHERE TRIM(name)<>'' ORDER BY name") as $cup) {
            $names[$cup['name']]??='cup';
        }
        $covered=array_map([FmtvMedia::class,'studioId'],array_keys($names));
        foreach (FmtvMedia::studioPack()['competitions']??[] as $studio) {
            if ($studio['land']==='International') continue;
            if (!in_array($studio['id'],$covered,true)) $names[$studio['name'].' (Studiotest)']='cup';
        }
        if (FmtvMedia::studioPack()===[] && !isset($names['DFB-Pokal']))
            $names['DFB-Pokal (Studiotest)']='cup';
        $names['Nationaler Testpokal']='cup';
        return $names;
    }

    public static function create(DbConnection $db,int $user,bool $admin,array $input): int {
        $options=self::options($db,$admin);
        $settings=FmtvService::settings($db);
        $name=(string)($input['competition']??'');
        $round=(string)($input['round']??'');
        $code=$options['competitions'][$name]??null;
        $size=self::ROUNDS[$round]??0;
        if (!$code || !$size || ($code==='sc' && $round!=='Finale') || ($round==='Ligaphase' && $code==='cup') || ($round==='Play-offs' && $code==='cup')) {
            throw new InvalidArgumentException('Diese Wettbewerbsphase steht für den Test nicht zur Verfügung.');
        }
        $public=($input['visibility']??'')==='public';
        if ($public && empty($settings['test_public'])) throw new InvalidArgumentException('Öffentliche Testsendungen sind deaktiviert.');
        $custom=(int)($input['size']??0);
        if ($code==='cup' && in_array($custom,[2,4,8,16,32,64,128],true)) $size=$custom;
        $league=$round==='Ligaphase';
        $clubs=self::clubs($db,$size,(string)($input['clubs']??''),!$league&&($input['real_clubs']??'')==='1');
        $now=getNowAsTimestamp();
        $pots=[];
        if ($league) {
            $potSize=$code==='ecl'?6:9;
            foreach (array_chunk($clubs,$potSize) as $index=>$group) {
                foreach ($group as $club) $pots[$club['id']]=$club+['pot'=>$index+1];
            }
            try { $calendar=FmtvLeagueDraw::plan(array_chunk(array_values($pots),$potSize)); }
            catch (DomainException $error) { throw new InvalidArgumentException($error->getMessage()); }
            $pairs=array_merge(...$calendar);
        } elseif ($round==='Play-offs') {
            $ranked=array_merge(range(1100001,1100008),array_column($clubs,'id'));
            $pots=array_column($clubs,null,'id');
            $pairs=FmtvKnockoutDraw::playoffs($ranked);
        } else {
            $pots=array_column($clubs,null,'id');
            $teams=array_map(static fn($club)=>['team_id'=>$club['id'],'league_id'=>$club['league_id']],$clubs);
            $native=NationalCupService::qualificationFixturePlan($db,0,$name,$round,$now,$teams,50);
            $pairs=array_map(static fn($match)=>[(int)$match['home_verein'],(int)$match['gast_verein']],$native);
        }

        $spacing=(int)$settings['spacing'];
        $events=FmtvService::timeline(['format'=>$league?'league':'knockout','spacing'=>$spacing,'media_version'=>FmtvMedia::ready($db)?2:0],$pairs,$pots);
        $start=$public?$now+12:$now;
        $end=$start+(int)end($events)[0];
        $db->connection->begin_transaction();
        try {
            $statement=$db->connection->prepare("INSERT INTO fmtv_show
                (competition,round_name,format,mode,owner_id,scheduled_at,airing_at,ends_at,status,expected,spacing,replay,pots)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)");
            try {
                $statement->execute([$name,$round,$league?'league':'knockout',$public?'public':'private',$user,$start,$start,$end,
                    $public?'live':'finished',count($pairs),$spacing,(int)$settings['test_replay'],json_encode($pots,JSON_THROW_ON_ERROR)]);
                $id=(int)$statement->insert_id;
            } finally { $statement->close(); }
            FmtvMedia::pin($db,['id'=>$id,'competition'=>$name,'format'=>$league?'league':'knockout',
                'mode'=>$public?'public':'private'],$input);
            foreach ($events as $seq=>[$time,$kind,$payload]) FmtvService::rows($db,'INSERT INTO fmtv_event VALUES (?,?,?,?,?)',
                [$id,$seq,$time,$kind,json_encode($payload,JSON_THROW_ON_ERROR)]);
            $db->connection->commit();
            return $id;
        } catch (Throwable $error) {
            $db->connection->rollback();
            throw $error;
        }
    }

    private static function clubs(DbConnection $db,int $size,string $input,bool $real=false): array {
        if (trim($input)==='' && $real) {
            $ids=FmtvService::rows($db,"SELECT V.id FROM verein V JOIN liga L ON L.id=V.liga_id
                WHERE V.nationalteam='0' AND V.is_reserve=0
                ORDER BY IF(COALESCE(V.bild,'')='',1,0),V.id LIMIT ".(int)$size);
            if (count($ids)!==$size) throw new InvalidArgumentException('Für diese Phase sind zu wenige echte Vereine verfügbar.');
            $input=implode(',',array_column($ids,'id'));
        }
        if (trim($input)==='') {
            $clubs=[];
            for ($i=0;$i<$size;$i++) $clubs[]=['id'=>1000000+$i,'name'=>'Testverein '.($i+1),'crest'=>'',
                'country'=>'Verband '.(($i%12)+1),'league_id'=>($i%12)+1];
            return $clubs;
        }
        $ids=array_values(array_unique(array_map('intval',preg_split('/[\s,]+/',trim($input)))));
        if (count($ids)!==$size || min($ids)<1) throw new InvalidArgumentException('Für diese Runde werden '.$size.' verschiedene Vereins-IDs benötigt.');
        $rows=FmtvService::rows($db,"SELECT V.id,V.name,V.bild crest,V.liga_id league_id,L.country_code,L.land
            FROM verein V JOIN liga L ON L.id=V.liga_id WHERE V.nationalteam='0' AND V.is_reserve=0
            AND V.id IN (".implode(',',array_fill(0,$size,'?')).')',$ids);
        if (count($rows)!==$size) throw new InvalidArgumentException('Mindestens ein Verein steht nicht zur Verfügung.');
        $byId=array_column($rows,null,'id');
        return array_map(static function ($id) use ($byId) {
            $row=$byId[$id];
            $row['id']=$id;
            $row['country']=$row['country_code']?:$row['land'];
            return $row;
        },$ids);
    }

    public static function cancel(DbConnection $db,int $id,int $user,bool $admin): void {
        if (!$admin) throw new InvalidArgumentException('Das Teststudio ist nicht freigegeben.');
        FmtvService::rows($db,"UPDATE fmtv_show SET status='cancelled' WHERE id=? AND owner_id=? AND mode IN ('private','public')",[$id,$user]);
    }
}