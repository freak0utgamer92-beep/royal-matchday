<?php

final class PlayerEvolutionCycleService {
    private const BATCH=100;
    public const PHASES=['winter'=>'Winterpause','final'=>'Saisonende'];

    public static function ready(DbConnection $db): bool {
        return GamePlayerDevelopmentService::installed($db)
            && (bool)self::query($db,"SHOW TABLES LIKE 'rmd_evolution_event'");
    }

    private static function query(DbConnection $db,string $sql,array $args=[]): array {
        return RmdSpotlightService::query($db,$sql,$args);
    }

    private static function encode(array $value): string {
        return json_encode($value,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public static function settings(DbConnection $db): array {
        $row=self::query($db,'SELECT revision,settings FROM rmd_evolution_limits WHERE id=1')[0]??null;
        return ['revision'=>(int)($row['revision']??0),
            'limits'=>$row?json_decode($row['settings'],true,512,JSON_THROW_ON_ERROR):GamePlayerDevelopmentService::defaultLimits()];
    }

    public static function precisionReady(DbConnection $db): bool {
        static $ready;
        $ready??=new WeakMap();
        if (isset($ready[$db->connection])) return true;
        if (!DatabaseMigrationService::isMigrationApplied($db,'202612110009')) return false;
        return $ready[$db->connection]=true;
    }

    public static function activation(DbConnection $db): ?array {
        if (!self::precisionReady($db)) return null;
        return self::query($db,'SELECT activated_at,match_cutoff,activated_by FROM rmd_evolution_activation WHERE id=1')[0]??[];
    }

    public static function activate(DbConnection $db,int $admin): void {
        if ($admin<1 || !self::precisionReady($db)) throw new DomainException('Bitte zuerst die Migration für den Entwicklungsstart anwenden.');
        $inserted=0;
        RmdSpotlightService::query($db,'INSERT IGNORE INTO rmd_evolution_activation (id,activated_at,match_cutoff,activated_by)
            VALUES (1,?,?,?)',[time(),(int)getNowAsTimestamp(),$admin],$inserted);
        if (!$inserted) throw new DomainException('Der Entwicklungsstart wurde bereits freigegeben.');
    }

    public static function save(DbConnection $db,int $revision,$input,int $admin=0,array $parameters=[]): void {
        $limits=GamePlayerDevelopmentService::defaultLimits();
        foreach ($limits as $type=>&$metrics) {
            foreach ($metrics as $metric=>&$values) {
                foreach ($values as $index=>&$value) {
                    $candidate=$input[$type][$metric][$index]??null;
                    if (!is_scalar($candidate) || !ctype_digit((string)$candidate) || (int)$candidate>30) {
                        throw new DomainException('Bitte alle Entwicklungsgrenzen als ganze Zahlen von 0 bis 30 eingeben.');
                    }
                    $value=(int)$candidate;
                }
                unset($value);
                foreach ([0,1] as $side) {
                    if ($values[$side]>$values[$side+2] || $values[$side+2]>$values[$side+4]) {
                        throw new DomainException('Die Grenzen pro Update, Saison und zwölf Monate müssen aufsteigend sein.');
                    }
                }
            }
            unset($values);
        }
        unset($metrics);
        $policy=GamePlayerDevelopmentService::defaultPolicy();
        foreach ($parameters as $key=>$value) {
            if (!isset($policy[$key]) || !is_numeric($value) || (float)$value<0 || (float)$value>2
                || ($key==='friendly' && (float)$value>.20)) throw new DomainException('Ungültiger Entwicklungsfaktor.');
            $policy[$key]=(float)$value;
        }
        $limits['policy']=$policy;
        TrainingCenterService::atomic($db,static function()use($db,$revision,$limits,$admin) {
            self::query($db,"INSERT IGNORE INTO rmd_evolution_limits (id,revision,settings) VALUES (1,0,?)",
                [self::encode(GamePlayerDevelopmentService::defaultLimits())]);
            $current=self::query($db,'SELECT revision,settings FROM rmd_evolution_limits WHERE id=1 FOR UPDATE')[0];
            if ((int)$current['revision']!==$revision) throw new DomainException('Die Konfiguration wurde inzwischen geändert. Bitte neu laden.');
            self::query($db,'UPDATE rmd_evolution_limits SET revision=revision+1,settings=? WHERE id=1',[self::encode($limits)]);
            if (self::precisionReady($db)) {
                self::query($db,'INSERT IGNORE INTO rmd_evolution_settings_revision VALUES (?,?,?,?)',
                    [$revision,time(),0,$current['settings']]);
                self::query($db,'INSERT INTO rmd_evolution_settings_revision VALUES (?,?,?,?)',
                    [$revision+1,time(),$admin,self::encode($limits)]);
            }
        });
    }

    public static function event(DbConnection $db,int $cycle,string $phase): ?array {
        return self::query($db,'SELECT E.*, C.name cycle_name FROM rmd_evolution_event E
            JOIN season_cycle C ON C.id=E.cycle_id WHERE E.cycle_id=? AND E.phase=?',[$cycle,$phase])[0]??null;
    }

    public static function active(DbConnection $db): array {
        return self::query($db,"SELECT C.id,C.name FROM season_cycle C WHERE C.status='active'
            AND EXISTS (SELECT 1 FROM saison S WHERE S.season_cycle_id=C.id) ORDER BY C.start_date,C.id");
    }

    public static function locked(DbConnection $db,callable $work,bool $required=false): void {
        $lock=self::query($db,"SELECT GET_LOCK(CONCAT('rmd-evolution:',LEFT(SHA2(DATABASE(),256),32)),0) acquired")[0];
        if ((int)$lock['acquired']!==1) {
            if ($required) throw new DomainException('Der Scheduler verarbeitet gerade ein Paket. Bitte erneut versuchen.');
            return;
        }
        try {
            $work();
        } finally {
            self::query($db,"SELECT RELEASE_LOCK(CONCAT('rmd-evolution:',LEFT(SHA2(DATABASE(),256),32)))");
        }
    }

    public static function tick(DbConnection $db): void {
        if (!self::ready($db) || !SeasonMaintenanceService::ready($db)) return;
        self::locked($db,static function()use($db) {
            $owner=SeasonMaintenanceService::active($db);
            if ($owner) {
                self::process($db,(int)$owner['cycle_id'],$owner['phase']);
                return;
            }
            if (self::activation($db)===[]) return;
            $worlds=self::active($db);
            foreach ($worlds as $world) {
                $cycle=(int)$world['id'];
                $now=(int)getNowAsTimestamp();
                $calendar=SeasonDevelopmentSchedule::calendar($db,$cycle);
                $deadline=$calendar['return']?max(0,$calendar['return']-$now+time()):0;
                foreach (array_keys(self::PHASES) as $phase) {
                    SeasonDevelopmentSchedule::register($db,$cycle,$phase,$phase==='winter'?$deadline:0);
                }
                if (count($worlds)!==1) {
                    foreach (array_keys(self::PHASES) as $phase) {
                        $plan=SeasonDevelopmentSchedule::get($db,$cycle,$phase);
                        if ($plan['stage']!=='done') SeasonDevelopmentSchedule::stage($db,[$cycle,$phase],'waiting',
                            ['Mehrere aktive Spielwelt-Saisons. Saisonzuordnung im Season Scheduler prüfen.']);
                    }
                    continue;
                }
                $winter=self::event($db,$cycle,'winter');
                if ($winter && $winter['status']!=='done') {
                    if ($calendar['winter_cutoff'] && (int)$winter['cutoff']!==$calendar['winter_cutoff']
                        && in_array($winter['status'],['preview','ready'],true)) {
                        self::query($db,"UPDATE rmd_evolution_event SET cutoff=? WHERE cycle_id=? AND phase='winter'",[$calendar['winter_cutoff'],$cycle]);
                        self::restartPreview($db,[$cycle,'winter'],'Der Wettbewerbskalender hat sich geändert. Neue Vorschau wird erstellt.');
                        continue;
                    }
                    self::process($db,$cycle,'winter');
                    continue;
                }
                if (!$winter && $calendar['winter_cutoff'] && !$calendar['first_pending'] && $calendar['winter_cutoff']<=$now
                    && (!$calendar['return'] || $calendar['return']>$now)
                    && !SeasonDevelopmentSchedule::periodBlockers($db,$cycle,'winter',$calendar['winter_cutoff'])) {
                    self::start($db,$cycle,'winter',$calendar['winter_cutoff']);
                    continue;
                }
                if (!$winter) {
                    $why=$calendar['winter_cutoff']
                        ? ($calendar['return'] && $calendar['return']<=$now
                            ? ['Das Wartungsfenster der Hinrunde ist abgelaufen.']
                            : SeasonDevelopmentSchedule::periodBlockers($db,$cycle,'winter',$calendar['winter_cutoff']))
                        : ['Die Wettbewerbe haben noch keinen gemeinsamen Hinrundenstichtag.'];
                    SeasonDevelopmentSchedule::stage($db,[$cycle,'winter'],'waiting',$why);
                }
                $final=self::event($db,$cycle,'final');
                if ($final && $final['status']!=='done') {
                    self::process($db,$cycle,'final');
                } elseif (!$final && self::finalDue($db,$cycle)) {
                    $cutoff=$calendar['end']?:$now;
                    $errors=SeasonDevelopmentSchedule::periodBlockers($db,$cycle,'final',$cutoff);
                    if ($errors || $cutoff>$now) SeasonDevelopmentSchedule::stage($db,[$cycle,'final'],'waiting',$errors);
                    else self::start($db,$cycle,'final',$cutoff);
                }
            }
        });
    }

    private static function process(DbConnection $db,int $cycle,string $phase): void {
        $event=self::event($db,$cycle,$phase);
        if (!$event) return;
        $key=[$cycle,$phase];
        $plan=SeasonDevelopmentSchedule::get($db,...$key);
        if (!$plan['total'] && in_array($event['status'],['preview','ready'],true)) {
            self::query($db,'UPDATE rmd_evolution_schedule SET total=(SELECT COUNT(*) FROM rmd_evolution_item WHERE cycle_id=? AND phase=?)
                WHERE cycle_id=? AND phase=?',[...$key,...$key]);
        }
        if ($plan['stage']==='failed') return;
        try {
            switch ($plan['stage']) {
                case 'draining':
                    $active=SeasonMaintenanceService::drain($db);
                    if ($active) {
                        $opened=(int)(SeasonMaintenanceService::active($db)['opened_at']??time());
                        if ($opened>time()-180) {
                            SeasonDevelopmentSchedule::stage($db,$key,'draining',$active);
                        } else {
                            TrainingCenterService::atomic($db,static function()use($db,$key,$active) {
                                self::query($db,'UPDATE rmd_evolution_schedule SET planned_at=? WHERE cycle_id=? AND phase=?',[time()+900,...$key]);
                                SeasonDevelopmentSchedule::stage($db,$key,'planned',$active);
                                SeasonDevelopmentSchedule::withdrawNotice($db,$key);
                                SeasonMaintenanceService::reopen($db,...$key);
                            });
                        }
                        return;
                    }
                    $errors=array_merge(SeasonDevelopmentSchedule::periodBlockers($db,$cycle,$phase,(int)$event['cutoff']),
                        SeasonDevelopmentSchedule::conflicts($db,time(),time()+SeasonDevelopmentSchedule::window($db,(int)$plan['total']),$phase));
                    if ($errors) {
                        TrainingCenterService::atomic($db,static function()use($db,$key,$errors) {
                            SeasonDevelopmentSchedule::stage($db,$key,'planned',$errors);
                            SeasonMaintenanceService::reopen($db,...$key);
                        });
                        return;
                    }
                    if (!self::sameRoster($db,$key)) {
                        self::restartPreview($db,$key,'Der Kaderbestand hat sich geändert. Neue Vorschau wird erstellt.');
                        return;
                    }
                    TrainingCenterService::atomic($db,static function()use($db,$key) {
                        self::query($db,"UPDATE rmd_evolution_event SET status='sealing',real_at=? WHERE cycle_id=? AND phase=?",[time(),...$key]);
                        self::query($db,'UPDATE rmd_evolution_item SET sealed=0 WHERE cycle_id=? AND phase=?',$key);
                        SeasonDevelopmentSchedule::stage($db,$key,'sealing');
                    });
                    break;
                case 'sealing':
                    self::seal($db,$event,$plan);
                    break;
                case 'restoring':
                    self::restore($db,$event);
                    break;
                case 'checking':
                    self::verify($db,$event);
                    break;
                default:
                    self::advance($db,$event);
            }
        } catch (Throwable $error) {
            error_log("PlayerEvolution #$cycle/$phase: ".$error->getMessage());
            $message=mb_substr('Paket '.((int)$plan['packages']+1).' · '.$error->getMessage(),0,250);
            self::query($db,'UPDATE rmd_evolution_event SET last_error=? WHERE cycle_id=? AND phase=?',[$message,...$key]);
            self::query($db,'UPDATE rmd_evolution_schedule SET failures=failures+1,updated_at=?,
                processed=(SELECT COUNT(outcome) FROM rmd_evolution_item WHERE cycle_id=? AND phase=?)
                WHERE cycle_id=? AND phase=?',[time(),...$key,...$key]);
            if (in_array($plan['stage'],['checking','restoring'],true) || (int)$plan['failures']>=2) {
                SeasonDevelopmentSchedule::stage($db,$key,'failed',[$message]);
            }
        }
    }

    private static function finalDue(DbConnection $db,int $cycle): bool {
        if (self::query($db,"SELECT id FROM saison WHERE season_cycle_id=? AND beendet<>'1' LIMIT 1",[$cycle])) return false;
        if (self::query($db,"SHOW TABLES LIKE 'rmd_season_execution_step'")
            && self::query($db,'SELECT season_id FROM rmd_season_execution_step WHERE cycle_id=? AND completed_at=0 LIMIT 1',[$cycle])) return false;
        $youthMatch = class_exists('DatabaseMigrationService') && DatabaseMigrationService::isMigrationApplied($db,'202612100006')
            ? '(M.youth_league_match=1 OR M.international_phase IS NOT NULL)' : 'M.youth_league_match=1';
        return !self::query($db,"SELECT M.id FROM youthmatch M JOIN saison S ON S.id=M.youth_saison_id
            WHERE S.season_cycle_id=? AND $youthMatch AND COALESCE(M.simulated,'0')<>'1' LIMIT 1",[$cycle]);
    }

    public static function roster(int $cycle,string $scope): string {
        $senior=$scope==='senior';
        $table=$senior?'spieler':'youthplayer';
        $owner=$senior?'verein_id':'team_id';
        $name=$senior?"CONCAT_WS(' ',P.vorname,P.nachname)":"CONCAT_WS(' ',P.firstname,P.lastname)";
        $squad=$senior?"IF(COALESCE(V.is_reserve,0)=1 OR P.team_type IN ('reserve','u23'),'reserve','pro')":"'youth'";
        $active=$senior?'P.status=1':'1=1';
        return "SELECT P.*, $name AS evolution_name, COALESCE(R.id,V.id,0) AS evolution_club,
            COALESCE(R.liga_id,V.liga_id,0) AS evolution_league, $squad AS evolution_squad,
            COALESCE(R.name,V.name,'') AS evolution_club_name
            FROM $table P LEFT JOIN verein V ON V.id=P.$owner LEFT JOIN verein R ON R.id=V.parent_club_id
            WHERE $active AND (EXISTS (SELECT 1 FROM saison S WHERE S.season_cycle_id=$cycle
                AND S.liga_id IN (V.liga_id,R.liga_id))
                OR (SELECT COUNT(*) FROM season_cycle WHERE status='active')=1)";
    }

    private static function start(DbConnection $db,int $cycle,string $phase,int $cutoff): void {
        $real=time();
        $settings=self::settings($db);
        $settings['limits']['activation']=self::activation($db)??[];
        TrainingCenterService::atomic($db,static function()use($db,$cycle,$phase,$cutoff,$real,$settings) {
            self::query($db,"INSERT INTO rmd_evolution_event(cycle_id,phase,cutoff,real_at,settings,status)
                VALUES (?,?,?,?,?,'preview')",[$cycle,$phase,$cutoff,$real,self::encode($settings['limits'])]);
            self::seedRoster($db,[$cycle,$phase]);
            SeasonDevelopmentSchedule::stage($db,[$cycle,$phase],'preview');
        });
    }

    private static function seedRoster(DbConnection $db,array $key): void {
        foreach (['senior','youth'] as $scope) {
            $source=self::roster($key[0],$scope);
            self::query($db,"INSERT INTO rmd_evolution_item(cycle_id,phase,scope,player_id,club_id,player_name,position_code,squad,age)
                SELECT ?,?,?,P.id,P.evolution_club,P.evolution_name,COALESCE(P.position_main,''),P.evolution_squad,0
                FROM ($source) P",[...$key,$scope]);
        }
        $total=(int)self::query($db,'SELECT COUNT(*) total FROM rmd_evolution_item WHERE cycle_id=? AND phase=?',$key)[0]['total'];
        self::query($db,'UPDATE rmd_evolution_schedule SET total=?,updated_at=? WHERE cycle_id=? AND phase=?',[$total,time(),...$key]);
    }

    private static function sameRoster(DbConnection $db,array $key): bool {
        foreach (['senior','youth'] as $scope) {
            $source=self::roster($key[0],$scope);
            $counts=self::query($db,"SELECT COUNT(P.id) current_players,COUNT(I.player_id) matched_players
                FROM ($source) P LEFT JOIN rmd_evolution_item I ON I.player_id=P.id AND I.cycle_id=? AND I.phase=? AND I.scope=?",
                [...$key,$scope])[0];
            $previous=self::query($db,'SELECT COUNT(*) total FROM rmd_evolution_item WHERE cycle_id=? AND phase=? AND scope=?',[...$key,$scope])[0];
            if ($counts['current_players']!=$counts['matched_players'] || $counts['current_players']!=$previous['total']) return false;
        }
        return true;
    }

    private static function restartPreview(DbConnection $db,array $key,string $reason,bool $restored=false): void {
        TrainingCenterService::atomic($db,static function()use($db,$key,$reason,$restored) {
            self::query($db,'DELETE FROM rmd_evolution_item WHERE cycle_id=? AND phase=?',$key);
            self::seedRoster($db,$key);
            self::query($db,"UPDATE rmd_evolution_event SET status='preview',real_at=?,last_error=NULL WHERE cycle_id=? AND phase=?",[time(),...$key]);
            self::query($db,"UPDATE rmd_evolution_schedule SET mode=IF(?=1,'approval',mode),approved_at=0,approved_by=0,planned_at=0,
                processed=0,packages=0,checked=0,failures=0 WHERE cycle_id=? AND phase=?",[(int)$restored,...$key]);
            SeasonDevelopmentSchedule::stage($db,$key,'preview',[$reason]);
            SeasonDevelopmentSchedule::withdrawNotice($db,$key);
            SeasonMaintenanceService::reopen($db,...$key);
        });
    }

    private static function seal(DbConnection $db,array $event,array $plan): void {
        $key=[(int)$event['cycle_id'],$event['phase']];
        $deadline=microtime(true)+6;
        $items=self::query($db,'SELECT * FROM rmd_evolution_item WHERE cycle_id=? AND phase=? AND sealed=0
            ORDER BY scope,player_id LIMIT '.self::BATCH,$key);
        foreach ($items as $item) {
            if (microtime(true)>$deadline) return;
            $found=self::player($db,$item);
            if (!$found) throw new RuntimeException('Spielerprofil fehlt in der festgeschriebenen Kaderliste.');
            $data=self::forecast($found[1],$event);
            self::assertProjection($data,(int)$item['player_id']);
            $previous=json_decode($item['forecast'],true,512,JSON_THROW_ON_ERROR);
            if ($plan['mode']!=='automatic' && (($previous['attributes']??[])!=$data['attributes']
                || !isset($previous['strength']) || (float)$previous['strength']!==$data['strength']
                || (float)($previous['delta']??0)!==(float)$data['delta']
                || (float)($previous['potential_after']??0)!==$data['potential_after'])) {
                self::restartPreview($db,$key,'Die freigegebene Prognose hat sich geändert.');
                return;
            }
            self::query($db,'UPDATE rmd_evolution_item SET sealed=1,forecast=?,club_id=?,squad=?,delta=?,breakthrough=?,age=?
                WHERE cycle_id=? AND phase=? AND scope=? AND player_id=?',
                [self::encode($data),(int)$found[1]['evolution_club'],$found[1]['evolution_squad']??$item['squad'],$data['delta'],(int)($data['budget']['breakthrough']??false),$data['age'],
                    ...$key,$item['scope'],(int)$item['player_id']]);
        }
        if (count($items)<self::BATCH) TrainingCenterService::atomic($db,static function()use($db,$key) {
            self::query($db,"UPDATE rmd_evolution_event SET status='applying' WHERE cycle_id=? AND phase=?",$key);
            SeasonDevelopmentSchedule::stage($db,$key,'applying');
        });
    }

    private static function assertProjection(array $projection,int $id): void {
        $diff=$projection['delta'];
        $next=PlayerRatingService::precise($projection['strength']+$diff);
        if ($diff && (abs($diff)>($projection['budget']['strength'][$diff<=>0]['available']??0) || $next<1 || $next>100)) {
            throw new RuntimeException('Prognostizierte Gesamtstärke außerhalb der Entwicklungsgrenze bei Spieler #'.$id.'.');
        }
        foreach ($projection['attributes'] as $name=>[$before,$after]) {
            $diff=$after-$before;
            if ($after<1 || $after>100 || abs($diff)>($projection['budget']['attributes'][$name][$diff<=>0]['available']??0)) {
                throw new RuntimeException('Attributprognose außerhalb der Entwicklungsgrenze bei Spieler #'.$id.'.');
            }
        }
    }

    public static function context(array $event): array {
        $settings=json_decode($event['settings'],true,512,JSON_THROW_ON_ERROR);
        return ['cycle'=>(int)$event['cycle_id'],'cycle_name'=>$event['cycle_name'],'cutoff'=>(int)$event['cutoff'],
            'processed_at'=>(int)$event['real_at'],'real_at'=>(int)$event['real_at'],
            'limits'=>$settings,'policy'=>$settings['policy']??[],'activation'=>$settings['activation']??[]];
    }

    public static function forecast(array $player,array $event): array {
        $context=self::context($event);
        $delta=GamePlayerDevelopmentService::evolve($player,$event['phase'].'_update',$context,$context['real_at']);
        $strength=(float)($player['w_staerke']??$player['strength']??0);
        $attributes=[];
        foreach ($delta['attributes'] as $column=>$value) $attributes[$column]=[(int)$player[$column],$value];
        $history=GamePlayerDevelopmentService::seasonHistory($player)['cycle_'.$event['cycle_id']]??[];
        $minutes=$history['minutes']??[];
        $forecastState=json_decode((string)($delta['columns'][GamePlayerDevelopmentService::STATE]??''),true)?:[];
        return ['strength'=>$strength,'delta'=>$delta['strength_delta'],'attributes'=>$attributes,'budget'=>$delta['limits']??[],
            'league_id'=>(int)($player['evolution_league']??0),
            'minutes'=>$minutes,'performance'=>array_sum($minutes)>0?round(($history['performance']??0)/array_sum($minutes)):null,
            'age'=>(int)GamePlayerDevelopmentService::age($player,$context['real_at']),
            'potential_room'=>max(0,GamePlayerDevelopmentService::potential($player,$context['real_at'])-$strength),
            'potential_before'=>(float)($player['potenzial']??0),
            'potential_after'=>(float)($delta['columns']['potenzial']??$player['potenzial']??0),
            'injured_weeks'=>$history['injured_weeks']??0,'age_effect'=>$delta['real_age_effect']??0,
            'internal_progress'=>$forecastState['remainders']??[],
            'warning'=>!empty($delta['limits']['profile_warning']) || abs($delta['strength_delta'])>=2];
    }

    private static function player(DbConnection $db,array $item): ?array {
        $scope=$item['scope'];
        $id=(int)$item['player_id'];
        $table=$scope==='senior'?'spieler':'youthplayer';
        $owner=$scope==='senior'?'verein_id':'team_id';
        $squad=$scope==='youth'?"'youth'":"IF(COALESCE(V.is_reserve,0)=1 OR P.team_type IN ('reserve','u23'),'reserve','pro')";
        $row=self::query($db,"SELECT P.*,COALESCE(NULLIF(V.parent_club_id,0),V.id,0) AS evolution_club,
            COALESCE(R.liga_id,V.liga_id,0) AS evolution_league,$squad AS evolution_squad
            FROM $table P LEFT JOIN verein V ON V.id=P.$owner LEFT JOIN verein R ON R.id=V.parent_club_id
            WHERE P.id=?".($scope==='senior'?' AND P.status=1':''),[$id])[0]??null;
        if ($row) return [$scope,$row];
        $identity=self::encode(['scope'=>$scope,'id'=>$id]);
        foreach (['senior'=>['spieler','verein_id'],'youth'=>['youthplayer','team_id']] as $actual=>[$table,$owner]) {
            $row=self::query($db,"SELECT P.*, COALESCE(NULLIF(V.parent_club_id,0),V.id,0) AS evolution_club
                FROM $table P LEFT JOIN verein V ON V.id=P.$owner
                WHERE JSON_CONTAINS(JSON_EXTRACT(P.development_phase1,'$.identities'),?)"
                .($actual==='senior'?' AND P.status=1':'').' ORDER BY P.id DESC LIMIT 1',[$identity])[0]??null;
            if ($row) return [$actual,$row];
        }
        return null;
    }

    private static function advance(DbConnection $db,array $event): void {
        $key=[(int)$event['cycle_id'],$event['phase']];
        $status=$event['status'];
        if ($status==='ready') {
            SeasonDevelopmentSchedule::updatePlan($db,$event);
            return;
        }
        if ($status==='economy') {
            self::market($db,$event,$key);
            return;
        }
        if ($status==='notify') {
            self::notify($db,$event,$key);
            return;
        }
        if (!in_array($status,['preview','applying'],true)) throw new RuntimeException('Unbekannter Buchungsstatus.');
        if ($status==='applying' && !SeasonMaintenanceService::active($db)) throw new RuntimeException('Das schreibende Update benötigt ein aktives Wartungsfenster.');
        $field=$status==='preview'?'forecast':'outcome';
        $deadline=microtime(true)+6;
        $batch=self::query($db,"SELECT * FROM rmd_evolution_item WHERE cycle_id=? AND phase=? AND $field IS NULL
            ORDER BY scope,player_id LIMIT ".self::BATCH,$key);
        $processed=0;
        foreach ($batch as $item) {
            if (microtime(true)>$deadline) break;
            $processed++;
            $itemKey=[...$key,$item['scope'],(int)$item['player_id']];
            $where='WHERE cycle_id=? AND phase=? AND scope=? AND player_id=?';
            if ($status==='preview') {
                $found=self::player($db,$item);
                $data=$found?self::forecast($found[1],$event):['unavailable'=>true];
                self::query($db,"UPDATE rmd_evolution_item SET forecast=?,age=?,delta=?,breakthrough=? $where",
                    [self::encode($data),$data['age']??0,$data['delta']??0,(int)($data['budget']['breakthrough']??false),...$itemKey]);
                continue;
            }
            TrainingCenterService::atomic($db,static function()use($db,$event,$item,$itemKey,$where) {
                $found=self::player($db,$item);
                $outcome=['unavailable'=>true];
                $club=(int)($found[1]['evolution_club']??0);
                if ($found) {
                    [$scope,$player]=$found;
                    $id=(int)$player['id'];
                    $projection=self::forecast($player,$event);
                    $preview=json_decode($item['forecast'],true,512,JSON_THROW_ON_ERROR);
                    if (isset($preview['strength']) && ((float)$preview['strength']!==$projection['strength']
                        || (float)$preview['delta']!==(float)$projection['delta'] || $preview['attributes']!=$projection['attributes']
                        || (float)$preview['potential_after']!==$projection['potential_after'])) {
                        throw new RuntimeException('Vorschau weicht vom aktuellen Profil ab. Paket bei Spieler #'.$id.' angehalten.');
                    }
                    $table=$scope==='youth'?'youthplayer':'spieler';
                    $before=$expected=[];
                    $outcome=PlayerDevelopmentPipelineService::apply($db,$scope==='youth',$id,
                        $event['phase'].'_update',(int)$event['cycle_id'],self::context($event)+['defer_market'=>true],
                        static function(array $original,array $changes)use($db,$table,$id,&$before,&$expected) {
                            $before=array_intersect_key($original,$changes);
                            $expected=array_intersect_key(self::query($db,"SELECT * FROM $table WHERE id=?",[$id])[0],$changes);
                        });
                    if (!isset($outcome['run_id']) && empty($outcome['duplicate'])) {
                        throw new RuntimeException('Spielerprofil wurde während der Buchung verschoben.');
                    }
                    if (isset($outcome['run_id'])) {
                        self::query($db,'INSERT INTO rmd_evolution_restore(cycle_id,phase,scope,player_id,target_scope,target_id,
                            run_id,before_json,after_json) VALUES(?,?,?,?,?,?,?,?,?)',
                            [...$itemKey,$scope,$id,(int)$outcome['run_id'],self::encode($before),self::encode($expected)]);
                    }
                }
                self::query($db,"UPDATE rmd_evolution_item SET outcome=?,club_id=? $where",
                    [self::encode($outcome),$club,...$itemKey]);
            });
        }
        $count=(int)self::query($db,"SELECT COUNT($field) total FROM rmd_evolution_item WHERE cycle_id=? AND phase=?",$key)[0]['total'];
        self::query($db,'UPDATE rmd_evolution_schedule SET processed=?,packages=packages+?,updated_at=?,failures=0 WHERE cycle_id=? AND phase=?',
            [$status==='applying'?$count:0,(int)($status==='applying' && $processed>0),time(),...$key]);
        if ($processed===count($batch) && count($batch)<self::BATCH) {
            TrainingCenterService::atomic($db,static function()use($db,$key,$status) {
                self::query($db,'UPDATE rmd_evolution_event SET status=?,last_error=NULL WHERE cycle_id=? AND phase=?',
                    [$status==='preview'?'ready':'checking',...$key]);
                SeasonDevelopmentSchedule::stage($db,$key,$status==='preview'?'planned':'checking');
            });
        }
    }

    private static function verify(DbConnection $db,array $event): void {
        $key=[(int)$event['cycle_id'],$event['phase']];
        $items=self::query($db,'SELECT * FROM rmd_evolution_restore WHERE cycle_id=? AND phase=? AND verified=0
            ORDER BY scope,player_id LIMIT '.self::BATCH,$key);
        $deadline=microtime(true)+6;
        foreach ($items as $item) {
            if (microtime(true)>$deadline) break;
            $table=$item['target_scope']==='youth'?'youthplayer':'spieler';
            $id=(int)$item['target_id'];
            $row=self::query($db,"SELECT * FROM $table WHERE id=?",[$id])[0]??null;
            $expected=json_decode($item['after_json'],true,512,JSON_THROW_ON_ERROR);
            $audit=self::query($db,"SELECT id FROM core_player_development_run WHERE id=? AND status='completed'
                AND evaluation_type=? AND source_id=? AND player_id=? AND player_type=?",
                [(int)$item['run_id'],$event['phase'].'_update',$key[0],$id,$item['target_scope']]);
            if (!$row || !$audit || array_intersect_key($row,$expected)!=$expected) {
                throw new RuntimeException('Abschlussprüfung für Spieler #'.$id.' fehlgeschlagen.');
            }
            self::query($db,'UPDATE rmd_evolution_restore SET verified=1 WHERE cycle_id=? AND phase=? AND scope=? AND player_id=?',
                [...$key,$item['scope'],(int)$item['player_id']]);
        }
        $pending=self::query($db,'SELECT player_id FROM rmd_evolution_restore WHERE cycle_id=? AND phase=? AND verified=0 LIMIT 1',$key);
        $count=self::query($db,"SELECT COUNT(*) total,COUNT(outcome) processed,
            COALESCE(SUM(JSON_CONTAINS_PATH(outcome,'one','$.run_id')),0) booked FROM rmd_evolution_item WHERE cycle_id=? AND phase=?",$key)[0];
        $saved=(int)self::query($db,'SELECT COUNT(*) total FROM rmd_evolution_restore WHERE cycle_id=? AND phase=?',$key)[0]['total'];
        self::query($db,'UPDATE rmd_evolution_schedule SET checked=?,updated_at=? WHERE cycle_id=? AND phase=?',
            [(int)self::query($db,'SELECT COUNT(*) total FROM rmd_evolution_restore WHERE cycle_id=? AND phase=? AND verified=1',$key)[0]['total'],time(),...$key]);
        if ($pending) return;
        if ((int)$count['total']!==(int)$count['processed'] || (int)$count['booked']!==$saved
            || (int)$count['total']!==(int)SeasonDevelopmentSchedule::get($db,...$key)['total']) {
            throw new RuntimeException('Abschlussprüfung findet eine unvollständige Spielerliste.');
        }
        TrainingCenterService::atomic($db,static function()use($db,$key) {
            self::query($db,"UPDATE rmd_evolution_event SET status='economy',last_error=NULL WHERE cycle_id=? AND phase=?",$key);
            SeasonDevelopmentSchedule::stage($db,$key,'economy');
        });
    }

    private static function restore(DbConnection $db,array $event): void {
        $key=[(int)$event['cycle_id'],$event['phase']];
        $items=self::query($db,'SELECT * FROM rmd_evolution_restore WHERE cycle_id=? AND phase=?
            ORDER BY scope,player_id LIMIT '.self::BATCH,$key);
        $deadline=microtime(true)+6;
        foreach ($items as $item) {
            if (microtime(true)>$deadline) break;
            TrainingCenterService::atomic($db,static function()use($db,$key,$item) {
                $id=(int)$item['target_id'];
                $table=$item['target_scope']==='youth'?'youthplayer':'spieler';
                if (!self::query($db,"SELECT id FROM $table WHERE id=? FOR UPDATE",[$id])) {
                    throw new RuntimeException('Wiederherstellung wartet auf fehlendes Spielerprofil #'.$id.'.');
                }
                $before=json_decode($item['before_json'],true,512,JSON_THROW_ON_ERROR);
                if (isset($before['_market'])) {
                    $market=$before['_market'];
                    $before['marktwert']=$market['value'];
                    unset($before['_market']);
                    foreach ($market['history'] as $historyTable=>$rows) {
                        if (!in_array($historyTable,['player_market_value_season_peak','player_market_value_career_extremes'],true)) {
                            throw new RuntimeException('Unbekannte Marktwert-Historie im Wiederherstellungspunkt.');
                        }
                        self::query($db,"DELETE FROM $historyTable WHERE player_id=?",[$id]);
                        foreach ($rows as $historyRow) $db->queryInsert($historyRow,$historyTable);
                    }
                    self::query($db,'DELETE FROM core_player_development_run WHERE id=?',[(int)$market['run']]);
                }
                if ($before) {
                    $assignments=[];
                    foreach (array_keys($before) as $column) {
                        if (!preg_match('/^[a-zA-Z0-9_]+$/D',$column)) throw new RuntimeException('Ungültiger Wiederherstellungspunkt.');
                        $assignments[]="`$column`=?";
                    }
                    self::query($db,"UPDATE $table SET ".implode(',',$assignments).' WHERE id=?',[...array_values($before),$id]);
                    $restored=self::query($db,"SELECT * FROM $table WHERE id=?",[$id])[0];
                    if (array_intersect_key($restored,$before)!=$before) throw new RuntimeException('Wiederhergestellte Werte weichen ab.');
                }
                self::query($db,'DELETE FROM core_player_development_run WHERE id=?',[(int)$item['run_id']]);
                self::query($db,'DELETE FROM rmd_evolution_restore WHERE cycle_id=? AND phase=? AND scope=? AND player_id=?',
                    [...$key,$item['scope'],(int)$item['player_id']]);
            });
        }
        $remaining=(int)self::query($db,'SELECT COUNT(*) total FROM rmd_evolution_restore WHERE cycle_id=? AND phase=?',$key)[0]['total'];
        self::query($db,'UPDATE rmd_evolution_schedule SET processed=?,updated_at=? WHERE cycle_id=? AND phase=?',[$remaining,time(),...$key]);
        if ($remaining) return;
        self::restartPreview($db,$key,'Wiederherstellung abgeschlossen. Eine neue Vorschau wird erstellt.',true);
    }

    private static function market(DbConnection $db,array $event,array $key): void {
        $items=self::query($db,"SELECT * FROM rmd_evolution_item WHERE cycle_id=? AND phase=?
            AND JSON_CONTAINS_PATH(outcome,'one','$.market_processed')=0
            ORDER BY scope,player_id LIMIT ".self::BATCH,$key);
        $deadline=microtime(true)+6;
        foreach ($items as $item) {
            if (microtime(true)>$deadline) return;
            TrainingCenterService::atomic($db,static function()use($db,$key,$item) {
                $outcome=json_decode($item['outcome'],true,512,JSON_THROW_ON_ERROR);
                $found=self::player($db,$item);
                $valuation=$key[1]==='final'?MarketValueStrengthSystemService::isEnabled():MarketValueStrengthSystemService::isMatchUpdateEnabled();
                if ($valuation && $found && !empty($outcome['run_id']) && ($key[1]==='final' || !empty($outcome['strength_delta']))) {
                    [$scope,$player]=$found;
                    $senior=$scope==='senior';
                    $team=(int)($player[$senior?'verein_id':'team_id']??0);
                    $source=self::query($db,'SELECT S.id,S.liga_id FROM verein V JOIN saison S ON S.liga_id=V.liga_id
                        WHERE V.id=? AND S.season_cycle_id=? ORDER BY S.id DESC LIMIT 1',[$team,$key[0]])[0]??[];
                    $id=(int)$player['id'];
                    $history=[];
                    if ($senior) foreach (['player_market_value_season_peak','player_market_value_career_extremes'] as $historyTable) {
                        if (self::query($db,'SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$historyTable])) {
                            $history[$historyTable]=self::query($db,"SELECT * FROM $historyTable WHERE player_id=?",[$id]);
                        }
                    }
                    if ($key[1]==='final' && $source) {
                        $levels=getConfig('player_development_competition_levels',[]);
                        if (is_string($levels)) $levels=json_decode($levels,true)?:[];
                        $valued=PlayerDevelopmentPipelineService::apply($db,!$senior,$id,'market_season',(int)$source['id'],
                            ['league'=>(int)$source['liga_id'],'level'=>$senior?($levels[$source['liga_id']]??1):0.66,
                                'market_season_id'=>(int)$source['id']]);
                    } else {
                        $valued=PlayerDevelopmentPipelineService::apply($db,!$senior,$id,'evolution_market',$key[0]*2+($key[1]==='final'?1:0),[]);
                    }
                    if (!empty($valued['run_id'])) {
                        $backup=self::encode(['value'=>$player['marktwert'],'history'=>$history,'run'=>(int)$valued['run_id']]);
                        self::query($db,"UPDATE rmd_evolution_restore SET before_json=JSON_SET(before_json,'$._market',CAST(? AS JSON))
                            WHERE cycle_id=? AND phase=? AND scope=? AND player_id=?",
                            [$backup,...$key,$item['scope'],(int)$item['player_id']]);
                        $outcome['after']['market_value']=(int)$valued['after']['market_value'];
                    }
                }
                $outcome['market_processed']=true;
                self::query($db,'UPDATE rmd_evolution_item SET outcome=? WHERE cycle_id=? AND phase=? AND scope=? AND player_id=?',
                    [self::encode($outcome),...$key,$item['scope'],(int)$item['player_id']]);
            });
        }
        self::query($db,'UPDATE rmd_evolution_schedule SET updated_at=?,failures=0 WHERE cycle_id=? AND phase=?',[time(),...$key]);
        if (count($items)<self::BATCH) TrainingCenterService::atomic($db,static function()use($db,$key) {
            self::query($db,"UPDATE rmd_evolution_event SET status='notify' WHERE cycle_id=? AND phase=?",$key);
            SeasonDevelopmentSchedule::stage($db,$key,'notify');
            SeasonDevelopmentSchedule::withdrawNotice($db,$key);
            SeasonMaintenanceService::reopen($db,...$key);
        });
    }

    private static function notify(DbConnection $db,array $event,array $key): void {
        $clubs=self::query($db,'SELECT DISTINCT I.club_id FROM rmd_evolution_item I LEFT JOIN rmd_evolution_notice N
            ON N.cycle_id=I.cycle_id AND N.phase=I.phase AND N.club_id=I.club_id
            WHERE I.cycle_id=? AND I.phase=? AND I.club_id>0 AND N.club_id IS NULL ORDER BY I.club_id LIMIT '.self::BATCH,$key);
        $deadline=microtime(true)+6;
        foreach ($clubs as $row) {
            if (microtime(true)>$deadline) return;
            $club=(int)$row['club_id'];
            TrainingCenterService::atomic($db,static function()use($db,$event,$key,$club) {
                $manager=self::query($db,'SELECT name,COALESCE(NULLIF(user_id_actual,0),user_id,0) manager FROM verein WHERE id=?',[$club])[0]??[];
                $user=(int)($manager['manager']??0);
                if ($user>0) {
                    $items=self::query($db,'SELECT player_name,outcome,squad FROM rmd_evolution_item
                        WHERE cycle_id=? AND phase=? AND club_id=? ORDER BY player_name,player_id',[...$key,$club]);
                    $summary=['pro'=>'Profis','reserve'=>'Reserve','youth'=>'Jugend'];
                    $counts=array_fill_keys(array_keys($summary),[1=>0,0=>0,-1=>0]);
                    $details=array_fill_keys(array_keys($summary),[]);
                    $attributeUpdates=0;
                    foreach ($items as $item) {
                        $outcome=json_decode($item['outcome'],true,512,JSON_THROW_ON_ERROR);
                        if (!empty($outcome['unavailable']) || !empty($outcome['duplicate'])) continue;
                        $before=(float)($outcome['before']['strength']??0);
                        $after=(float)($outcome['after']['strength']??$before);
                        $delta=PlayerRatingService::visibleChange($before,$after);
                        $counts[$item['squad']][$delta<=>0]++;
                        $attributeUpdates+=count($outcome['attributes']??[]);
                        $oldPotential=(float)($outcome['before']['potential']??0);
                        $newPotential=(float)($outcome['after']['potential']??$oldPotential);
                        if ($delta || !empty($outcome['attributes']) || $oldPotential!==$newPotential) {
                            $line=$item['player_name'].' · '.PlayerRatingService::format($before).' → '.PlayerRatingService::format($after)
                                .' ('.PlayerRatingService::formatChange($delta).')';
                            if ($oldPotential!==$newPotential) $line.=' · Potenzial '.PlayerRatingService::format($newPotential);
                            foreach (array_slice($outcome['attribute_changes']??[],0,3,true) as $column=>[$old,$new]) {
                                $line.=' · '.PlayerGlobalAttributeService::getAttributeLabelDe(substr($column,3)).' '.$old.' → '.$new;
                            }
                            if (!empty($outcome['limits']['breakthrough'])) $line.=' · Talentdurchbruch';
                            $details[$item['squad']][]=$line;
                        }
                    }
                    $title='Spielerentwicklung · '.self::PHASES[$event['phase']];
                    $clubName=$manager['name'];
                    $body=$title.' · '.$event['cycle_name'].' · '.$clubName;
                    foreach ($summary as $squad=>$label) {
                        $numbers=$counts[$squad];
                        $body.="\n\n$label · {$numbers[1]} verbessert, {$numbers[0]} gleich geblieben, {$numbers[-1]} gesunken.";
                        if ($details[$squad]) $body.="\n".implode("\n",$details[$squad]);
                    }
                    $body.="\nAttributänderungen im Kader: $attributeUpdates.";
                    MessagesDataService::createManagerInboxMessage($db,$user,$club,'Royal Matchday',$title,$body,['category'=>'system']);
                }
                self::query($db,'INSERT INTO rmd_evolution_notice(cycle_id,phase,club_id) VALUES (?,?,?)',[...$key,$club]);
            });
        }
        if (count($clubs)<self::BATCH) TrainingCenterService::atomic($db,static function()use($db,$key) {
            self::query($db,"UPDATE rmd_evolution_event SET status='done',completed_at=?,last_error=NULL
                WHERE cycle_id=? AND phase=?",[time(),...$key]);
            if ($key[1]==='winter') {
                ClubCenterSnapshot::record($db,(int)$key[0],'winter',RmdTestSeasonCenter::seasonTimestamp($db));
            }
            SeasonDevelopmentSchedule::stage($db,$key,'done');
        });
    }
}
