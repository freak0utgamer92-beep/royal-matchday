<?php

final class ClubManagerHistoryService {
    private const EMPTY_STATS=['games'=>0,'wins'=>0,'draws'=>0,'losses'=>0,'goals'=>0,'against'=>0,'titles'=>0];

    public static function forClub(DbConnection $db,array $club,int $now,bool $reserve): array {
        $id=(int)$club['id'];
        $current=(int)$club['manager_id'];
        $active=$current?array_merge(self::EMPTY_STATS,[
            'manager_id'=>$current,'manager_name'=>$club['manager_name'],'picture'=>$club['manager_picture'],
            'started_at'=>null,'duration'=>null,'seasons'=>[],'trophies'=>[],'quote'=>null,'pps'=>null,'current'=>true,
        ]):null;
        $output=['active'=>$active,'former'=>[],'records'=>[],'total'=>self::EMPTY_STATS+['managers'=>0,'eras'=>0,'average'=>null],
            'minimum'=>max(1,(int)getConfig('club_manager_record_min_matches',20))];
        if ($reserve || !ClubHistoryService::ready($db)) return $output;
        $eras=ClubCenterService::rows($db,'SELECT E.id,E.manager_id,COALESCE(U.nick,E.manager_name) manager_name,
            E.started_at,E.ended_at,U.picture FROM '.ClubHistoryService::ERA_TABLE.' E
            LEFT JOIN user U ON U.id=E.manager_id WHERE E.club_id=? ORDER BY E.started_at DESC,E.id DESC',[$id]);
        if (!$eras) return $output;
        $matches=self::matches($db,$id);
        $trophies=[];
        if (ClubMuseumService::ready($db)) {
            $trophies=ClubCenterService::rows($db,"SELECT E.id,E.event_date,E.title,E.manager_id,E.season_id,
                A.asset_path,S.name season FROM club_museum_exhibits E LEFT JOIN club_museum_assets A ON A.competition_id=E.asset_key
                LEFT JOIN saison S ON S.id=E.season_id WHERE E.club_id=? AND E.type='trophy' AND E.event_date>0
                AND COALESCE(A.category,'') NOT IN ('Jugend','Reserve')
                AND E.event_key NOT LIKE 'youth-%' ORDER BY E.event_date DESC,E.id DESC",[$id]);
        }
        $placements=ClubCenterService::rows($db,"SELECT A.season_id,A.user_id,A.rank,A.date_recorded,S.name
            FROM achievement A JOIN saison S ON S.id=A.season_id
            WHERE A.team_id=? AND COALESCE(A.cup_round_id,0)=0 AND A.rank>0",
            [$id]);
        $claimedMatches=$claimedTitles=$knownManagers=$durations=$rated=[];
        $activeEra=false;
        foreach ($eras as $era) {
            $isCurrent=!$activeEra && !$era['ended_at'] && (int)$era['manager_id']===$current;
            $activeEra=$activeEra || $isCurrent;
            $end=$isCurrent?$now:(int)$era['ended_at'];
            $start=(int)$era['started_at'];
            $era['current']=$isCurrent;
            $era['picture']=ClubCenterService::asset('uploads/users',$era['picture']);
            $era['duration']=$start>0 && $end>=$start?$end-$start:null;
            $era+=self::EMPTY_STATS+['seasons'=>[],'trophies'=>[],'streak'=>0,'highest'=>null];
            $eligible=$start>0 && $end>=$start;
            $run=0;
            foreach ($matches as $m) {
                if (!$eligible || $m['date']<$start || ($isCurrent?$m['date']>$end:$m['date']>=$end)
                    || isset($claimedMatches[$m['id']]) || ($m['manager'] && $m['manager']!=$era['manager_id'])) continue;
                $claimedMatches[$m['id']]=true;
                $key=(int)$m['season_id'];
                $era['seasons'][$key]??=self::EMPTY_STATS+['label'=>$m['season_name'],'competitions'=>[]];
                $name=$m['competition'];
                $era['seasons'][$key]['competitions'][$name]??=self::EMPTY_STATS;
                $run=$m['result']==='wins'?$run+1:0;
                $era['streak']=max($era['streak'],$run);
                $difference=$m['goals']-$m['against'];
                if ($difference>0 && $difference>($era['highest']['difference']??0)) {
                    $era['highest']=$m+['difference'=>$difference];
                }
                foreach (['games'=>1,$m['result']=>1,'goals'=>$m['goals'],'against'=>$m['against']] as $field=>$value) {
                    $era[$field]+=$value;
                    $era['seasons'][$key][$field]+=$value;
                    $era['seasons'][$key]['competitions'][$name][$field]+=$value;
                }
            }
            foreach ($trophies as $trophy) {
                if (!$eligible || $trophy['event_date']<$start || ($isCurrent?$trophy['event_date']>$end:$trophy['event_date']>=$end)
                    || isset($claimedTitles[$trophy['id']]) || ($trophy['manager_id'] && $trophy['manager_id']!=$era['manager_id'])) continue;
                $claimedTitles[$trophy['id']]=true;
                $trophy['asset_path']=ClubMuseumService::safeAsset($trophy['asset_path']??'');
                $era['trophies'][]=$trophy;
            }
            foreach ($placements as $placement) {
                if (!$eligible || $placement['date_recorded']<$start || ($isCurrent?$placement['date_recorded']>$end:$placement['date_recorded']>=$end)
                    || (int)$placement['user_id']!==(int)$era['manager_id']) continue;
                $key=(int)$placement['season_id'];
                $era['seasons'][$key]??=self::EMPTY_STATS+['label'=>$placement['name'],'competitions'=>[]];
                $era['seasons'][$key]['rank']=(int)$placement['rank'];
            }
            $bestSeason=null;
            foreach ($era['seasons'] as $season) {
                if (!$season['label'] || !$season['games']) continue;
                $points=(3*$season['wins']+$season['draws'])/$season['games'];
                if ($bestSeason===null || $points>$bestSeason['pps']) $bestSeason=['label'=>$season['label'],'pps'=>$points];
            }
            $era['best_season']=$bestSeason;
            $era['titles']=count($era['trophies']);
            $era['quote']=$era['games']?100*$era['wins']/$era['games']:null;
            $era['pps']=$era['games']?(3*$era['wins']+$era['draws'])/$era['games']:null;
            if ($isCurrent) $output['active']=$era;
            else $output['former'][]=$era;
            $knownManagers[$era['manager_id']]=true;
            if (!$isCurrent && $era['duration']!==null) $durations[]=$era['duration'];
            $rated[]=$era;
            foreach (self::EMPTY_STATS as $field=>$_) $output['total'][$field]+=$era[$field];
        }
        if ($current) $knownManagers[$current]=true;
        $output['total']['managers']=count($knownManagers);
        $output['total']['eras']=count($eras);
        $output['total']['average']=$durations?(int)(array_sum($durations)/count($durations)):null;
        $output['records']=self::records($rated,$output['minimum']);
        usort($output['former'],static fn($a,$b)=>$b['ended_at']<=>$a['ended_at'] ?: $b['started_at']<=>$a['started_at']);
        return $output;
    }

    private static function matches(DbConnection $db,int $club): array {
        $rows=ClubCenterService::rows($db,"SELECT M.id,M.datum date,M.saison_id season_id,S.name season_name,
            COALESCE(NULLIF(M.pokalname,''),L.name,'Liga') competition,
            IF(M.home_verein=?,M.home_tore,M.gast_tore) goals,IF(M.home_verein=?,M.gast_tore,M.home_tore) against,
            IF(M.home_verein=?,M.home_user_id,M.gast_user_id) manager,
            IF(M.home_verein=?,M.home_penalty_goals-M.gast_penalty_goals,M.gast_penalty_goals-M.home_penalty_goals) shootout
            FROM spiel M LEFT JOIN saison S ON S.id=M.saison_id LEFT JOIN liga L ON L.id=M.liga_id
            WHERE (M.home_verein=? OR M.gast_verein=?) AND M.berechnet='1' AND M.spieltyp IN ('Ligaspiel','Pokalspiel')
            AND M.home_tore IS NOT NULL AND M.gast_tore IS NOT NULL",array_fill(0,6,$club));
        $indexed=[];
        foreach ($rows as $m) {
            $result=($m['goals']<=>$m['against']) ?: ($m['shootout']<=>0);
            $m['result']=['losses','draws','wins'][$result+1];
            $m['link']=true;
            $indexed[$m['id']]=$m;
        }
        if (ClubMuseumService::ready($db)) {
            $archive=ClubCenterService::rows($db,'SELECT A.*,S.name season_name FROM club_museum_matches A
                LEFT JOIN saison S ON S.id=A.season_id LEFT JOIN spiel M ON M.id=A.match_id
                WHERE A.club_id=? AND M.id IS NULL',[$club]);
            foreach ($archive as $a) {
                $data=json_decode($a['payload'],true)?:[];
                if ($a['event_date']<1 || !isset($data['competition'])) continue;
                $indexed[$a['match_id']]=['id'=>$a['match_id'],'date'=>$a['event_date'],'season_id'=>$a['season_id'],
                    'season_name'=>$a['season_name']??$data['season_name']??null,'competition'=>$data['competition'],
                    'goals'=>$a['goals'],'against'=>$a['conceded'],'manager'=>(int)($data['manager_id']??0),
                    'result'=>!empty($data['won'])?'wins':(!empty($data['lost'])?'losses':
                        ['losses','draws','wins'][1+($a['goals']<=>$a['conceded'])]),'link'=>false];
            }
        }
        usort($indexed,static fn($a,$b)=>$a['date']<=>$b['date'] ?: $a['id']<=>$b['id']);
        return $indexed;
    }

    private static function records(array $eras,int $minimum): array {
        $metrics=['duration'=>'Längste Amtszeit','games'=>'Meiste Spiele','wins'=>'Meiste Siege','quote'=>'Höchste Siegquote',
            'pps'=>'Meiste Punkte pro Spiel','titles'=>'Meiste Titel','seasons'=>'Meiste betreute Saisons','streak'=>'Längste Siegesserie'];
        $records=[];
        foreach ($metrics as $key=>$label) {
            $best=null;
            $names=[];
            foreach ($eras as $era) {
                if (in_array($key,['quote','pps'],true) && $era['games']<$minimum) continue;
                $value=$key==='seasons'?count(array_filter(array_keys($era['seasons']))):$era[$key];
                if ($value===null || $value<=0) continue;
                if ($best===null || $value>$best) { $best=$value; $names=[]; }
                if ($value==$best) $names[$era['manager_id']]=$era['manager_name'];
            }
            $records[]=['key'=>$key,'label'=>$label,'value'=>$best,'names'=>array_values($names)];
        }
        return $records;
    }
}
