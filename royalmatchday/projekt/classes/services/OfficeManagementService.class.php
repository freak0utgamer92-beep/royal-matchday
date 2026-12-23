<?php

final class OfficeManagementService {
    public static function mailbox(WebSoccer $env, DbConnection $db): array {
        $stats = MessagesDataService::getInboxHubStats($env, $db);
        $counts = array_intersect_key($stats, array_flip(['unread','important','action']));
        return [
            'url'=>$env->getInternalUrl('messages'),
            'counts'=>$counts,
            'filters'=>array_combine(array_keys($counts), array_map(
                static fn($key)=>$env->getInternalUrl('messages', 'filter='.$key), array_keys($counts))),
            'recent'=>self::letters($env, $db, 3),
        ];
    }

    private static function letters(WebSoccer $env, DbConnection $db, int $limit, array $facets=[]): array {
        $rows = MessagesDataService::getInboxMessagesWithFilter($env,$db,0,$limit,'all',true,'',$facets+['chronological'=>true]);
        return array_map(static function ($row) use ($env) {
            MessagesDataService::enrichInboxMessageForUi($row);
            return [
                'label'=>$row['subject'], 'name'=>$row['sender_name'], 'detail'=>$row['inbox_preview'],
                'event_at'=>(int)$row['date'], 'category'=>$row['inbox_bucket'],
                'url'=>$env->getInternalUrl('messages','mid='.(int)$row['message_id']),
            ];
        }, $rows);
    }

    public static function view(WebSoccer $env,DbConnection $db,I18n $i18n,array $office,bool $recordVisit): array {
        $club=(int)$office['club']['id'];
        $user=(int)$env->getUser()->id;
        if (!$club || !$user || !ClubManagementService::ready($db)) return [];
        $season=FanCenterService::currentSeason($db,$club);
        $metrics=[];
        $alerts=[];
        $projects=[];
        $now=(int)$office['now'];
        $number=static fn($value)=>number_format((float)$value,0,',','.');
        $url=static fn($page,$params='')=>$env->getInternalUrl($page,$params);
        $budget=(int)$office['club']['budget'];
        $metrics['finances']=['value'=>$number($budget).' €'];
        if ($season && DatabaseMigrationService::isMigrationApplied($db,'202607280006')) {
            $finance=new FinanceSeasonViewService($db,$env,$i18n);
            $seasons=$finance->seasons($club,(int)$office['club']['league_id']);
            $window=array_column($seasons,null,'id')[$season]??null;
            if ($window) {
                $where=$finance->scope($window,[$club]);
                $result=ClubManagementService::query($db,"SELECT SUM(betrag) n FROM konto WHERE $where")[0]['n'];
                if ($result!==null) $metrics['finances']['facts']=['Saisonergebnis · '.$number($result).' €'];
            }
            $days=ClubManagementService::query($db,'SELECT SUM(betrag) n FROM konto
                WHERE verein_id=? AND datum>? AND datum<=? GROUP BY FLOOR(datum/86400) ORDER BY FLOOR(datum/86400)',[$club,$now-30*86400,$now]);
            if (count($days)>1) {
                $balance=0;
                $metrics['finances']['trend']=[$balance];
                foreach ($days as $day) $metrics['finances']['trend'][]=$balance+=(int)$day['n'];
            }
        }
        if ($budget<0) $alerts[]=['Dringend','Negatives Vereinsbudget',$number($budget).' €',$url('finances')];
        $fan=FanCenterService::ready($db)?FanCenterService::profile($db,$club):[];
        if ($fan) {
            $metrics['fans']=['value'=>$number($fan['fans_total']),'progress'=>(int)$fan['fan_mood']];
            $change=ClubManagementService::query($db,'SELECT fans_after-fans_before AS n FROM club_fan_history WHERE club_id=? AND event_ts<=? ORDER BY event_ts DESC,id DESC LIMIT 1',[$club,$now])[0]['n']??null;
            if ($change !== null) $metrics['fans']['facts']=['Letzte Änderung · '.($change>0?'+':'').$number($change).' Fans'];
        }
        if (MerchandisingService::ready($db)) {
            $kpis=MerchandisingService::metrics($db,$club,$season);
            if ($season) {
                $profit=$kpis['totals']['revenue']-$kpis['totals']['cost']
                    -$kpis['cash']['marketing']-$kpis['cash']['logistics']-$kpis['cash']['staff'];
                $metrics['shop']=['value'=>$number($kpis['totals']['revenue']).' €','facts'=>['Saisonergebnis · '.$number($profit).' €']];
                if (!empty($kpis['products'][0])) $metrics['shop']['facts'][]='Meistverkauft · '.$kpis['products'][0]['name'];
            }
            $products=FanshopDataService::getActiveProducts($db,FanshopDataService::getClubFanshopLevel($db,$club),$club);
            $low=FanshopDataService::getLowStockProducts($db,$club,$products,1);
            if ($low) $alerts[]=['Wichtig','Niedriger Fanshop-Bestand',implode(', ',array_column(array_slice($low,0,3),'name')).(count($low)>3?' und '.(count($low)-3).' weitere':''),$url('fanshop','tab=production')];
        }
        if (FanCenterDashboard::hasTable($db,'club_sponsor_contract')) {
            $rows=SponsorsDataService::getActiveContractsByClubId($env,$db,$club);
            $metrics['sponsors']=['value'=>$number(count($rows)),'facts'=>[]];
            if ($rows) $metrics['sponsors']['facts'][]=$number(array_sum(array_column($rows,'base_amount'))).' € Grundbetrag pro Saison';
            $expiring=count(array_filter($rows,static fn($row)=>(int)$row['remaining_seasons']===1));
            if ($expiring) {
                $alerts[]=['Wichtig','Sponsorverträge laufen aus',$expiring.' zum Saisonende',$url('sponsor','tab=active')];
                $metrics['sponsors']['facts'][]=$number($expiring).' zum Saisonende auslaufend';
            }
        }
        if (FanCenterDashboard::hasTable($db,'club_sponsor_offer')) {
            $offers=ClubManagementService::query($db,"SELECT COUNT(*) n,MIN(O.expires_at) due FROM club_sponsor_offer O
                JOIN sponsor S ON S.id=O.sponsor_id WHERE O.club_id=? AND O.status IN ('open','negotiating')
                AND O.available_at<=? AND O.expires_at>? AND S.profile_disabled=0",[$club,$now,$now])[0];
            if ((int)$offers['n']>0) {
                $metrics['sponsors']['facts'][]=$number($offers['n']).' offene Angebote';
                if ((int)$offers['due']<=$now+7*86400) {
                    $alerts[]=[(int)$offers['due']<=$now+86400?'Dringend':'Wichtig','Sponsorenangebote prüfen',
                        'Nächste Angebotsfrist',$url('sponsor'),(int)$offers['due']];
                }
            }
        }
        if (StaffCenterService::installed($db)) {
            $staff=ClubManagementService::query($db,"SELECT COUNT(*) n,SUM(contract_salary_season) salary FROM staff_member WHERE team_id=? AND status='active'",[$club])[0];
            $metrics['staff']=['value'=>$number($staff['n'])];
            if ($staff['salary']!==null) $metrics['staff']['facts']=['Vertragliche Saisonpersonalkosten · '.$number($staff['salary']).' €'];
        }
        $build=ClubManagementService::query($db,'SELECT COUNT(*) n FROM buildings_of_team WHERE team_id=? AND construction_deadline>?',[$club,$now])[0]['n'];
        $metrics['campus']=['value'=>$number($build)];
        if ($build && CampusCenterService::ready($db)) {
            $catalog=CampusCenterService::catalog($db,$club,$now);
            $projects=$catalog['projects'];
            usort($projects,static fn($a,$b)=>[$a['waiting'],$a['end']]<=>[$b['waiting'],$b['end']]);
            $project=$projects[0]??null;
            if ($project) {
                $card=$catalog['cards'][$project['code']]??null;
                $metrics['campus']+=['project'=>$project,'progress'=>$project['progress'],
                    'image'=>$card?$office['context'].'/'.CampusCenterService::asset($card,$project['level']):''];
            }
        }
        $optionalLinks=[];
        if (ClubCultureService::ready($db)) {
            $incoming=(int)ClubManagementService::query($db,"SELECT COUNT(*) n FROM club_relation
                WHERE (club_a_id=? OR club_b_id=?) AND initiator_club_id<>?
                AND status IN ('pending','dissolve_pending')",[$club,$club,$club])[0]['n'];
            $optionalLinks[]=['Vereinsbeziehungen & Fankultur',$incoming?$number($incoming).' offene Anfragen':'Übersicht',$url('club-relations')];
            if ($incoming) $alerts[]=['Wichtig','Vereinsanfragen bearbeiten',$number($incoming).' eingehende Anfragen',$url('club-relations','tab=requests')];
        }
        $venue=FanCenterService::ready($db)?FanCenterDashboard::fixture($env,$db,$club):[];
        if (isset($venue['capacity'])) $optionalLinks[]=['Stadion',$number($venue['capacity']).' Plätze',$url('fan-ecosystem','tab=economy')];
        if (BoardManagementService::isEnabled()) {
            $trust=BoardManagementService::getBoardDashboard($env,$db,$club,$user)['displayTrust']??null;
            if ($trust!==null) $optionalLinks[]=['Vorstand',$trust.' % Vertrauen',$url('mitarbeiter','staff_tab=board')];
        }
        $draws=FmtvService::calendar($db,$now,$now+14*86400,$club);
        $proposals=ClubShopApprovals::pending($db,$club,$user);
        $trainingApprovals=ClubTrainingApprovals::pending($db,$club,$user);
        $fanApprovals=FanCenterService::ready($db)?ClubManagementService::query($db,"SELECT id,code,cost FROM fan_center_actions
            WHERE club_id=? AND season_id=? AND status='proposed' AND created_at>? ORDER BY id DESC LIMIT 6",[$club,$season,$now-7*86400]):[];
        $lastVisit=self::visit($db,$club,$user,$now,$recordVisit);
        $previousLogin=(int)($_SESSION['office_previous_login']??0);
        $last=$lastVisit>0 && $lastVisit<$now?$lastVisit:($previousLogin>0 && $previousLogin<$now?$previousLogin:0);
        $recent=$last>0?self::since($env,$db,$club,$last,$now):[];
        $definitions=[
            'finances'=>['Finanzen','Verfügbares Budget','finances','Finanzzentrale','money'],
            'fans'=>['Fanbasis','Fans deines Vereins','fan-ecosystem','Fanbasis öffnen','group'],
            'shop'=>['Fanshop','Gebuchter Saisonumsatz','fanshop','Fanshop verwalten','shopping-cart'],
            'sponsors'=>['Sponsoren','Aktive Verträge','sponsor','Sponsoring öffnen','briefcase'],
            'staff'=>['Mitarbeiter','Aktiv im Verein','mitarbeiter','Mitarbeiterzentrale','user'],
            'campus'=>['Vereinsgelände','Laufende Bauprojekte','stadiumenvironment','Vereinsgelände öffnen','building'],
        ];
        foreach ($definitions as $key=>[$title,$label,$page,$action,$icon]) {
            $metrics[$key]=($metrics[$key]??[])+compact('title','label','action','icon')+['url'=>$url($page),'value'=>null];
        }
        $metrics=array_replace($definitions,$metrics);
        if (isset($metrics['shop']['value'])) $metrics['shop']['image']=$office['context'].'/img/campus-center/fanshop.webp';
        if ($last) {
            $letters=self::letters($env,$db,8,['after'=>date('Y-m-d',$last),'before'=>date('Y-m-d',$now)]);
            foreach ($letters as $letter) if ($letter['event_at']>$last && $letter['event_at']<=$now) $recent['events'][]=$letter;
            usort($recent['events'],static fn($a,$b)=>$b['event_at']<=>$a['event_at']);
            $recent['events']=array_slice($recent['events'],0,8);
            $recent['inboxUrl']=$url('messages','after='.date('Y-m-d',$last).'&before='.date('Y-m-d',$now));
        }
        $approvalCount=count($proposals)+count($trainingApprovals)+count($fanApprovals);
        $dashboard=compact('metrics','optionalLinks','last','recent','approvalCount');
        return compact('dashboard','alerts','draws','projects','proposals','trainingApprovals','fanApprovals')+['token'=>MerchandisingService::token(),'fanToken'=>FanCenterService::token(),'fanLabels'=>FanCenterService::ACTIONS];
    }

    public static function agenda(array $office,array $management): array {
        $tasks=$office['agenda'];
        foreach ($management['alerts']??[] as $index=>$alert) {
            [$priority,$title,$description,$url]=$alert;
            $tasks[]=['id'=>'management-'.$index,'priority'=>$priority==='Dringend'?'critical':'high',
                'title'=>$title,'description'=>$description,'url'=>$url,'due'=>$alert[4]??null,'automatic'=>true];
        }
        $decisions=(int)($office['mailbox']['counts']['action']??0);
        if ($decisions) {
            $tasks[]=['id'=>'mail-decisions','priority'=>'high','title'=>'Offene Entscheidungen im Postfach',
                'description'=>number_format($decisions,0,',','.').' offen','url'=>$office['mailbox']['filters']['action'],'automatic'=>true];
        }
        $order=['critical'=>0,'high'=>1,'normal'=>2,'info'=>3];
        usort($tasks,static fn($a,$b)=>[$order[$a['priority']],$a['due']??PHP_INT_MAX,$a['id']]<=>[$order[$b['priority']],$b['due']??PHP_INT_MAX,$b['id']]);
        return $tasks;
    }

    public static function week(array $office,array $management): array {
        $days=$office['week'];
        $events=[];
        foreach ($office['agenda'] as $task) {
            if (empty($task['due'])) continue;
            $events[]=['type'=>'deadline','title'=>$task['title'],'sort'=>$task['due'],
                'url'=>$task['url']??$office['office_url'].'&office_view=reminders','meta'=>'Frist'];
        }
        foreach ($management['projects']??[] as $project) {
            $events[]=['type'=>'campus','title'=>$project['label'],'sort'=>$project['end'],
                'url'=>$management['dashboard']['metrics']['campus']['url'],'meta'=>'Geplante Fertigstellung'];
        }
        $start=(new DateTimeImmutable(date('Y-m-d',$office['now'])))->modify(($office['week_offset']*7).' days');
        $indices=[];
        foreach ($days as $index=>$day) $indices[$start->modify('+'.$index.' days')->format('Y-m-d')]=$index;
        foreach ($events as $event) {
            $index=$indices[date('Y-m-d',$event['sort'])]??null;
            if ($index===null) continue;
            $days[$index]['events'][]=$event+['team'=>'all','time'=>'','picture'=>'','result'=>''];
        }
        foreach ($days as &$day) usort($day['events'],static fn($a,$b)=>$a['sort']<=>$b['sort']);
        unset($day);
        return $days;
    }

    private static function visit(DbConnection $db,int $club,int $user,int $now,bool $record): int {
        $key="$user:$club";
        if (!isset($_SESSION['office_club_previous'][$key])) {
            $previous=ClubManagementService::query($db,'SELECT last_seen FROM office_club_visit WHERE club_id=? AND user_id=?',[$club,$user])[0]['last_seen']??0;
            $_SESSION['office_club_previous'][$key]=(int)$previous;
        }
        if ($record) {
            ClubManagementService::query($db,'INSERT INTO office_club_visit VALUES (?,?,?) ON DUPLICATE KEY UPDATE last_seen=GREATEST(last_seen,?)',
                [$club,$user,$now,$now]);
        }
        return $_SESSION['office_club_previous'][$key];
    }

    private static function since(WebSoccer $env,DbConnection $db,int $club,int $last,int $now): array {
        $played=ClubManagementService::query($db,"SELECT COUNT(*) n FROM spiel WHERE berechnet='1' AND (home_verein=? OR gast_verein=?) AND datum>? AND datum<=?",
            [$club,$club,$last,$now])[0]['n'];
        $cash=ClubManagementService::query($db,'SELECT COALESCE(SUM(GREATEST(0,betrag)),0) income,COALESCE(SUM(LEAST(0,betrag)),0) expenses
            FROM konto WHERE verein_id=? AND datum>? AND datum<=?',[$club,$last,$now])[0];
        $fans=ClubManagementService::query($db,'SELECT COALESCE(SUM(fans_after-fans_before),0) n FROM club_fan_history WHERE club_id=? AND event_ts>? AND event_ts<=?',
            [$club,$last,$now])[0]['n'];
        $events=[];
        if (StaffCenterService::installed($db)) {
            $events=ClubManagementService::query($db,'SELECT L.event label,L.detail,L.event_at,M.name
                FROM staff_center_log L LEFT JOIN staff_member M ON M.id=L.staff_id
                WHERE L.team_id=? AND L.event_at>? AND L.event_at<=? ORDER BY L.event_at DESC,L.id DESC LIMIT 8',[$club,$last,$now]);
        }
        if (FanCenterService::ready($db)) {
            foreach (ClubManagementService::query($db,"SELECT code,mood_delta,fan_delta,completed_at AS event_at FROM fan_center_actions
                WHERE club_id=? AND status='done' AND completed_at>? AND completed_at<=? ORDER BY completed_at DESC LIMIT 8",[$club,$last,$now]) as $event) {
                $events[]=['label'=>FanCenterService::ACTIONS[$event['code']][0]??'Fanaktion',
                    'detail'=>'Abgeschlossen · '.$event['mood_delta'].' Stimmung · '.$event['fan_delta'].' Fans','event_at'=>$event['event_at']];
            }
        }
        foreach (ClubManagementService::query($db,"SELECT happened_at,impact FROM club_management_event
            WHERE club_id=? AND kind='production_done' AND happened_at>? AND happened_at<=? ORDER BY happened_at DESC LIMIT 8",[$club,$last,$now]) as $event) {
            $detail=json_decode($event['impact'],true);
            $events[]=['label'=>'Fanshop-Produktion abgeschlossen','detail'=>$detail['product'].' · '.number_format($detail['stored'],0,',','.').' eingelagert'
                .($detail['sold']?' · '.number_format($detail['sold'],0,',','.').' Vorbestellungen ausgeliefert':''),'event_at'=>$event['happened_at']];
        }
        $matches=ClubManagementService::query($db,"SELECT M.id,M.datum,M.home_tore,M.gast_tore,H.name AS home,G.name AS guest
            FROM spiel M JOIN verein H ON H.id=M.home_verein JOIN verein G ON G.id=M.gast_verein
            WHERE M.berechnet='1' AND (M.home_verein=? OR M.gast_verein=?) AND M.datum>? AND M.datum<=?
            ORDER BY M.datum DESC,M.id DESC LIMIT 8",[$club,$club,$last,$now]);
        foreach ($matches as $match) {
            $events[]=['label'=>$match['home'].' – '.$match['guest'],'detail'=>$match['home_tore'].' : '.$match['gast_tore'],
                'event_at'=>$match['datum'],'icon'=>'trophy','url'=>$env->getInternalUrl('match','id='.(int)$match['id'])];
        }
        $bookings=ClubManagementService::query($db,'SELECT id,datum,betrag,verwendung FROM konto WHERE verein_id=? AND datum>? AND datum<=? ORDER BY datum DESC,id DESC LIMIT 8',
            [$club,$last,$now]);
        foreach ($bookings as $booking) {
            $events[]=['label'=>BankAccountDataService::resolveStatementSubject($booking['verwendung']),
                'detail'=>($booking['betrag']>0?'+':'').number_format((int)$booking['betrag'],0,',','.').' €',
                'event_at'=>$booking['datum'],'icon'=>'money','url'=>$env->getInternalUrl('finances','booking='.(int)$booking['id'])];
        }
        if (ClubCultureService::ready($db)) {
            $developments=ClubManagementService::query($db,"SELECT item_id,kind,summary,event_at FROM club_culture_history
                WHERE club_id=? AND event_at>? AND event_at<=?
                AND (event_key LIKE 'fanclub:found:%' OR event_key LIKE 'rivalry:birth:%' OR event_key LIKE 'response:%')
                ORDER BY event_at DESC LIMIT 8",[$club,$last,$now]);
            foreach ($developments as $row) {
                $tab=match($row['kind']){'fanclub'=>'fanclubs','rivalry'=>'derbies',default=>'partners'};
                $key=$tab==='fanclubs'?'fanclub':'relation';
                $events[]=['label'=>$row['summary'],'detail'=>'Vereinsbeziehungen & Fankultur','event_at'=>$row['event_at'],
                    'icon'=>'group','url'=>$env->getInternalUrl('club-relations','tab='.$tab.'&'.$key.'='.(int)$row['item_id'])];
            }
        }
        usort($events,static fn($a,$b)=>$b['event_at']<=>$a['event_at']);
        return compact('played','cash','fans')+['events'=>array_slice($events,0,8)];
    }
}
