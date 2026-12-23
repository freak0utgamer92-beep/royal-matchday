<?php

final class StaffCenterDashboard {
    public static function build(StaffCenterService $service, WebSoccer $env, DbConnection $db, array $club, array $settings, int $limit, int $user, array $request): array {
        $id=(int)$club['id'];
        $roles=$service->roles();
        $departments=StaffCenterService::catalog()['departments'];
        $choices=static fn($key,$choices,$fallback)=>is_string($request[$key]??null) && isset($choices[$request[$key]]) ? $request[$key] : $fallback;
        $tab=$choices('staff_tab',StaffCenterService::TABS,'overview');
        $dept=$choices('department',$departments,'');
        $position=$choices('position',$roles,'');
        $roster=[];
        $members=[];
        foreach ($service->query("SELECT * FROM staff_member WHERE team_id=? AND status='active' ORDER BY name",[$id]) as $row) {
            $card=$service->staffCard($row,$roles);
            $card['compensation']=StaffsDataService::calculateDismissCompensation($env,$db,$row);
            $roster[]=$card;
            $members[$row['position']]=$card;
        }
        $groups=[];
        foreach ($departments as $key=>[$name,$description,$icon]) {
            $positions=array_filter($roles,static fn($role)=>$role['department']===$key);
            $available=array_filter($positions,static fn($role,$code)=>$role['enabled']||isset($members[$code]),ARRAY_FILTER_USE_BOTH);
            $filled=count(array_intersect_key($members,$available));
            $groups[$key]=compact('name','description','icon','available','filled');
        }
        $settingsByTask=array_column($service->query('SELECT * FROM staff_center_task WHERE team_id=?',[$id]),null,'task');
        $tasks=[];
        $delegated=0;
        foreach (StaffCenterService::TASKS as $key=>[$department,$name,$role,$page,$allowsAuto]) {
            $saved=$settingsByTask[$key]??[];
            $person=$members[$role]??null;
            $auto=$allowsAuto && StaffCenterService::autoReady($key,$db);
            $supported=$auto || StaffCenterService::reviewReady($key,$db);
            $available=$supported && $person && $person['contract_seasons_remaining']>0 && !empty($roles[$role]['enabled']) && !empty($settings['automation']);
            $mode=$available && (int)($saved['staff_id']??0)===(int)$person['id'] && (($saved['mode']??'self')!=='auto' || $auto)
                ? $saved['mode'] : 'self';
            $rules=json_decode($saved['rules']??'{}',true)??[];
            $tasks[$department][$key]=compact('name','role','page','auto','supported','person','available','mode','rules');
            if ($key==='youth' && $mode==='recommend') {
                $next=$service->query("SELECT id FROM youthmatch WHERE (home_team_id=? OR guest_team_id=?)
                    AND simulated<>'1' AND matchdate>? ORDER BY matchdate,id LIMIT 1",[$id,$id,getNowAsTimestamp()])[0]??null;
                $tasks[$department][$key]['nextMatch']=(int)($next['id']??0);
            }
            $delegated+=(int)($mode!=='self');
        }
        $news=$service->query("SELECT L.*,M.name,CASE WHEN L.event_key LIKE 'training/%' OR L.event_key LIKE 'recovery/%' THEN 'training'
                WHEN L.event_key LIKE 'review/renew/%' OR L.event_key LIKE 'review/loans/%' THEN 'myteam'
                WHEN L.event_key LIKE 'review/wages/%' THEN 'finances'
                WHEN L.event_key LIKE 'review/travel/%' THEN 'myschedule'
                WHEN L.event_key LIKE 'review/search/%' OR L.event_key LIKE 'review/scouting/%' THEN 'scouting-center'
                WHEN L.event_key LIKE 'review/tickets/%' OR L.event_key LIKE 'review/season_tickets/%' OR L.event_key LIKE 'tickets/%' THEN 'tickets'
                WHEN L.event_key LIKE 'review/%' THEN 'stadiumenvironment' ELSE '' END AS target
            FROM staff_center_log L LEFT JOIN staff_member M ON M.id=L.staff_id WHERE L.team_id=? ORDER BY L.id DESC LIMIT 8",[$id]);
        $expiring=count(array_filter($roster,static fn($row)=>(int)$row['contract_seasons_remaining']<=1));
        usort($roster,static fn($a,$b)=>$b['score']<=>$a['score'] ?: strcasecmp($a['name'],$b['name']));
        $board=class_exists('BoardManagementService') ? BoardManagementService::getBoardDashboard($env,$db,$id,$user) : [];
        $board['people']=self::boardMembers($service,$club,ClubManagementService::ready($db),$board['seasonPolicy']['label']??'');
        $watch=array_fill_keys(array_column($service->query('SELECT staff_id FROM staff_center_watch WHERE team_id=?',[$id]),'staff_id'),true);
        $market=[];
        if ($tab==='market') {
            foreach ($service->query("SELECT * FROM staff_member WHERE team_id=0 AND status='market' AND (market_show_until=0 OR market_show_until>=?) ORDER BY id LIMIT 500",[getNowAsTimestamp()]) as $row) {
                if (!isset($roles[$row['position']]) || !$roles[$row['position']]['enabled']) continue;
                $card=$service->staffCard($row,$roles);
                $card['watched']=isset($watch[$row['id']]);
                $card['interest']=StaffCenterService::interest($card,$club)['label'];
                $card['eligible']=count($roster)<$limit && !isset($members[$row['position']]);
                $market[]=$card;
            }
            usort($market,static fn($a,$b)=>$b['score']<=>$a['score'] ?: strcasecmp($a['name'],$b['name']));
        }
        $fanshop=StaffsDataService::getFanshopRevenueBonusPct($env,$db,$id);
        $production=StaffsDataService::getFanshopProductionCostReductionPct($env,$db,$id);
        $shopSynergy=isset($members['fanshop_manager']) ? StaffCenterService::fanshopSynergy($db,$id,$members['fanshop_manager']) : 0.0;
        $effects=[
            ['Regeneration',StaffsDataService::getFitnessRecoveryBonusPct($env,$db,$id),'Fitnesstrainer','+'],
            ['Verletzungsdauer',StaffsDataService::getPhysioDurationReductionPct($env,$db,$id),'Physiotherapeut','−'],
            ['Fanshopumsatz',$fanshop,'Fanshop-Manager','+'],
            ['Fanshop-Produktionskosten',$production,'Fanshop-Manager','−'],
        ];
        $history=[];
        $career=[];
        $courseAvailable=[];
        $season=0;
        if ($tab==='roster' && StaffCenterProfiles::installed($db)) {
            $season=StaffsDataService::getCurrentSeasonIdForTeam($db,$id);
            foreach ($service->query("SELECT C.staff_id,C.score,C.season_id,S.name FROM staff_center_career C
                JOIN staff_member P ON P.id=C.staff_id AND P.team_id=? AND P.status='active'
                LEFT JOIN saison S ON S.id=C.season_id ORDER BY C.season_id",[$id]) as $row) {
                $career[$row['staff_id']][$row['season_id']]=$row;
            }
            foreach ($roster as $person) {
                $personId=(int)$person['id'];
                if ($season && !isset($career[$personId][$season])) {
                    $career[$personId][$season]=['name'=>$board['seasonLabel']??'Aktuelle Saison','score'=>$person['score'],'season_id'=>$season];
                    ksort($career[$personId],SORT_NUMERIC);
                }
                $career[$personId]=array_slice($career[$personId]??[],-8);
                if ($season && !empty($settings['development']) && (int)$person['contract_seasons_remaining']>0) $courseAvailable[$personId]=true;
            }
            foreach ($service->query("SELECT L.staff_id,L.event_key FROM staff_center_log L JOIN staff_member P ON P.id=L.staff_id AND P.team_id=?
                WHERE L.event='Fortbildung' AND L.event_key LIKE ?",[$id,"course/%/$season"]) as $row) {
                if ($row['event_key']==="course/{$row['staff_id']}/$season") $courseAvailable[$row['staff_id']]=false;
            }
        }
        if ($tab==='roster') {
            foreach ($service->query("SELECT staff_id,detail,event_at FROM staff_center_log WHERE team_id=? AND event IN ('Saisonverlauf','Vertragsende') ORDER BY id DESC LIMIT 200",[$id]) as $row) {
                $history[$row['staff_id']][]=$row;
            }
        }
        $stations=StaffEmploymentService::history($db,array_column($tab==='market'?$market:($tab==='roster'?$roster:[]),'id'));
        $synergies=[];
        if ($tab==='effects') {
            $built=array_column($service->query("SELECT B.infra_area,MAX(B.infra_level) AS grade FROM stadiumbuilding B
                JOIN buildings_of_team T ON T.building_id=B.id AND T.team_id=? AND T.construction_deadline<=? GROUP BY B.infra_area",[$id,getNowAsTimestamp()]),'grade','infra_area');
            foreach ([
                ['Rehazentrum',['rehab','rehabilitation'],['physiotherapist','rehab_coach']],
                ['Fanshop',['fanshop'],['fanshop_manager','marketing_manager']],
                ['Jugendakademie',['youth'],['youth_trainer','youth_scout']],
                ['Catering',['catering'],['catering_manager','stadium_manager']],
                ['Sponsorenzentrum',['sponsor'],['sponsorship_manager']],
            ] as [$name,$areas,$required]) {
                $grade=0;
                foreach ($areas as $area) $grade=max($grade,(int)($built[$area]??0));
                $synergies[]=[$name,$grade,array_map(static fn($code)=>[$roles[$code]['label']??$code,isset($members[$code])],$required)];
            }
        }
        $salary=array_sum(array_column($roster,'salary'));
        $quality=$roster ? (int)round(array_sum(array_column($roster,'score'))/count($roster)) : null;
        $efficiency=$roster ? (int)round(array_sum(array_column($roster,'efficiency'))/count($roster)) : null;
        $managementExtensions=ClubManagementService::ready($db);
        return compact('managementExtensions','tab','dept','position','club','limit','roles','groups','roster','members','tasks','delegated','news','expiring','board','market','watch','fanshop','production','effects','synergies','shopSynergy','history','career','stations','courseAvailable','salary','quality','efficiency')
            +['tabs'=>StaffCenterService::TABS,'modes'=>StaffCenterService::MODES,'taskCount'=>count(StaffCenterService::TASKS),'token'=>StaffCenterService::csrf(),'courseFee'=>StaffCenterService::COURSE_FEE];
    }

    private static function boardMembers(StaffCenterService $service,array $club,bool $newProfiles,string $philosophy): array {
        $saved=array_column($service->query('SELECT * FROM staff_center_board WHERE team_id=?',[$club['id']]),null,'role');
        $roles=['president'=>'Präsidium','sport'=>'Sportvorstand','finance'=>'Finanzvorstand'];
        if ($newProfiles) {
            $result=[];
            foreach ($roles as $code=>$label) {
                [$name,$portrait]=ClubBoardPolicy::member((int)$club['id'],$code,$philosophy);
                $entry=$saved[$code]??[];
                $result[]=['label'=>$label,'name'=>$entry['name']??$name,'portrait'=>!empty($entry['portrait'])?$entry['portrait']:'img/staff-center/board-'.$portrait.'.webp'];
            }
            return $result;
        }
        $country=trim($club['land']??'');
        if (!$country) $country='Deutschland';
        $base=BASE_FOLDER.'/admin/config/names';
        $folders=is_dir($base) ? scandir($base) : [];
        $folder=in_array($country,$folders,true) && !in_array($country,['.','..'],true) ? $country : 'Deutschland';
        $nameFolder=BASE_FOLDER.'/admin/config/names/'.$folder;
        $first=is_file($nameFolder.'/firstnames.txt') ? file($nameFolder.'/firstnames.txt',FILE_IGNORE_NEW_LINES|FILE_SKIP_EMPTY_LINES) : [];
        $last=is_file($nameFolder.'/lastnames.txt') ? file($nameFolder.'/lastnames.txt',FILE_IGNORE_NEW_LINES|FILE_SKIP_EMPTY_LINES) : [];
        $result=[];
        foreach ($roles as $code=>$label) {
            $entry=$saved[$code]??[];
            $seed=crc32($club['id'].'/'.$code);
            $fallback=[
                'Deutschland'=>[['Andreas','Sebastian','Martin'],['Katharina','Jana','Nina'],['Winter','Krüger','Seidel','Weber','Keller']],
                'England'=>[['Alex','Jordan','Oliver'],['Hannah','Alice','Emily'],['Matthews','Wilson','Bennett','Clarke','Reed']],
                'Spanien'=>[['Miguel','Carlos','Daniel'],['Lucía','Sofía','Elena'],['Navarro','Santos','Moreno','Vidal','Suárez']],
                'Italien'=>[['Luca','Marco','Paolo'],['Giulia','Sofia','Maria'],['Moretti','Bianchi','Rinaldi','Costa','Ferri']],
                'Frankreich'=>[['Luc','Louis','Julien'],['Camille','Claire','Marion'],['Fontaine','Bernard','Laurent','Robert','Petit']],
            ];
            $portraits=['president'=>[1,4],'sport'=>[2,3],'finance'=>[5,6]];
            $portrait=$portraits[$code][$seed%2];
            [$male,$female,$family]=$fallback[$country]??$fallback['Deutschland'];
            $given=in_array($portrait,[1,3,4],true) ? ($first ?: $male) : $female;
            $firstName=$given[$seed%count($given)];
            if ($last) $family=$last;
            $name=trim($firstName).' '.trim($family[intdiv($seed,11)%count($family)]);
            $result[]=['label'=>$label,'name'=>$entry['name']??$name,'portrait'=>!empty($entry['portrait'])?$entry['portrait']:'img/staff-center/board-'.$portrait.'.webp'];
        }
        return $result;
    }
}

