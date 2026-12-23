<?php
final class TrainingCenterService {
    private static $active;
    public const LOW_FRESHNESS = 35;

    public const SQUADS = ['pro'=>'Profis', 'reserve'=>'Reserve', 'youth'=>'Jugend'];
    public const MODES = ['manager'=>'Manager', 'assistant'=>'Co-Trainer', 'hybrid'=>'Hybrid'];
    public const PHILOSOPHIES = ['balanced'=>'Ausgewogen', 'gentle'=>'Schonend', 'tactics'=>'Taktikfokus', 'fitness'=>'Fitnessfokus', 'youth'=>'Nachwuchsfokus'];
    public const HOURS = [1=>8, 2=>14, 3=>19];
    public const INTENSITIES = [1=>'Sehr leicht', 2=>'Leicht', 3=>'Normal', 4=>'Intensiv', 5=>'Sehr intensiv'];
    // Label, category, freshness delta, fitness stimulus, load, maximum intensity.
    public const TYPES = [
        'free'=>['Frei','rest',0,0,0,1],
        'regeneration'=>['Regeneration','rest',2,0,0,1],
        'fitness'=>['Kondition','physical',-3,1,4,5],
        'endurance'=>['Ausdauer','physical',-3,1,4,5],
        'activation'=>['Aktivierung','physical',-1,0,1,2],
        'offense'=>['Offensivabläufe','tactical',-2,0,3,4],
        'defense'=>['Defensivorganisation','tactical',-2,0,3,4],
        'tactics'=>['Mannschaftstaktik','tactical',-1,0,2,3],
        'buildup'=>['Spielaufbau','tactical',-1,0,2,3],
        'pressing'=>['Pressing','tactical',-2,0,3,4],
        'counterpress'=>['Gegenpressing','tactical',-2,0,3,4],
        'possession'=>['Ballbesitz','tactical',-1,0,2,3],
        'transition'=>['Umschaltspiel','tactical',-2,0,3,4],
        'rotation'=>['Positionsrotation','tactical',-1,0,2,3],
        'roles'=>['Positionsrollen','tactical',-1,0,2,3],
        'goalkeeper'=>['Torwartrollen','tactical',-1,0,2,3],
        'teamchemistry'=>['Mannschaftsabstimmung','tactical',-1,0,1,2],
        'standards'=>['Standards','prep',-1,0,2,2],
        'prep_scout'=>['Gegneranalyse','prep',0,0,0,1],
        'prep_tbreef'=>['Taktische Besprechung','prep',0,0,0,1],
        'prep_plan'=>['Matchplan','prep',0,0,0,1],
        'prep_talk'=>['Mannschaftsansprache','prep',0,0,0,1],
        'prep_moti'=>['Motivation','prep',0,0,0,1],
        'prep_focus'=>['Konzentration','prep',0,0,0,1],
        'prep_warm'=>['Abschlusstraining','prep',-1,0,1,2],
        'prep_match'=>['Spielaktivierung','prep',-1,0,1,2],
        'prep_offhi'=>['Offensivtraining','prep',-2,0,3,3],
        'prep_offlo'=>['Offensive Abstimmung','prep',-1,0,1,2],
    ];

    public static function query(DbConnection $db, string $sql) {
        $result = $db->connection->query($sql);
        if ($result === false) throw new RuntimeException($db->connection->error);
        return $result;
    }

    public static function rows(DbConnection $db, string $sql): array {
        $result = self::query($db, $sql);
        $rows = $result->fetch_all(MYSQLI_ASSOC);
        $result->free();
        return $rows;
    }

    public static function quote(DbConnection $db, string $value): string {
        return "'" . $db->connection->real_escape_string($value) . "'";
    }

    public static function installed(DbConnection $db): bool {
        static $checked;
        $checked = $checked ?? new WeakMap();
        if (isset($checked[$db->connection])) return $checked[$db->connection];
        try {
            // Reading these fields also covers interrupted migration runs.
            self::rows($db,"SELECT I.player_scope,Y.standard_penalty FROM training_center_unit U
                JOIN training_center_setting S ON S.team_id=U.team_id
                JOIN training_center_load L ON L.team_id=U.team_id
                JOIN training_center_snapshot F ON F.team_id=U.team_id
                JOIN training_center_template T ON T.team_id=U.team_id
                JOIN player_individual_training I ON I.team_id=U.team_id
                JOIN youthplayer Y ON Y.team_id=U.team_id LIMIT 0");
            return $checked[$db->connection] = true;
        } catch (mysqli_sql_exception|RuntimeException $error) {
            if (in_array($db->connection->errno ?: $error->getCode(),[1054,1146],true)) return false;
            throw $error;
        }
    }

    public static function teams(WebSoccer $env, DbConnection $db): array {
        $club = (int) $env->getUser()->getClubId($env, $db);
        if (!$club) return [];
        $links = ReserveTeamsDataService::getLinkedClubsByClubId($db, $club);
        $reserve = (int) ($links['reserve_club_id'] ?? 0);
        return ['pro'=>$club, 'reserve'=>$reserve, 'youth'=>(int)getConfig('youth_enabled',1)===1?$club:0];
    }

    public static function monday(int $timestamp, int $offset=0): DateTimeImmutable {
        return (new DateTimeImmutable(date('Y-m-d', $timestamp)))->modify('monday this week')->modify($offset . ' weeks');
    }

    public static function due(string $day, int $slot): int {
        return (new DateTimeImmutable($day))->setTime(self::HOURS[$slot],0)->getTimestamp();
    }

    public static function settings(DbConnection $db, int $team, string $squad, bool $lock=false): array {
        $scope = self::quote($db,$squad);
        return self::rows($db, "SELECT * FROM training_center_setting WHERE team_id=$team AND squad=$scope".($lock?' FOR UPDATE':''))[0]
            ?? ['team_id'=>$team,'squad'=>$squad,'mode'=>'manager','philosophy'=>'balanced','prepare'=>1,'protect'=>1,'planned_at'=>0];
    }

    public static function ensureSettings(DbConnection $db, int $team, string $squad): void {
        $scope = self::quote($db,$squad);
        self::query($db,"INSERT IGNORE INTO training_center_setting(team_id,squad) VALUES($team,$scope)");
    }

    public static function calendar(DbConnection $db, int $team, string $squad, int $from, int $to): array {
        if ($squad === 'youth') {
            $source = "youthmatch M JOIN verein H ON H.id=M.home_team_id JOIN verein G ON G.id=M.guest_team_id";
            $date = 'M.matchdate';
            $status = "M.simulated='1'";
            $label = "'Jugend'";
            $type = "'Jugend'";
            $round = "''";
            $logo = "''";
            $home = 'M.home_team_id';
            $minutes = '0';
        } else {
            $source = "spiel M JOIN verein H ON H.id=M.home_verein JOIN verein G ON G.id=M.gast_verein";
            $date = 'M.datum';
            $status = "M.berechnet='1'";
            $label = "CASE WHEN M.spieltyp='Freundschaft' THEN 'Freundschaftsspiel' ELSE COALESCE(NULLIF(M.pokalname,''),NULLIF(L.name,''),M.spieltyp) END";
            $source .= ' LEFT JOIN liga L ON L.id=M.liga_id';
            $type = 'M.spieltyp';
            $round = "COALESCE(NULLIF(M.pokalrunde,''),CONCAT(M.spieltag,'. Spieltag'))";
            $source .= ' LEFT JOIN cup C ON C.name=M.pokalname';
            $logo = "CASE WHEN M.spieltyp='Pokalspiel' THEN C.logo ELSE L.logo END";
            $home = 'M.home_verein';
            $minutes = 'COALESCE(M.minutes,0)';
        }
        return self::rows($db,"SELECT M.id,$date kickoff,($status) played,$minutes minutes,$label competition,$type type,$round round_label,$logo competition_logo,$home home_id,
            H.name home_name,H.bild home_logo,G.name away_name,G.bild away_logo
            FROM $source WHERE (H.id=$team OR G.id=$team) AND $date >= $from AND $date < $to ORDER BY $date,M.id");
    }

    /** Use the same slot restrictions in planning, execution and the editor. */
    public static function slotRules(array $matches, int $due, int $now, bool $executing=false, int $targetId=0): array {
        $day=date('Y-m-d',$due);
        $sameDay=false;
        $inProgress=false;
        $after=false;
        $next=null;
        foreach ($matches as $match) {
            $kickoff=(int)$match['kickoff'];
            $same=date('Y-m-d',$kickoff)===$day;
            $sameDay=$sameDay||$same;
            if ($same && $kickoff<=$due) {
                $clear=$executing ? (bool)$match['played'] : ((bool)$match['played'] || $due >= $kickoff+7200);
                $inProgress=$inProgress||!$clear;
                $after=$after||$clear;
            }
            if (!$next && !$match['played'] && !$match['minutes'] && $kickoff>max($due,$now) && $kickoff<=$due+7*86400
                && (!$targetId || (int)$match['id']===$targetId)) $next=$match;
        }
        return ['matchday'=>$sameDay,'blocked'=>$inProgress,'after'=>$after,'next'=>$next,
            'gap'=>$next ? max(0,(int)$next['kickoff']-max($due,$now)) : null];
    }

    public static function permitted(string $kind, array $rules): bool {
        if ($kind==='free') return true;
        $type=self::TYPES[$kind];
        if ($type[1]==='prep') {
            return $rules['next'] && $rules['gap']>=7200 && !$rules['blocked'] && (!$rules['matchday'] || $type[4]<=1);
        }
        return !$rules['matchday'] || ($kind==='regeneration' && $rules['after'] && !$rules['blocked']
            && ($rules['gap']===null || $rules['gap']>=7200));
    }

    public static function cap(string $squad, string $kind, array $rules): int {
        return min(self::TYPES[$kind][5],$squad==='youth' || ($rules['gap']!==null && $rules['gap']<86400) ? 2 : 5);
    }

    public static function roster(DbConnection $db, int $team, string $squad, int $when, bool $lock=false): array {
        $youth = $squad === 'youth';
        $base = $youth
            ? "SELECT id,CONCAT_WS(' ',firstname,lastname) name,age,position_main position,NULL picture,nation,50 w_zufriedenheit,0 note_last,'u19' team_type,standard_corner,standard_freekick,standard_penalty,w_frische freshness,w_kondition fitness,verletzt injured FROM youthplayer WHERE team_id=$team"
            : "SELECT id,COALESCE(NULLIF(kunstname,''),CONCAT_WS(' ',vorname,nachname)) name,age,position_main position,picture,nation,w_zufriedenheit,note_last,team_type,standard_corner,standard_freekick,standard_penalty,w_frische freshness,w_kondition fitness,verletzt injured FROM spieler WHERE verein_id=$team AND status=1";
        $people = self::rows($db,$base.' ORDER BY id'.($lock?' FOR UPDATE':''));
        if (!$people) return [];
        $ids = implode(',',array_map('intval',array_column($people,'id')));
        $since = $when - 7*86400;
        $played = $youth
            ? "SELECT P.player_id id,SUM(P.minutes_played) minutes FROM youthmatch_player P JOIN youthmatch M ON M.id=P.match_id WHERE P.team_id=$team AND P.player_id IN ($ids) AND M.simulated=1 AND M.matchdate BETWEEN $since AND $when GROUP BY P.player_id"
            : "SELECT P.spieler_id id,SUM(P.minuten_gespielt) minutes FROM spiel_berechnung P JOIN spiel M ON M.id=P.spiel_id WHERE P.team_id=$team AND P.spieler_id IN ($ids) AND M.berechnet=1 AND M.datum BETWEEN $since AND $when GROUP BY P.spieler_id";
        $minutes = array_column(self::rows($db,$played),'minutes','id');
        $scope = self::quote($db,$squad);
        $from = self::quote($db,date('Y-m-d',$when-6*86400));
        $today = self::quote($db,date('Y-m-d',$when));
        $load = array_column(self::rows($db,"SELECT player_id,SUM(load_points) points,SUM(IF(slot IN (0,4),load_points,0)) individual_points FROM training_center_load
            WHERE team_id=$team AND squad=$scope AND training_date BETWEEN $from AND $today GROUP BY player_id"),null,'player_id');
        $personScope=$youth?'youth':'senior';
        $individual = array_column(self::rows($db,"SELECT id,player_id,training_type,intensity,date_start,date_end,days_processed,days_total,progress_total
            FROM player_individual_training WHERE team_id=$team AND player_scope='$personScope' AND status='active' AND player_id IN ($ids)"),null,'player_id');
        $personal=TrainingPhysicalService::active($db,$team,$squad,$when);
        foreach ($people as &$player) {
            $id = $player['id'];
            $player['minutes'] = (int) ($minutes[$id] ?? 0);
            $player['load'] = (int) ($load[$id]['points'] ?? 0);
            $player['individual_load']=(int)($load[$id]['individual_points']??0);
            $player['individual'] = $individual[$id] ?? null;
            $player['personal']=$personal[$id]??null;
            $score = $player['load'] + 8*$player['minutes']/90 + max(0,85-(int)$player['freshness'])*0.7
                + max(0,65-(int)$player['fitness'])*0.25 + (int) ($player['individual'] !== null)*4;
            $player['risk'] = $player['injured'] ? 4 : min(4,(int)floor($score/14));
        }
        unset($player);
        return $people;
    }

    public static function camp(DbConnection $db, int $team, int $when, int $until): ?array {
        return self::rows($db,"SELECT C.name,B.datum_start,B.datum_ende FROM trainingslager_belegung B
            JOIN trainingslager C ON C.id=B.lager_id WHERE B.verein_id=$team AND B.datum_start<$until AND B.datum_ende>=$when
            ORDER BY B.datum_start LIMIT 1")[0] ?? null;
    }

    public static function tactics(WebSoccer $env, DbConnection $db, int $team, string $squad, ?array $match): array {
        $youth = $squad==='youth';
        $formation = [];
        if ($match) {
            $home = (int)$match['home_id']===$team;
            $side = $home ? 'home' : ($youth ? 'guest' : 'gast');
            $matchId = (int)$match['id'];
            $table = $youth ? 'youthmatch' : 'spiel';
            $formation = self::rows($db,"SELECT {$side}_tactics_v2 tactics_v2,{$side}_setup setup FROM $table WHERE id=$matchId")[0] ?? [];
        }
        if (empty($formation['tactics_v2'])) {
            $prefix = self::quote($db,$youth ? FormationDataService::AUTOSAVE_SNAPSHOT_TEMPLATE.'_y%' : FormationDataService::AUTOSAVE_SNAPSHOT_TEMPLATE_PREFIX);
            $matchClause = $match && !$youth ? "match_id=$matchId OR " : '';
            $adultHistory = $youth ? '' : ' OR match_id IS NOT NULL';
            $formation = self::rows($db,"SELECT tactics_v2,setup FROM aufstellung WHERE verein_id=$team
                AND ($matchClause (match_id IS NULL AND templatename LIKE $prefix".($youth ? '' : " AND templatename NOT LIKE '__autosave_last_form_y%'").")$adultHistory)
                ORDER BY ".($matchClause ? "match_id=$matchId DESC," : '')." match_id IS NULL DESC,datum DESC,id DESC LIMIT 1")[0] ?? [];
        }
        try {
            $document = TacticsV2Catalog::normalize($formation['tactics_v2'] ?? null);
        } catch (ApplicationValidationException $e) {
            $document = null;
        }
        return ['setup'=>$formation['setup'] ?? '', 'document'=>!empty($document['enabled']) ? $document : null];
    }

    public static function units(DbConnection $db, int $team, string $squad, string $from, string $until): array {
        $scope = self::quote($db,$squad);
        $from = self::quote($db,$from);
        $until = self::quote($db,$until);
        return self::rows($db,"SELECT * FROM training_center_unit WHERE team_id=$team AND squad=$scope
            AND training_date >= $from AND training_date < $until ORDER BY training_date,slot");
    }

    public static function saveSlot(DbConnection $db, int $team, string $squad, string $day, int $slot, string $kind, int $intensity, bool $locked, string $source, int $matchId=0, bool $onlyFree=false, bool $replaceManual=false, bool $protectManual=false): void {
        $due = self::due($day,$slot);
        $scope = self::quote($db,$squad);
        $date = self::quote($db,$day);
        $kind = self::quote($db,$kind);
        $lock = (int)$locked;
        $origin = self::quote($db,$source);
        $safe = "(state='archived' OR (state='planned' AND due_at>".(int)getNowAsTimestamp()."))";
        if ($source === 'auto') {
            $safe .= " AND (state='archived' OR (locked=0 AND ".($onlyFree?"kind='free'":($replaceManual?'1=1':"(source='auto' OR kind='free')"))."))";
        }
        if ($protectManual) $safe .= " AND source<>'manual'";
        self::query($db,"INSERT IGNORE INTO training_center_unit(team_id,squad,training_date,slot,due_at,kind,intensity,source,locked,match_id)
            VALUES($team,$scope,$date,$slot,$due,$kind,$intensity,$origin,$lock,$matchId)");
        self::query($db,"UPDATE training_center_unit SET kind=$kind,intensity=$intensity,source=$origin,locked=$lock,match_id=$matchId,
            state='planned',due_at=$due,executed_at=0,effect=NULL,tactics=NULL
            WHERE team_id=$team AND squad=$scope AND training_date=$date AND slot=$slot AND $safe");

    }

    public static function assistant(WebSoccer $env, DbConnection $db, int $team, string $squad, DateTimeImmutable $week, array $settings, bool $onlyFree=false, bool $preview=false, bool $protectManual=false, ?array $allowedKinds=null): array {
        $now = (int)getNowAsTimestamp();
        $start = $week->getTimestamp();
        $end = $week->modify('+7 days')->getTimestamp();
        $matches = self::calendar($db,$team,$squad,$start-2*86400,$end+2*86400);
        $players = self::roster($db,$team,$squad,$now);
        $staff = self::staff($db,$team,$squad);
        $quality = max(0,(int)(self::responsibleStaff($staff,$squad)['tactics'] ?? 0));
        $future = array_values(array_filter($matches,static fn($m)=>!$m['played'] && $m['kickoff']>$now));
        $tactics = self::tactics($env,$db,$team,$squad,$future[0]??null);
        $press = $tactics['document']['team']['press_intensity'] ?? '';
        $focus = in_array($press,['high','very_high'],true) ? 'pressing' : 'buildup';
        if (!empty($tactics['document']['slots']) && $quality>=65) $focus = 'roles';
        $congested = count(array_filter($matches,static fn($m)=>$m['kickoff']>=$start && $m['kickoff']<$end))>=2;
        $atRisk = count(array_filter($players,static fn($p)=>$p['risk']>=2));
        $protect = (bool)$settings['protect'];
        $gentle = $settings['philosophy']==='gentle' || $congested || ($protect && $atRisk>count($players)/5);
        $plan = [];
        $bySlot=[];
        $coverage=[];
        foreach (self::units($db,$team,$squad,$week->format('Y-m-d'),$week->modify('+9 days')->format('Y-m-d')) as $stored) {
            $bySlot[$stored['training_date']][$stored['slot']]=$stored;
            if (in_array($stored['state'],['planned','done'],true) && (int)$stored['match_id']>0) {
                $coverage[$stored['match_id']][$stored['kind']]=true;
            }
        }
        for ($i=0;$i<7;$i++) {
            $day = $week->modify("+$i days")->format('Y-m-d');
            $first = self::due($day,1);
            $previous = array_filter($matches,static fn($m)=>$m['kickoff']<$first && $m['kickoff']>=$first-30*3600);
            $same = array_filter($matches,static fn($m)=>date('Y-m-d',(int)$m['kickoff'])===$day);
            $next = array_values(array_filter($future,static fn($m)=>$m['kickoff']>$first && $m['kickoff']<=$first+38*3600));
            $camp = $squad==='youth' ? null : self::camp($db,$team,$first,$first+86400);
            $units = $same || $camp ? ['free','free','free'] : ($previous || $gentle ? ['regeneration','free','free']
                : [($i%2===0 || $settings['philosophy']==='fitness')?'fitness':$focus,$i%3===0?'tactics':'free','free']);
            if (!$same && !$camp && $next) {
                $units = $settings['prepare'] ? ['regeneration',!empty($tactics['document']['plans'])?'prep_plan':'prep_tbreef','prep_focus'] : ['regeneration','free','free'];
            } elseif (!$same && !$camp && !$gentle && $settings['philosophy']==='tactics') {
                $units[0] = $focus;
            } elseif (!$same && !$camp && !$gentle && $settings['philosophy']==='youth') {
                $units[0] = 'roles';
            }
            foreach ($units as $index=>$kind) {
                $slot = $index+1;
                $due = self::due($day,$slot);
                if ($due<=$now) continue;
                $existing=$bySlot[$day][$slot]??null;
                if ($existing && $existing['state']==='planned') {
                    $manual=$existing['source']==='manual' && ($settings['mode']!=='assistant' || (self::TYPES[$existing['kind']][1]??'')==='prep');
                    if (($protectManual && $existing['source']==='manual') || $existing['locked'] || ($existing['kind']!=='free' && ($onlyFree || $manual))) continue;
                }
                $rules=self::slotRules($matches,$due,$now);
                if ($same && !$camp) {
                    $kind=$settings['prepare'] && self::permitted('prep_tbreef',$rules) && $rules['next']
                        && date('Y-m-d',(int)$rules['next']['kickoff'])===$day ? ['prep_scout','prep_tbreef','prep_warm'][$index]
                        : (self::permitted('regeneration',$rules)?'regeneration':'free');
                }
                if (!$camp && $settings['prepare'] && $kind!=='regeneration'
                    && (self::TYPES[$kind][1]==='prep' || $kind==='free')) {
                    foreach ($next as $candidate) {
                        $candidateRules=self::slotRules($matches,$due,$now,false,(int)$candidate['id']);
                        if (!$candidateRules['next'] || !self::permitted('prep_scout',$candidateRules)) continue;
                        $covered=$coverage[$candidate['id']]??[];
                        if ($existing && $existing['state']==='planned' && $existing['source']==='auto'
                            && (int)$existing['match_id']===(int)$candidate['id'] && self::permitted($existing['kind'],$candidateRules)) {
                            $kind=$existing['kind'];
                            $rules=$candidateRules;
                            break;
                        }
                        $options=array_unique(array_merge(self::TYPES[$kind][1]==='prep'?[$kind]:[],['prep_scout','prep_tbreef','prep_focus']));
                        foreach ($options as $option) {
                            if (isset($covered[$option]) || !self::permitted($option,$candidateRules)) continue;
                            $kind=$option;
                            $rules=$candidateRules;
                            break 2;
                        }
                        $kind='free';
                    }
                }
                if (!self::permitted($kind,$rules)) $kind='free';
                $intensity=min(3,self::cap($squad,$kind,$rules));
                $matchId=self::TYPES[$kind][1]==='prep'?(int)$rules['next']['id']:0;
                if ($matchId) $coverage[$matchId][$kind]=true;
                if ($allowedKinds!==null && !in_array($kind,$allowedKinds,true)) continue;
                $plan[] = ['day'=>$day,'slot'=>$slot,'kind'=>$kind,'intensity'=>$intensity,'match_id'=>$matchId];
                if (!$preview) self::saveSlot($db,$team,$squad,$day,$slot,$kind,$intensity,false,'auto',$matchId,$onlyFree,$settings['mode']==='assistant',$protectManual);
            }
        }
        return $plan;
    }

    public static function staff(DbConnection $db, int $team, string $squad, int $parent=0): array {
        if (!$parent && $squad==='reserve') {
            $parent=(int)(self::rows($db,"SELECT parent_club_id FROM verein WHERE id=$team")[0]['parent_club_id']??0);
        }
        $parent = $parent ?: $team;
        $positions = match($squad) {
            'youth'=>"'youth_trainer','youth_director','fitness_trainer','team_doctor'",
            'reserve'=>"'reserve_trainer','fitness_trainer','team_doctor'",
            default=>"'co_trainer','fitness_trainer','goalkeeper_trainer','tactical_analyst','physiotherapist','team_doctor'",
        };
        $rows = self::rows($db,"SELECT * FROM staff_member WHERE team_id IN ($team,$parent) AND status='active'
            AND position IN ($positions) ORDER BY FIELD(position,'co_trainer','reserve_trainer','youth_trainer','youth_director')=0,team_id=$team DESC,id");
        foreach ($rows as &$member) $member['label']=StaffsDataService::getPositionLabelDe($member['position']);
        return $rows;
    }

    public static function responsibleStaff(array $staff,string $squad): ?array {
        $role=['pro'=>'co_trainer','reserve'=>'reserve_trainer','youth'=>'youth_trainer'][$squad];
        foreach ($staff as $member) {
            if ($member['position']===$role) return $member;
        }
        return null;
    }

    public static function run(WebSoccer $env, DbConnection $db): void {
        if (!self::installed($db)) return;
        if (class_exists('YouthPlayersDataService')) YouthPlayersDataService::synchronizeBirthdayAges($db);
        $now = (int)getNowAsTimestamp();
        TrainingPhysicalService::run($db,$now);
        PlayerDevelopmentPipelineService::runAging($db,$now);
        IndividualTrainingService::processDailyProgress($env,$db);
        $cutoff = $now-3600;
        foreach (self::rows($db,"SELECT * FROM training_center_setting WHERE mode='assistant' AND planned_at<=$cutoff ORDER BY planned_at LIMIT 80") as $setting) {
            $team = (int)$setting['team_id'];
            $squad = $setting['squad'];
            self::atomic($db,static function() use($env,$db,$team,$squad,$now) {
                $setting = self::settings($db,$team,$squad,true);
                if ($setting['mode']!=='assistant') return;
                self::assistant($env,$db,$team,$squad,self::monday($now),$setting);
                self::assistant($env,$db,$team,$squad,self::monday($now,1),$setting);
                $scope = self::quote($db,$squad);
                self::query($db,"UPDATE training_center_setting SET planned_at=$now WHERE team_id=$team AND squad=$scope");
            });
        }
        foreach (self::rows($db,"SELECT team_id,squad,training_date,slot FROM training_center_unit
            WHERE state='planned' AND due_at<=$now ORDER BY due_at,team_id,slot LIMIT 250") as $unit) {
            self::atomic($db,static function() use($env,$db,$unit,$now) { self::execute($env,$db,$unit,$now); });
        }
    }

    public static function inTransaction(DbConnection $db): bool {
        return self::$active !== null && isset(self::$active[$db->connection]);
    }

    public static function atomic(DbConnection $db, callable $work) {
        $connection = $db->connection;
        if (self::inTransaction($db)) {
            $savepoint='rmd_nested_'.bin2hex(random_bytes(6));
            $connection->query('SAVEPOINT '.$savepoint);
            try {
                $result=$work();
                $connection->query('RELEASE SAVEPOINT '.$savepoint);
                return $result;
            } catch (Throwable $error) {
                $connection->query('ROLLBACK TO SAVEPOINT '.$savepoint);
                $connection->query('RELEASE SAVEPOINT '.$savepoint);
                throw $error;
            }
        }
        if (!$connection->begin_transaction()) throw new RuntimeException($connection->error);
        self::$active = self::$active ?? new WeakMap();
        self::$active[$connection] = true;
        try {
            $result = $work();
            if (!$connection->commit()) throw new RuntimeException($connection->error);
            return $result;
        } catch (Throwable $e) {
            $connection->rollback();
            throw $e;
        } finally {
            unset(self::$active[$connection]);
        }
    }

    private static function execute(WebSoccer $env, DbConnection $db, array $key, int $now): void {
        $team = (int)$key['team_id'];
        $squad = $key['squad'];
        $scope = self::quote($db,$squad);
        $date = self::quote($db,$key['training_date']);
        $slot = (int)$key['slot'];
        $where = "team_id=$team AND squad=$scope AND training_date=$date AND slot=$slot";
        $unit = self::rows($db,"SELECT * FROM training_center_unit WHERE $where FOR UPDATE")[0] ?? null;
        if (!$unit || $unit['state']!=='planned' || $unit['due_at']>$now) return;
        $kind = $unit['kind'];
        $definition = self::TYPES[$kind];
        $due = (int)$unit['due_at'];
        $dayStart = (new DateTimeImmutable($key['training_date']))->getTimestamp();
        $matches = self::calendar($db,$team,$squad,$dayStart-2*3600,$dayStart+8*86400);
        $matchId=(int)$unit['match_id'];
        $rules=self::slotRules($matches,$due,$now,true,$definition[1]==='prep'?$matchId:0);
        $camp=$squad==='youth'?null:self::camp($db,$team,$due,$due+1);
        $target=$rules['next'];
        if ($definition[1]==='prep' && !$matchId) $target=null;
        // A processing delay must not turn recovery into training during a match.
        if ($kind==='regeneration' && !$camp && $rules['blocked'] && $now<$due+2*3600) return;
        $skip=$now-$due>24*3600?'Zeitfenster abgelaufen':'';
        if ($kind!=='free' && $camp) $skip='Trainingslager';
        if (!self::permitted($kind,$rules)) $skip='Zeitfenster am Spieltag oder Zielspiel nicht verfügbar';
        if ($definition[1]==='prep' && (!$target || (int)$target['id']!==$matchId)) $skip='Zielspiel verschoben oder nicht mehr verfügbar';
        if ($skip!=='') {
            $effect = self::quote($db,json_encode(['reason'=>$skip],JSON_THROW_ON_ERROR));
            self::query($db,"UPDATE training_center_unit SET state='skipped',executed_at=$now,effect=$effect WHERE $where");
            return;
        }
        $players = self::roster($db,$team,$squad,$now,true);
        $table = $squad==='youth'?'youthplayer':'spieler';
        $intensity = (int)$unit['intensity'];
        if ($target && $target['kickoff']-$due<24*3600) $intensity=min(2,$intensity);
        $campusTraining = CampusCenterService::ready($db) && $squad !== 'youth'
            ? CampusCenterEffects::bonus($db,(int)$team,'effect_training') : 0;
        $extended=CampusFacilityOperations::ready($db);
        $fitnessBonus=$recoveryBonus=$weatherProtection=0.0;
        $badPitch=false;
        if ($extended) {
            $campus=CampusCenterEffects::operatingCards($db,(int)$team);
            $links=CampusFacilityOperations::synergies($db);
            $campusTraining=100*min(0.05,CampusFacilityOperations::effect($campus,'training',$links));
            $fitnessBonus=min(0.08,CampusFacilityOperations::effect($campus,'fitness',$links));
            $recoveryBonus=min(0.15,CampusFacilityOperations::effect($campus,'recovery',$links));
            $weatherProtection=min(0.25,CampusFacilityOperations::effect($campus,'weather',$links));
            $pitch=self::rows($db,"SELECT S.level_pitch,S.maintenance_pitch FROM verein V JOIN stadion S ON S.id=V.stadion_id WHERE V.id=$team")[0] ?? [];
            $badPitch=$pitch && (int)$pitch['level_pitch']<=2 && (int)$pitch['maintenance_pitch']<=2;
        }
        $participated = $freshness = $fitness = $injuries = 0;
        $loads = [];
        foreach ($players as &$player) {
            if ($kind==='free' || $player['injured'] || $player['freshness']===null || $player['fitness']===null || ($kind==='goalkeeper' && $player['position']!=='T')) continue;
            if ($player['personal'] && ($player['personal']['kind']==='leave' || $definition[4]>1
                || ($kind==='regeneration' && !($rules['matchday'] && $player['personal']['kind']==='recovery')))) continue;
            if ($definition[4]>1 && ($player['risk']>=4 || ($player['individual'] && $player['individual']['intensity']==='hard'))) continue;
            $level = min($intensity,$player['risk']>=2?2:5);
            $beforeFresh = (int)$player['freshness'];
            $beforeFit = (int)$player['fitness'];
            if ($beforeFresh<self::LOW_FRESHNESS && $definition[2]<0) continue;
            $freshDelta = $definition[2]<0 ? -(int)ceil(-$definition[2]*$level/3) : $definition[2];
            if ($kind==='regeneration' && $beforeFresh<self::LOW_FRESHNESS) $freshDelta=max(4,$freshDelta);
            $id = (int)$player['id'];
            $fitDelta=$definition[3] && $level>=2 && $slot===1 && $beforeFresh>=65 && $beforeFit<98 ? 1 : 0;
            if ($extended) {
                $sample=(crc32("$team:$id:$date:$slot") % 10000)/10000;
                if ($kind==='regeneration') $freshDelta+=(int)floor(max(0,$freshDelta)*$recoveryBonus+$sample);
                elseif ($freshDelta<0) $freshDelta+=(int)floor(-$freshDelta*$campusTraining/100+$sample);
                $fitDelta+=(int)floor($fitDelta*$fitnessBonus+$sample);
            } elseif ($kind==='regeneration' && $campusTraining>=2) {
                $freshDelta+=min(2,intdiv((int)$campusTraining,2));
            } elseif ($freshDelta<0 && $campusTraining>=3) {
                $freshDelta=min(0,$freshDelta+1);
            }
            $newFresh=max(1,min(100,$beforeFresh+$freshDelta));
            $newFit=min(100,$beforeFit+$fitDelta);
            self::query($db,"UPDATE $table SET w_frische=$newFresh,w_kondition=$newFit WHERE id=$id");
            $freshness += $newFresh-$beforeFresh;
            $fitness += $newFit-$beforeFit;
            $player['freshness']=$newFresh;
            $player['fitness']=$newFit;
            $participated++;
            $points = (int)ceil($definition[4]*$level/2);
            $loads[] = "($team,$scope,$id,$date,$slot,$points)";
            if ($squad!=='youth' && $points>=3 && $newFresh<82) {
                $player['strength_freshness']=$newFresh;
                $player['matches_injured']=0;
                $injuries += (int)(bool)InjuriesDataService::maybeCreateTrainingInjury($env,$db,$player,$team,min(100,20+$points*5+$player['risk']*7+($badPitch && $points>=5 ? (int)round(8*(1-$weatherProtection)) : 0)));
            }
        }
        unset($player);
        if ($loads) self::query($db,"INSERT INTO training_center_load VALUES ".implode(',',$loads));
        $tactics = $participated && in_array($definition[1],['tactical','prep'],true)
            ? self::quote($db,json_encode(self::tactics($env,$db,$team,$squad,$target),JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE)) : 'NULL';
        $fitAvg = self::average($players,'fitness') ?? 'NULL';
        $freshAvg = self::average($players,'freshness') ?? 'NULL';
        if ($players && $participated) self::query($db,"INSERT INTO training_center_snapshot VALUES($team,$scope,$date,$freshAvg,$fitAvg)
            ON DUPLICATE KEY UPDATE freshness=$freshAvg,fitness=$fitAvg");
        if ($definition[1]==='prep' && !$participated) {
            $effect=self::quote($db,json_encode(['reason'=>'Keine verfügbaren Trainingsteilnehmer'],JSON_THROW_ON_ERROR));
            self::query($db,"UPDATE training_center_unit SET state='skipped',executed_at=$now,effect=$effect WHERE $where");
            return;
        }
        $matchId = $definition[1]==='prep' ? (int)$target['id'] : 0;
        $data = ['players'=>$participated,'freshness'=>$freshness,'fitness'=>$fitness,'injuries'=>$injuries];
        $effect = self::quote($db,json_encode($data,JSON_THROW_ON_ERROR));
        self::query($db,"UPDATE training_center_unit SET state='done',executed_at=$now,match_id=$matchId,effect=$effect,tactics=$tactics WHERE $where");
        if ($participated && MailboxOperations::ready($db)) {
            $owner = (int)(self::rows($db,"SELECT user_id FROM verein WHERE id=$team AND status=1")[0]['user_id'] ?? 0);
            $caption = (string)$definition[0];
            $text = $key['training_date'].' · Einheit '.$slot.' · '.$caption.': '.$participated.' Teilnehmer, '
                .sprintf('%+d',$freshness).' Frische- und '.sprintf('%+d',$fitness).' Konditionspunkte insgesamt.';
            MessagesDataService::createManagerInboxMessage($db,$owner,$team,'Trainingsleitung','Mannschaftstraining',$text,[
                'category'=>'training','preference'=>'training','facts'=>[
                    ['label'=>'Letzte Einheit','value'=>$caption],['label'=>'Teilnehmer','value'=>(string)$participated],
                    ['label'=>'Verletzungen in der letzten Einheit','value'=>(string)$injuries],
                ],'actions'=>[['label'=>'Trainingsplanung öffnen','page'=>'training','variant'=>'primary']],
            ],'training-center-'.$squad);
        }
    }

    public static function average(array $players, string $metric): ?float {
        $values=array_filter(array_column($players,$metric),static fn($value)=>$value!==null);
        return $values ? round(array_sum($values)/count($values),2) : null;
    }

    public static function familiarity(array $now, array $completed): array {
        $current = $now['document'] ?? null;
        if (!$current) return ['team'=>null,'roles'=>null,'patterns'=>null];
        $team = $roles = $patterns = 0.0;
        foreach ($completed as $unit) {
            $previous = json_decode($unit['tactics'] ?? '',true);
            $then = $previous['document'] ?? null;
            if (!$then) continue;
            $same = count(array_intersect_assoc($current['team'],$then['team']));
            $relevance = $same/max(1,count($current['team']));
            $team += 6*$relevance*($now['setup']===$previous['setup']?1:0.8);
            $patterns += 8*$relevance;
            foreach ($current['slots'] as $slot=>$role) {
                $past = $then['slots'][$slot]??null;
                if ($past && $role['player_id'] && $past['player_id']===$role['player_id'] && $past['role']===$role['role']) {
                    $roles += 8/max(1,count($current['slots']));
                }
            }
        }
        return ['team'=>(int)min(100,round($team)), 'roles'=>(int)min(100,round($roles)), 'patterns'=>(int)min(100,round($patterns))];
    }

    public static function applyToMatch(DbConnection $db, int $matchId, int $kickoff, bool $youth, SimulationTeam ...$teams): void {
        if ($kickoff<1 || !self::installed($db)) return;
        foreach ($teams as $team) {
            $id=(int)$team->id;
            $scopes=$youth?"'youth'":"'pro','reserve'";
            $since=$kickoff-28*86400;
            $ready=self::rows($db,"SELECT kind,tactics,match_id FROM training_center_unit WHERE team_id=$id AND squad IN ($scopes)
                AND state='done' AND executed_at >= $since AND executed_at < $kickoff AND (match_id=$matchId OR match_id=0) AND tactics IS NOT NULL ORDER BY executed_at DESC,training_date DESC,slot DESC");
            $current=['setup'=>$team->setup,'document'=>TacticsV2Service::document($team)];
            $distinct=[];
            $relevant=[];
            foreach ($ready as $unit) {
                if ((int)$unit['match_id']===$matchId) {
                    if (isset($distinct[$unit['kind']])) continue;
                    $distinct[$unit['kind']]=true;
                }
                $relevant[]=$unit;
            }
            $training=self::familiarity($current,$relevant);
            $team->trainingTacticalFamiliarity=(0.50*(float)($training['team']??0)+0.3*(float)($training['patterns']??0)+0.2*(float)($training['roles']??0))/100;
            $prep=array_keys($distinct);
            $team->trainingMatchConfidence=min(4,count(array_intersect($prep,['prep_talk','prep_moti','prep_focus','prep_match'])));
            $recent=$kickoff-7*86400;
            $day=self::quote($db,date('Y-m-d',$recent));
            $until=self::quote($db,date('Y-m-d',$kickoff));
            $loads=self::rows($db,"SELECT AVG(points) average FROM (SELECT SUM(load_points) points FROM training_center_load
                WHERE team_id=$id AND squad IN ($scopes) AND training_date BETWEEN $day AND $until GROUP BY player_id) AS player_load");
            $team->trainingInjuryRiskPct=min(3.0,max(0.0,((float)($loads[0]['average']??0)-24)*0.12));
            $team->trainingStandardsBoostPct=min(5.0,4.0*(int)in_array('standards',$prep,true)+1.0*(int)in_array('prep_plan',$prep,true));
            $team->trainingTacticalFamiliarity=min(1.0,$team->trainingTacticalFamiliarity+min(0.18,0.03*count($prep)));
        }
    }

    public static function dashboardPlan(DbConnection $db, int $team, int $start): array {
        if (!self::installed($db)) return [];
        return array_filter(self::units($db,$team,'pro',date('Y-m-d',$start),date('Y-m-d',$start+8*86400)),
            static fn($unit)=>$unit['state']==='planned' || $unit['state']==='done');
    }
}
