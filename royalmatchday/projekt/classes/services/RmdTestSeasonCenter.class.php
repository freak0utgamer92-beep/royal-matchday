<?php

final class RmdTestSeasonCenter
{
    public const MIGRATION = '202612120002';
    public const VERSION = '0.4.18';
    public const CALENDAR_VERSION=6;
    public const RELEASE_MIGRATION = '202612120007';
    private const TEST_HOST = 'testwebsoccer.football-to-glory.de';
    private const TEST_ROOT = '/home/www/testws';
    private static ?WeakMap $localAuthorizations = null;
    public const MODES = [
        'automatic' => 'Vollautomatisch',
        'matchday' => 'Spieltag für Spieltag',
        'phase' => 'Phase für Phase',
        'date' => 'Bis zu einem bestimmten Datum',
        'event' => 'Bis zu einem bestimmten Ereignis',
    ];

    private static function query(DbConnection $db, string $sql, array $parameters = []): array
    {
        return RmdSpotlightService::query($db, $sql, $parameters);
    }

    private static function installation(): ?string
    {
        if (!defined('BASE_FOLDER')) return null;
        $root=realpath(BASE_FOLDER);
        // Keep the approval tied to the verified STRATO test installation, also in cron.
        if (!$root || $root!==realpath(self::TEST_ROOT)) return null;
        return hash('sha256',self::TEST_HOST."\n".$root);
    }

    public static function databaseName(DbConnection $db): string
    {
        return (string)(self::query($db,'SELECT DATABASE() AS name')[0]['name']??'');
    }

    private static function serverIdentity(DbConnection $db): ?array
    {
        $rows=self::query($db,"SHOW VARIABLES WHERE Variable_name IN ('server_uuid','server_uid')");
        $values=array_column($rows,'Value','Variable_name');
        foreach (['server_uuid','server_uid'] as $name) {
            $value=trim((string)($values[$name]??''));
            if ($value!=='') return ['kind'=>$name,'value'=>$value,'hash'=>hash('sha256',$name.':'.$value)];
        }
        return null;
    }

    private static function hostingAuthorized(DbConnection $db): bool
    {
        $schema=(string)getenv('RMD_TEST_SEASON_DATABASE');
        $server=(string)getenv('RMD_TEST_SEASON_SERVER_UUID');
        if ($schema==='' || $server==='' || $schema!==self::databaseName($db)) return false;
        $identity=self::serverIdentity($db);
        if (!$identity) return false;
        return $identity['kind']==='server_uuid'
            ?hash_equals(strtolower($identity['value']),strtolower($server))
            :hash_equals($identity['value'],$server);
    }

    public static function releaseInstalled(DbConnection $db): bool
    {
        foreach (['202612120005','202612120006',self::RELEASE_MIGRATION] as $migration) {
            if (!DatabaseMigrationService::isMigrationApplied($db,$migration)) return false;
        }
        return true;
    }

    public static function canReleaseInstallation(DbConnection $db): bool
    {
        return self::installation()!==null && self::releaseInstalled($db) && self::serverIdentity($db)!==null;
    }

    public static function releaseInstallation(DbConnection $db,int $admin): void
    {
        if ($admin<1 || !self::canReleaseInstallation($db)) throw new DomainException('Die Datenbankfreigabe ist nur in der eingerichteten Testinstallation verfügbar.');
        $identity=self::serverIdentity($db);
        self::query($db,'INSERT INTO rmd_test_season_release(installation,database_name,server_identity,approved_by,approved_at) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE database_name=VALUES(database_name),server_identity=VALUES(server_identity),approved_by=VALUES(approved_by),approved_at=VALUES(approved_at)',[self::installation(),self::databaseName($db),$identity['hash'],$admin,time()]);
        if (self::$localAuthorizations!==null) unset(self::$localAuthorizations[$db->connection]);
    }

    public static function locallyAuthorized(DbConnection $db): bool
    {
        $installation=self::installation();
        if ($installation===null) return false;
        self::$localAuthorizations??=new WeakMap();
        $schema=self::databaseName($db);
        $decisions=self::$localAuthorizations[$db->connection]??[];
        if (isset($decisions[$schema])) return $decisions[$schema];
        $allowed=false;
        if (self::releaseInstalled($db)) {
            $row=self::query($db,'SELECT database_name,server_identity FROM rmd_test_season_release
                WHERE installation=? AND database_name=DATABASE()',[$installation])[0]??null;
            $allowed=$row && hash_equals($row['database_name'],$schema)
                && hash_equals($row['server_identity'],self::serverIdentity($db)['hash']??'');
        }
        $decisions[$schema]=$allowed;
        self::$localAuthorizations[$db->connection]=$decisions;
        return $allowed;
    }

    public static function legacyTestWorldAuthorized(DbConnection $db): bool
    {
        return self::locallyAuthorized($db) || self::hostingAuthorized($db);
    }

    public static function authorized(DbConnection $db): bool
    {
        return self::installed($db);
    }

    public static function fullMatchEngine(DbConnection $db): bool
    {
        return RmdTestSeasonRun::clock() !== null;
    }

    public static function seasonTimestamp(DbConnection $db): int
    {
        return (int)getNowAsTimestamp();
    }

    public static function installed(DbConnection $db): bool
    {
        return DatabaseMigrationService::isMigrationApplied($db, self::MIGRATION);
    }

    public static function cycles(DbConnection $db): array
    {
        if (!SeasonCycleService::tableAvailable($db)) {
            return [];
        }
        return self::query($db, 'SELECT id,name,status,start_date,planned_end_date FROM season_cycle
            ORDER BY id DESC LIMIT 50');
    }

    public static function enqueue(DbConnection $db, int $adminId, array $input): int
    {
        if ($adminId < 1 || !self::installed($db)) {
            throw new DomainException('Die Migration der Vorprüfung ist erforderlich.');
        }
        $name = is_string($input['name'] ?? null) ? trim($input['name']) : '';
        $description = is_string($input['description'] ?? null) ? trim($input['description']) : '';
        $mode = $input['mode'] ?? '';
        $seed = $input['seed'] ?? '';
        $token = $input['request_token'] ?? '';
        $cycle = filter_var($input['cycle'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $count = filter_var($input['seasons'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 20]]);
        $standalone=($input['cycle']??'')==='new';
        if ($name === '' || mb_strlen($name) > 100 || mb_strlen($description) > 1000 || (!$cycle && !$standalone) || !$count
            || !is_string($mode) || !isset(self::MODES[$mode]) || !is_string($seed) || mb_strlen($seed) > 64
            || !is_string($token) || !preg_match('/^[a-f0-9]{32}$/D', $token)) {
            throw new DomainException('Bitte Name, Saison, Anzahl und Modus des geplanten Laufs prüfen.');
        }
        $target = is_string($input['stop_target'] ?? null) ? trim($input['stop_target']) : '';
        $date = $mode === 'date' && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $target)
            ? DateTimeImmutable::createFromFormat('!Y-m-d', $target) : false;
        if (($mode === 'date' && (!$date || $date->format('Y-m-d') !== $target))
            || ($mode === 'event' && ($target === '' || mb_strlen($target) > 120))) {
            throw new DomainException('Bitte ein gültiges Stoppdatum oder Ereignis angeben.');
        }
        $schedule=$standalone?self::configuration($db,$input):null;
        $cycleRow = $standalone?['name'=>'Neue Ausgangssaison']: (array_column(self::cycles($db),null,'id')[$cycle]??null);
        if (!$cycleRow || in_array($cycleRow['status']??'', ['completed','cancelled'], true)) {
            throw new DomainException('Bitte eine offene Ausgangssaison auswählen.');
        }
        $options = json_encode([
            'seasons' => $count, 'mode' => $mode, 'description' => $description,
            'seed' => $seed === '' ? bin2hex(random_bytes(8)) : $seed,
            'target' => in_array($mode, ['date','event'], true) ? $target : '',
            'version' => self::VERSION, 'cycle_name' => $cycleRow['name'], 'schedule'=>$schedule,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        self::query($db, 'INSERT INTO rmd_test_season_preflight (token,admin_id,cycle_id,name,options,created_at)
            VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE id=id', [$token,$adminId,(int)$cycle,$name,$options,time()]);
        $row = self::query($db, 'SELECT id FROM rmd_test_season_preflight WHERE token=? AND admin_id=?', [$token,$adminId])[0] ?? null;
        if (!$row) {
            throw new DomainException('Die Vorprüfung konnte nicht vorgemerkt werden. Bitte das Formular erneut öffnen.');
        }
        return (int)$row['id'];
    }

    public static function storedConfiguration(DbConnection $db,int $admin): array {
        if (!DatabaseMigrationService::isMigrationApplied($db,'202612140001')) return [];
        $draft=self::query($db,'SELECT test_draft FROM rmd_scheduler_draft WHERE admin_id=?',[$admin])[0]['test_draft']??null;
        return json_decode($draft??'null',true)??[];
    }

    public static function storeConfiguration(DbConnection $db,int $admin,array $input): void {
        if (!DatabaseMigrationService::isMigrationApplied($db,'202612140001')) return;
        $json=json_encode($input,JSON_THROW_ON_ERROR);
        self::query($db,'INSERT INTO rmd_scheduler_draft (admin_id,test_draft) VALUES (?,?)
            ON DUPLICATE KEY UPDATE test_draft=?',[$admin,$json,$json]);
    }

    public static function configuration(DbConnection $db,array $input): array
    {
        if (!RmdCompetitionTimes::ready($db)) throw new DomainException('Die Migration für Standard-Spielzeiten fehlt.');
        if (($input['mode']??'')!=='automatic') throw new DomainException('Neue Ausgangssaisons benötigen den Modus Vollautomatisch.');
        $day=is_string($input['start_date']??null)?$input['start_date']:'';
        $start=RmdCompetitionTimes::at($day,'00:00');
        $number=static function(string $key,int $minimum,int $maximum)use($input): int {
            $value=filter_var($input[$key]??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>$minimum,'max_range'=>$maximum]]);
            if ($value===false) throw new DomainException('Bitte Spielrunden, Spieltagabstand und Saisonpausen prüfen.');
            return $value;
        };
        $sequence=self::nextSequence($db);
        $leagues=[];
        $resolveLeague=static function(string $prefix,int $id,string $name,?string $standard)use($input,$day,$start):array {
            $date=$input[$prefix.'_date'][$id]??'';
            $time=$input[$prefix.'_time'][$id]??'';
            if (!is_string($date) || !is_string($time)) throw new DomainException('Bitte die individuellen Ligatermine prüfen.');
            $date=RmdCompetitionTimes::individualPart($input,$prefix.'_date['.$id.']','date',$date);
            $time=RmdCompetitionTimes::individualPart($input,$prefix.'_time['.$id.']','time',$time);
            $resolved=RmdCompetitionTimes::resolveStart($day,$standard,$date,$time,$name);
            if ($resolved['start']<$start) throw new DomainException($name.' beginnt vor dem gemeinsamen Saisonstart.');
            $offset=(int)RmdCompetitionTimes::day($start)->diff(RmdCompetitionTimes::day($resolved['start'])->setTime(0,0))->format('%r%a');
            return $resolved+['date_offset'=>$offset,'time_override'=>$time?:null];
        };
        foreach ([...RmdCompetitionTimes::leagues($db,$sequence),...RmdCompetitionTimes::reserveLeagues($db,$sequence)] as $league) {
            $id=(int)$league['id'];
            $leagues[$id]=$resolveLeague('league',$id,$league['name'],$league['rmd_kickoff_time'])+[
                'name'=>$league['name'],'nation'=>$league['land'],'reserve'=>(bool)$league['is_reserve']];
        }
        if (!$leagues) throw new DomainException('Es ist keine für diese Saison konfigurierte Liga vorhanden.');
        $scope='full';
        $youth=[];
        foreach (self::youthStartRows($db,$sequence) as $row) {
            $youth[(int)$row['id']]=$resolveLeague('youth',(int)$row['id'],$row['name'],$row['rmd_kickoff_time']);
        }
        return ['start'=>$start,'sequence'=>$sequence,'leagues'=>$leagues,'youth'=>$youth,'scope'=>$scope,'rounds'=>$number('rounds',1,4),
            'interval'=>$number('interval_days',1,30),'winter_days'=>$number('winter_days',0,60),
            'summer_days'=>$number('summer_days',1,60)];
    }

    public static function youthStartRows(DbConnection $db,int $sequence): array {
        if (!RmdYouthCompetitionPlan::ready($db)) return [];
        $nations=array_unique(array_map([RmdCompetitionTimes::class,'country'],
            array_column(RmdCompetitionTimes::leagues($db,$sequence),'land')));
        $times=RmdCompetitionTimes::settings($db)['youth'];
        $rows=[];
        foreach (RmdYouthCompetitionPlan::leagues($db) as $row) {
            $nation=RmdCompetitionTimes::country($row['land']);
            if (!in_array($nation,$nations,true)) continue;
            $row['rmd_kickoff_time']=$times[$nation][0]??null;
            $row['field_prefix']='youth';
            $rows[]=$row;
        }
        return $rows;
    }

    public static function nextSequence(DbConnection $db): int
    {
        $highest=0;
        $completed=0;
        foreach (self::query($db,'SELECT name,status FROM season_cycle') as $row) {
            $highest=max($highest,RmdCompetitionTimes::sequence($row['name'],0));
            $completed+=(int)($row['status']==='completed');
        }
        return max($highest,$completed)+1;
    }

    public static function scheduleAudit(DbConnection $db,array $schedule): array
    {
        $errors=[];
        $warnings=[];
        $calendar=[];
        if (!RmdSeasonCalendar::ready($db)) $errors[]='Die Migration für den gemeinsamen Saisonkalender fehlt.';
        if (!RmdSeasonExecution::ready($db) || !RmdSeasonExecution::canConfigureCompetitions($db)
            || !RmdYouthCompetitionPlan::integrityReady($db) || !PlayerEvolutionCycleService::ready($db)) {
            $errors[]='Die Migrationen für Saisonwechsel, Jugendzuordnung oder PlayerEvolution fehlen.';
        }
        if (self::query($db,"SELECT id FROM season_cycle WHERE status IN ('active','setup','running','planned') LIMIT 1")) {
            $errors[]='In dieser Testwelt gibt es bereits eine offene Spielwelt-Saison. Verwende diese als Ausgangssaison.';
        }
        $errors=[...$errors,...self::evolutionBlockers($db,(int)$schedule['start'])];
        $nations=[];
        $teamCounts=[];
        foreach ($schedule['leagues'] as $id=>$league) {
            if (self::query($db,"SELECT id FROM saison WHERE liga_id=? AND beendet='0' LIMIT 1",[(int)$id])) {
                $errors[]=$league['name'].' hat noch eine offene Liga-Saison.';
            }
            $teams=RmdSeasonExecution::leagueTeams($db,(int)$id);
            if ($issue=RmdSeasonExecution::leagueCapacityIssue($db,(int)$id,count($teams))) {
                $errors[]=$issue;
                continue;
            }
            if (!$league['reserve']) $teamCounts[(int)$id]=count($teams);
            if (count($teams)<2 || count($teams)>64) {
                $errors[]=$league['name'].' hat '.count($teams).' aktive Mannschaften. Der Spielplan braucht 2 bis 64.';
                continue;
            }
            $dates=RmdSeasonExecution::leagueDates($teams,$league['start'],$league['time'],
                $schedule['interval'],$schedule['winter_days'],$schedule['rounds']);
            foreach ($dates as $day=>$row) {
                $calendar[]=['competition'=>$league['name'],'nation'=>$league['nation'],
                    'area'=>$league['reserve']?'Reserve':'Profis','round'=>$day,'at'=>$row['kickoff'],'matches'=>count($row['pairs']),
                    'calendar_key'=>'l'.$id];
            }
            if (!$league['reserve']) $nations[$league['nation']]=true;
        }
        $competitionTimes=[];
        foreach (array_keys($nations) as $nation) {
            try {
                $cup=RmdCompetitionTimes::roundTimes($db,$nation);
                if ($cup) $competitionTimes[]=['name'=>CompetitionCoreConfiguration::NATIONS[RmdCompetitionTimes::country($nation)][3]??$nation,
                    'kickoff'=>$cup[0],'final'=>$cup[1],'from'=>$cup[2]];
            }
            catch (DomainException $error) { $errors[]=$error->getMessage(); }
        }
        if (($schedule['scope']??'full')==='full') {
            if (!FmtvService::settings($db)) $errors[]='Die Migration und Grundeinstellungen für offizielle fmTV-Auslosungen fehlen.';
            if (!YouthInternationalCompetition::installed($db)) $errors[]='Die Wettbewerbsdatenbank für die UEFA Youth League fehlt.';
            if (!getConfig('intcomp_enabled',1)) $errors[]='Die internationalen Profiwettbewerbe sind in den Einstellungen deaktiviert.';
            if (!getConfig('youth_enabled',0)) $errors[]='Der Jugendspielbetrieb ist in den Einstellungen deaktiviert.';
            if (!InternationalCompetitionService::fixedQualificationEnabled($db)) {
                $errors[]='Die Migration für die internationale Qualifikation fehlt.';
            } else {
                $topLeagues=CompetitionCoreQualification::topLeagues(new CompetitionCenterData($db));
                foreach ($topLeagues as $country=>$id) {
                    if (!$id || count(array_keys($topLeagues,$id,true))!==1 || ($teamCounts[$id]??0)<9) {
                        $errors[]=CompetitionCoreQualification::NATIONS[$country]
                            .' · Für die internationale Qualifikation braucht der Testlauf die eindeutig zugeordnete erste Liga mit mindestens neun aktiven Vereinen.';
                    }
                }
            }
            try {
                RmdCompetitionTimes::international($db);
                foreach (RmdCompetitionTimes::settings($db)['international'] as $key=>[$kickoff,$final,$from]) {
                    if ($from===null) continue;
                    $competitionTimes[]=['name'=>RmdCompetitionTimes::INTERNATIONAL[$key][0]??$key,
                        'kickoff'=>$kickoff,'final'=>null,'from'=>max($from,2,(int)getConfig('intcomp_start_season_seq',2))];
                }
            }
            catch (DomainException $error) { $errors[]=$error->getMessage(); }
        }
        $times=RmdCompetitionTimes::settings($db);
        if (RmdYouthCompetitionPlan::integrityReady($db)) foreach (array_keys($nations) as $nation) {
            if (!RmdYouthCompetitionPlan::leagues($db,$nation)) continue;
            try {
                $leagueIds=array_keys(array_filter($schedule['leagues'],static fn($league)=>!$league['reserve'] && $league['nation']===$nation));
                $scope=RmdYouthCompetitionPlan::seasonYouthLeagueScope($db,$nation,$leagueIds);
                $plan=RmdYouthCompetitionPlan::plan($db,$nation,0,$schedule['start'],$scope);
                RmdYouthCompetitionPlan::validate($plan);
                foreach ($plan['leagues']??[] as $league) {
                    $teams=$plan['placed'][(int)$league['id']];
                    if (count($teams)<2) {
                        $warnings[]=$league['name'].' · weniger als zwei zugeordnete Jugendmannschaften.';
                        continue;
                    }
                    $kickoff=$times['youth'][RmdCompetitionTimes::country($nation)][0]??null;
                    $date=RmdCompetitionTimes::day($schedule['start'])->format('Y-m-d');
                    $resolved=$schedule['youth'][(int)$league['id']]??RmdCompetitionTimes::resolveStart($date,$kickoff,'','',$league['name']);
                    foreach (RmdSeasonExecution::leagueDates($teams,$resolved['start'],$resolved['time'],$schedule['interval'],$schedule['winter_days'],2) as $day=>$row) {
                        $calendar[]=['competition'=>$league['name'],'nation'=>$nation,'area'=>'Jugend',
                            'round'=>$day,'at'=>$row['kickoff'],'matches'=>count($row['pairs']),
                            'calendar_key'=>'y'.$league['id']];
                    }
                }
                foreach ($plan['ratings']??[] as $team) {
                    if ($team['active'] && $team['has_team'] && !$team['fit']) $warnings[]=$team['name'].' · kleiner oder unvollständiger Jugendkader.';
                }
            } catch (DomainException $error) {
                $errors[]=$error->getMessage();
            }
        }
        $calendarPlan=[];
        try {
            $calendarPlan=RmdSeasonCalendar::plan($db,$schedule,$calendar);
            $calendar=$calendarPlan['calendar'];
            if (($schedule['scope']??'full')==='full' && (int)$schedule['sequence']<max(2,(int)getConfig('intcomp_start_season_seq',2))) {
                foreach (RmdCompetitionTimes::settings($db)['international'] as $key=>[$time,,$from]) {
                    if ($from===null) continue;
                    $calendar[]=['season'=>max(2,(int)$from,(int)getConfig('intcomp_start_season_seq',2)),
                        'competition'=>array_search($key,FmtvMedia::international(),true)?:YouthInternationalCompetition::NAME,
                        'nation'=>'International','area'=>$key==='yl'?'Jugend':'Profis',
                        'round'=>'','at'=>0,'matches'=>null,'event'=>'Folgesaison · Termin nach Qualifikation'];
                }
            }
        } catch (DomainException $error) {
            $errors[]=$error->getMessage();
        }
        foreach ($calendar as &$row) $row['season']??=(int)$schedule['sequence'];
        unset($row);
        usort($calendar,static fn($a,$b)=>[$a['season'],$a['at']?:PHP_INT_MAX,$a['competition']]
            <=>[$b['season'],$b['at']?:PHP_INT_MAX,$b['competition']]);
        return ['calendar'=>$calendar,'calendar_version'=>self::CALENDAR_VERSION,'competition_times'=>$competitionTimes,
            'blockers'=>array_unique($errors),'warnings'=>$warnings,'slots'=>array_diff_key($calendarPlan,['calendar'=>true])];
    }

    public static function publishedCalendar(DbConnection $db,int $cycle): array
    {
        if (!$cycle) return [];
        $q=static fn($sql,$args)=>self::query($db,$sql,$args);
        $items=$q("SELECT COALESCE(NULLIF(M.pokalname,''),L.name) competition,L.land nation,
                IF(L.is_reserve=1,'Reserve','Profis') area,
                COALESCE(NULLIF(M.pokalrunde,''),CAST(M.spieltag AS CHAR)) round,M.datum at,COUNT(*) matches
            FROM spiel M JOIN saison S ON S.id=M.saison_id JOIN liga L ON L.id=S.liga_id
            WHERE S.season_cycle_id=?
            GROUP BY competition,nation,area,round,M.datum",[$cycle]);
        $international=YouthInternationalCompetition::installed($db)
            ? "IF(M.international_phase IS NOT NULL,'UEFA Youth League',COALESCE(Y.name,'Jugend'))" : "COALESCE(Y.name,'Jugend')";
        $items=[...$items,...$q("SELECT $international competition,COALESCE(Y.land,L.land) nation,'Jugend' area,
                ".(YouthInternationalCompetition::installed($db)
                    ?"CASE M.international_phase WHEN 0 THEN CONCAT('Ligaphase · ',M.youth_spieltag,'. Spieltag')
                        WHEN 1 THEN 'Play-offs' WHEN 2 THEN 'Achtelfinale' WHEN 3 THEN 'Viertelfinale'
                        WHEN 4 THEN 'Halbfinale' WHEN 5 THEN 'Finale' ELSE CAST(M.youth_spieltag AS CHAR) END"
                    :'M.youth_spieltag')." round,M.matchdate at,COUNT(*) matches
            FROM youthmatch M JOIN saison S ON S.id=M.youth_saison_id JOIN liga L ON L.id=S.liga_id
            LEFT JOIN youth_league Y ON Y.id=M.youth_league_id WHERE S.season_cycle_id=?
            GROUP BY competition,nation,area,round,M.matchdate",[$cycle])];
        if (FmtvService::ready($db)) {
            $items=[...$items,...$q("SELECT F.competition,L.land nation,'Profis' area,F.round_name round,
                CASE WHEN F.airing_at>0 THEN F.airing_at ELSE F.scheduled_at END at,NULL matches,
                CASE F.status WHEN 'finished' THEN 'fmTV-Auslosung · veröffentlicht' WHEN 'live' THEN 'fmTV-Auslosung · live'
                    ELSE 'fmTV-Auslosung · angesetzt' END event
                FROM fmtv_show F JOIN saison S ON S.id=F.season_id JOIN liga L ON L.id=S.liga_id
                WHERE S.season_cycle_id=? AND F.mode='official' AND F.status<>'cancelled' AND F.format NOT IN ('awards','ceremony')",[$cycle])];
            $items=[...$items,...$q("SELECT F.competition,L.land nation,'Profis' area,F.round_name round,F.kickoff at,
                F.expected matches,'Erster Anstoß · Spielplan ausstehend' event
                FROM fmtv_show F JOIN saison S ON S.id=F.season_id JOIN liga L ON L.id=S.liga_id
                WHERE S.season_cycle_id=? AND F.mode='official' AND F.status IN ('scheduled','live') AND F.format IN ('league','knockout')",[$cycle])];
        }
        usort($items,static fn($a,$b)=>[$a['at'],$a['competition']]<=>[$b['at'],$b['competition']]);
        return $items;
    }

    public static function reports(DbConnection $db): array
    {
        return self::query($db, 'SELECT id,name,status,options,created_at,completed_at
            FROM rmd_test_season_preflight ORDER BY id DESC LIMIT 25');
    }

    public static function report(DbConnection $db, int $id): ?array
    {
        return self::query($db, 'SELECT id,cycle_id,name,status,options,result,created_at,completed_at
            FROM rmd_test_season_preflight WHERE id=?', [$id])[0] ?? null;
    }

    public static function reportUsed(DbConnection $db,int $id): bool
    {
        return DatabaseMigrationService::isMigrationApplied($db,RmdTestSeasonRun::MIGRATION)
            && (bool)self::query($db,'SELECT 1 FROM rmd_test_season_run WHERE preflight_id=?',[$id]);
    }

    public static function deleteUnusedReport(DbConnection $db,int $id): void
    {
        JobSchedulerService::withExclusiveDispatch($db,static function()use($db,$id): void {
            if ($id<1 || !self::report($db,$id) || self::reportUsed($db,$id)) {
                throw new DomainException('Nur eine vorhandene Vorprüfung ohne gestarteten Probelauf kann gelöscht werden.');
            }
            self::query($db,'DELETE FROM rmd_test_season_preflight WHERE id=?',[$id]);
        });
    }

    private static function evolutionBlockers(DbConnection $db,int $start=0): array
    {
        $activation=PlayerEvolutionCycleService::activation($db);
        if ($activation===[]) return ['PlayerEvolution wurde für diese Spielwelt noch nicht aktiviert.'];
        if ($activation && $start>0 && RmdCompetitionTimes::day((int)$activation['match_cutoff'])->format('Y-m-d')
            > RmdCompetitionTimes::day($start)->format('Y-m-d')) {
            return ['Der gemeinsame Saisonstart liegt vor der PlayerEvolution-Freigabe. Bitte einen Saisonstart ab dem Freigabetag wählen.'];
        }
        return [];
    }

    private static function blockers(DbConnection $db): array
    {
        $blockers = [
            'Virtuelle Spielweltzeit ist in den regulären Jobs, im Saisonwechsel und in den Award-Terminen noch nicht durchgängig angebunden.',
            'Der Saisonprobelauf plant die Kernjobs und eingeschaltete Fachjobs mit Spielweltzeit. Der vollständige Ablauf über fünf Saisons benötigt noch eine integrierte Abnahme.',
            'Systemmail und Forenveröffentlichungen sind in der freigegebenen Testwelt gesperrt. Weitere externe Integrationen sind für einen automatischen Testlauf noch zu prüfen.',
        ];
        if ((int)(self::query($db,"SELECT COUNT(*) AS n FROM liga WHERE is_reserve=0 AND visibility_mode IN ('active','background') AND simulation_depth<>'full'")[0]['n']??0)>0) {
            $blockers[] = 'Mindestens eine eingerichtete Profiliga verwendet einen reduzierten Simulationsbetrieb.';
        }
        return $blockers;
    }

    public static function inspect(DbConnection $db, ?array $cycle): array
    {
        $world = ['leagues'=>0,'clubs'=>0,'nations'=>0,'without_pro'=>0,'without_youth'=>0,'leagues_without_clubs'=>0];
        $generatorReady = RmdTestWorldService::ready($db);
        if ($generatorReady) {
            $cutoff = $cycle && (int)$cycle['start_date'] ? date('Y-m-d', (int)$cycle['start_date']) : null;
            $leagues = array_filter(RmdTestWorldService::leagues($db),
                static fn($league) => in_array($league['visibility_mode'] ?? 'active', ['active','background'], true));
            $active = array_fill_keys(array_column($leagues, 'id'), 0);
            $world['leagues'] = count($leagues);
            $world['nations'] = count(array_unique(array_column($leagues, 'land')));
            foreach (RmdTestWorldService::clubs($db,$cutoff) as $club) {
                if ((int)$club['status'] !== 1 || !isset($active[$club['liga_id']])) continue;
                $active[$club['liga_id']]++;
                $world['clubs']++;
                $world['without_pro'] += (int)((int)$club['pro'] < 11);
                $world['without_youth'] += (int)((int)$club['eligible_youth'] < 11);
            }
            $world['leagues_without_clubs'] = count(array_keys($active, 0, true));
        }

        $executionReady = RmdSeasonExecution::ready($db);
        $evolutionReady = PlayerEvolutionCycleService::ready($db);
        $calendar = [];
        $checks = null;
        if ($cycle && $executionReady) {
            $checks = RmdSeasonCloseChecks::forCycle($db, (int)$cycle['id']);
        }
        if ($cycle && $evolutionReady) {
            $calendar = SeasonDevelopmentSchedule::calendar($db, (int)$cycle['id']);
        }
        $blockers = [...self::blockers($db),...self::evolutionBlockers($db)];
        if (!$cycle) $blockers[] = 'Es fehlt eine Ausgangssaison.';
        if (!$generatorReady) $blockers[] = 'Die Voraussetzungen des Testwelt-Generators sind noch nicht erfüllt.';
        if (!$executionReady) $blockers[] = 'Der reguläre Saisonwechsel ist noch nicht verfügbar.';
        if (!$evolutionReady) $blockers[] = 'Die saisonbezogene Spielerentwicklung ist noch nicht verfügbar.';

        return [
            'world'=>$world, 'generator_ready'=>$generatorReady, 'execution_ready'=>$executionReady,
            'evolution_ready'=>$evolutionReady, 'calendar'=>$calendar, 'blockers'=>$blockers,
            'checks'=>$checks,
        ];
    }

    public static function work(DbConnection $db, int $reportId = 0): void
    {
        if (!self::installed($db)) {
            return;
        }
        $lock = 'rmd-test-season-preflight:'.substr(hash('sha256',self::databaseName($db)),0,32);
        if ((int)self::query($db, 'SELECT GET_LOCK(?,0) AS acquired', [$lock])[0]['acquired'] !== 1) {
            return;
        }
        try {
            $sql="SELECT id,cycle_id,options FROM rmd_test_season_preflight";
            $row=($reportId>0
                ? (self::reportUsed($db,$reportId)?[]:self::query($db,$sql.' WHERE id=?',[$reportId]))
                : self::query($db,$sql." WHERE status='queued' ORDER BY id LIMIT 1"))[0]??null;
            if (!$row) {
                return;
            }
            try {
                $cycle = self::query($db, 'SELECT id,start_date FROM season_cycle WHERE id=?', [(int)$row['cycle_id']])[0] ?? null;
                $options=json_decode($row['options'],true,64,JSON_THROW_ON_ERROR);
                if (!empty($options['schedule'])) {
                    $result=self::scheduleAudit($db,$options['schedule']);
                    $status=$result['blockers']?'blocked':'ready';
                } else {
                    $result = self::inspect($db, $cycle);
                    $status = 'blocked';
                }
            } catch (Throwable $error) {
                error_log('Test Season Center Vorprüfung #'.$row['id'].': '.$error->getMessage());
                $result = ['blockers'=>['Die Vorprüfung ist fehlgeschlagen. Ursache und Details stehen im Serverprotokoll.']];
                $status = 'failed';
            }
            self::query($db, 'UPDATE rmd_test_season_preflight SET status=?,result=?,completed_at=? WHERE id=?',
                [$status,json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),time(),(int)$row['id']]);
        } finally {
            self::query($db, 'SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }
}
