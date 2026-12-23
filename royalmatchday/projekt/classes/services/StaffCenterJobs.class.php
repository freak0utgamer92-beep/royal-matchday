<?php

final class StaffCenterJobs {
    public static function run(StaffCenterService $staff, WebSoccer $env, DbConnection $db): void {
        $settings=$staff->settings();
        if (!empty($settings['enabled'])) {
            self::refreshMarket($staff,$db,max(count(StaffCenterService::catalog()['positions']),min(500,(int)($settings['market_size']??100))));
            if (!empty($settings['automation']) && TrainingCenterService::installed($db)) {
                foreach ($staff->query("SELECT team_id,task FROM staff_center_task WHERE task IN ('training','recovery') AND mode IN ('recommend','auto') ORDER BY task,team_id") as $row) {
                    try {
                        self::planTraining($staff,$env,$db,(int)$row['team_id'],$row['task']);
                    } catch (Throwable $error) {
                        error_log('Mitarbeiterzentrale, Training · '.$error);
                    }
                }
            }
        }
        if (!empty($settings['enabled']) && !empty($settings['automation'])) self::reviewTasks($staff,$env,$db);
        foreach ($staff->query("SELECT DISTINCT team_id FROM staff_member WHERE status='active' AND team_id>0") as $row) {
            $club=(int)$row['team_id'];
            try {
                self::advanceContracts($staff,$db,$club,!empty($settings['development']));
                if (!SeasonEndSalaryPaymentsService::isSeasonEndSalaryMode()) {
                    self::settleSalary($staff,$env,$db,$club);
                }
            } catch (Throwable $error) {
                error_log('Mitarbeiterzentrale, Saisonverarbeitung · '.$error);
            }
        }
    }

    private static function refreshMarket(StaffCenterService $staff, DbConnection $db, int $target): void {
        $roles=array_filter($staff->roles(),static fn($role)=>$role['enabled']);
        $profiles=StaffCenterProfiles::installed($db);
        if (!$roles) return;
        $db->connection->begin_transaction();
        try {
            $staff->query("SELECT setting FROM staff_center_settings WHERE setting='market_size' FOR UPDATE");
            $now=getNowAsTimestamp();
            $staff->query("UPDATE staff_member SET market_show_until=?+MOD(id,17)*86400 WHERE status='market' AND team_id=0 AND market_show_until=0",[$now+7*86400]);
            $available=array_column($staff->query("SELECT position,COUNT(*) AS count FROM staff_member
                WHERE status='market' AND team_id=0 AND market_show_until>=? GROUP BY position",[$now]),'count','position');
            $countries=['Deutschland','England','Italien','Spanien','Frankreich','Niederlande','Portugal','Belgien'];
            $add=static function($code) use($staff,$db,$countries,$now,$profiles,$roles) {
                $until=$now+random_int(14,28)*86400;
                $reusable=$staff->query("SELECT id FROM staff_member WHERE status='market' AND team_id=0 AND position=?
                    AND market_show_until<? ORDER BY market_show_until,id LIMIT 1 FOR UPDATE",[$code,$now-7*86400])[0]??null;
                if ($reusable) {
                    $staff->query('UPDATE staff_member SET market_show_until=? WHERE id=?',[$until,$reusable['id']]);
                    return;
                }
                $country=$countries[array_rand($countries)];
                $isMale=(bool)random_int(0,1);
                $name=StaffsDataService::generateStaffName($country,$isMale?'male':'female');
                $age=random_int(26,62);
                $attributes=StaffCenterProfiles::candidateValues($code,$age);
                $staff->query("INSERT INTO staff_member
                    (position,name,nationality,age,strength,tactics,experience,organization,marketing,sales,trend,efficiency,contract_seasons_total,created_at,market_show_until)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
                    array_merge([$code,$name,$country,$age],array_values($attributes),[random_int(1,4),$now,$until]));
                if ($profiles) {
                    $id=(int)$db->connection->insert_id;
                    $person=$attributes+['id'=>$id,'position'=>$code,'nationality'=>$country,'age'=>$age,'name'=>$name];
                    $profile=StaffCenterProfiles::create($person,random_int($isMale?1:5,$isMale?4:8));
                    $person['staff_profile']=json_encode($profile,JSON_THROW_ON_ERROR);
                    $score=StaffCenterService::quality($person,$roles[$code]['weights'])['score'];
                    $profile['asking']=StaffCenterProfiles::askingSalary($profile,$roles[$code],$score);
                    $staff->query('UPDATE staff_member SET staff_profile=? WHERE id=?',[json_encode($profile,JSON_THROW_ON_ERROR),$id]);
                }
            };
            $available=array_intersect_key($available,$roles);
            foreach ($roles as $code=>$role) {
                if (empty($available[$code])) {
                    $add($code);
                    $available[$code]=1;
                }
            }
            for ($i=array_sum($available);$i<$target;$i++) {
                asort($available);
                $code=array_key_first($available);
                $add($code);
                $available[$code]++;
            }
            $db->connection->commit();
        } catch (Throwable $error) {
            $db->connection->rollback();
            throw $error;
        }
    }

    private static function advanceContracts(StaffCenterService $staff, DbConnection $db, int $club, bool $development): void {
        $season=StaffsDataService::getCurrentSeasonIdForTeam($db,$club);
        if (!$season) return;
        $db->connection->begin_transaction();
        try {
            $staff->query('SELECT id FROM verein WHERE id=? FOR UPDATE',[$club]);
            $roles=$staff->roles();
            $canTrack=StaffCenterProfiles::installed($db);
            foreach ($staff->query("SELECT * FROM staff_member WHERE team_id=? AND status='active' AND staff_center_season<? FOR UPDATE",[$club,$season]) as $person) {
                $id=(int)$person['id'];
                if (!(int)$person['staff_center_season']) {
                    $staff->query('UPDATE staff_member SET staff_center_season=? WHERE id=?',[$season,$id]);
                    if ($canTrack) self::snapshot($staff,$id,$season,$staff->staffCard($person,$roles)['score']);
                    continue;
                }
                $previous=(int)$person['staff_center_season'];
                [$from,$to]=SeasonEndSalaryPaymentsService::window($db,$previous);
                $frozen=LeagueVisibilityService::clubUnderProtection($db,$club)
                    || ClubProtectionService::managedFraction($db,$club,$from,$to)<1;
                $remaining=max(0,(int)$person['contract_seasons_remaining']-($frozen?0:1));
                if ($canTrack) {
                    $start=(int)($staff->query("SELECT MIN(datum) AS start_time FROM spiel WHERE saison_id=? AND datum>0",[$previous])[0]['start_time']??$person['created_at']);
                    $tasks=(int)$staff->query("SELECT COUNT(*) AS total FROM staff_center_log WHERE team_id=? AND staff_id=? AND event='Erledigt' AND event_at>=?",[$club,$id,$start])[0]['total'];
                    $course=(bool)$staff->query('SELECT id FROM staff_center_log WHERE staff_id=? AND event_key=?',[$id,"course/$id/$previous"]);
                    self::snapshot($staff,$id,$previous,$staff->staffCard($person,$roles)['score']);
                    if ($development) {
                        $weights=$roles[$person['position']]['weights']??[];
                        [$xp,$changes,$profile]=StaffCenterProfiles::progress($person,$weights,$previous,$tasks,$course);
                        $staff->query('UPDATE staff_member SET experience=?,staff_profile=? WHERE id=?',[$xp,json_encode($profile,JSON_THROW_ON_ERROR),$id]);
                        if ($changes) {
                            $attribute=array_key_first($changes);
                            $staff->query("UPDATE staff_member SET $attribute=? WHERE id=?",[$changes[$attribute],$id]);
                        }
                    }
                }
                $staff->query('UPDATE staff_member SET staff_center_season=?,contract_seasons_remaining=?,age=LEAST(100,age+1) WHERE id=?',[$season,$remaining,$id]);
                $quality=$staff->staffCard($staff->query('SELECT * FROM staff_member WHERE id=?',[$id])[0],$roles)['score'];
                if ($canTrack) self::snapshot($staff,$id,$season,$quality);
                $staff->query('INSERT INTO staff_center_log(team_id,staff_id,event,detail,event_at,event_key) VALUES (?,?,?,?,?,?)',
                    [$club,$id,$remaining || $frozen?'Saisonverlauf':'Vertragsende',
                     $remaining || $frozen?"Mitarbeiterqualität: $quality/100. Verbleibende Saisons: $remaining.":'Der Vertrag ist ausgelaufen.',
                     getNowAsTimestamp(),"season/$id/$season"]);
                StaffEmploymentService::seasonCompleted($db,$id,$club);
                if (!$remaining && !$frozen) {
                    StaffEmploymentService::close($db,$id,$club,(int)$person['staff_center_season'],$quality,'expired');
                    $staff->query("UPDATE staff_member SET team_id=0,status='market',last_salary_week=0,contract_salary_season=NULL,market_show_until=0 WHERE id=?",[$id]);
                    $staff->query("UPDATE staff_center_task SET mode='self',staff_id=0 WHERE team_id=? AND staff_id=?",[$club,$id]);
                }
            }
            $db->connection->commit();
        } catch (Throwable $error) {
            $db->connection->rollback();
            throw $error;
        }
    }

    private static function snapshot(StaffCenterService $staff,int $id,int $season,int $score): void {
        $staff->query('INSERT IGNORE INTO staff_center_career(staff_id,season_id,score,recorded_at) VALUES (?,?,?,?)',
            [$id,$season,$score,getNowAsTimestamp()]);
    }

    private static function settleSalary(StaffCenterService $staff, WebSoccer $env, DbConnection $db, int $club): void {
        $season=StaffsDataService::getCurrentSeasonIdForTeam($db,$club);
        if (!$season) return;
        $db->connection->begin_transaction();
        try {
            $staff->query('SELECT id FROM verein WHERE id=? FOR UPDATE',[$club]);
            [$from,$to]=SeasonEndSalaryPaymentsService::window($db,$season);
            $protected=LeagueVisibilityService::clubUnderProtection($db,$club);
            $fraction=$protected?0:ClubProtectionService::managedFraction($db,$club,$from,$to);
            foreach ($staff->query("SELECT * FROM staff_member WHERE team_id=? AND status='active' AND last_salary_week<? ORDER BY id FOR UPDATE",[$club,$season]) as $person) {
                $salary=StaffsDataService::getFinalSeasonSalary($env,$db,$person);
                $amount=(int)round($salary*$fraction);
                $meta=['source_system'=>'staff','reference_type'=>'staff_salary','reference_id'=>(int)$person['id'],
                    'season_id'=>$season,'idempotency_key'=>"staff-center/salary/$club/{$person['id']}/$season"];
                if ($salary>$amount) {
                    ClubProtectionService::suspend($db,$club,$salary-$amount,'staff_weekly_salary_subject',
                        $protected?$meta:$meta+['period_from'=>$from,'period_to'=>$to]);
                }
                if ($protected) continue;
                if ($amount>0) {
                    BankAccountDataService::bookDebit($env,$db,$club,$amount,'staff_weekly_salary_subject',
                        StaffsDataService::getConfigOrDefault('projectname','owspro'),$meta,true);
                }
                $staff->query('UPDATE staff_member SET last_salary_week=? WHERE id=?',[$season,$person['id']]);
            }
            $db->connection->commit();
        } catch (Throwable $error) {
            $db->connection->rollback();
            throw $error;
        }
    }

    private static function reviewTasks(StaffCenterService $staff, WebSoccer $env, DbConnection $db): void {
        $assignments=$staff->query("SELECT T.team_id,T.task,T.staff_id,T.rules,M.position,V.finanz_budget,T.mode FROM staff_center_task T
            JOIN staff_member M ON M.id=T.staff_id AND M.team_id=T.team_id AND M.status='active' AND M.contract_seasons_remaining>0
            JOIN staff_center_role R ON R.role_code=M.position AND R.enabled=1
            JOIN verein V ON V.id=T.team_id AND V.user_id>0 AND V.status=1
            WHERE T.mode='recommend' OR (T.mode='auto' AND T.task IN ('loans','renew','wages','travel','sponsor_offers','sponsor_sign','sponsor_renew','sponsor_ads'))");
        $week=TrainingCenterService::monday(getNowAsTimestamp())->format('o-W');
        foreach ($assignments as $row) {
            try {
                $club=(int)$row['team_id'];
                $task=$row['task'];
                if ((StaffCenterService::REVIEW_TASKS[$task]??null)!==$row['position'] || !StaffCenterService::reviewReady($task,$db)) continue;
                if ($row['mode']==='auto' && !StaffCenterService::autoReady($task,$db)) continue;
                $mode=$row['mode'];
                $key='review/'.$task.'/'.$week.'/'.$mode;
                if ($staff->query('SELECT id FROM staff_center_log WHERE team_id=? AND event_key=?',[$club,$key])) continue;
                $rules=json_decode($row['rules']??'{}',true)??[];
                $detail='';
                if (StaffCenterTaskReports::canRunAutomatically($task)) {
                    $detail=StaffCenterTaskReports::build($staff,$club,$task,$rules);
                } elseif ($task==='sponsor' || str_starts_with($task,'sponsor_')) {
                    $detail=SponsorCenterService::staffReport($env,$db,$club,$task,$rules,$mode==='auto');
                } elseif ($task==='search' || $task==='scouting') {
                    $detail=self::scout($staff,$db,$club,(int)$row['finanz_budget'],$rules,$task==='search');
                } elseif ($task==='tickets') {
                    $detail=self::ticketAdvice($staff,$env,$db,$club);
                } elseif ($task==='season_tickets') {
                    $season=StaffsDataService::getCurrentSeasonIdForTeam($db,$club);
                    if ($season && ($calendar=SeasonTicketsService::calendar($db,$club,$season))) {
                        $pass=SeasonTicketsService::read($db,$club,$season);
                        $phase=SeasonTicketsService::phase($calendar,getNowAsTimestamp());
                        if (!$pass && in_array($phase,['planning','renewal','sale'],true)) {
                            $detail='Die Saison hat '.(int)$calendar['home_games'].' Heimspiele. Prüfe die Dauerkartenangebote in der Ticketzentrale.';
                        }
                    }
                } else {
                    $stadium=$row['task']==='stadium';
                    $cards=CampusCenterService::catalog($db,$club,getNowAsTimestamp())['cards'];
                    $choices=array_filter($cards,static fn($card)=>($card['category']==='stadium')===$stadium && !empty($card['maintenance']));
                    usort($choices,static fn($a,$b)=>$a['condition']<=>$b['condition']);
                    if ($choices) {
                        $target=$choices[0];
                        $detail=$target['label'].' warten. Zustand '.$target['condition'].' %. Kosten '.number_format($target['maintenance'],0,',','.').' €.';
                    }
                }
                if ($detail!=='') $staff->query("INSERT IGNORE INTO staff_center_log(team_id,staff_id,event,detail,event_at,event_key)
                    SELECT T.team_id,T.staff_id,?,?,?,? FROM staff_center_task T
                    JOIN staff_member M ON M.id=T.staff_id AND M.team_id=T.team_id AND M.status='active' AND M.contract_seasons_remaining>0
                    WHERE T.team_id=? AND T.task=? AND T.mode=? AND T.staff_id=?",
                    [$mode==='auto'?'Erledigt':'Empfehlung',mb_substr($detail,0,500),getNowAsTimestamp(),$key,$club,$task,$mode,$row['staff_id']]);
            } catch (Throwable $error) {
                error_log('Mitarbeiterzentrale, Empfehlung · '.$error);
            }
        }
    }

    private static function scout(StaffCenterService $staff, DbConnection $db, int $club, int $cash, array $rules, bool $market): string {
        $analysis=AiTransferSquadAnalysisService::analyzeClub($db,$club);
        $need=$analysis['needs'][0]??null;
        if (!$need) return '';
        $group=$need['group'];
        $coverage='Kaderbedarf auf Position '.$group.'. '.$need['label'];
        if (!$market) return $coverage;
        $positions=AiTransferSquadAnalysisService::POS_GROUPS[$group]??[];
        $fee=min((int)($rules['fee']??0),max(0,$cash-(int)($rules['reserve']??0)));
        if (!empty($rules['budget'])) $fee=min($fee,(int)$rules['budget']);
        if (!$positions || !$fee || empty($rules['salary'])) return $coverage;
        $placeholders=implode(',',array_fill(0,count($positions),'?'));
        $query="SELECT P.vorname,P.nachname,P.kunstname FROM spieler P JOIN verein V ON V.id=P.verein_id
            JOIN liga L ON L.id=V.liga_id WHERE P.status=1 AND V.status=1 AND P.verein_id<>?
            AND L.visibility_mode='active' AND L.public_transfer_access=1 AND P.transfermarkt=1 AND P.transfer_ende>?
            AND P.transfer_mindestgebot BETWEEN 1 AND ? AND P.vertrag_gehalt<=? AND P.age BETWEEN ? AND ?
            AND P.position_main IN ($placeholders) ORDER BY P.w_staerke DESC,P.transfer_mindestgebot,P.id LIMIT 3";
        $candidates=$staff->query($query,array_merge([$club,getNowAsTimestamp(),$fee,$rules['salary'],$rules['min_age']??18,$rules['max_age']??55],$positions));
        if (!$candidates) return $coverage;
        $names=array_map(static fn($p)=>$p['kunstname'] ?: trim($p['vorname'].' '.$p['nachname']),$candidates);
        return 'Kaderbedarf '.$group.' · Kandidaten innerhalb deiner Vorgaben: '.implode(', ',$names).'.';
    }

    private static function ticketAdvice(StaffCenterService $staff, WebSoccer $env, DbConnection $db, int $club): string {
        $fixture=$staff->query("SELECT M.id,M.gast_verein,M.spieltyp,M.pokalname,M.stadion_id,M.pokalrunde,G.name
            FROM spiel M JOIN verein G ON G.id=M.gast_verein
            WHERE M.home_verein=? AND M.datum>? AND M.berechnet=0 ORDER BY M.datum,M.id LIMIT 1",[$club,getNowAsTimestamp()])[0]??null;
        if (!$fixture || $staff->query('SELECT match_id FROM ticketing_match_price WHERE club_id=? AND match_id=?',[$club,$fixture['id']])) return '';
        $input=SimulationAudienceCalculator::ticketInput($env,$db,$club,(int)$fixture['gast_verein'],
            $fixture['spieltyp'],(string)$fixture['pokalname'],(int)$fixture['stadion_id'],(string)$fixture['pokalrunde']);
        $config=TicketingService::preferences($db,$club);
        if ($config['mode']==='manual' || $input['free'] || (!empty($input['factors']['derby']) && !$config['derby'])) return '';
        $quote=TicketingService::strategy($input,$input['prices'],$config['mode'],(int)$config['target'],(int)$config['change_limit'],(bool)$config['keep_guest']);
        if ($quote['prices_used']===$input['prices']) return '';
        $changes=[];
        foreach ($quote['prices_used'] as $sector=>$new) {
            if ($new!==$input['prices'][$sector]) $changes[]=(TicketingService::SECTORS[$sector][1]??$sector).' '.$new.' €';
        }
        return 'Heimspiel gegen '.$fixture['name'].' · Preisvorschlag: '.implode(', ',$changes).'.';
    }

    private static function planTraining(StaffCenterService $staff, WebSoccer $env, DbConnection $db, int $club,string $task): void {
        $recovery=$task==='recovery';
        $role=$recovery?'physiotherapist':'co_trainer';
        $week=TrainingCenterService::monday(getNowAsTimestamp());
        $db->connection->begin_transaction();
        try {
            $clubRow=$staff->query("SELECT id FROM verein WHERE id=? AND user_id>0 AND status='1' FOR UPDATE",[$club]);
            if ($clubRow) {
                $row=$staff->query("SELECT T.staff_id,T.mode FROM staff_center_task T
                    JOIN staff_member M ON M.id=T.staff_id AND M.team_id=T.team_id AND M.position=? AND M.status='active' AND M.contract_seasons_remaining>0
                    JOIN staff_center_role R ON R.role_code=M.position AND R.enabled=1
                    WHERE T.team_id=? AND T.task=? FOR UPDATE",[$role,$club,$task])[0]??[];
                if (in_array($row['mode']??'', ['recommend','auto'], true)) {
                    $mode=$row['mode'];
                    $key=$task.'/'.$week->format('o-W').'/'.$mode;
                    if (!$staff->query('SELECT id FROM staff_center_log WHERE team_id=? AND event_key=?',[$club,$key])) {
                        TrainingCenterService::ensureSettings($db,$club,'pro');
                        $settings=TrainingCenterService::settings($db,$club,'pro',true);
                        if ($recovery) $settings['philosophy']='gentle';
                        $plan=TrainingCenterService::assistant($env,$db,$club,'pro',$week,$settings,true,$mode==='recommend',true,
                            $recovery?['regeneration']:null);
                        if ($plan) {
                            if ($mode==='recommend') ClubTrainingApprovals::submit($db,$club,(int)$row['staff_id'],$task,$week,$plan);
                            $label=$recovery?'Regenerationseinheiten':'Trainingseinheiten';
                            $detail=$mode==='auto'
                                ? count($plan).' '.$label.' für die Profis im Trainingszentrum geplant.'
                                : count($plan).' '.$label.' für die Profis im Trainingszentrum vorgeschlagen.';
                            $staff->query('INSERT INTO staff_center_log(team_id,staff_id,event,detail,event_at,event_key) VALUES (?,?,?,?,?,?)',
                                [$club,$row['staff_id'],$mode==='auto'?'Erledigt':'Empfehlung',$detail,getNowAsTimestamp(),$key]);
                        }
                    }
                }
            }
            $db->connection->commit();
        } catch (Throwable $error) {
            $db->connection->rollback();
            throw $error;
        }
    }
}

