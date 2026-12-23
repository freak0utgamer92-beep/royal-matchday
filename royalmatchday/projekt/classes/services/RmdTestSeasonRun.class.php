<?php

final class RmdTestSeasonRun
{
    public const MIGRATION = '202612120003';
    public const REALTIME_MIGRATION = '202612210004';
    private const JOBS = ['sim','fmtv','domainevents','training-center','rmd-season-preflight'];
    private static ?int $realtimeCycle = null;

    private static function query(DbConnection $db, string $sql, array $parameters = []): array
    {
        return RmdSpotlightService::query($db, $sql, $parameters);
    }

    public static function clock(): ?int
    {
        return null;
    }

    public static function usesOfficialDraws(): bool
    {
        return false;
    }

    public static function isRealtime(?array $run): bool
    {
        return (int)($run['realtime_at']??0)>0;
    }

    public static function realtimeActive(DbConnection $db): bool
    {
        if (!DatabaseMigrationService::isMigrationApplied($db,self::REALTIME_MIGRATION)) return false;
        $run=self::current($db);
        return self::isRealtime($run) && $run['state']==='running';
    }

    public static function realtimeCycle(): ?int
    {
        return self::$realtimeCycle;
    }

    public static function suppressExternalDelivery(): bool
    {
        return self::$realtimeCycle!==null || SeasonMaintenanceService::testFrontend();
    }

    public static function withRealtimeRun(DbConnection $db,array $run,callable $work): array
    {
        self::$realtimeCycle=(int)$run['cycle_id'];
        try {
            return $work();
        } finally {
            self::$realtimeCycle=null;
        }
    }

    public static function switchToRealtime(DbConnection $db): void
    {
        if (!self::enabled($db) || !DatabaseMigrationService::isMigrationApplied($db,self::REALTIME_MIGRATION)) {
            throw new DomainException('Bitte zuerst die Migration für den Echtzeit-Probebetrieb anwenden.');
        }
        JobSchedulerService::withExclusiveDispatch($db,static function()use($db): void {
            $run=self::current($db);
            if (!$run || self::isRealtime($run) || !in_array($run['state'],['running','paused','interrupted'],true) || $run['claimed_job']) {
                throw new DomainException('Für die Umschaltung ist ein gespeicherter Teststand ohne unterbrochenen Job erforderlich.');
            }
            if (SeasonMaintenanceService::active($db) || self::query($db,'SELECT job_id FROM core_job_state WHERE locked_until>? LIMIT 1',[time()])) {
                throw new DomainException('Es läuft noch eine Wartung oder Jobausführung. Bitte danach erneut umstellen.');
            }
            $cycle=(int)$run['cycle_id'];
            if (!self::query($db,"SELECT id FROM season_cycle WHERE id=? AND status='active'",[$cycle])) {
                throw new DomainException('Die Spielpläne der aktuellen Testsaison müssen vorbereitet und die Saison muss aktiv sein.');
            }
            $now=time();
            $pending=self::fixtureWork($db,$cycle,$now);
            if ($pending['due']>0) {
                throw new DomainException($pending['due'].' offene Spiele haben bereits fällige Termine. Bitte diese Termine im Saisonkalender prüfen. Die Umschaltung hat keine Daten verändert.');
            }
            if (FmtvService::ready($db) && self::query($db,"SELECT F.id FROM fmtv_show F JOIN saison S ON S.id=F.season_id
                WHERE S.season_cycle_id=? AND F.mode='official' AND
                (F.status='scheduled' AND F.scheduled_at<=? OR F.status='live' AND (F.airing_at>? OR F.ends_at<=?)) LIMIT 1",
                [$cycle,$now,$now,$now])) {
                throw new DomainException('Eine offene fmTV-Auslosung liegt ausserhalb ihres Echtzeitfensters. Bitte den Auslosungstermin vor der Umschaltung prüfen.');
            }
            self::query($db,"UPDATE rmd_test_season_run SET realtime_at=?,state='running',last_error=NULL,updated_at=? WHERE id=?",
                [$now,$now,(int)$run['id']]);
        });
    }

    public static function advanceRealtimeRun(DbConnection $db,array $run): array
    {
        return self::transition($db,$run);
    }

    public static function workDeadline(): ?float
    {
        return null;
    }

    public static function fixtureWork(DbConnection $db,int $cycle,int $at): array
    {
        $decision=MatchesDataService::spielTableHasColumn($db,'decision_type')
            ? "AND COALESCE(M.decision_type,'')<>'abandoned'" : '';
        $senior=self::query($db,"SELECT MIN(M.datum) AS next_at,
            COUNT(IF(M.datum<=?,1,NULL)) AS due,COALESCE(SUM(IF(M.datum<=?,M.minutes,0)),0) AS minutes
            FROM saison S JOIN spiel M ON M.saison_id=S.id
            JOIN verein H ON H.id=M.home_verein JOIN verein G ON G.id=M.gast_verein
            LEFT JOIN liga L ON L.id=COALESCE(NULLIF(M.liga_id,0),H.liga_id)
            WHERE S.season_cycle_id=? AND M.berechnet<>'1' $decision
            AND (M.spieltyp<>'Ligaspiel' OR COALESCE(L.visibility_mode,'active')<>'disabled')",[$at,$at,$cycle])[0];
        $youth=self::query($db,"SELECT MIN(M.matchdate) AS next_at,COUNT(IF(M.matchdate<=?,1,NULL)) AS due
            FROM saison S JOIN youthmatch M ON M.youth_saison_id=S.id
            WHERE S.season_cycle_id=? AND M.simulated<>'1'",[$at,$cycle])[0];
        $times=array_filter([$senior['next_at'],$youth['next_at']],static fn($value)=>$value!==null);
        return ['at'=>$times?(int)min($times):null,'due'=>(int)$senior['due']+(int)$youth['due'],
            'minutes'=>(int)$senior['minutes']];
    }

    public static function calendarIntegrity(DbConnection $db,int $cycle,int $now): array
    {
        return self::query($db,"SELECT
            (SELECT COUNT(*) FROM spiel M JOIN saison S ON S.id=M.saison_id
                WHERE S.season_cycle_id=? AND M.datum>? AND (M.berechnet='1' OR M.minutes>0)) +
            (SELECT COUNT(*) FROM youthmatch M JOIN saison S ON S.id=M.youth_saison_id
                WHERE S.season_cycle_id=? AND M.matchdate>? AND M.simulated='1') AS early,
            (SELECT COUNT(*) FROM spiel M JOIN saison S ON S.id=M.saison_id
                LEFT JOIN liga L ON L.id=M.liga_id
                WHERE S.season_cycle_id=? AND M.datum BETWEEN ? AND ? AND M.berechnet<>'1'
                AND COALESCE(M.referee_id,0)=0
                AND (M.spieltyp<>'Ligaspiel' OR (COALESCE(L.visibility_mode,'active')<>'disabled'
                AND NOT ".LeagueVisibilityService::reducedMatchSql('L')."))) AS referees",
            [$cycle,$now,$cycle,$now,$cycle,$now,$now+86400])[0];
    }

    public static function enabled(DbConnection $db): bool
    {
        return self::installed($db)
            && DatabaseMigrationService::isMigrationApplied($db, '202612120005')
            && DatabaseMigrationService::isMigrationApplied($db, '202612120006')
            && RmdTestSeasonCenter::installed($db)
            && JobSchedulerService::isGovernanceInstalled($db);
    }

    private static function installed(DbConnection $db): bool
    {
        return DatabaseMigrationService::isMigrationApplied($db,self::MIGRATION);
    }

    public static function current(DbConnection $db): ?array
    {
        if (!self::installed($db)) return null;
        return self::query($db,'SELECT * FROM rmd_test_season_run ORDER BY id DESC LIMIT 1')[0]??null;
    }

    public static function blocksRegularWork(DbConnection $db): bool
    {
        if (self::$realtimeCycle!==null) return false;
        $run=self::current($db);
        return $run!==null && !(self::isRealtime($run) && in_array($run['state'],['running','completed','cancelled'],true));
    }

    public static function start(DbConnection $db,int $reportId): void
    {
        if ($reportId<1 || !self::enabled($db) || !DatabaseMigrationService::isMigrationApplied($db,self::REALTIME_MIGRATION)) {
            throw new DomainException('Für den Saisonprobelauf fehlen die Vorprüfung oder erforderliche Datenbankmigrationen.');
        }
        if (!RmdTestSeasonCenter::legacyTestWorldAuthorized($db)) {
            throw new DomainException('Eine neue Generalprobe benötigt eine ausdrücklich freigegebene Testinstallation.');
        }
        if (!self::query($db,"SHOW COLUMNS FROM rmd_test_season_run LIKE 'started_at'")) {
            throw new DomainException('Bitte die Migration 202612130002 für die Laufzeitmessung anwenden.');
        }
        JobSchedulerService::withExclusiveDispatch($db,static function()use($db,$reportId): void {
            $current=self::current($db);
            if ($current && !in_array($current['state'],['completed','cancelled'],true)) {
                throw new DomainException('Die Testwelt hat bereits einen laufenden oder angehaltenen Probelauf.');
            }
            if (DatabaseMigrationService::isMigrationApplied($db,'202612110010') && self::query($db,
                "SELECT id FROM rmd_testworld_run WHERE state IN ('queued','failed') AND (JSON_UNQUOTE(JSON_EXTRACT(options,'$.mode')) IN ('quick_complete','replace_youth')
                    OR (JSON_UNQUOTE(JSON_EXTRACT(options,'$.mode'))='complete' AND JSON_EXTRACT(options,'$.explicit_new_clubs') IS NULL)) LIMIT 1")) {
                throw new DomainException('Bitte den Testwelt-Auftrag vor dem Saisonprobelauf abschließen.');
            }
            if (self::query($db,'SELECT id FROM rmd_test_season_run WHERE preflight_id=?',[$reportId])) {
                throw new DomainException('Diese Vorprüfung wurde bereits für einen Probelauf verwendet.');
            }
            $report=self::query($db,"SELECT cycle_id,options,status FROM rmd_test_season_preflight WHERE id=? AND status IN ('ready','blocked')",[$reportId])[0]??null;
            if (!$report) throw new DomainException('Bitte zuerst die Vorprüfung für diese Ausgangssaison ausführen.');
            $options=json_decode($report['options'],true,64,JSON_THROW_ON_ERROR);
            if ($options['mode']!=='automatic') {
                throw new DomainException('Der Saisonprobelauf unterstützt derzeit den Modus Vollautomatisch.');
            }
            $cycle=(int)$report['cycle_id'];
            $schedule=$options['schedule']??null;
            if ($schedule && ($report['status']!=='ready' || RmdTestSeasonCenter::scheduleAudit($db,$schedule)['blockers'])) {
                throw new DomainException('Bitte die blockierenden Fehler der Termin-Vorprüfung beheben und erneut prüfen.');
            }
            $world=$schedule?['start_date'=>$schedule['start']]:self::query($db,"SELECT C.start_date,E.mode,E.finished_at
                FROM season_cycle C JOIN rmd_season_execution E ON E.cycle_id=C.id
                WHERE C.id=? AND C.status='active'",[$cycle])[0]??null;
            if (!$schedule && (!$world || $world['mode']!=='automatic' || !empty($world['finished_at']) || !$world['start_date']
                || !RmdSeasonExecution::options($db,$cycle))) {
                throw new DomainException('Eine aktive Ausgangssaison mit automatischem Saisonwechsel und vollständiger Wettbewerbskonfiguration ist erforderlich.');
            }
            if (self::query($db,"SELECT id FROM season_cycle WHERE status='active' AND id<>? LIMIT 1",[$cycle])) {
                throw new DomainException('Es ist mehr als eine Spielwelt-Saison aktiv.');
            }
            if (self::query($db,"SELECT M.id FROM spiel M JOIN saison S ON S.id=M.saison_id
                WHERE S.season_cycle_id=? AND (M.berechnet='1' OR M.minutes>0) LIMIT 1",[$cycle])
                || self::query($db,"SELECT M.id FROM youthmatch M JOIN saison S ON S.id=M.youth_saison_id
                WHERE S.season_cycle_id=? AND M.simulated='1' LIMIT 1",[$cycle])) {
                throw new DomainException('Beginne mit einer Saison, in der der Spielbetrieb noch nicht angelaufen ist.');
            }
            $due=(int)$world['start_date'];
            $now=time();
            if ($due<=$now || ($cycle>0 && self::fixtureWork($db,$cycle,$now)['due']>0)) {
                throw new DomainException('Bitte eine Ausgangssaison mit künftigem Starttermin wählen.');
            }
            self::query($db,"INSERT INTO rmd_test_season_run
                (preflight_id,cycle_id,planned,virtual_at,realtime_at,state,started_at,updated_at)
                VALUES (?,?,?,?,?,'running',?,?)",[$reportId,$cycle,(int)$options['seasons'],$due,$now,$now,$now]);
        });
    }

    public static function control(DbConnection $db,string $action): void
    {
        if (!self::enabled($db)) throw new DomainException('Der Saisonprobelauf ist nicht freigegeben.');
        JobSchedulerService::withExclusiveDispatch($db,static function()use($db,$action): void {
            $run=self::current($db);
            if (!$run) throw new DomainException('Es gibt keinen Saisonprobelauf.');
            if ($action==='recover' && $run['state']==='running' && (int)$run['updated_at']<time()-300) {
                // The caller owns the central dispatcher lock. Never discard an active job lease.
                if ($run['claimed_job'] && self::query($db,"SELECT job_id FROM core_job_state WHERE job_id=? AND locked_until>?",[$run['claimed_job'],time()])) {
                    throw new DomainException('Der letzte Job besitzt noch eine aktive Sperre. Bitte Jobprotokoll prüfen.');
                }
                if ($run['claimed_job']) {
                    self::status($db,(int)$run['id'],'interrupted','Veralteter Jobanspruch erkannt. Wiederholung erst nach Prüfung des Jobprotokolls.');
                } else {
                    // Each committed preparation step is discovered by its persisted season/competition ID.
                    self::status($db,(int)$run['id'],'paused','Vorbereitung am gespeicherten Arbeitsstand angehalten. Fortsetzen startet beim nächsten offenen Schritt.');
                }
                return;
            }
            if ($action==='pause' && $run['state']==='running' && !$run['claimed_job']) {
                self::status($db,(int)$run['id'],'paused');
                return;
            }
            if (!self::isRealtime($run) && in_array($action,['resume','retry'],true)) {
                throw new DomainException('Ein älterer Probelauf kann nur in Echtzeit weitergeführt werden.');
            }
            if ($action==='resume' && $run['state']==='paused' && !$run['claimed_job']) {
                self::status($db,(int)$run['id'],'running');
                return;
            }
            if ($action==='cancel' && in_array($run['state'],['running','paused','interrupted'],true)) {
                self::status($db,(int)$run['id'],'cancelled','Testlauf kontrolliert beendet.');
                return;
            }
            if ($action==='retry' && $run['state']==='interrupted' && !$run['claimed_job']) {
                self::status($db,(int)$run['id'],'running');
                return;
            }
            if ($action==='retry' && $run['state']==='interrupted' && in_array($run['claimed_job'],['sim',SeasonMaintenanceService::JOB],true)) {
                self::query($db,"UPDATE rmd_test_season_run SET claimed_job=NULL,state='running',last_error=NULL,updated_at=? WHERE id=?",
                    [time(),(int)$run['id']]);
                return;
            }
            throw new DomainException('Der Probelauf hat seinen Zustand inzwischen geändert.');
        });
    }

    public static function scheduleForCycle(DbConnection $db,int $cycle): ?array
    {
        if (self::$realtimeCycle!==$cycle) return null;
        $run=self::current($db);
        if (!$run || (int)$run['cycle_id']!==$cycle) return null;
        return self::schedule($db,$run);
    }

    private static function schedule(DbConnection $db,array $run): ?array
    {
        $row=self::query($db,'SELECT options FROM rmd_test_season_preflight WHERE id=?',[(int)($run['preflight_id']??0)])[0]??null;
        return $row?(json_decode($row['options'],true,64,JSON_THROW_ON_ERROR)['schedule']??null):null;
    }

    private static function prepareCycle(WebSoccer $website,DbConnection $db,array $run,array $schedule): array
    {
        $id=(int)$run['id'];
        $cycle=(int)$run['cycle_id'];
        $start=(int)$schedule['start'];
        $name='Saison '.(int)$schedule['sequence'];
        $next='Saison '.((int)$schedule['sequence']+1);
        $options=['winter_break_days'=>$schedule['winter_days'],'youth'=>1,'national_cup'=>1,
            'international'=>(int)(($schedule['scope']??'full')==='full')];
        try {
            if (!$cycle) {
                if (!RmdSeasonCalendar::ready($db)) throw new DomainException('Bitte die Migration für den gemeinsamen Saisonkalender anwenden.');
                TrainingCenterService::atomic($db,static function()use($db,$id,$start,$name,$schedule) {
                    if (self::query($db,"SELECT id FROM season_cycle WHERE status IN ('active','setup','running','planned') OR name=? LIMIT 1",[$name])) {
                        throw new DomainException('Die Testwelt hat inzwischen eine offene Ausgangssaison oder der Saisonname ist bereits belegt.');
                    }
                    $audit=RmdTestSeasonCenter::scheduleAudit($db,$schedule);
                    if ($audit['blockers']) throw new DomainException(implode(' ',$audit['blockers']));
                    self::query($db,"INSERT INTO season_cycle(name,start_date,planned_end_date,status,created_at) VALUES (?,?,?,'setup',?)",
                        [$name,$start,(int)$audit['slots']['end'],time()]);
                    $created=(int)$db->connection->insert_id;
                    RmdSeasonCalendar::store($db,$created,$audit['slots']);
                    self::query($db,'UPDATE rmd_test_season_run SET cycle_id=?,updated_at=? WHERE id=?',[$created,time(),$id]);
                    self::query($db,'UPDATE rmd_test_season_preflight P JOIN rmd_test_season_run R ON R.preflight_id=P.id SET P.cycle_id=? WHERE R.id=?',[$created,$id]);
                });
                return [self::result('success','Ausgangssaison angelegt.')];
            }
            $stored=array_fill_keys(array_column(self::query($db,'SELECT liga_id FROM saison WHERE season_cycle_id=?',[$cycle]),'liga_id'),true);
            $deadline=microtime(true)+5;
            $prepared=[];
            foreach ($schedule['leagues'] as $leagueId=>$league) {
                if (isset($stored[$leagueId])) continue;
                TrainingCenterService::atomic($db,static function()use($db,$id,$cycle,$name,$leagueId,$league,$schedule) {
                    $end=RmdSeasonExecution::writeLeague($db,$cycle,$name,(int)$leagueId,$league['start'],$league['time'],
                        $schedule['interval'],$schedule['winter_days'],$schedule['rounds']);
                    self::query($db,'UPDATE season_cycle SET planned_end_date=GREATEST(planned_end_date,?) WHERE id=?',[$end,$cycle]);
                    self::query($db,'UPDATE rmd_test_season_run SET updated_at=? WHERE id=?',[time(),$id]);
                });
                $prepared[] = $league['name'];
                if (microtime(true)>=$deadline) return [self::result('success','Ligaspielpläne erstellt · '.implode(', ',$prepared))];
            }
            if ($prepared) return [self::result('success','Ligaspielpläne erstellt · '.implode(', ',$prepared))];
            if ($start<=time()) throw new DomainException('Die Vorbereitung hat den geplanten Saisonstart erreicht. Bitte den Termin prüfen.');
            $complete=RmdSuccessorCompetitions::run($website,$db,['cycle_id'=>$cycle,'successor_start'=>$start,
                'successor_name'=>$name,'interval_days'=>$schedule['interval']],$options,$cycle,microtime(true)+5);
            self::query($db,'UPDATE rmd_test_season_run SET updated_at=? WHERE id=?',[time(),$id]);
            if (!$complete) return [self::result('success','Weitere Wettbewerbe vorbereitet. Die Vorbereitung wird fortgesetzt.')];
            // Every reserved youth league round must exist before approving the schedule.
            $youthRounds=[];
            foreach (self::query($db,'SELECT M.youth_league_id,COUNT(DISTINCT M.youth_spieltag) rounds FROM youthmatch M JOIN saison S ON S.id=M.youth_saison_id WHERE S.season_cycle_id=? AND M.youth_league_match=1 GROUP BY M.youth_league_id',[$cycle]) as $entry) {
                $youthRounds['y'.$entry['youth_league_id']]=(int)$entry['rounds'];
            }
            foreach (RmdSeasonCalendar::forCycle($db,$cycle)['leagues']??[] as $key=>$rounds) {
                if (str_starts_with($key,'y') && ($youthRounds[$key]??0)!==count($rounds)) {
                    throw new DomainException('Jugendliga #'.substr($key,1).' ist in der Ausgangssaison noch nicht vollständig vorbereitet.');
                }
            }
            TrainingCenterService::atomic($db,static function()use($db,$cycle,$start,$next,$schedule,$options) {
                $end=(int)self::query($db,'SELECT planned_end_date FROM season_cycle WHERE id=?',[$cycle])[0]['planned_end_date'];
                $nextStart=RmdCompetitionTimes::shift(max($start,$end),$schedule['summer_days'],'00:00');
                self::query($db,"INSERT INTO rmd_season_execution (cycle_id,mode,successor_name,successor_start,interval_days)
                    VALUES (?,'automatic',?,?,?)",[$cycle,$next,$nextStart,$schedule['interval']]);
                RmdSeasonExecution::saveOptions($db,$cycle,$options);
                ClubProtectionService::initializeTestWorldAt($db,$start);
                self::query($db,"UPDATE season_cycle SET status='active' WHERE id=? AND status='setup'",[$cycle]);
            });
            return [self::result('success','Ausgangssaison und nationale Wettbewerbe vorbereitet.')];
        } catch (Throwable $error) {
            error_log('Test Season Center Vorbereitung #'.$id.': '.$error->getMessage());
            self::status($db,$id,'interrupted',$error instanceof DomainException?$error->getMessage():'Vorbereitung fehlgeschlagen. Details stehen im Jobprotokoll.');
            return [self::result('interrupted','Die Vorbereitung konnte nicht abgeschlossen werden.')];
        }
    }

    public static function prepareRealtime(WebSoccer $website,DbConnection $db,array $run): ?array
    {
        $schedule=self::schedule($db,$run);
        if ($schedule && (!(int)$run['cycle_id'] || self::query($db,
            "SELECT id FROM season_cycle WHERE id=? AND status='setup'",[(int)$run['cycle_id']]))) {
            return self::prepareCycle($website,$db,$run,$schedule);
        }
        return null;
    }

    private static function transition(DbConnection $db,array $run): array
    {
        $cycle=(int)$run['cycle_id'];
        $id=(int)$run['id'];
        $season=self::query($db,'SELECT E.successor_cycle,E.finished_at,C.status AS current_status,N.status AS successor_status
            FROM rmd_season_execution E JOIN season_cycle C ON C.id=E.cycle_id
            LEFT JOIN season_cycle N ON N.id=E.successor_cycle WHERE E.cycle_id=?',[$cycle])[0]??null;
        if (!$season) {
            self::status($db,$id,'interrupted','Für die aktuelle Saison fehlt die reguläre Ablaufsteuerung.');
            $run['state']='interrupted';
        } elseif ($season['finished_at'] && $season['current_status']==='completed' && !$season['successor_cycle']
            && (int)$run['completed']+1>=(int)$run['planned']) {
            self::query($db,"UPDATE rmd_test_season_run SET completed=planned,state='completed',updated_at=? WHERE id=?",[time(),$id]);
            $run['completed']=$run['planned'];
            $run['state']='completed';
        } elseif ($season['finished_at'] && $season['successor_cycle']) {
            if ($season['current_status']!=='completed' || $season['successor_status']!=='active') {
                self::status($db,$id,'interrupted','Der reguläre Saisonwechsel meldet keinen gültigen Abschluss mit aktiver Folgesaison.');
                $run['state']='interrupted';
                return $run;
            }
            $next=(int)$season['successor_cycle'];
            $completed=(int)$run['completed']+1;
            $state=$completed>=(int)$run['planned']?'completed':'running';
            self::query($db,'UPDATE rmd_test_season_run SET cycle_id=?,completed=?,state=?,updated_at=? WHERE id=?',
                [$next,$completed,$state,time(),$id]);
            $run['cycle_id']=$next;
            $run['completed']=$completed;
            $run['state']=$state;
        }
        return $run;
    }

    public static function archive(DbConnection $db,int $report): array
    {
        if (!self::installed($db) || $report<1) return [];
        $run=self::query($db,'SELECT R.*,P.cycle_id AS first_cycle FROM rmd_test_season_run R
            JOIN rmd_test_season_preflight P ON P.id=R.preflight_id WHERE P.id=?',[$report])[0]??null;
        if (!$run) return [];
        $forfeit=DatabaseMigrationService::isMigrationApplied($db,'202612130001')?'SUM(M.rmd_forfeit IS NOT NULL)':'0';
        $next=(int)$run['first_cycle'];
        $seasons=[];
        for ($i=0;$next && $i<(int)$run['planned'];$i++) {
            $row=self::query($db,'SELECT C.id,C.name,C.status,C.start_date,C.planned_end_date,E.successor_cycle
                FROM season_cycle C LEFT JOIN rmd_season_execution E ON E.cycle_id=C.id WHERE C.id=?',[$next])[0]??null;
            if (!$row) break;
            $row['senior']=self::query($db,"SELECT COUNT(*) n FROM spiel M JOIN saison S ON S.id=M.saison_id
                WHERE S.season_cycle_id=? AND M.berechnet='1'",[$next])[0]['n'];
            $row['youth']=self::query($db,"SELECT COUNT(*) n,$forfeit administrative FROM youthmatch M JOIN saison S ON S.id=M.youth_saison_id
                WHERE S.season_cycle_id=? AND M.simulated='1'",[$next])[0];
            $row['rfi']=FootballWorldArchive::integrity($db,$next);
            $seasons[]=$row;
            $next=(int)$row['successor_cycle'];
        }
        return ['run'=>$run,'seasons'=>$seasons];
    }

    /** Calendar progress and the stored checkpoint of a legacy run. */
    public static function publicProgress(DbConnection $db,array $run,bool $includeScheduler=true): array
    {
        $planned=max(1,(int)$run['planned']);
        $completed=min($planned,max(0,(int)$run['completed']));
        $cycle=self::query($db,'SELECT start_date,planned_end_date,status,name FROM season_cycle WHERE id=?',[(int)$run['cycle_id']])[0]??[];
        $start=(int)($cycle['start_date']??0);
        $end=(int)($cycle['planned_end_date']??0);
        $now=time();
        $realtime=self::isRealtime($run);
        $calendarAt=$realtime?($run['state']==='running'?$now:(int)$run['updated_at']):(int)$run['virtual_at'];
        $fraction=0.0;
        if (($cycle['status']??'')==='active' && $end>$start) {
            $fraction=max(0.0,min(0.99,($calendarAt-$start)/($end-$start)));
        }
        $percent=$run['state']==='completed'?100.0:min(99.9,100*($completed+$fraction)/$planned);
        $setup=!(int)$run['cycle_id'] || ($cycle['status']??'')==='setup';
        $phase=$setup?'preparing':($run['claimed_job']?'processing':'waiting');
        $prepared=0;
        $expected=0;
        if ($setup) {
            $schedule=self::schedule($db,$run);
            $expected=count($schedule['leagues']??[]);
            $prepared=(int)self::query($db,'SELECT COUNT(DISTINCT liga_id) n FROM saison WHERE season_cycle_id=?',[(int)$run['cycle_id']])[0]['n'];
        }
        $heartbeat=$includeScheduler?(int)JobSchedulerService::getSchedulerConfig($db,'last_central_dispatch_at','0'):0;
        $stale=$run['state']==='running' && (int)$run['updated_at']<$now-300;
        return ['percent'=>$percent,'season_percent'=>$run['state']==='completed'?100.0:100*$fraction,'eta'=>null,'completed'=>$completed,'planned'=>$planned,
            'season'=>$cycle['name']??'','phase'=>$phase,'prepared'=>$prepared,'expected'=>$expected,
            'stale'=>$stale,'heartbeat'=>$heartbeat,'claimed_job'=>$run['claimed_job']??null,
            'state'=>$run['state'],'realtime'=>$realtime,'virtual_at'=>$calendarAt,'updated_at'=>(int)$run['updated_at']];
    }

    public static function progress(DbConnection $db,array $run): array
    {
        $scope=(int)$run['cycle_id'];
        $season=self::query($db,'SELECT name FROM season_cycle WHERE id=?',[$scope])[0]['name']??'';
        $start=(int)($run['started_at']??0);
        $historyWhere="(JSON_VALUE(metrics_json,'$.test_run_id')=? OR (trigger_source='test-season' AND JSON_VALUE(metrics_json,'$.test_run_id') IS NULL)) AND started_at>=?";
        $historyArgs=[(int)$run['id'],$start];
        $jobMetrics=$start?self::query($db,"SELECT COUNT(*) AS jobs,SUM(status='failed') AS failed,SUM(status='success') AS successful,
            SUM(status='success' AND JSON_VALUE(metrics_json,'$.outcome')='processed') AS processed,
            MAX(IF(status='success',finished_at,0)) AS last_success,COALESCE(SUM(duration_ms),0) AS duration
            FROM core_job_run WHERE $historyWhere",$historyArgs)[0]:null;
        $lastJob=$start?self::query($db,"SELECT job_id,status,error_message FROM core_job_run WHERE $historyWhere AND finished_at>0 ORDER BY id DESC LIMIT 1",$historyArgs)[0]??[]:[];
        // Older versions only updated the job state and did not insert run history.
        $lastJobError=(string)($lastJob['error_message']??'');
        if ($start && $run['state']==='interrupted' && $run['claimed_job']) {
            $failure=self::query($db,"SELECT last_error FROM core_job_state WHERE job_id=? AND status='failed' AND last_finished_at>=?",[$run['claimed_job'],$start]);
            if ($failure) { $lastJobError=$failure[0]['last_error']; if (!(int)($jobMetrics['failed']??0)) { $jobMetrics['failed']=1; $jobMetrics['jobs']=max(1,(int)$jobMetrics['jobs']); } }
        }
        $matches=self::query($db,"SELECT M.spieltyp,COALESCE(M.pokalname,'') AS cup,
                IF(M.spieltyp='Ligaspiel' AND L.visibility_mode='background',1,0) AS background,
                IF(M.spieltyp='Ligaspiel',COALESCE(L.is_reserve,0),0) AS reserve,
                COUNT(DISTINCT L.id) AS competitions,COUNT(*) AS total,SUM(M.berechnet='1' AND M.datum<=UNIX_TIMESTAMP()) AS played
            FROM spiel M JOIN saison S ON S.id=M.saison_id
            LEFT JOIN liga L ON L.id=COALESCE(NULLIF(M.liga_id,0),S.liga_id)
            WHERE S.season_cycle_id=? GROUP BY M.spieltyp,cup,background,reserve ORDER BY M.spieltyp,cup,background,reserve",[$scope]);
        $youth=self::query($db,"SELECT COUNT(*) AS total,SUM(M.simulated='1' AND M.matchdate<=UNIX_TIMESTAMP()) AS played
            FROM youthmatch M JOIN saison S ON S.id=M.youth_saison_id WHERE S.season_cycle_id=?",[$scope])[0];
        $jobs=self::query($db,'SELECT COUNT(*) AS count FROM core_job_state WHERE enabled=1')[0];
        $realtime=self::isRealtime($run);
        $nextFixture=$realtime?self::fixtureWork($db,$scope,time())['at']:null;
        $youthGroups=self::query($db,"SELECT IF(M.international_phase IS NULL,0,1) AS international,COUNT(DISTINCT M.youth_league_id) AS competitions,COUNT(*) AS total,SUM(M.simulated='1' AND M.matchdate<=UNIX_TIMESTAMP()) AS played FROM youthmatch M JOIN saison S ON S.id=M.youth_saison_id WHERE S.season_cycle_id=? GROUP BY international",[$scope]);
        $protection=null;
        if (ClubProtectionService::ready($db)) {
            $protection=self::query($db,"SELECT
                (SELECT COUNT(*) FROM rmd_club_protection_period WHERE ended_at IS NULL) AS clubs,
                COUNT(*) AS payments,COALESCE(SUM(T.amount),0) AS tax
                FROM rmd_club_protection_tax T JOIN saison S ON S.id=T.season_id
                WHERE S.season_cycle_id=? AND T.payer='system'",[$scope])[0];
        }
        $economy=[];
        if (RmdCompetitionRewards::ready($db)) {
            $economy['clubs']=self::query($db,"SELECT L.name,L.visibility_mode,COUNT(*) clubs,
                SUM(COALESCE(V.finanz_budget,0)) balance,SUM(IF(COALESCE(V.user_id,0)=0,COALESCE(V.finanz_budget,0),0)) free_balance
                FROM liga L JOIN verein V ON V.liga_id=L.id AND V.status=1 AND V.is_reserve=0 AND V.nationalteam='0'
                WHERE EXISTS(SELECT 1 FROM saison S WHERE S.liga_id=L.id AND S.season_cycle_id=?)
                GROUP BY L.id,L.name,L.visibility_mode ORDER BY L.name",[$scope]);
            $economy['rewards']=(new CompetitionCenterData($db))->payouts($scope,'',false);
        }
        $elapsed=$start?max(0,($run['state']==='completed'?(int)$run['updated_at']:time())-$start):null;
        $played=array_sum(array_column($matches,'played'))+(int)$youth['played'];
        return ['season'=>$season,'matches'=>$matches,'youth'=>$youth,'jobs'=>(int)$jobs['count'],'protection'=>$protection,'economy'=>$economy,
            'elapsed'=>$elapsed,'played'=>$played,'next_fixture'=>$nextFixture,
            'job_metrics'=>$jobMetrics,'last_job'=>$lastJob,'last_job_error'=>$lastJobError,'youth_groups'=>$youthGroups,'stadium'=>StadiumEconomyService::ready($db)?StadiumEconomyService::archive($db,$scope):[]];
    }

    private static function status(DbConnection $db,int $id,string $state,?string $reason=null): void
    {
        self::query($db,'UPDATE rmd_test_season_run SET state=?,last_error=?,updated_at=? WHERE id=?',
            [$state,$reason,time(),$id]);
    }

    private static function result(string $status,string $message): array
    {
        return ['job_id'=>'rmd-test-season-run','status'=>$status,'message'=>$message];
    }
}
