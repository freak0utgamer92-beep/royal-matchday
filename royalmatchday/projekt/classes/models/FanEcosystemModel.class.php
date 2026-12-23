<?php

final class FanEcosystemModel implements IModel {
    public function __construct(private $db,$i18n,private $env) {}
    public function renderView() { return true; }

    public function getTemplateParameters() {
        $data=['suppress_global_sidebar'=>true,'fan_ready'=>false];
        $club=(int)$this->env->getUser()->getClubId($this->env,$this->db);
        if (!$club) return $data+['fan_unavailable'=>'Für die Fan-Zentrale benötigst du einen Verein.'];
        if (!FanCenterService::ready($this->db)) return $data+['fan_unavailable'=>'Die Fan-Zentrale benötigt die Datenbankmigration 202611260011.'];
        $profile=FanEcosystemService::getProfileForClub($this->env,$this->db,$club);
        if (!$profile) return $data+['fan_unavailable'=>'Für diesen Verein liegt kein Fanprofil vor.'];

        $db=$this->db;
        $team=FanCenterService::query($db,'SELECT V.id,V.name,V.bild,S.picture AS stadium_picture,L.land
            FROM verein V LEFT JOIN stadion S ON S.id=V.stadion_id LEFT JOIN liga L ON L.id=V.liga_id WHERE V.id=?',[$club])[0];
        $stadium=(string)($team['stadium_picture']??'');
        $hero=$stadium!=='' && $stadium===basename($stadium) && is_file(BASE_FOLDER.'/uploads/stadium/'.$stadium)
            ? 'uploads/stadium/'.rawurlencode($stadium) : 'img/stadium-bg.webp';
        $tabs=['overview'=>'Übersicht','structure'=>'Fanstruktur','expectations'=>'Fanerwartungen','actions'=>'Fanaktionen',
            'clubs'=>'Fanclubs','economy'=>'Nachfrage & Wirtschaft','statistics'=>'Statistiken','history'=>'Historie'];
        $tab=(string)$this->env->getRequestParameter('tab');
        if (!isset($tabs[$tab])) $tab='overview';
        $current=FanCenterService::currentSeason($db,$club);
        $settings=FanCenterService::settings($db);
        $raw=FanCenterService::profile($db,$club);
        $raw['fans_total']=$profile['fans_total'];
        $raw['fan_mood']=$profile['fan_mood'];
        foreach ($profile['types'] as $key=>$type) $raw[$key.'_pct']=$type['pct'];
        FanCenterService::sample($db,$club,$current,$raw,null,false);
        $state=FanCenterService::state($db,$club,$raw);
        $seasons=FanCenterDashboard::seasons($db,$club,$current);
        $timeline=FanCenterDashboard::timeline($db,$club,$seasons,$current,$raw,$state);
        $selected=(int)$this->env->getRequestParameter('season');
        if (!isset($timeline[$selected])) $selected=$current?: (int)array_key_first($timeline);
        $live=$selected===$current;
        $stats=$timeline[$selected]??['fans_latest'=>$raw['fans_total'],'mood_latest'=>$raw['fan_mood'],'binding'=>$state['binding'],'reach'=>$state['reach']];
        $mix=$live?array_map(static fn($key)=>(float)$raw[$key.'_pct'],array_keys(FanCenterService::GROUPS))
            : json_decode($stats['groups_latest']??'null',true);
        if ($live) $mix=array_combine(array_keys(FanCenterService::GROUPS),$mix);
        $price=$live && in_array($tab,['overview','structure'],true) ? FanCenterDashboard::priceRatio($db,$club):null;
        $groups=FanCenterDashboard::groups((int)($stats['fans_latest']??0),$mix,
            json_decode($stats['groups_open']??'null',true),isset($stats['fans_open'])?(int)$stats['fans_open']:null,
            isset($stats['mood_latest'])?(int)$stats['mood_latest']:null,isset($stats['binding'])?(int)$stats['binding']:null,$price,$settings);
        $staff=$live && in_array($tab,['overview','actions'],true)?FanCenterService::staff($this->env,$db,$club):[];
        $network=$live?FanCenterService::network($db,$club):json_decode($stats['network']??'[]',true);
        foreach ($network as &$country) {
            $country['clubs']=max(1,(int)floor($country['interest']/4));
            $country['members']=$country['interest']*max(5,min(40,(int)round(sqrt((int)($stats['fans_latest']??0))/16)));
        }
        unset($country);
        $foreign=array_values(array_filter($network,static fn($row)=>$row['country']!==$team['land']));
        $registered=$live && $tab==='clubs' && FanCenterDashboard::hasTable($db,ClubRelationsService::T_FAN)
            ? ClubRelationsService::getFanclubsForClub($db,$club) : [];
        $offers=[];
        $log=[];
        if (in_array($tab,['actions','history','statistics'],true)) {
            $log=FanCenterService::query($db,'SELECT * FROM fan_center_actions WHERE club_id=? AND season_id=?
                ORDER BY created_at DESC,id DESC',[$club,$selected]);
        }
        $facilities=$live && $tab==='actions' ? FanCenterService::facilities($db,$club) : [];
        if ($live && $tab==='actions') {
            $activity=FanCenterService::query($db,"SELECT code,status,completed_at,due_at FROM fan_center_actions
                WHERE club_id=? AND status IN ('planned','done') ORDER BY id DESC",[$club]);
            $recent=[];
            foreach ($activity as $row) $recent[$row['code']]??=$row;
            foreach (FanCenterService::ACTIONS as $code=>$definition) {
                if (empty($settings['enabled_'.$code]??1)) continue;
                $last=$recent[$code]??[];
                $offers[$code]=['quote'=>FanCenterActions::quote($code,(int)$raw['fans_total'],$settings,$staff),
                    'planned'=>($last['status']??'')==='planned'?(int)$last['due_at']:0,
                    'available_at'=>!empty($last['completed_at']) ? (int)$last['completed_at']+$definition[5]*86400:0];
            }
        }
        $fixture=$live && in_array($tab,['overview','economy'],true)?FanCenterDashboard::fixture($this->env,$db,$club):[];
        $expectations=in_array($tab,['overview','expectations'],true) ? FanCenterDashboard::expectations($db,$club,$selected,$stats,$live):[];
        $history=$tab==='history' || ($live && $tab==='overview') ? FanCenterService::query($db,'SELECT id,event_ts,event_key,fan_history.fans_after-fan_history.fans_before AS delta,
            fans_before,fans_after,mood_after FROM club_fan_history fan_history WHERE club_id=? ORDER BY event_ts DESC,id DESC LIMIT 150',[$club]):[];
        foreach ($history as $key=>&$event) {
            $previous=$history[$key+1]['mood_after']??null;
            $event['mood_change']=$previous===null?null:(int)$event['mood_after']-(int)$previous;
        }
        unset($event);
        if ($tab==='history' && $selected) {
            $start=(int)($stats['kickoff']??0);
            $end=0;
            foreach ($seasons as $season) {
                $kickoff=(int)$season['kickoff'];
                if ($start>0 && $kickoff>$start && (!$end || $kickoff<$end)) $end=$kickoff;
            }
            $history=FanCenterService::query($db,"SELECT H.*,H.fans_after-H.fans_before delta FROM club_fan_history H
                LEFT JOIN spiel M ON H.event_ref LIKE 'match:%' AND M.id=CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(H.event_ref,':',2),':',-1) AS UNSIGNED)
                LEFT JOIN fan_center_actions A ON H.event_ref=CONCAT('fan-action:',A.id) AND A.club_id=H.club_id
                WHERE H.club_id=? AND (M.saison_id=? OR A.season_id=? OR H.event_ref LIKE ?
                    OR ((M.id IS NULL OR M.spieltyp<>'Ligaspiel') AND A.id IS NULL
                        AND (H.event_ref IS NULL OR H.event_ref NOT LIKE 'season:%') AND ?>0 AND H.event_ts>=?
                        AND (?=0 OR H.event_ts<?)))
                ORDER BY H.event_ts DESC,H.id DESC LIMIT 150",
                [$club,$selected,$selected,"season:$selected:%",$start,$start,$end,$end]);
        }
        $chart=array_reverse(array_slice(array_values(array_filter($timeline,static fn($row)=>
            (int)$row['id']<=$selected && isset($row['fans_latest']))),0,8));
        $signals=[];
        foreach ($history as $event) {
            if (count($signals)>=5) break;
            if (!empty($event['mood_change'])) $signals[]=$event;
        }
        $records=[];
        foreach (['fans_latest'=>'Größte erfasste Fanbasis','mood_max'=>'Beste Fanstimmung',
            'occupancy'=>'Beste Stadionauslastung','growth'=>'Größtes Fanwachstum','crowd'=>'Zuschauerrekord'] as $key=>$label) {
            foreach ($timeline as $row) {
                if (isset($row[$key]) && (!isset($records[$key]) || $row[$key]>$records[$key]['value'])) {
                    $records[$key]=['label'=>$label,'value'=>$row[$key],'season'=>$row['name'],'percent'=>in_array($key,['mood_max','occupancy','growth'],true)];
                }
            }
        }
        $previousRows=array_values(array_filter($timeline,static fn($row)=>(int)$row['id']<$selected && !empty($row['fans_latest'])));
        $previous=(int)($previousRows[0]['fans_latest']??0);
        $comparison=$previous>0 && isset($stats['fans_latest'])?100*($stats['fans_latest']-$previous)/$previous:null;
        $finance=$tab==='economy'?FanCenterDashboard::finance($db,$club,$selected):[];
        $players=$tab==='actions' && $live?FanCenterService::query($db,"SELECT id,COALESCE(NULLIF(kunstname,''),CONCAT_WS(' ',vorname,nachname)) name
            FROM spieler WHERE verein_id=? AND status='1' AND team_type='first' ORDER BY name",[$club]):[];
        $seasonPasses=null;
        if ($tab==='statistics' && $selected && SeasonTicketsService::ready($db)) {
            $sale=FanCenterService::query($db,"SELECT sales FROM ticketing_season_pass WHERE club_id=? AND season_id=? AND phase='closed'",[$club,$selected])[0]??[];
            $sectors=json_decode($sale['sales']??'{}',true)['current']??null;
            if (is_array($sectors)) $seasonPasses=array_sum($sectors);
        }
        $attractiveness=isset($stats['binding'],$stats['mood_latest']) ? round(.35*$stats['binding']+.4*$stats['mood_latest']+.25*($stats['reach']??0)):null;
        return array_replace($data,[
            'fan_ready'=>true,'fan_team'=>$team,'fan_hero'=>$hero,'fan_tokens'=>FanCenterService::token(),
            'fan_tabs'=>$tabs,'fan_tab'=>$tab,'fan_live'=>$live,'fan_current'=>$current,'fan_selected'=>$selected,'fan_seasons'=>$seasons,
            'fan_stats'=>$stats,'fan_groups'=>$groups,'fan_chart'=>$chart,'fan_staff'=>$staff,'fan_fixture'=>$fixture,
            'fan_now'=>getNowAsTimestamp(),'fan_expectations'=>$expectations,'fan_network'=>$network,'fan_foreign'=>$foreign,'fan_offers'=>$offers,
            'fan_partners'=>SponsorCenterService::eventPartners($db,$club,$current,(int)($offers['family']['quote']??0)),
            'fan_registered_clubs'=>$registered,'fan_actions'=>FanCenterService::ACTIONS,'fan_log'=>$log,'fan_tasks'=>FanCenterService::TASKS,'fan_facilities'=>$facilities,
            'fan_task_modes'=>$tab==='actions' && $live?FanCenterActions::policy($this->env,$db,$club):[],
            'fan_action_budget'=>$tab==='actions' && $live?FanCenterActions::seasonBudget($db,$club):0,
            'fan_target'=>$tab==='actions' && $live?ClubCultureService::activityTarget($db,$club,(int)$this->env->getRequestParameter('fanclub')):null,
            'fan_target_actions'=>ClubCultureService::FAN_ACTIVITIES,
            'fan_timeline'=>$timeline,'fan_events'=>$history,'fan_signals'=>$signals,'fan_records'=>$records,'fan_comparison'=>$comparison,
            'fan_finance'=>$finance,'fan_players'=>$players,'fan_attractiveness'=>$attractiveness,'fan_season_passes'=>$seasonPasses,
        ]);
    }
}

