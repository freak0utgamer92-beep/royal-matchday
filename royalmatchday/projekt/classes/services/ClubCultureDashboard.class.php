<?php

final class ClubCultureDashboard {
    public static function view(WebSoccer $env,DbConnection $db,int $club,array $overview,string $tab): array {
        $root=(string)$env->getConfig('context_root');
        $now=getNowAsTimestamp();
        $ready=ClubCultureService::ready($db);
        $team=FanCenterService::query($db,'SELECT V.name,V.bild,L.land,S.picture stadium_picture
            FROM verein V LEFT JOIN liga L ON L.id=V.liga_id LEFT JOIN stadion S ON S.id=V.stadion_id WHERE V.id=?',[$club])[0]??[];
        if (!$team) return [];
        $seasonId=FanCenterService::currentSeason($db,$club);
        $team['season']=FanCenterService::query($db,'SELECT name FROM saison WHERE id=?',[$seasonId])[0]['name']??'';
        $design=OfficeVisualService::rows($db,[$club])[$club]??[];
        $team['image']=OfficeVisualService::header($design,(string)$team['stadium_picture'],(string)$team['bild'],$root);
        $team['crest']=OfficeTicketDesignService::imagePath('club',(string)$team['bild'],$root);
        $profile=FanCenterDashboard::hasTable($db,'club_fan_profile')?FanCenterService::query($db,'SELECT fans_total,fan_mood FROM club_fan_profile WHERE club_id=?',[$club])[0]??[]:[];
        $remaining=isset($profile['fans_total'])?(int)$profile['fans_total']:null;
        $fans=$tab==='fanclubs'?ClubRelationsService::getFanclubsForClub($db,$club,true):$overview['fanclubs'];
        usort($fans,static fn($a,$b)=>(int)$a['id']<=>(int)$b['id']);
        $countries=[];
        $active=0;$members=0;$loyal=0;
        foreach ($fans as &$fan) {
            $fan['crest']=OfficeVisualService::localImage('fanclubs',(string)$fan['logo'],$root);
            $fan['country']=($fan['culture_country']??'')?:'Land nicht erfasst';
            $fan['status']=$fan['culture_status']??'active';
            $fan['origin']=$fan['culture_origin']??'legacy';
            $fan['kind']=ClubCultureService::FAN_TYPES[$fan['culture_kind']??'local']??'';
            $fan['focus']=ClubCultureService::FAN_FOCUS[$fan['culture_focus']??'community']??'';
            if ($fan['status']==='dissolved') continue;
            if ($remaining!==null) {
                $fan['members_count']=min($remaining,(int)$fan['members_count']);
                $remaining-=$fan['members_count'];
            }
            $active++;
            $members+=(int)$fan['members_count'];
            $loyal+=(int)$fan['loyalty'];
            $countries[$fan['country']]=($countries[$fan['country']]??0)+(int)$fan['members_count'];
        }
        unset($fan);
        arsort($countries);
        usort($fans,static fn($a,$b)=>[(int)$b['created_ts'],(int)$b['id']]<=>[(int)$a['created_ts'],(int)$a['id']]);
        $match=in_array($tab,['overview','derbies'],true)?self::nextDuels($db,$club,$now,$root):[];
        $partners=array_map(static function ($row) use ($root) {
            $row['kind']=ClubCultureService::COOPERATION[$row['cooperation_kind']??'sport']??ClubCultureService::COOPERATION['sport'];
            $row['strength']=max(0,min(100,(int)($row['culture_strength']??$row['relationship_score'])));
            $row['level']=['Eingeschlafen','Schwache Zusammenarbeit','Aktive Zusammenarbeit','Starke Partnerschaft','Strategische Verbundenheit'][min(4,intdiv($row['strength'],20))];
            $row['crest']=OfficeTicketDesignService::imagePath('club',(string)$row['other_club_logo'],$root);
            return $row;
        },$overview['partners']);
        $derbies=array_map(static function ($row) use ($root,$match) {
            $row['origin']=ClubCultureService::ORIGINS[$row['rivalry_origin']??'agreed']??'Rivalität';
            $row['title']=($row['rivalry_name']??'')?:$row['other_club_name'];
            $row['strength']=max(0,min(100,(int)($row['culture_strength']??abs($row['relationship_score']))));
            $row['crest']=OfficeTicketDesignService::imagePath('club',(string)$row['other_club_logo'],$root);
            $row['next']=$match[(int)$row['other_club_id']]??null;
            return $row;
        },$overview['derbies']);
        usort($derbies,static fn($a,$b)=>$b['strength']<=>$a['strength']);
        $upcoming=array_values(array_filter($derbies,static fn($row)=>$row['next']!==null));
        usort($upcoming,static fn($a,$b)=>(int)$a['next']['datum']<=>(int)$b['next']['datum']);
        $next=$upcoming[0]??null;
        $relations=$tab==='relationships'?self::relationships($db,$club,$partners,$derbies,$ready):[];
        $selection=(int)$env->getRequestParameter($tab==='fanclubs'?'fanclub':'relation');
        $group=match($tab){'fanclubs'=>$fans,'derbies'=>$derbies,'partners'=>$partners,default=>[]};
        $selected=array_column($group,null,'id')[$selection]??null;
        $kind=match($tab){'fanclubs'=>'fanclub','derbies'=>'rivalry','partners'=>'partner',default=>''};
        $historyKind=(string)$env->getRequestParameter('category');
        if (!in_array($historyKind,['fanclub','rivalry','partner'],true)) $historyKind='';
        $history=[];
        $trend=[];
        if ($ready) {
            if ($selected) {
                $history=FanCenterService::query($db,'SELECT * FROM club_culture_history WHERE club_id=? AND kind=? AND item_id=?
                    ORDER BY event_at DESC,event_key DESC LIMIT 40',[$club,$kind,$selection]);
                $trend=array_reverse(array_slice(array_values(array_filter($history,static fn($row)=>$row['value_after']!==null)),0,12));
            } elseif (in_array($tab,['overview','history'],true)) {
                $history=FanCenterService::query($db,'SELECT * FROM club_culture_history WHERE club_id=?'.($historyKind!==''?' AND kind=?':'').
                    ' ORDER BY event_at DESC,event_key DESC LIMIT '.($tab==='overview'?5:80),$historyKind!==''?[$club,$historyKind]:[$club]);
            }
        }
        if ($tab==='derbies' && $selected) {
            $opponent=(int)$selected['other_club_id'];
            $selected['fixtures']=self::pastDuels($db,$club,$opponent,$now);
            $published=ClubCultureService::publishedCondition($db,'M');
            $selected['record']=FanCenterService::query($db,"SELECT id,home_verein,home_tore,gast_tore FROM spiel M
                WHERE berechnet='1' AND datum<=? $published AND
                ((home_verein=? AND gast_verein=?) OR (home_verein=? AND gast_verein=?))
                AND home_tore<>gast_tore ORDER BY ABS(home_tore-gast_tore) DESC,datum DESC,id DESC LIMIT 1",
                [$now,$club,$opponent,$opponent,$club])[0]??null;
        }
        if ($tab==='fanclubs' && !$selected) {
            $filter=(string)$env->getRequestParameter('country');
            $status=(string)$env->getRequestParameter('status');
            $search=mb_strtolower(trim(mb_substr((string)$env->getRequestParameter('fan_search'),0,80)));
            $fans=array_values(array_filter($fans,static fn($row)=>
                ($filter===''||$row['country']===$filter)&&($status===''||$row['status']===$status)
                && ($search===''||mb_stripos($row['name'].' '.$row['location'],$search)!==false)));
        }
        $metrics=['partners'=>count($partners),'derbies'=>count($derbies),'fans'=>$active,'members'=>$members,
            'loyalty'=>$active?(int)round($loyal/$active):null,'countries'=>count(array_diff_key($countries,['Land nicht erfasst'=>true])),
            'mood'=>$profile['fan_mood']??null];
        return compact('ready','team','partners','derbies','next','relations','fans','countries','metrics','selected','history','historyKind','trend')
            + ['cooperation'=>ClubCultureService::COOPERATION,'states'=>ClubCultureService::LIFECYCLE,
                'filters'=>['country'=>$filter??'','status'=>$status??'','search'=>$search??''],'token'=>ClubCultureService::token()];
    }

    private static function relationships(DbConnection $db,int $club,array $partners,array $derbies,bool $ready): array {
        $relationships=[];
        if ($ready) {
            $pairs=FanCenterService::query($db,'SELECT V.id other_club_id,V.name other_club_name,V.bild other_club_logo,
                P.club_score,P.rivalry,P.fan_score FROM club_culture_pair P JOIN verein V ON V.id=IF(P.club_a=?,P.club_b,P.club_a)
                WHERE P.club_a=? OR P.club_b=? ORDER BY P.last_match DESC LIMIT 250',[$club,$club,$club]);
            $relationships=array_column($pairs,null,'other_club_id');
        }
        foreach ($partners as $partner) {
            $id=(int)$partner['other_club_id'];
            $relationships[$id]=($relationships[$id]??[])+$partner;
            $relationships[$id]['club_score']=$partner['strength'];
        }
        foreach ($derbies as $derby) {
            $id=(int)$derby['other_club_id'];
            $relationships[$id]=($relationships[$id]??[])+$derby;
            $relationships[$id]['rivalry']=$derby['strength'];
        }
        return array_values($relationships);
    }

    private static function nextDuels(DbConnection $db,int $club,int $now,string $root): array {
        $rows=FanCenterService::query($db,"SELECT M.id,M.datum,M.spieltyp,M.spieltag,M.pokalname,M.pokalrunde,M.home_verein,
            IF(M.home_verein=?,M.gast_verein,M.home_verein) opponent,L.name league,S.name stadium,S.picture stadium_picture
            FROM spiel M JOIN club_relation R ON R.club_a_id=LEAST(M.home_verein,M.gast_verein)
              AND R.club_b_id=GREATEST(M.home_verein,M.gast_verein) AND R.relation_type='derby' AND R.status IN ('accepted','dissolve_pending')
            LEFT JOIN liga L ON L.id=M.liga_id LEFT JOIN stadion S ON S.id=M.stadion_id
            WHERE (M.home_verein=? OR M.gast_verein=?) AND M.berechnet='0' AND M.datum>=?
            ORDER BY M.datum,M.id LIMIT 100",[$club,$club,$club,$now]);
        $designs=OfficeVisualService::rows($db,array_unique(array_map('intval',array_column($rows,'home_verein'))));
        $next=[];
        foreach ($rows as $row) {
            $row['image']=OfficeVisualService::ticket($designs[(int)$row['home_verein']]??[],(string)$row['stadium_picture'],$root);
            $next[(int)$row['opponent']]??=$row;
        }
        return $next;
    }

    private static function pastDuels(DbConnection $db,int $club,int $opponent,int $now): array {
        $published=ClubCultureService::publishedCondition($db,'M');
        return FanCenterService::query($db,"SELECT id,datum,home_verein,home_tore,gast_tore,spieltyp
            FROM spiel M WHERE berechnet='1' AND datum<=? $published AND ((home_verein=? AND gast_verein=?) OR (home_verein=? AND gast_verein=?))
            ORDER BY datum DESC,id DESC LIMIT 12",[$now,$club,$opponent,$opponent,$club]);
    }
}
