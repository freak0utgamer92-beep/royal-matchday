<?php

require_once __DIR__.'/RmdAwardCeremony.class.php';
require_once __DIR__.'/SeasonSchedulerService.class.php';
require_once __DIR__.'/RmdAwardPrestige.class.php';

final class RmdCeremonyProgram {
    public static function run(WebSoccer $website,DbConnection $db): void {
        if (!RmdAwardCeremony::ready($db)) return;
        self::syncConferenceProgram($db);
        $rules = RmdAwardCeremony::config($db);
        if ($rules['from_cycle']) {
            $cycles = RmdCommunityAwards::query($db,"SELECT C.id,C.status,MIN(S.id) AS season,MAX(S.beendet<>'1') AS open_league
                FROM season_cycle C JOIN saison S ON S.season_cycle_id=C.id
                WHERE C.id>=? GROUP BY C.id,C.status ORDER BY C.id",[$rules['from_cycle']]);
            foreach ($cycles as $cycle) self::prepareCycle($db,$cycle);
        }
        foreach (RmdCommunityAwards::query($db,'SELECT * FROM rmd_ceremony ORDER BY id') as $ceremony) {
            self::schedule($db,$ceremony);
        }
        self::releaseDue($website,$db);
        RmdRatedLeagueVoting::publish($db);
        self::notifyNominees($db);
    }

    private static function syncConferenceProgram(DbConnection $db): void {
        if (!FmtvService::ready($db)) return;
        $enabled=SeasonSchedulerService::conferenceLeagueEnabled($db);
        $from=$enabled?'cancelled':'scheduled';
        $to=$enabled?'scheduled':'cancelled';
        // Never interrupt an airing or change the archive when the switch moves.
        RmdCommunityAwards::query($db,"UPDATE fmtv_show F JOIN rmd_ceremony C ON C.show_id=F.id
            SET F.status=? WHERE C.scope='ecl' AND F.status=? AND F.airing_at IS NULL",[$to,$from]);
    }

    private static function pendingConference(DbConnection $db,int $cycle): bool {
        if (!SeasonSchedulerService::conferenceLeagueEnabled($db)) return false;
        $rows = RmdCommunityAwards::query($db,"SELECT COUNT(*) AS fixtures,
            SUM(M.berechnet IS NULL OR M.berechnet<>'1') AS pending,
            MAX(M.pokalrunde='Finale' AND M.berechnet='1') AS final_played
            FROM spiel M JOIN saison S ON S.id=M.saison_id
            WHERE S.season_cycle_id=? AND M.spieltyp='Pokalspiel' AND M.pokalname=?",
            [$cycle,SeasonSchedulerService::conferenceLeagueName()]);
        $state=$rows[0];
        return (int)$state['fixtures']>0 && ((int)$state['pending']>0 || !(int)$state['final_played']);
    }

    public static function freezeBeforeMoves(DbConnection $db,int $cycle): bool {
        $current = RmdCommunityAwards::query($db,"SELECT C.id,C.status,MIN(S.id) AS season,MAX(S.beendet<>'1') AS open_league
            FROM season_cycle C JOIN saison S ON S.season_cycle_id=C.id WHERE C.id=? GROUP BY C.id,C.status",[$cycle])[0] ?? null;
        if (!$current) return false;
        self::prepareCycle($db,$current);
        if (self::pendingConference($db,$cycle)) return false;
        return (bool)RmdCommunityAwards::query($db,"SELECT id FROM rmd_ceremony WHERE cycle_id=? AND scope='global'",[$cycle]);
    }

    private static function prepareCycle(DbConnection $db,array $cycle): void {
        $id = (int)$cycle['id'];
        $season = (int)$cycle['season'];
        $query = static fn($sql,$args=[])=>RmdCommunityAwards::query($db,$sql,$args);
        RmdAwardCeremony::recordExpectations($db,$id);
        if ($cycle['status'] === 'active') {
            $now = RmdTestSeasonCenter::seasonTimestamp($db);
            $week = (new DateTimeImmutable('@'.$now))->setTimezone(new DateTimeZone(date_default_timezone_get()))
                ->modify('monday this week')->format('Y-m-d');
            if (!$query('SELECT cycle_id FROM rmd_award_forecast WHERE cycle_id=? AND week_key=?',[$id,$week])) {
                $config=RmdAwardCeremony::config($db);
                $policy=RmdAwardRatings::policy($db,$id,$config);
                if ($policy) {
                    $data=RmdAwardRatings::season($db,$id,$season,0,$policy);
                    $rows=array_slice(RmdAwardRatings::candidates($data,$policy['awards']['ballon_dor']),0,10);
                } else {
                    $rows=array_map([RmdCeremonySelection::class,'player'],array_slice(HallOfFameService::ceremonyPlayerRows($db,$season),0,10));
                }
                if ($rows) $query('INSERT IGNORE INTO rmd_award_forecast (cycle_id,week_key,created_at,ranking) VALUES (?,?,?,?)',
                    [$id,$week,time(),RmdAwardCeremony::encode($rows)]);
            }
            $snapshot = $query('SELECT ranking,article_id FROM rmd_award_forecast WHERE cycle_id=? AND week_key=?',[$id,$week])[0] ?? null;
            if ($snapshot && !$snapshot['article_id'] && $query("SHOW TABLES LIKE 'media_article'")
                && class_exists('MediaCenterDataService')) {
                $forecast = RmdAwardCeremony::decode($snapshot['ranking']);
                $text = [];
                foreach ($forecast as $index=>$player) $text[] = ($index+1).'. '.$player['name'].' · '.$player['club'].' · '.number_format($player['score'],1,',','.');
                $article = MediaCenterDataService::publishEditorialEvent($db,[
                    'type'=>'analysis','category'=>'awards','title'=>'Ballon d’Or – Power Ranking',
                    'subtitle'=>'Redaktionelle Leistungsprognose aus absolvierten Pflichtspielen',
                    'body'=>"Die aktuelle Prognose aus der Award-Zentrale:\n\n".implode("\n",$text),
                    'story_key'=>'rmd-award-forecast-'.$id.'-'.$week,'data'=>['cycle_id'=>$id,'snapshot'=>$week],
                ]);
                if ($article) $query('UPDATE rmd_award_forecast SET article_id=? WHERE cycle_id=? AND week_key=?',[$article,$id,$week]);
            }
        }
        $played = $query("SELECT M.pokalname,MAX(IF(M.pokalrunde='Finale' AND M.berechnet='1',1,0)) AS final_played,
            SUM(M.berechnet IS NULL OR M.berechnet<>'1') AS pending
            FROM spiel M JOIN saison S ON S.id=M.saison_id WHERE S.season_cycle_id=? AND M.spieltyp='Pokalspiel'
            GROUP BY M.pokalname",[$id]);
        $cups = array_column($played,null,'pokalname');
        $pending = false;
        foreach (['cl','el','ecl','wm','em'] as $scope) {
            if ($scope === 'ecl' && !SeasonSchedulerService::conferenceLeagueEnabled($db)) continue;
            $cup = $cups[RmdAwardCeremony::cupName($scope)] ?? null;
            if (!$cup) continue;
            $finished = (int)$cup['final_played'] && (int)$cup['pending'] === 0;
            if ($finished) RmdAwardCeremony::stage($db,$id,$season,0,$scope);
            else $pending = true;
        }
        $activeCups = SeasonSchedulerService::activeCupFixtureFilter($db,'M.');
        if (!$pending && !(int)$cycle['open_league'] && !$query("SELECT M.id FROM spiel M JOIN saison S ON S.id=M.saison_id
            WHERE S.season_cycle_id=? AND M.spieltyp IN ('Ligaspiel','Pokalspiel')
            AND (M.berechnet IS NULL OR M.berechnet<>'1') $activeCups LIMIT 1",[$id])) {
            RmdAwardCeremony::stage($db,$id,$season,0,'global');
        }
    }

    private static function schedule(DbConnection $db,array $ceremony): void {
        if ($ceremony['show_id'] || ($ceremony['scope']==='ecl' && !SeasonSchedulerService::conferenceLeagueEnabled($db))) return;
        $id = (int)$ceremony['id'];
        $cycle = (int)$ceremony['cycle_id'];
        $league = (int)$ceremony['league_id'];
        $config = RmdAwardCeremony::decode($ceremony['config']);
        $query = static fn($sql,$args=[])=>RmdCommunityAwards::query($db,$sql,$args);
        RmdCommunityAwards::transaction($db,static function()use($db,$query,$id,$cycle,$league,$config) {
            $current = $query('SELECT * FROM rmd_ceremony WHERE id=? FOR UPDATE',[$id])[0];
            if ($current['show_id']) return;
            $hybrid = [];
            $start = $league ? RmdAwardCeremony::eventDate((int)$current['prepared_at'],$config['league_gap'],$config['hour']) : (int)$current['scheduled_at'];
            if ($league && RmdHybridAwards::ready($db)) {
                if ($query("SELECT league_id FROM rmd_award_schedule WHERE cycle_id=? AND league_id=?
                    AND period_end=0 AND status='review' LIMIT 1",[$cycle,$league])) return;
                $hybrid = $query("SELECT A.id,A.publish_at,A.title FROM rmd_award_ballot A JOIN rmd_award_hybrid H ON H.ballot_id=A.id
                    WHERE A.season_id=? AND A.league_id=? AND A.released=1 AND
                    (A.category IN ('coach_season','transfer_season') OR JSON_EXTRACT(H.rules_json,'$.ranked')=TRUE)
                    ORDER BY A.id",[$cycle,$league]);
                if ($hybrid) $start = max($start,RmdAwardCeremony::eventDate(max(array_column($hybrid,'publish_at')),$config['league_gap'],$config['hour']));
                $position = (int)$query('SELECT COUNT(*) AS n FROM rmd_ceremony WHERE cycle_id=? AND league_id>0 AND league_id<?',[$cycle,$league])[0]['n'];
                $start += $position*$config['stagger']*60;
            } elseif ($current['scope'] === 'global') {
                $unplanned = $query('SELECT id FROM rmd_ceremony WHERE cycle_id=? AND league_id>0 AND scheduled_at=0 LIMIT 1',[$cycle]);
                if ($unplanned || $query("SELECT C.id FROM rmd_ceremony C JOIN rmd_ceremony_award A ON A.ceremony_id=C.id
                    WHERE C.cycle_id=? AND C.league_id>0 AND A.released_at=0 LIMIT 1",[$cycle])) return;
                $last = (int)$query('SELECT COALESCE(MAX(scheduled_at),0) AS ts FROM rmd_ceremony WHERE cycle_id=? AND league_id>0',[$cycle])[0]['ts'];
                $start = RmdAwardCeremony::eventDate(max((int)$current['prepared_at'],$last),$config['global_gap'],$config['hour']);
            } else {
                $start = (int)$current['prepared_at']+300;
            }
            $start = max($start,(int)$current['prepared_at']);
            $query('UPDATE rmd_ceremony SET scheduled_at=? WHERE id=?',[$start,$id]);
            if (!FmtvService::ready($db) || (!$league && $current['scope'] !== 'global' && !$config['intl_show'])) return;
            $last = $query('SELECT reveal_offset,mode FROM rmd_ceremony_award WHERE ceremony_id=? ORDER BY reveal_offset DESC LIMIT 1',[$id])[0]??[];
            $offset = (int)($last['reveal_offset']??15);
            if (($last['mode']??'')==='eleven') $offset += 32;
            $key = hash('sha256','rmd-ceremony-'.$id);
            $season = $query('SELECT name FROM season_cycle WHERE id=?',[$cycle])[0]['name'];
            $expected = (int)$query('SELECT COUNT(*) AS n FROM rmd_ceremony_award WHERE ceremony_id=?',[$id])[0]['n']+count($hybrid);
            $query("INSERT INTO fmtv_show (round_key,competition,round_name,format,mode,scheduled_at,expected,spacing)
                VALUES (?,?,?,'ceremony','public',?,?,?) ON DUPLICATE KEY UPDATE round_key=round_key",
                [$key,$current['title'],$season,$start+self::broadcastTimeOffset($db),$expected,$config['segment_seconds']]);
            $show = (int)$query('SELECT id FROM fmtv_show WHERE round_key=?',[$key])[0]['id'];
            $query('UPDATE rmd_ceremony SET show_id=? WHERE id=?',[$show,$id]);
            foreach ($hybrid as $award) {
                $offset += $config['segment_seconds'];
                $query('INSERT IGNORE INTO rmd_award_gala VALUES (?,?,?)',[(int)$award['id'],$show,$offset]);
            }
        });
    }

    public static function manageDate(DbConnection $db,int $id,int $actor,int $date,bool $admin=false): void {
        require_once __DIR__.'/RmdTeamCenter.class.php';
        if ($actor<1 || !RmdAwardCeremony::ready($db) || !FmtvService::ready($db)
            || (!$admin && !RmdTeamCenter::ready($db))) throw new DomainException('Die Gala-Terminverwaltung ist nicht verfügbar.');
        $q=static fn($sql,$args=[])=>RmdCommunityAwards::query($db,$sql,$args);
        RmdCommunityAwards::transaction($db,static function()use($db,$q,$id,$actor,$date,$admin) {
            $cycle=(int)($q('SELECT cycle_id FROM rmd_ceremony WHERE id=?',[$id])[0]['cycle_id']??0);
            if (!$cycle) throw new DomainException('Diese Gala ist nicht verfügbar.');
            $q('SELECT id FROM season_cycle WHERE id=? FOR UPDATE',[$cycle]);
            $event=$q('SELECT * FROM rmd_ceremony WHERE id=? FOR UPDATE',[$id])[0]??null;
            if (!$event) throw new DomainException('Diese Gala ist nicht verfügbar.');
            $now=time();
            if (!$admin) {
                $scope=RmdTeamCenter::ceremonyScope();
                if ($event['scope']!=='league' || !$q("SELECT A.id FROM rmd_team_assignment A
                    JOIN user U ON U.id=A.user_id AND U.status='1' JOIN liga L ON L.id=? AND L.is_reserve=0
                    WHERE $scope LIMIT 1 FOR SHARE",[(int)$event['league_id'],$actor,$now,$now])) {
                    throw new DomainException('Diese Gala liegt außerhalb deiner Zuständigkeit.');
                }
            }
            $old=(int)$event['scheduled_at'];
            $show=$q('SELECT status,expected,spacing FROM fmtv_show WHERE id=? FOR UPDATE',[(int)$event['show_id']])[0]??null;
            if ($old<=$now || !$show || $show['status']!=='scheduled') {
                throw new DomainException('Nur eine kommende Gala kann freigegeben oder verschoben werden.');
            }
            if ($date && $date<=$old) throw new DomainException('Bitte einen späteren Termin wählen.');
            $status='gala_confirmed';
            if ($date) {
                $shift=(int)getConfig('time_offset',0);
                $end=$date+35+(int)$show['expected']*(int)$show['spacing'];
                if ($q("SELECT id FROM fmtv_show WHERE id<>? AND mode<>'private'
                    AND status IN ('scheduled','live') AND scheduled_at<? AND
                    (CASE WHEN status='live' THEN ends_at ELSE scheduled_at+expected*spacing+35 END)>?
                    LIMIT 1 FOR UPDATE",[(int)$event['show_id'],$end+$shift,$date+$shift])) {
                    throw new DomainException('Der neue Termin überschneidet sich mit einer fmTV-Sendung.');
                }
                if ($event['scope']==='league') {
                    $global=$q("SELECT scheduled_at,config FROM rmd_ceremony WHERE cycle_id=? AND scope='global' AND scheduled_at>0",[$cycle])[0]??null;
                    if ($global) {
                        $rules=RmdAwardCeremony::decode($global['config']);
                        if (RmdAwardCeremony::eventDate($date,$rules['global_gap'],$rules['hour'])>(int)$global['scheduled_at']) {
                            throw new DomainException('Der vorgesehene Abstand zur Golden Night muss erhalten bleiben.');
                        }
                    }
                }
                $q('UPDATE fmtv_show SET scheduled_at=? WHERE id=?',[$date+$shift,(int)$event['show_id']]);
                $q('UPDATE rmd_ceremony SET scheduled_at=? WHERE id=?',[$date,$id]);
                if (getConfig('halloffame_notify_enabled',1)) {
                    foreach ($q("SELECT R.user_id FROM fmtv_reminder R JOIN user U ON U.id=R.user_id AND U.status='1'
                        WHERE R.show_id=?",[(int)$event['show_id']]) as $subscriber) {
                        RmdOfficialNotice::send($db,(int)$subscriber['user_id'],'bell','Gala-Termin geändert',
                            $event['title'].' · Neuer Termin '.date('d.m.Y H:i',$date),'home','fmtv='.(int)$event['show_id']);
                    }
                }
                $q('UPDATE fmtv_reminder SET sent=0 WHERE show_id=? AND sent=1',[(int)$event['show_id']]);
                $status='gala_rescheduled';
            }
            if (RmdTeamCenter::ready($db)) {
                if ($status==='gala_confirmed' && $q("SELECT id FROM rmd_team_audit WHERE event='gala_confirmed'
                    AND JSON_CONTAINS(details,JSON_OBJECT('ceremony',CAST(? AS UNSIGNED),'scheduled_at',CAST(? AS UNSIGNED))) LIMIT 1",[$id,$old])) return;
                RmdTeamCenter::audit($db,$actor,$actor,$status,['ceremony'=>$id,'previous_at'=>$old,'scheduled_at'=>$date?:$old]);
            }
        });
    }

    public static function canAir(DbConnection $db,int $show): bool {
        $event=RmdCommunityAwards::query($db,'SELECT scope,cycle_id FROM rmd_ceremony WHERE show_id=?',[$show])[0] ?? null;
        if (!$event || ($event['scope']==='ecl' && !SeasonSchedulerService::conferenceLeagueEnabled($db))
            || ($event['scope']==='global' && self::pendingConference($db,(int)$event['cycle_id']))) return false;
        if (!RmdHybridAwards::ready($db)) return true;
        return !RmdCommunityAwards::query($db,'SELECT G.ballot_id FROM rmd_award_gala G
            LEFT JOIN rmd_award_closed C ON C.ballot_id=G.ballot_id WHERE G.show_id=? AND C.ballot_id IS NULL LIMIT 1',[$show]);
    }

    public static function timeline(DbConnection $db,int $show): array {
        require_once __DIR__.'/FmtvAwardArtwork.class.php';
        require_once __DIR__.'/FmtvAwardCriteria.class.php';
        $awards = RmdCommunityAwards::query($db,'SELECT A.*,C.id AS event_id,C.config,C.scope,C.league_id,C.cycle_id FROM rmd_ceremony_award A
            JOIN rmd_ceremony C ON C.id=A.ceremony_id WHERE C.show_id=? ORDER BY A.sort_order',[$show]);
        $events = [[0,'intro',[]],[12,'carpet',[]]];
        $offset = 12;
        $tail = 15;
        $artwork=$awards?FmtvAwardArtwork::forScope($db,$awards[0]['scope'],(int)$awards[0]['league_id']):[];
        $policy=$awards?RmdAwardRatings::forLeague(RmdAwardRatings::policy($db,(int)$awards[0]['cycle_id'],
            RmdAwardCeremony::decode($awards[0]['config'])),(int)$awards[0]['league_id']):null;
        foreach ($awards as $award) {
            $sceneAward=['title'=>$award['label'],'code'=>$award['code'],'artwork'=>$artwork[$award['code']]??''];
            $result=RmdAwardCeremony::decode($award['results']);
            $criteria=FmtvAwardCriteria::forScene($award['code'],$award['mode'],
                isset($result['rule_version'])?$policy['awards'][$award['code']]??null:null);
            $winner=$result['winner']??null;
            $reveal=(int)$award['reveal_offset'];
            $golden=$award['scope']==='global';
            $lead=max($offset+$tail,$reveal-48);
            $favorite=$award['code']==='ballon_dor';
            $nominees=self::onAirNominees($result['nominees']??[]);
            $ranking=$result['ranking']??[];
            $voted=in_array($award['mode'],['jury','community'],true);
            if ($lead <= $reveal-11) {
                $events[]=[$lead,'trophy',$sceneAward+['criteria'=>$criteria]];
                $cursor=$lead+($golden?6:5);
                $remaining=$reveal-$cursor;
                $suspenseSeconds=$favorite&&$remaining>=18?8:4;
                $finalistsLead=$suspenseSeconds+5;
                $rankingLead=$finalistsLead+9;
                $hasFinalists=$voted && count($ranking)>1 && $remaining>=$finalistsLead+5;
                $hasLowerRanks=$hasFinalists && $favorite && count($ranking)>3 && $remaining>=$rankingLead+6;
                if ($voted && $nominees && $remaining>=9) {
                    $next=$hasLowerRanks?$rankingLead:($hasFinalists?$finalistsLead:($winner?$suspenseSeconds:0));
                    $events[]=[$cursor,'nominees',$sceneAward+['nominees'=>$nominees,'page_duration'=>$remaining-$next]];
                }
                if ($hasFinalists) {
                    $finalists=self::onAirNominees(array_slice($ranking,0,3));
                    if ($hasLowerRanks) {
                        $events[]=[$reveal-$rankingLead,'ranking',$sceneAward+['ranking'=>self::lowerRanks($ranking)]];
                    }
                    $events[]=[$reveal-$finalistsLead,'finalists',$sceneAward+['nominees'=>$finalists]];
                }
                if ($winner && ($golden || $voted)) $events[]=[$reveal-$suspenseSeconds,'suspense',$sceneAward+['duration'=>$suspenseSeconds]];
            } elseif ($reveal-5>$offset) {
                $events[]=[$reveal-5,'trophy',$sceneAward+['criteria'=>$criteria]];
            }
            $winnerName=isset($result['shared_winners'])?implode(' · ',array_column($result['shared_winners'],'name')):($winner['name']??'');
            $payload=$sceneAward+['winner'=>$winnerName,'lineup'=>$result['lineup']??[],'bench'=>$result['bench']??[],
                'formation'=>$result['formation']??'','event_id'=>(int)$award['event_id'],'points'=>$winner['points']??null,
                'profile'=>$winner?self::portrait($winner)+array_intersect_key($winner,array_flip(['stat','goal_evidence'])):[]];
            $payload['goal']=$winner['goal_evidence']??null;
            if ($payload['lineup']) $payload['duration']=42;
            $events[]=[$reveal,'award',$payload];
            $tail=empty($payload['lineup'])?13:44;
            if ($winner && $award['code']!=='liga_meister' && empty($payload['lineup']) && ($favorite || (int)RmdAwardCeremony::decode($award['config'])['segment_seconds']>=60)) {
                $events[]=[$reveal+8,'analysis',$payload];
                $tail=17;
                if ($favorite && $ranking) {
                    $events[]=[$reveal+16,'jury',$sceneAward+['ranking'=>self::ranked($ranking)]];
                    $tail=29;
                }
            }
            $offset=$reveal;
        }
        if (RmdHybridAwards::ready($db)) {
            foreach (RmdAwardGala::timeline($db,$show) as $event) {
                if (!in_array($event[1],['award','nominees'],true)) continue;
                $event[2]['artwork']=$artwork[$event[2]['code']]??'';
                if ($event[1]==='nominees') $event[2]['page_duration']=13;
                if ($event[1]==='award') {
                    if ($event[0]-5>$offset) $events[]=[$event[0]-5,'suspense',array_intersect_key($event[2],array_flip(['title','code','artwork']))];
                    $offset=$event[0];
                    $tail=18;
                }
                $events[]=$event;
            }
        }
        // Already scheduled rounds keep their reveal timestamps.
        $events[] = [$offset+max(20,$tail),'closing',[]];
        $events[] = [$offset+max(20,$tail)+7,'credits',[]];
        $events[] = [$offset+max(20,$tail)+12,'finish',[]];
        usort($events,static fn($a,$b)=>$a[0]<=>$b[0]);
        return $events;
    }

    public static function portrait(array $person): array {
        return array_intersect_key($person,array_flip(['player_id','name','club','picture','crest','nation','minutes','goals','assists',
            'grade','position','games','clean_sheets','saves','interceptions','tackles']));
    }

    private static function onAirNominees(array $pool): array {
        $pool=array_map([self::class,'portrait'],$pool);
        // Alphabetical panels must never reveal the finishing order or vote totals.
        usort($pool,static fn($a,$b)=>strcasecmp($a['name'],$b['name']));
        return $pool;
    }

    public static function ranked(array $ranking): array {
        return array_map(static fn($person,$i)=>self::portrait($person)+['rank'=>$i+1,'points'=>$person['points']??null],
            array_values($ranking),array_keys(array_values($ranking)));
    }

    public static function lowerRanks(array $ranking): array {
        return array_reverse(array_slice(self::ranked($ranking),3,7));
    }

    public static function releaseDue(WebSoccer $website,DbConnection $db): void {
        $query = static fn($sql,$args=[])=>RmdCommunityAwards::query($db,$sql,$args);
        if (!RmdAwardCeremony::ready($db)) return;
        $fmtv = FmtvService::ready($db);
        $join = $fmtv ? 'LEFT JOIN fmtv_show F ON F.id=C.show_id' : '';
        $start = $fmtv ? "IF(C.show_id IS NULL,C.scheduled_at,IF(F.status IN ('live','finished'),F.airing_at-?,0))" : 'C.scheduled_at';
        $now = RmdTestSeasonCenter::seasonTimestamp($db);
        $clock = $fmtv ? [self::broadcastTimeOffset($db),$now] : [$now];
        $active = SeasonSchedulerService::conferenceLeagueEnabled($db) ? '' : "AND (C.scope<>'ecl' OR C.show_id IS NOT NULL)";
        $due = $query("SELECT A.*,C.cycle_id,C.season_id,C.league_id,$start AS airing FROM rmd_ceremony_award A
            JOIN rmd_ceremony C ON C.id=A.ceremony_id $join WHERE A.released_at=0 $active
            HAVING airing>0 AND airing+reveal_offset<=? ORDER BY airing,reveal_offset LIMIT 75",$clock);
        foreach ($due as $award) {
            RmdCommunityAwards::transaction($db,static function()use($website,$db,$query,$award,$now) {
                $id = (int)$award['ceremony_id'];
                $code = $award['code'];
                $event = $query('SELECT title,scope,config FROM rmd_ceremony WHERE id=? FOR UPDATE',[$id])[0];
                $stored = $query('SELECT released_at FROM rmd_ceremony_award WHERE ceremony_id=? AND code=? FOR UPDATE',[$id,$code])[0];
                if ($stored['released_at']) return;
                $result = RmdAwardCeremony::decode($award['results']);
                $winner = $result['winner'] ?? null;
                $recipients = $result['shared_winners'] ?? ($winner ? [$winner] : []);
                if (isset($result['lineup'])) {
                    foreach ($result['lineup'] as $line) {
                        foreach ($line as $slot) if ($slot['player']) $recipients[] = $slot['player']+['stat'=>$slot['position']];
                    }
                }
                if ($recipients && !$query('SELECT id FROM hall_of_fame_award_entry
                    WHERE season_id=? AND league_id=? AND award_code=? LIMIT 1',[(int)$award['season_id'],(int)$award['league_id'],$code])) {
                    foreach ($recipients as $recipient) $query('INSERT INTO hall_of_fame_award_entry (award_code,season_id,season_cycle_id,league_id,player_id,team_id,user_id,
                        stat_line,is_manual,created_at) VALUES (?,?,?,?,?,?,?,?,0,?)',[$code,(int)$award['season_id'],(int)$award['cycle_id'],
                        (int)$award['league_id'],(int)$recipient['player_id'],(int)$recipient['team_id'],(int)$recipient['user_id'],
                        mb_substr($recipient['stat'] ?? (isset($recipient['points']) ? $recipient['points'].' Jury-Punkte' : ''),0,255),$now]);
                }
                $publishedAt = $now;
                if ($winner) {
                    $rules=RmdAwardCeremony::decode($event['config']);
                    RmdAwardPrestige::record($db,$id,$code,$winner,$rules,$publishedAt);
                    RmdAwardPrestige::recordFanInterest($db,(int)$award['cycle_id'],$id,$event['scope'],$code,$winner,$rules,$publishedAt);
                }
                $query('UPDATE rmd_ceremony_award SET released_at=? WHERE ceremony_id=? AND code=?',[$publishedAt,$id,$code]);
                if (getConfig('halloffame_notify_enabled',1) && $recipients) {
                    $notices=[];
                    foreach ($recipients as $honoured) {
                        $team=(int)($honoured['team_id']??0);
                        $recipient=(int)($honoured['user_id']??0);
                        if (!$recipient && $team) {
                            $recipient=(int)($query("SELECT U.id FROM verein V JOIN user U ON U.id=V.user_id AND U.status='1'
                                WHERE V.id=?",[$team])[0]['id']??0);
                        }
                        if ($recipient) $notices[$recipient][]=$honoured['name'];
                    }
                    foreach ($notices as $user=>$names) {
                        RmdOfficialNotice::send($db,$user,'both','Auszeichnung bei Royal Matchday',
                            $award['label'].' · '.implode(', ',array_unique($names)),
                            'halloffame','section=detail&ceremony='.$id.'&award='.$code);
                    }
                }
                if (!$query('SELECT code FROM rmd_ceremony_award WHERE ceremony_id=? AND released_at=0 LIMIT 1',[$id])) {
                    HallOfFameService::publishCeremonyNews($website,$db,(int)$award['season_id'],(int)$award['league_id'],$event['scope']);
                }
            });
        }
    }

    private static function notifyNominees(DbConnection $db): void {
        if (!getConfig('halloffame_notify_enabled',1)) return;
        $query = static fn($sql,$args=[])=>RmdCommunityAwards::query($db,$sql,$args);
        $items = $query("SELECT C.id,C.title,A.results FROM rmd_ceremony C JOIN rmd_ceremony_award A ON A.ceremony_id=C.id
            WHERE C.scope='global' AND A.code='ballon_dor' AND A.released_at=0 AND C.scheduled_at>?",[time()]);
        foreach ($items as $item) {
            $id = (int)$item['id'];
            $nominees = RmdAwardCeremony::decode($item['results'])['ranking'];
            usort($nominees,static fn($a,$b)=>strcmp($a['name'],$b['name']));
            $notices = [];
            foreach ($nominees as $nominee) {
                $manager = $query("SELECT U.id FROM verein V JOIN user U ON U.id=V.user_id AND U.status='1'
                    WHERE V.id=?",[(int)$nominee['team_id']])[0] ?? null;
                if ($manager) $notices[(int)$manager['id']][] = $nominee['name'];
            }
            foreach ($notices as $user=>$names) {
                RmdCommunityAwards::transaction($db,static function()use($db,$id,$user,$names) {
                    $new = 0;
                    RmdSpotlightService::query($db,"INSERT IGNORE INTO rmd_ceremony_notice VALUES (?,?,'nomination',?)",[$id,$user,time()],$new);
                    if ($new === 1) RmdOfficialNotice::send($db,$user,'both','Nominierung für den Ballon d’Or',
                        implode(', ',$names).' · Die Nominierungen werden bei der Golden Night vorgestellt.',
                        'halloffame','ceremony='.$id);
                });
            }
        }
    }

    public static function nextSeasonAt(DbConnection $db,int $cycle): int {
        if (!RmdAwardCeremony::enabled($db,$cycle)) return 0;
        $row = RmdCommunityAwards::query($db,"SELECT id,config,scheduled_at FROM rmd_ceremony WHERE cycle_id=? AND scope='global'",[$cycle])[0] ?? null;
        if (!$row || !$row['scheduled_at']) return PHP_INT_MAX;
        $last = RmdCommunityAwards::query($db,'SELECT MIN(released_at) first_reveal,MAX(released_at) last_reveal
            FROM rmd_ceremony_award WHERE ceremony_id=?',[(int)$row['id']])[0];
        if (!$last['first_reveal']) return PHP_INT_MAX;
        $rules = RmdAwardCeremony::decode($row['config']);
        return RmdAwardCeremony::eventDate((int)$last['last_reveal'],(int)$rules['season_break'],$rules['hour']);
    }

    private static function broadcastTimeOffset(DbConnection $db): int {
        return RmdTestSeasonRun::clock() !== null ? 0 : (int)getConfig('time_offset',0);
    }
}
