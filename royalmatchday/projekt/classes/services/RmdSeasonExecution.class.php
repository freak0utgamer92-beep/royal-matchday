<?php
require_once __DIR__.'/RmdSeasonCloseChecks.class.php';
require_once __DIR__.'/RmdLeagueSeasonClose.class.php';
require_once __DIR__.'/RmdAwardResults.class.php';
require_once __DIR__.'/RmdSuccessorCompetitions.class.php';

final class RmdSeasonExecution {
    public const MODES = ['manual'=>'Manuell','approval'=>'Automatisch nach Freigabe','automatic'=>'Automatisch'];

    public static function ready(DbConnection $db): bool {
        return count(RmdSpotlightService::query($db,"SELECT TABLE_NAME FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN
            ('rmd_season_execution','rmd_season_execution_step','rmd_season_execution_move')"))===3;
    }

    public static function canConfigureCompetitions(DbConnection $db): bool {
        return (bool)RmdSpotlightService::query($db,"SHOW TABLES LIKE 'rmd_season_execution_options'");
    }

    public static function fixturePlanningFilter(DbConnection $db,string $seasonColumn): string {
        if (!self::canConfigureCompetitions($db)) return '';
        return " AND NOT EXISTS (SELECT 1 FROM saison RMD_S JOIN rmd_season_execution RMD_E
            ON RMD_E.successor_cycle=RMD_S.season_cycle_id AND RMD_E.finished_at=0
            WHERE RMD_S.id=$seasonColumn)";
    }

    public static function options(DbConnection $db,int $cycle): ?array {
        if (!self::canConfigureCompetitions($db)) return null;
        return RmdSpotlightService::query($db,'SELECT * FROM rmd_season_execution_options WHERE cycle_id=?',[$cycle])[0]??null;
    }

    public static function saveOptions(DbConnection $db,int $cycle,array $options): void {
        $values=[(int)$options['winter_break_days'],(int)!empty($options['national_cup']),(int)!empty($options['international']),(int)!empty($options['youth'])];
        RmdSpotlightService::query($db,'INSERT INTO rmd_season_execution_options (cycle_id,winter_break_days,national_cup,international,youth) VALUES (?,?,?,?,?)
            ON DUPLICATE KEY UPDATE winter_break_days=?,national_cup=?,international=?,youth=?',[$cycle,...$values,...$values]);
    }

    public static function plan(DbConnection $db,int $cycle,string $mode,string $next,int $start,int $days,?array $options=null): void {
        $next = trim($next);
        if (!isset(self::MODES[$mode]) || $cycle<1 || $days<1 || $days>30
            || ($mode!=='manual' && ($next==='' || mb_strlen($next)>20 || $start<=RmdTestSeasonCenter::seasonTimestamp($db)))) {
            throw new DomainException('Bitte Modus, Namen, künftigen Start und Spieltagabstand prüfen.');
        }
        if ($options && ((int)$options['winter_break_days']<0 || (int)$options['winter_break_days']>60 || !self::canConfigureCompetitions($db))) {
            throw new DomainException('Bitte die Winterpause prüfen und die Migration 202612020011 ausführen.');
        }
        $lock = RmdSeasonCloseChecks::lock($db);
        try {
            $query = static fn($sql,$args) => RmdSpotlightService::query($db,$sql,$args);
            if ($query('SELECT season_id FROM rmd_season_execution_step WHERE cycle_id=? LIMIT 1',[$cycle])
                || $query('SELECT cycle_id FROM rmd_season_execution WHERE cycle_id=? AND successor_cycle>0',[$cycle]))
                throw new DomainException('Der Saisonwechsel läuft bereits.');
            $old = $query("SELECT name FROM season_cycle WHERE id=? AND status='active'",[$cycle])[0]??null;
            if (!$old || ($mode!=='manual' && ($old['name']===$next || $query('SELECT id FROM season_cycle WHERE name=? LIMIT 1',[$next]))))
                throw new DomainException('Saison nicht aktiv oder der Name der Folgesaison ist bereits vergeben.');
            RmdCommunityAwards::transaction($db,static function() use ($db,$query,$cycle,$mode,$next,$start,$days,$options) {
                $query('INSERT INTO rmd_season_execution (cycle_id,mode,successor_name,successor_start,interval_days) VALUES (?,?,?,?,?)
                ON DUPLICATE KEY UPDATE mode=?,successor_name=?,successor_start=?,interval_days=?,approved_at=0,approved_by=0,last_error=NULL',
                    [$cycle,$mode,$next,$start,$days,$mode,$next,$start,$days]);
                if ($options) self::saveOptions($db,$cycle,$options);
            });
        } finally {
            RmdSeasonCloseChecks::unlock($db,$lock);
        }
    }

    public static function approve(DbConnection $db,int $cycle,int $admin): void {
        RmdSpotlightService::query($db,"UPDATE rmd_season_execution SET approved_at=?,approved_by=?
            WHERE cycle_id=? AND mode='approval' AND approved_at=0", [time(),$admin,$cycle]);
    }

    public static function reconcile(DbConnection $db,int $cycle,int $season,int $adminId,string $adminName,
        string $decision,string $reason,string $module='',int $reference=0): void {
        $reason=trim($reason);
        if ($adminId<1 || mb_strlen($reason)<12 || mb_strlen($reason)>1000 || $reference<0) {
            throw new DomainException('Bitte den abgeglichenen Datenstand begründen (12 bis 1.000 Zeichen).');
        }
        $lock=RmdSeasonCloseChecks::lock($db);
        try {
            RmdCommunityAwards::transaction($db,static function() use ($db,$cycle,$season,$adminId,$adminName,$decision,$reason,$module,$reference) {
                $row=RmdSpotlightService::query($db,"SELECT S.beendet FROM rmd_season_execution_step E
                    JOIN saison S ON S.id=E.season_id AND S.season_cycle_id=E.cycle_id
                    JOIN rmd_season_execution P ON P.cycle_id=E.cycle_id
                    WHERE E.cycle_id=? AND E.season_id=? AND E.completed_at=0 AND P.finished_at=0 FOR UPDATE",
                    [$cycle,$season])[0]??null;
                if (!$row) throw new DomainException('Für diese Liga ist kein unterbrochener Abschluss vorhanden.');
                $replayable=RmdSeasonCheckpoints::has($db,$season,'replayable_close');
                $pending=RmdSeasonCheckpoints::pending($db,$season);
                if (in_array($decision,['retry_module','complete_module'],true)) {
                    if (!$replayable || !$pending) throw new DomainException('Es ist kein abgleichbarer Modulschritt vorhanden.');
                    $changed=0;
                    $sql=$decision==='retry_module' ? 'DELETE FROM rmd_season_step'
                        : 'UPDATE rmd_season_step SET completed_at=UNIX_TIMESTAMP()';
                    RmdSpotlightService::query($db,$sql.' WHERE season_id=? AND step_code=? AND reference_id=? AND completed_at=0',
                        [$season,$module,$reference],$changed);
                    if ($changed!==1) throw new DomainException('Dieser Modulschritt ist nicht mehr offen.');
                } elseif ($decision==='resume_legacy' && !$replayable && $row['beendet']==='0') {
                    RmdSeasonCheckpoints::mark($db,$season,'replayable_close');
                } elseif ($decision==='complete_legacy' && !$replayable && $row['beendet']==='1' && !$pending) {
                    RmdSeasonCheckpoints::mark($db,$season,'outbox_ready');
                } else {
                    throw new DomainException('Diese Entscheidung passt nicht zum aktuellen Saisonstand.');
                }
                if (!AdminAuditLogService::record($db,$adminId,$adminName,'season_reconciliation','season',$season,
                    'Wiederanlauf für Liga-Saison #'.$season,
                    ['cycle'=>$cycle,'decision'=>$decision,'reason'=>$reason,'module'=>$module,'reference'=>$reference],'warn')) {
                    throw new RuntimeException('Der Saisonabgleich konnte nicht protokolliert werden.');
                }
                RmdSpotlightService::query($db,'UPDATE rmd_season_execution SET last_error=NULL WHERE cycle_id=?',[$cycle]);
            });
        } finally {
            RmdSeasonCloseChecks::unlock($db,$lock);
        }
    }

    public static function reschedule(DbConnection $db,int $cycle,int $start): void {
        if ($start<=RmdTestSeasonCenter::seasonTimestamp($db)) throw new DomainException('Der neue Start muss in der Zukunft liegen.');
        $lock=RmdSeasonCloseChecks::lock($db);
        try {
            $changed=0;
            RmdSpotlightService::query($db,"UPDATE rmd_season_execution SET successor_start=?,last_error=NULL
                WHERE cycle_id=? AND finished_at=0 AND successor_cycle=0 AND mode<>'manual'",[$start,$cycle],$changed);
            if ($changed!==1) throw new DomainException('Kein änderbarer Starttermin vorhanden.');
        } finally {
            RmdSeasonCloseChecks::unlock($db,$lock);
        }
    }

    public static function run(WebSoccer $website,DbConnection $db,I18n $i18n): void {
        if (!self::ready($db)) return;
        PlayerEvolutionCycleService::tick($db);
        if (SeasonMaintenanceService::active($db)) return;
        $query = static fn($sql,$args=[]) => RmdSpotlightService::query($db,$sql,$args);
        $plans = $query("SELECT * FROM rmd_season_execution WHERE finished_at=0 AND
            (mode='automatic' OR (mode='approval' AND approved_at>0)) ORDER BY cycle_id");
        foreach ($plans as $plan) {
            $cycle = (int)$plan['cycle_id'];
            try {
                self::advance($website,$db,$i18n,$cycle);
            } catch (DomainException $error) {
                $query('UPDATE rmd_season_execution SET last_error=? WHERE cycle_id=?',[$error->getMessage(),$cycle]);
            } catch (Throwable $error) {
                error_log('Season execution #'.$cycle.': '.$error->getMessage());
                $query('UPDATE rmd_season_execution SET last_error=? WHERE cycle_id=?',
                    ['Der letzte Schritt ist fehlgeschlagen. Jobprotokoll und Saisonstand prüfen.',$cycle]);
            }
        }
    }

    private static function advance(WebSoccer $website,DbConnection $db,I18n $i18n,int $cycle): void {
        $lock = RmdSeasonCloseChecks::lock($db);
        try {
            $query = static fn($sql,$args=[]) => RmdSpotlightService::query($db,$sql,$args);
            $plan = $query("SELECT * FROM rmd_season_execution WHERE cycle_id=? AND finished_at=0 AND
                (mode='automatic' OR (mode='approval' AND approved_at>0))",[$cycle])[0]??null;
            if (!$plan) return;
            $interrupted=$query("SELECT S.*,L.is_reserve FROM rmd_season_execution_step E
                JOIN saison S ON S.id=E.season_id JOIN liga L ON L.id=S.liga_id
                WHERE E.cycle_id=? AND E.completed_at=0 ORDER BY E.season_id LIMIT 1",[$cycle])[0]??null;
            if ($interrupted) {
                $id=(int)$interrupted['id'];
                $reserve=(bool)$interrupted['is_reserve'];
                $replayable=RmdSeasonCheckpoints::has($db,$id,'replayable_close');
                if ($interrupted['beendet']==='1' && RmdSeasonCheckpoints::has($db,$id,'outbox_ready')) {
                    RmdLeagueSeasonClose::publishCompletion($website,$db,$interrupted,$reserve);
                } elseif ($interrupted['beendet']==='1' && RmdSeasonCheckpoints::has($db,$id,'league_results')
                    && ($replayable || !RmdSeasonCheckpoints::has($db,$id,'followup_started'))) {
                    if (!$replayable) RmdSeasonCheckpoints::mark($db,$id,'replayable_close');
                    RmdLeagueSeasonClose::completeFollowups($website,$db,$interrupted,$reserve,true);
                } elseif ($interrupted['beendet']==='0' && $replayable) {
                    $background=class_exists('BackgroundLeagueSimulationService')
                        && BackgroundLeagueSimulationService::isBackgroundLeague($db,(int)$interrupted['liga_id']);
                    RmdLeagueSeasonClose::apply($website,$db,$i18n,$interrupted,[],$reserve,$background,$cycle);
                } else {
                    throw new DomainException('Ein unterbrochener Ligaabschluss muss vor dem Wiederanlauf abgeglichen werden.');
                }
                $query('UPDATE rmd_season_execution_step SET completed_at=? WHERE cycle_id=? AND season_id=?',[time(),$cycle,$id]);
                $query('UPDATE rmd_season_execution SET last_error=NULL WHERE cycle_id=?',[$cycle]);
                return;
            }
            require_once __DIR__.'/RmdLeagueAwardScheduler.class.php';
            RmdLeagueAwardScheduler::run($db,$cycle);
            require_once __DIR__.'/RmdCeremonyProgram.class.php';
            $ceremonies = RmdAwardCeremony::enabled($db,$cycle);
            if (!$ceremonies && RmdSeasonCloseChecks::openAwards($db,$cycle)) {
                throw new DomainException('Die Saison-Awards müssen vollständig ausgewertet sein.');
            }
            if (count($query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
                AND TABLE_NAME='youthmatch' AND COLUMN_NAME IN ('youth_saison_id','youth_league_match')"))===2
                && $query("SELECT M.id FROM youthmatch M
                JOIN saison S ON S.id=M.youth_saison_id WHERE S.season_cycle_id=?
                AND M.youth_league_match=1 AND M.simulated='0' LIMIT 1",[$cycle])) {
                throw new DomainException('In dieser Saison stehen noch Jugend-Pflichtspiele aus.');
            }
            if ($query("SHOW TABLES LIKE 'rmd_court_appeal'") && $query("SHOW TABLES LIKE 'sport_court_case'")
                && $query("SELECT A.id FROM rmd_court_appeal A JOIN sport_court_case C ON C.id=A.case_id
                    JOIN season_cycle G ON G.id=? JOIN saison S ON S.season_cycle_id=G.id AND S.liga_id=C.league_id
                    WHERE A.outcome='open' AND (G.start_date=0 OR C.incident_ts=0 OR C.incident_ts>=G.start_date) LIMIT 1",[$cycle])) {
                throw new DomainException('Ein Einspruch aus dieser Saison ist noch offen.');
            }
            $season = $query("SELECT S.*,L.is_reserve FROM saison S JOIN liga L ON L.id=S.liga_id
                WHERE S.season_cycle_id=? AND S.beendet='0' ORDER BY L.is_reserve,S.id LIMIT 1",[$cycle])[0]??null;
            if ($season) {
                $checks = RmdSeasonCloseChecks::forCycle($db,$cycle);
                foreach ($checks['leagues'] as $row) {
                    if ($row['beendet']==='0' && (!$row['fixtures'] || $row['pending'])) throw new DomainException('Die Spielwelt-Saison hat offene Spiele oder fehlende Spielpläne.');
                }
                if ($checks['competitions']) throw new DomainException(implode(' · ',$checks['competitions']));
                if ($checks['cases'] || (!$ceremonies && $checks['awards'])) throw new DomainException('Es stehen noch Sportgerichtsverfahren oder Saison-Award-Ergebnisse aus.');
                RmdSeasonCloseChecks::assertLeagueCanClose($db,$season);
                $id = (int)$season['id'];
                $background = class_exists('BackgroundLeagueSimulationService')
                    && BackgroundLeagueSimulationService::isBackgroundLeague($db,(int)$season['liga_id']);
                RmdCommunityAwards::transaction($db,static function() use ($db,$query,$cycle,$id) {
                    $query('INSERT INTO rmd_season_execution_step (cycle_id,season_id,started_at) VALUES (?,?,?)',[$cycle,$id,time()]);
                    RmdSeasonCheckpoints::mark($db,$id,'replayable_close');
                });
                RmdLeagueSeasonClose::apply($website,$db,$i18n,$season,[],(bool)$season['is_reserve'],$background,$cycle);
                $query('UPDATE rmd_season_execution_step SET completed_at=? WHERE cycle_id=? AND season_id=?',[time(),$cycle,$id]);
                $query('UPDATE rmd_season_execution SET last_error=NULL WHERE cycle_id=?',[$cycle]);
                return;
            }
            $checks=RmdSeasonCloseChecks::forCycle($db,$cycle);
            if ($checks['competitions']) throw new DomainException(implode(' · ',$checks['competitions']));
            if ($checks['cases'] || (!$ceremonies && $checks['awards']) || array_sum(array_column($checks['leagues'],'pending'))) {
                throw new DomainException('Der Start der Folgesaison wartet auf Pflichtspiele, Verfahren oder Awards.');
            }
            if ($ceremonies && !RmdCeremonyProgram::freezeBeforeMoves($db,$cycle)) {
                throw new DomainException('Die Leistungsdaten für die Golden Night warten noch auf abgeschlossene Pflichtwettbewerbe.');
            }
            if (PlayerEvolutionCycleService::ready($db)
                && (PlayerEvolutionCycleService::event($db,$cycle,'final')['status']??null)!=='done') {
                return;
            }
            require_once __DIR__.'/FootballWorldArchive.class.php';
            FootballWorldArchive::finalize($db,$cycle);
            ClubCenterSnapshot::record($db,$cycle,'final',RmdTestSeasonCenter::seasonTimestamp($db));
            StadiumEconomyService::finalize($db,$cycle);
            self::applyLeagueMoves($website,$db,$cycle);
            $now=RmdTestSeasonCenter::seasonTimestamp($db);
            if ($ceremonies) {
                if ($now < RmdCeremonyProgram::nextSeasonAt($db,$cycle)) {
                    throw new DomainException('Die Folgesaison wartet auf die Golden Night und die Saisonpause.');
                }
            }
            if ($ceremonies || $plan['mode']==='automatic') {
                $originalStart=(int)$plan['successor_start'];
                if (!$plan['successor_cycle'] && $originalStart<=$now) {
                    $tz=new DateTimeZone(date_default_timezone_get());
                    $kickoff=(new DateTimeImmutable('@'.$originalStart))->setTimezone($tz);
                    $tomorrow=(new DateTimeImmutable('@'.$now))->setTimezone($tz)->modify('tomorrow')
                        ->setTime((int)$kickoff->format('H'),(int)$kickoff->format('i'));
                    $plan['successor_start']=$tomorrow->getTimestamp();
                    $query('UPDATE rmd_season_execution SET successor_start=? WHERE cycle_id=? AND successor_cycle=0',
                        [(int)$plan['successor_start'],$cycle]);
                }
            }
            $options=self::options($db,$cycle);
            self::generateSuccessor($db,$plan,$options);
            if ($ceremonies) {
                $savedSuccessor=(int)$query('SELECT successor_cycle FROM rmd_season_execution WHERE cycle_id=?',[$cycle])[0]['successor_cycle'];
                if ($savedSuccessor) RmdAwardCeremony::recordExpectations($db,$savedSuccessor);
            }
            if ($options) {
                $successor=(int)$query('SELECT successor_cycle FROM rmd_season_execution WHERE cycle_id=?',[$cycle])[0]['successor_cycle'];
                RmdSuccessorCompetitions::run($website,$db,$plan,$options,$successor);
                RmdCommunityAwards::transaction($db,static function() use ($db,$query,$cycle,$successor,$plan,$options) {
                    $last=(int)$query('SELECT COALESCE(MAX(M.datum),0) AS latest FROM spiel M JOIN saison S ON S.id=M.saison_id
                        WHERE S.season_cycle_id=?',[$successor])[0]['latest'];
                    $query("UPDATE season_cycle SET status='active',planned_end_date=GREATEST(planned_end_date,?) WHERE id=?",[$last,$successor]);
                    if ($plan['mode']==='automatic') self::inheritAutomaticPlan($db,$successor,$plan,$options);
                    $query('UPDATE rmd_season_execution SET finished_at=?,last_error=NULL WHERE cycle_id=?',[time(),$cycle]);
                });
            }
        } finally {
            RmdSeasonCloseChecks::unlock($db,$lock);
        }
    }

    private static function applyLeagueMoves(WebSoccer $website,DbConnection $db,int $cycle): void {
        $query = static fn($sql,$args=[]) => RmdSpotlightService::query($db,$sql,$args);
        $moves = $query('SELECT * FROM rmd_season_execution_move WHERE cycle_id=? AND completed_at=0 ORDER BY club_id',[$cycle]);
        if (!$moves) return;
        if (class_exists('PlayerConfidenceService') && PlayerConfidenceService::isEnabled()) PlayerConfidenceService::ensureSchema($db);
        if (class_exists('BackgroundLeagueSimulationService',false)) BackgroundLeagueSimulationService::ensurePlayerFlagColumn($db);
        foreach ($moves as $move) {
            $club = (int)$move['club_id'];
            if ($move['started_at']) throw new DomainException('Der unterbrochene Ligawechsel von Verein #'.$club.' muss geprüft werden.');
            $source = (int)$move['source_league_id'];
            $target = (int)$move['target_league_id'];
            RmdCommunityAwards::transaction($db,static function() use ($website,$db,$query,$cycle,$club,$source,$target) {
                $team = $query('SELECT id,liga_id FROM verein WHERE id=? FOR UPDATE',[$club])[0]??null;
                if (!$team || (int)$team['liga_id']!==$source || !$query('SELECT id FROM liga WHERE id=?',[$target])) {
                    throw new DomainException('Die Liga-Zuordnung für Verein #'.$club.' wurde geändert.');
                }
                RmdLeagueSeasonClose::moveTeamToLeague($db,$team,$source,$target,true);
                RmdCompetitionRewards::promotion($website,$db,$club,$cycle,$source,$target);
                $now=time();
                $query('UPDATE rmd_season_execution_move SET started_at=?,completed_at=? WHERE cycle_id=? AND club_id=?',[$now,$now,$cycle,$club]);
            });
        }
    }

    private static function inheritAutomaticPlan(DbConnection $db,int $successor,array $plan,array $options): void {
        $query=static fn($sql,$args=[])=>RmdSpotlightService::query($db,$sql,$args);
        $next=$query('SELECT name,start_date,planned_end_date FROM season_cycle WHERE id=?',[$successor])[0];
        $sequence=(int)$query('SELECT COUNT(*) n FROM season_cycle WHERE id<=?',[$successor])[0]['n']+1;
        $name='Saison '.$sequence;
        while ($query('SELECT id FROM season_cycle WHERE name=?',[$name])) $name='Saison '.++$sequence;
        $previousEnd=(int)$query('SELECT planned_end_date FROM season_cycle WHERE id=?',[(int)$plan['cycle_id']])[0]['planned_end_date'];
        $pause=$previousEnd>0?max(86400,(int)$plan['successor_start']-$previousEnd):86400;
        $testSchedule=RmdTestSeasonRun::scheduleForCycle($db,(int)$plan['cycle_id']);
        $date=$testSchedule
            ?RmdCompetitionTimes::shift(max((int)$next['start_date'],(int)$next['planned_end_date']),(int)$testSchedule['summer_days'],'00:00')
            :max((int)$next['start_date']+86400,(int)$next['planned_end_date']+$pause);
        $changed=0;
        RmdSpotlightService::query($db,"INSERT IGNORE INTO rmd_season_execution
            (cycle_id,mode,successor_name,successor_start,interval_days) VALUES (?,'automatic',?,?,?)",
            [$successor,$name,$date,(int)$plan['interval_days']],$changed);
        if ($changed) {
            $query('INSERT INTO rmd_season_execution_options (cycle_id,winter_break_days,national_cup,international,youth)
                VALUES (?,?,?,?,?)',[$successor,(int)$options['winter_break_days'],(int)$options['national_cup'],
                (int)$options['international'],(int)$options['youth']]);
        }
    }

    public static function leagueDates(array $teams,int $start,?string $time,int $interval,int $winter,int $rounds): array {
        require_once BASE_FOLDER.'/classes/ScheduleGenerator.class.php';
        $schedule=ScheduleGenerator::createRoundRobinSchedule($teams);
        $days=[];
        $offset=count($schedule);
        for ($round=0;$round<$rounds;$round++) {
            foreach ($schedule as $day=>$matches) {
                $matchday=$round*$offset+$day;
                $gap=($matchday-1)*$interval+($round>=intdiv($rounds+1,2)?$winter:0);
                $pairs=$round%2?array_map(static fn($pair)=>[$pair[1],$pair[0]],$matches):$matches;
                $days[$matchday]=['kickoff'=>RmdCompetitionTimes::shift($start,$gap,$time),'pairs'=>$pairs];
            }
        }
        return $days;
    }

    public static function leagueTeams(DbConnection $db,int $league): array {
        return array_map('intval',array_column(RmdSpotlightService::query($db,"SELECT id FROM verein
            WHERE liga_id=? AND status='1' AND COALESCE(nationalteam,'0')='0' ORDER BY id",[$league]),'id'));
    }

    public static function leagueCapacityIssue(DbConnection $db,int $leagueId,int $count): ?string {
        $league=RmdSpotlightService::query($db,'SELECT * FROM liga WHERE id=?',[$leagueId])[0]??null;
        if (!$league || !empty($league['is_reserve'])) return null;
        $target=CompetitionCoreConfiguration::leagueSize($league);
        return $target && $count>$target
            ? $league['name'].' · '.$count.' aktive Vereine bei '.$target.' Soll-Plätzen. Bitte die Ligazugehörigkeiten vor der Spielplanerstellung prüfen.'
            : null;
    }

    public static function writeLeague(DbConnection $db,int $cycle,string $name,int $league,int $start,?string $time,
        int $interval,int $winter,int $rounds): int {
        $teams=self::leagueTeams($db,$league);
        if (count($teams)<2 || count($teams)>64) throw new DomainException('Liga #'.$league.' hat keine planbare Teilnehmerzahl.');
        if ($issue=self::leagueCapacityIssue($db,$league,count($teams))) throw new DomainException($issue);
        $dates=self::leagueDates($teams,$start,$time,$interval,$winter,$rounds);
        $slots=RmdSeasonCalendar::forCycle($db,$cycle)['leagues']['l'.$league]??[];
        if ($slots && array_keys($slots)!==array_keys($dates)) {
            throw new DomainException('Liga #'.$league.' · Die Teilnehmerzahl hat sich seit der Terminplanung geändert.');
        }
        $q=static fn($sql,$args)=>RmdSpotlightService::query($db,$sql,$args);
        $q("INSERT INTO saison (season_cycle_id,name,liga_id,beendet) VALUES (?,?,?,'0')",[$cycle,$name,$league]);
        $season=(int)$db->connection->insert_id;
        RmdCompetitionRewards::freezeLeague($db,$season);
        foreach ($dates as $matchday=>$day) {
            $kickoff=(int)($slots[$matchday]??$day['kickoff']);
            $values=[];
            $args=[];
            foreach ($day['pairs'] as [$home,$away]) {
                $values[]="('Ligaspiel',?,?,?,?,?,?)";
                array_push($args,$league,$season,$matchday,$home,$away,$kickoff);
            }
            if ($values) $q('INSERT INTO spiel (spieltyp,liga_id,saison_id,spieltag,home_verein,gast_verein,datum) VALUES '.implode(',',$values),$args);
        }
        return (int)($slots?end($slots):end($dates)['kickoff']);
    }

    public static function generateSuccessor(DbConnection $db,array $plan,?array $options=null): void {
        require_once BASE_FOLDER.'/classes/ScheduleGenerator.class.php';
        RmdCommunityAwards::transaction($db,static function() use ($db,$plan,$options) {
            $query = static fn($sql,$args=[]) => RmdSpotlightService::query($db,$sql,$args);
            $cycle=(int)$plan['cycle_id'];
            $state=$query('SELECT successor_cycle FROM rmd_season_execution WHERE cycle_id=? FOR UPDATE',[$cycle])[0]??null;
            if (!$state || $state['successor_cycle']) return;
            $start = (int)$plan['successor_start'];
            $now=RmdTestSeasonCenter::seasonTimestamp($db);
            if ($start<=$now) throw new DomainException('Der geplante Start liegt in der Vergangenheit. Bitte die Folgesaison im Season Scheduler abstimmen.');
            $existing=$query('SELECT id FROM season_cycle WHERE name=? LIMIT 1',[$plan['successor_name']]);
            if ($existing) throw new DomainException('Der Name der Folgesaison ist bereits vergeben.');
            $leagues=$query("SELECT DISTINCT liga_id FROM saison WHERE season_cycle_id=? AND liga_id>0
                ORDER BY liga_id",[$cycle]);
            if (RmdCompetitionTimes::ready($db)) {
                $sequence=RmdCompetitionTimes::sequence($plan['successor_name'],1+count($query(
                    "SELECT id FROM season_cycle WHERE status<>'cancelled' AND id<=?",[$cycle])));
                $regular=RmdCompetitionTimes::leagues($db,$sequence);
                $previousReserve=array_filter(RmdCompetitionTimes::reserveLeagues($db,$sequence),
                    static fn($row)=>in_array((int)$row['id'],array_map('intval',array_column($leagues,'liga_id')),true));
                $leagues=array_map(static fn($row)=>['liga_id'=>$row['id'],'rmd_kickoff_time'=>$row['rmd_kickoff_time']],
                    [...$regular,...$previousReserve]);
            }
            if (!$leagues || $query("SELECT id FROM saison WHERE season_cycle_id=? AND beendet<>'1' LIMIT 1",[$cycle]))
                throw new DomainException('Die Vorgängersaison ist noch nicht abgeschlossen.');
            $query("INSERT INTO season_cycle (name,start_date,status,created_at) VALUES (?,?,?,?)",
                [$plan['successor_name'],$start,$options?'setup':'active',time()]);
            $successor=(int)$db->connection->insert_id;
            $testSchedule=RmdTestSeasonRun::scheduleForCycle($db,$cycle);
            $end = $start;
            $definitions=[];
            foreach ($leagues as $league) {
                $leagueId=(int)$league['liga_id'];
                if ($query("SELECT id FROM saison WHERE liga_id=? AND beendet='0' LIMIT 1",[$leagueId]))
                    throw new DomainException('Für Liga #'.$leagueId.' existiert bereits eine offene Saison.');
                $leagueStart=$start;
                $individual=$testSchedule['leagues'][$leagueId]??[];
                if (RmdCompetitionTimes::ready($db)) {
                    $commonDay=RmdCompetitionTimes::day($start)->format('Y-m-d');
                    $offset=max(0,(int)($individual['date_offset']??0));
                    $leagueDay=RmdCompetitionTimes::day($start)->modify('+'.$offset.' days')->format('Y-m-d');
                    $historical=$query("SELECT M.datum FROM spiel M JOIN saison S ON S.id=M.saison_id
                        WHERE S.season_cycle_id=? AND S.liga_id=? AND M.spieltyp='Ligaspiel' ORDER BY M.datum LIMIT 1",[$cycle,$leagueId])[0]['datum']??null;
                    $fallback=$historical ? RmdCompetitionTimes::day((int)$historical)->format('H:i') : null;
                    if ($fallback==='00:00') $fallback=null;
                    $override=array_key_exists('time_override',$individual)?$individual['time_override']:($individual['time']??null);
                    $resolved=RmdCompetitionTimes::resolveStart($commonDay,$league['rmd_kickoff_time']??null,
                        $leagueDay,$override??'','Liga #'.$leagueId,$fallback);
                    $leagueStart=$resolved['start'];
                    $time=$resolved['time'];
                } else {
                    $time=null;
                }
                $info=$query('SELECT name,land,is_reserve FROM liga WHERE id=?',[$leagueId])[0];
                $definitions[$leagueId]=['name'=>$info['name'],'nation'=>$info['land'],'reserve'=>(bool)$info['is_reserve'],
                    'start'=>$leagueStart,'time'=>$time];
            }
            if ($options && RmdSeasonCalendar::ready($db)) {
                $rhythm=RmdCompetitionTimes::rhythm($db,$cycle);
                $schedule=['start'=>$start,'sequence'=>RmdCompetitionTimes::sequence($plan['successor_name']),
                    'interval'=>(int)$plan['interval_days'],'rounds'=>(int)($testSchedule['rounds']??2),
                    'winter_days'=>(int)$options['winter_break_days'],'national_cup'=>(bool)$options['national_cup'],
                    'international'=>(bool)$options['international'],'scope'=>$testSchedule['scope']??null,'leagues'=>$definitions,'youth'=>[]];
                if ($rhythm['cup_gap']??0) $schedule['cup_gap']=(int)$rhythm['cup_gap'];
                if ($rhythm['international_gap']??0) $schedule['international_gap']=(int)$rhythm['international_gap'];
                foreach ($testSchedule['youth']??[] as $youthId=>$entry) {
                    $schedule['youth'][$youthId]=['start'=>RmdCompetitionTimes::shift($start,max(0,(int)($entry['date_offset']??0))),
                        'time'=>$entry['time_override']??null];
                }
                $calendar=RmdSeasonCalendar::plan($db,$schedule,RmdSeasonCalendar::leagueRows($db,$schedule,(bool)$options['youth']));
                RmdSeasonCalendar::store($db,$successor,array_diff_key($calendar,['calendar'=>true]));
                $end=max($end,$calendar['end']);
            }
            foreach ($definitions as $leagueId=>$league) {
                $end=max($end,self::writeLeague($db,$successor,$plan['successor_name'],$leagueId,$league['start'],
                    $league['time'],(int)$plan['interval_days'],(int)($options['winter_break_days']??0),(int)($testSchedule['rounds']??2)));
            }
            $query("UPDATE season_cycle SET planned_end_date=? WHERE id=?",[$end,$successor]);
            $query("UPDATE season_cycle SET status='completed',completed_at=IF(completed_at=0,?,completed_at) WHERE id=?",[$now,$cycle]);
            $query('UPDATE rmd_season_execution SET successor_cycle=?,finished_at=?,last_error=NULL WHERE cycle_id=?',[$successor,$options?0:time(),$cycle]);
        });
    }
}
