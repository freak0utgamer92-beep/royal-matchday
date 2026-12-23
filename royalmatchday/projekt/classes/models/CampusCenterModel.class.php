<?php

final class CampusCenterModel implements IModel {
    private const TABS=['home'=>'Übersicht','buildings'=>'Gebäude','build'=>'Ausbau','development'=>'Werte & Boni',
        'economy'=>'Wirtschaft','gallery'=>'Bilder','history'=>'Historie'];

    public function __construct(private $db,private $i18n,private $env) {}
    public function renderView() { return true; }

    public function getTemplateParameters() {
        $public=$this->env->getPageId()==='campus-public';
        $club=$public ? max(0,(int)$this->env->getRequestParameter('id')) :
            (int)$this->env->getUser()->getClubId($this->env,$this->db);
        if (!$club) return ['campusCenter'=>['missing'=>true,'public'=>$public]];
        if (!CampusCenterService::ready($this->db)) return ['campusCenter'=>['pending'=>true,'public'=>$public]];
        $cols='V.id,V.name,V.bild,V.liga_id,S.name AS stadium_name,S.stadt,S.land,S.picture AS stadium_picture';
        if (!$public) $cols.=',V.finanz_budget';
        $manager=(int)$this->env->getUser()->id;
        $owner=$public ? '' : " AND $manager>0 AND COALESCE(P.user_id,V.user_id)=$manager";
        $team=CampusCenterService::rows($this->db,"SELECT $cols FROM verein V LEFT JOIN stadion S ON S.id=V.stadion_id LEFT JOIN verein P ON P.id=V.parent_club_id AND V.is_reserve=1
            WHERE V.id=$club AND V.status=1 AND V.nationalteam='0'$owner")[0] ?? null;
        if (!$team) return ['campusCenter'=>['missing'=>true,'public'=>$public]];
        $now=getNowAsTimestamp();
        $catalog=CampusCenterService::catalog($this->db,$club,$now);
        $extended=CampusFacilityOperations::ready($this->db);
        $preferences=$extended && !$public ? CampusFacilityOperations::preferences($this->db,$club) : [];
        $synergies=$extended && !$public ? CampusFacilityOperations::synergies($this->db) : [];
        $usage=$extended && !$public ? array_column(CampusCenterService::rows($this->db,"SELECT U.type,U.used,U.capacity
            FROM campus_facility_usage U JOIN spiel M ON M.id=U.match_id WHERE U.club_id=$club
            AND U.match_id=(SELECT P.match_id FROM campus_facility_usage P JOIN spiel Q ON Q.id=P.match_id
                WHERE P.club_id=U.club_id AND P.type=U.type ORDER BY Q.datum DESC,Q.id DESC LIMIT 1)"),null,'type') : [];
        $sites=CampusCenterMedia::sites($this->db,$club,$public);
        $gallery=CampusCenterMedia::media($this->db,$club,$public);
        $assignments=array_column(CampusCenterService::rows($this->db,"SELECT type,site_id FROM campus_v3_assignment WHERE club_id=$club"),'site_id','type');
        $publicSites=array_column($sites,null,'id');
        $siteTypes=CampusCenterService::SITE_TYPES;
        $main=$sites[0] ?? ['id'=>0,'type'=>'training','name'=>$team['stadt'] ?: 'Trainingsgelände','place'=>$team['land'],'cover_id'=>null,'admin_image'=>''];
        foreach ($sites as $site) {
            if (in_array($site['type'],['club','training'],true)) {$main=$site;break;}
        }
        $categories=CampusCenterService::categories($this->db);
        $cards=[];
        $counts=[];
        $bySite=[];
        foreach ($catalog['cards'] as $key=>$data) {
            if (!isset($categories[$data['category']])) $data['category']='special';
            if ($public && (!$data['public'] || !$data['current'] || ($data['category']==='stadium' && !$data['managed']))) continue;
            $assigned=(int)($assignments[$key] ?? $main['id']);
            $data['loc']=$publicSites[$assigned] ?? [];
            if ($data['current'] && isset($publicSites[$assigned])) $bySite[$assigned]=1+($bySite[$assigned] ?? 0);
            $data['picture']=CampusCenterService::asset($data,$data['current']);
            $data['photo']=null;
            foreach ($gallery as $item) if ($item['building_type']===$key) { $data['photo']=$item; break; }
            if ($extended && !$public) {
                $data['price_field']=CampusFacilityOperations::PRICES[$key] ?? null;
                $data['stage']=$data['current'] && $data['managed'] ? CampusFacilityOperations::stage($data['completed']) : [];
                $data['capacity']=$data['current'] ? CampusFacilityOperations::facilityCapacity($data) : 0;
                $data['usage']=$usage[$key] ?? null;
                if ($key==='boarding' && $data['current']) {
                    $data['residents']=CampusFacilityOperations::boardingCandidates($this->db,$club);
                    $data['usage']=['used'=>min($data['capacity'],CampusFacilityOperations::boardingCount($this->db,$club,$data)),
                        'capacity'=>$data['capacity'],'live'=>true];
                }
                $data['synergies']=array_values(array_filter($synergies,static fn($row)=>$row['enabled'] && ($row['source']===$key || $row['target']===$key)));
            }
            $counts[$data['category']]['built']=($counts[$data['category']]['built'] ?? 0)+($data['current']>0 ? 1 : 0);
            $counts[$data['category']]['total']=($counts[$data['category']]['total'] ?? 0)+1;
            if ($public) $data=array_intersect_key($data,array_flip(['code','label','current','picture','category','loc','photo']));
            $cards[$key]=$data;
        }
        if ($public) {
            $team=array_intersect_key($team,array_flip(['id','name','bild','stadt','land']));
            return ['campusCenter'=>compact('public','team','main','sites','siteTypes','gallery','cards','bySite')+
                ['points'=>$catalog['points'],'level'=>$catalog['level'],'tab'=>'public']];
        }
        $facilityEvents=$extended ? CampusCenterService::rows($this->db,"SELECT id,type,event_on,status,used,revenue,costs,hotel_rooms
            FROM campus_facility_event WHERE club_id=$club ORDER BY event_on DESC,id DESC LIMIT 24") : [];
        $eventDateMin=date('Y-m-d',strtotime('tomorrow',$now));
        $eventDateMax=date('Y-m-d',strtotime('+90 days',$now));
        $tab=(string)$this->env->getRequestParameter('ground_tab');
        $tabs=self::TABS;
        if (!isset($tabs[$tab]) && $tab!=='stadium') $tab='home';
        $category=(string)$this->env->getRequestParameter('category');
        if ($tab==='stadium') $category='stadium';
        elseif (!isset($categories[$category])) $category='sport';
        $activeCount=count(array_unique(array_column($catalog['projects'],'code')));
        $invested=array_sum(array_column($catalog['projects'],'cost'));
        $built=0;
        $total=0;
        foreach ($cards as $card) if ($card['managed'] || $card['category']!=='stadium') { $built+=(int)($card['current']>0); $total++; }
        $selected=(string)$this->env->getRequestParameter('building');
        $focus=$cards[$selected] ?? null;
        $editSite=(int)$this->env->getRequestParameter('edit_site');
        $editImage=(int)$this->env->getRequestParameter('edit_image');
        $filter=(string)$this->env->getRequestParameter('gallery_type');
        $token=CampusCenterService::token();
        $finance=$trend=$events=$periods=$period=[];
        $historyTotals=[];
        $fans=$averageAttendance=$homeMatches=0;
        if (in_array($tab,['development','economy','history'],true)) {
            $financeView=new FinanceSeasonViewService($this->db,$this->env,$this->i18n);
            $periods=$financeView->seasons($club,(int)$team['liga_id']);
            $selection=$this->env->getRequestParameter('season');
            foreach ($periods as $row) if ((string)$row['id']===(string)$selection || (!$selection && $row['current'])) {$period=$row;break;}
            if ($tab==='history' && !$selection) $period=[];
            if ($tab==='economy') {
                $finance=CampusCenterEconomy::report($this->db,$financeView->scope($period,[$club]));
                foreach (array_reverse(array_slice($periods,0,8)) as $row) {
                    $historic=CampusCenterEconomy::report($this->db,$financeView->scope($row,[$club]));
                    $trend[]=['name'=>$row['name'],'income'=>$historic['income'],'costs'=>$historic['costs']];
                }
                $fans=CampusCenterEconomy::fans($this->db,$club);
                $seasonId=(int)($period['id'] ?? CampusCenterService::seasonId($this->db,(int)$team['liga_id']));
                $seasonIds=array_map('intval',SeasonCycleService::seasonIds($this->db,$seasonId));
                if ($seasonIds) {
                    $seasonList=implode(',',$seasonIds);
                    $inputs=CampusCenterService::rows($this->db,"SELECT AVG(IF(berechnet=1,zuschauer,NULL)) AS audience,COUNT(*) AS fixtures
                        FROM spiel WHERE home_verein=$club AND saison_id IN ($seasonList) AND spieltyp='Ligaspiel'")[0] ?? [];
                    $averageAttendance=(int)($inputs['audience'] ?? 0);
                    $homeMatches=(int)($inputs['fixtures'] ?? 0);
                }
            }
            if ($tab!=='economy') {
                $seasonCondition=$period ? ' AND H.season_id='.(int)$period['id'] : '';
                $events=CampusCenterService::rows($this->db,"SELECT H.*,S.name AS season_name FROM campus_v3_history H
                    LEFT JOIN saison S ON S.id=H.season_id WHERE H.club_id=$club$seasonCondition ORDER BY H.happened DESC,H.id DESC LIMIT 160");
                if ($tab==='history') {
                    $historyTotals=CampusCenterEconomy::report($this->db,$financeView->scope($period,[$club]));
                    $historyTotals['completed']=0;
                    $historyTotals['seasons']=[];
                    foreach (CampusCenterService::rows($this->db,"SELECT T.construction_deadline,B.id,B.name,B.costs,B.infra_level
                        FROM buildings_of_team T JOIN stadiumbuilding B ON B.id=T.building_id
                        LEFT JOIN campus_v3_history H ON H.club_id=T.team_id AND H.happened=T.construction_deadline AND H.event='completed'
                        WHERE T.team_id=$club AND T.construction_deadline BETWEEN 1 AND $now AND H.id IS NULL ORDER BY T.construction_deadline DESC LIMIT 120") as $legacy) {
                        $time=(int)$legacy['construction_deadline'];
                        $sid=0;
                        $label='';
                        foreach ($periods as $row) if ($row['start'] && $time>=$row['start'] && $time<$row['end']) {$sid=$row['id'];$label=$row['name'];break;}
                        if ($period && $period['id']!==$sid) continue;
                        $events[]=['type'=>'','name'=>CampusCenterService::label($legacy['name']),'season_name'=>$label,
                            'event'=>'completed','happened'=>$time,'level'=>(int)$legacy['infra_level'],'cost'=>null];
                    }
                    usort($events,static fn($a,$b)=>(int)$b['happened']<=>(int)$a['happened']);
                    $historyTotals['completed']=count(array_filter($events,static fn($e)=>$e['event']==='completed'));
                    foreach ($periods as $row) {
                        $seasonId=(int)$row['id'];
                        $last=CampusCenterService::rows($this->db,"SELECT points FROM campus_v3_history WHERE club_id=$club AND season_id=$seasonId
                            AND event IN ('completed','demolished','level') ORDER BY happened DESC,id DESC LIMIT 1")[0]['points'] ?? null;
                        $historyTotals['seasons'][]=['name'=>$row['name'],'current'=>$row['current'],
                            'level'=>$row['current'] ? $catalog['level']['level'] : ($last === null ? null : CampusCenterService::level((int)$last)['level']),
                            'investment'=>CampusCenterEconomy::report($this->db,$financeView->scope($row,[$club]))['investment']];
                    }
                }
            }
        }
        return ['campusCenter'=>compact('public','team','main','sites','gallery','siteTypes','bySite','cards','categories','counts',
            'tab','tabs','category','activeCount','invested','built','total','selected','focus','editSite','editImage','filter',
            'token','finance','trend','events','periods','period','historyTotals','fans','averageAttendance','homeMatches','extended','preferences','facilityEvents','eventDateMin','eventDateMax') + $catalog + ['axes'=>CampusCenterService::AXES,
            'effects'=>CampusFacilityOperations::EFFECTS,'strategies'=>CampusFacilityOperations::STRATEGIES,'sortiments'=>CampusFacilityOperations::SORTIMENTS,
            'sponsorBonus'=>CampusCenterEffects::sponsorBonus($this->db,$club),'fanBonus'=>CampusCenterEffects::fanFactor($this->db,$club)]];
    }
}

