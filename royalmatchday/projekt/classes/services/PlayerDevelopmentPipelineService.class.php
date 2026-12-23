<?php

/**
 * Persistent entry point for match, aging, market valuation and assessment events.
 * Each player update and audit record share one transaction.
 */
class PlayerDevelopmentPipelineService {
	const TABLE_RUN = 'core_player_development_run';
	const STATUS_PROCESSING = WorkflowStatus::PROCESSING;
	const STATUS_COMPLETED = WorkflowStatus::COMPLETED;
	const STATUS_FAILED = WorkflowStatus::FAILED;
	private static $schemaEnsured = false;
	private static $lastReserveUnavailable = false;

	public static function installSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (self::$schemaEnsured) {
			return;
		}
		$sql = "CREATE TABLE IF NOT EXISTS `" . self::TABLE_RUN . "` (
			`id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			`idempotency_key` varchar(190) NOT NULL,
			`player_type` varchar(16) NOT NULL DEFAULT 'senior',
			`player_id` int(10) unsigned NOT NULL DEFAULT 0,
			`evaluation_type` varchar(32) NOT NULL DEFAULT '',
			`source_id` int(10) unsigned NOT NULL DEFAULT 0,
			`season_id` int(10) unsigned NOT NULL DEFAULT 0,
			`status` varchar(16) NOT NULL DEFAULT 'processing',
			`before_json` mediumtext NULL,
			`factors_json` mediumtext NULL,
			`result_json` mediumtext NULL,
			`started_at` int(10) unsigned NOT NULL DEFAULT 0,
			`finished_at` int(10) unsigned NOT NULL DEFAULT 0,
			`last_error` text NULL,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uq_core_player_development_key` (`idempotency_key`),
			KEY `idx_core_player_development_player` (`player_type`,`player_id`,`started_at`),
			KEY `idx_core_player_development_status` (`status`,`started_at`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
		if (!@$db->connection->query($sql)) {
			throw new RuntimeException('Entwicklungsprotokoll konnte nicht angelegt werden: ' . $db->connection->error);
		}
		self::$schemaEnsured = true;
	}

	public static function processSeniorMatch(
		WebSoccer $websoccer,
		DbConnection $db,
		$matchId,
		$playerId,
		$performanceScore,
		$minutesPlayed,
		$matchMark,
		$injuredRemaining = 0,
		$matchType = 'Ligaspiel',
        $position = '',
        $playedFor = 0,
        array $skills = []
	) {
        $matchId=(int)$matchId;
        $context=self::matchContext($db,false,$matchId,(string)$matchType);
        if (!$context) return ['applied'=>false,'strength_delta'=>0];
        $context+=['performance'=>PlayerPerformanceScoreService::forDevelopment((int)$performanceScore,$position),'minutes'=>(int)$minutesPlayed,
            'note'=>(float)$matchMark,'injured_remaining'=>(int)$injuredRemaining,'played_for'=>(int)$playedFor,'skills'=>$skills];
        if ($position!=='') $context['position']=$position;
        $result=self::apply($db,false,(int)$playerId,'match',$matchId,$context);
        if (!empty($result['run_id'])) self::publishPlayerDeveloped($websoccer,$db,$result['run_id'],'senior',(int)$playerId,'match',$matchId,$result);
        return $result;
    }

    public static function processYouthMatch(WebSoccer $websoccer,DbConnection $db,$matchId,$playerId,$performanceScore,$minutesPlayed,$matchMark,$age,$simPosition='',array $skills=[]) {
        $context=self::matchContext($db,true,(int)$matchId,'youth');
        if (!$context) return ['applied'=>false,'strength_delta'=>0];
        $context+=['performance'=>PlayerPerformanceScoreService::forDevelopment((int)$performanceScore,$simPosition),
            'minutes'=>(int)$minutesPlayed,'note'=>(float)$matchMark,'position'=>$simPosition,'skills'=>$skills];
        if ((int)getConfig('youth_dev_enabled',1)!==1) return ['applied'=>false,'strength_delta'=>0];
        $result=self::apply($db,true,(int)$playerId,'match',(int)$matchId,$context);
        if (!empty($result['run_id'])) self::publishPlayerDeveloped($websoccer,$db,$result['run_id'],'youth',(int)$playerId,'match',(int)$matchId,$result);
        return $result;
    }

    private static function matchContext(DbConnection $db,bool $youth,int $match,string $type):array {
        if ($match<1) return [];
        if ($youth) {
            $international=(new CompetitionCenterData($db))->has('youthmatch','international_phase')
                ? 'M.international_phase' : 'NULL';
            $row=TrainingCenterService::rows($db,"SELECT M.matchdate,M.youth_league_match,$international international_phase,M.home_team_id,M.guest_team_id,C.id cycle,C.name cycle_name
                FROM youthmatch M LEFT JOIN saison S ON S.id=M.youth_saison_id LEFT JOIN season_cycle C ON C.id=S.season_cycle_id WHERE M.id=$match")[0]??[];
            $international=isset($row['international_phase']);
            if (!$row) return [];
            $competition=$international?'UEFA Youth League':((int)$row['youth_league_match']===1?'youth':'Jugendfreundschaftsspiel');
            return ['level'=>$international?.80:.66,'competition'=>$competition,'played_at'=>(int)$row['matchdate'],
                'home'=>(int)$row['home_team_id'],'away'=>(int)$row['guest_team_id'],
                'cycle'=>(int)$row['cycle'],'cycle_name'=>$row['cycle_name']];
        }
        $row=TrainingCenterService::rows($db,"SELECT M.liga_id,M.spieltyp,M.datum,M.home_verein,M.gast_verein,C.id cycle,C.name cycle_name,
            (COALESCE(L.is_reserve,0)=1 OR COALESCE(H.is_reserve,0)=1 OR COALESCE(A.is_reserve,0)=1) AS reserve_competition
            FROM spiel M LEFT JOIN liga L ON L.id=M.liga_id
            LEFT JOIN saison S ON S.id=M.saison_id LEFT JOIN season_cycle C ON C.id=S.season_cycle_id
            LEFT JOIN verein H ON H.id=M.home_verein LEFT JOIN verein A ON A.id=M.gast_verein WHERE M.id=$match")[0]??[];
        if (!$row) return [];
        $type=(string)(($row['spieltyp']??'')?:$type);
        $levels=getConfig('player_development_competition_levels',[]);
        if (is_string($levels)) $levels=json_decode($levels,true)?:[];
        $league=(int)($row['liga_id']??0);
        $level=(float)($levels[$league]??($type==='Pokalspiel'?0.94:1.0));
        return ['level'=>$level,'competition'=>$type,'played_at'=>(int)$row['datum'],'league'=>$league,'reserve_competition'=>(bool)$row['reserve_competition'],
            'home'=>(int)($row['home_verein']??0),'away'=>(int)($row['gast_verein']??0),
            'cycle'=>(int)$row['cycle'],'cycle_name'=>$row['cycle_name']];
    }

    public static function apply(DbConnection $db,bool $youth,int $id,string $kind,int $source,array $context,?callable $after=null):array {
        if ($id<1 || $source<1 || (!in_array($kind,GamePlayerDevelopmentService::EVENTS,true) && !in_array($kind,['market_season','evolution_market'],true)) || !GamePlayerDevelopmentService::installed($db)) return ['applied'=>false,'strength_delta'=>0,'attributes'=>[]];
        $friendly=$kind==='match' && GamePlayerDevelopmentService::isFriendly((string)($context['competition']??''));
        if ($kind==='match' && (int)($context['minutes']??0)<1) {
            return ['applied'=>false,'strength_delta'=>0,'attributes'=>[]];
        }
        if (in_array($kind,['aging','match','background_season','season_close','winter_update','final_update'],true)) {
            $activation=PlayerEvolutionCycleService::activation($db);
            if ($activation===[] || ($kind==='match' && $activation && (int)($context['played_at']??0)<(int)$activation['match_cutoff'])
                || ($friendly && !$activation)) return ['applied'=>false,'strength_delta'=>0,'attributes'=>[]];
            if ($activation) {
                $context['activation']=$activation;
                if (!isset($context['policy'])) $context['policy']=PlayerEvolutionCycleService::settings($db)['limits']['policy']??[];
                if ($friendly) $context['allow_friendly']=true;
            }
        }
        $scope=$youth?'youth':'senior';
        $table=$youth?'youthplayer':'spieler';
        $key=$kind==='match' ? "$scope-match:$source:player:$id" : "$scope-$kind:$source:player:$id";
        $work=static function() use($db,$table,$scope,$id,$kind,$source,$context,$key,$youth,$after) {
            $player=TrainingCenterService::rows($db,"SELECT * FROM $table WHERE id=$id FOR UPDATE")[0]??null;
            if (!$player) return ['applied'=>false,'strength_delta'=>0,'attributes'=>[]];
            $factors=$context+['event_key'=>$key,'version'=>GamePlayerDevelopmentService::MODEL_VERSION,'real_at'=>time()];
            $at=(int)($context['processed_at']??getNowAsTimestamp());
            if (!($factors['cycle']??0) && in_array($kind,['aging','match','background_season'],true)) {
                $owner=(int)($player[$youth?'team_id':'verein_id']??0);
                $cycle=$kind==='background_season'
                    ? TrainingCenterService::rows($db,"SELECT C.id cycle,C.name cycle_name FROM saison S JOIN season_cycle C ON C.id=S.season_cycle_id WHERE S.id=$source")
                    : TrainingCenterService::rows($db,"SELECT C.id cycle,C.name cycle_name FROM verein V
                        LEFT JOIN verein R ON R.id=V.parent_club_id JOIN saison S ON S.liga_id IN (V.liga_id,R.liga_id)
                        JOIN season_cycle C ON C.id=S.season_cycle_id WHERE V.id=$owner AND C.status='active'
                        ORDER BY C.start_date DESC,C.id DESC LIMIT 1");
                $factors=array_replace($factors,$cycle[0]??[]);
            }
            if ($kind==='match') {
                $team=(int)(($factors['played_for']??0)?:($player[$youth?'team_id':'verein_id']??0));
                $rival=(int)($factors['home']??0)===$team?(int)($factors['away']??0):(int)($factors['home']??0);
                $reserve=!$youth && ($factors['reserve_competition']??(($player['team_type']??'')==='reserve'));
                $factors['squad']=$youth?'youth':($reserve?'reserve':'pro');
                if ($reserve) {
                    $factors['level']=(float)($factors['level']??1)*0.76;
                }
                if ($team>0 && $rival>0) {
                    $roster=$youth?'youthplayer WHERE team_id='.$rival:'spieler WHERE verein_id='.$rival.' AND status=1';
                    $rating=$youth?'strength':'w_staerke';
                    $peer=TrainingCenterService::rows($db,"SELECT AVG($rating) score FROM $roster")[0]['score']??null;
                    if ($peer!==null) $factors['peer_strength']=(float)$peer;
                }

            }
            $strength=(float)($player['w_staerke']??$player['strength']??50);
            $before=['strength'=>$strength,'market_value'=>(int)($player['marktwert']??0),'potential'=>(float)($player['potenzial']??0)];
            $q=static fn(string $value)=>TrainingCenterService::quote($db,$value);
            $eventKeys=[$key];
            if ($kind==='market_season') {
                if (!$youth && (int)($factors['league']??0)>0) {
                    $legacy=$q('league-season:'.$source.':league:'.(int)$factors['league'].':player:'.$id);
                    if (TrainingCenterService::rows($db,"SELECT id FROM ".self::TABLE_RUN." WHERE idempotency_key=$legacy AND status='completed' FOR UPDATE")) {
                        return ['applied'=>false,'duplicate'=>true,'strength_delta'=>0,'attributes'=>[]];
                    }
                }
            }
            if (in_array($kind,['market_season','evolution_market','match','aging','background_season','season_close','winter_update','final_update'],true)) {
                // Youth and senior fixtures have separate ID spaces. Within a space, a reallocated player ID is an alias.
                $state=json_decode($player[GamePlayerDevelopmentService::STATE]??'{}',true)?:[];
                foreach ($state['identities']??[] as $identity) {
                    $previousScope=$identity['scope']??'';
                    $previousId=(int)($identity['id']??0);
                    if ($previousId<1 || !in_array($previousScope,['senior','youth'],true)) continue;
                    if ($kind==='match' && $previousScope!==$scope) continue;
                    $eventKeys[]="$previousScope-$kind:$source:player:$previousId";
                }
            }
            $keys=implode(',',array_map($q,array_unique($eventKeys)));
            // Honour the historical match keys to avoid replaying already processed fixtures.
            $old=TrainingCenterService::rows($db,"SELECT id FROM ".self::TABLE_RUN." WHERE idempotency_key IN ($keys) FOR UPDATE")[0]??null;
            if ($old) return ['applied'=>false,'duplicate'=>true,'strength_delta'=>0,'attributes'=>[]];
            $delta=GamePlayerDevelopmentService::evolve($player,$kind,$factors,$at);
            if (($player['strength_last_change']??null)!==null && $delta['strength_delta']) $delta['columns']['strength_last_change']=$delta['strength_delta'];
            if ($delta['columns']) $db->queryUpdate($delta['columns'],$table,'id = %d',$id);
            if ($after) $after($player,$delta['columns']);
            if (empty($factors['defer_market']) && (in_array($kind,['market_season','evolution_market'],true) || $delta['strength_delta']
                || ($kind==='match' && !GamePlayerDevelopmentService::isFriendly($factors['competition']??'')
                    && ($youth || ($factors['competition']??'')==='Ligaspiel')))) {
                MarketValueStrengthSystemService::writeEventValue($db,array_replace($player,$delta['columns']),
                    $youth,$at,$factors,(int)($factors['market_season_id']??0));
            }
            $updated=TrainingCenterService::rows($db,"SELECT * FROM $table WHERE id=$id")[0];
            $result=self::buildResult($before,['strength'=>(float)($updated['w_staerke']??$updated['strength']??50),
                'market_value'=>(int)($updated['marktwert']??0),'potential'=>(float)($updated['potenzial']??0)],$delta['strength_delta']);
            $result['attributes']=$delta['attributes'];
            $result['attribute_changes']=[];
            foreach ($delta['attributes'] as $field=>$value) $result['attribute_changes'][$field]=[(int)($player[$field]??0),$value];
            $result['credits']=$delta['credits'];
            if ($kind==='match' && !empty($factors['activation']) && isset($delta['columns'][GamePlayerDevelopmentService::STATE])) {
                $changed=array_intersect_key($updated,$delta['columns']);
                $before['development_columns']=array_intersect_key($player,$changed);
                $result['development_state_hash']=hash('sha256',self::json($changed));
            }
            if (!empty($delta['breakthrough'])) $result['breakthrough']=$delta['breakthrough'];
            if (isset($delta['limits'])) $result['limits']=$delta['limits'];
            $audit=['idempotency_key'=>$key,'player_type'=>$scope,'player_id'=>$id,'evaluation_type'=>$kind,'source_id'=>$source,
                'status'=>self::STATUS_COMPLETED,'before_json'=>self::json($before),'factors_json'=>self::json($factors),
                'result_json'=>self::json($result),'started_at'=>$at,'finished_at'=>$at];
            $db->queryInsert(array_map('strval',$audit),self::TABLE_RUN);
            $result['run_id']=(int)$db->getLastInsertedId();
            return $result;
        };
        return TrainingCenterService::inTransaction($db)?$work():TrainingCenterService::atomic($db,$work);
    }

    public static function reverseUnpublishedMatch(DbConnection $db,bool $youth,int $playerId,int $matchId,int $admin,string $reason): void {
        if ($playerId<1 || $matchId<1 || $admin<1 || mb_strlen($reason)<5 || mb_strlen($reason)>500
            || !PlayerEvolutionCycleService::precisionReady($db)) {
            throw new DomainException('Bitte Spiel, Spieler und einen Korrekturgrund mit 5 bis 500 Zeichen angeben.');
        }
        PlayerEvolutionCycleService::locked($db,static function()use($db,$youth,$playerId,$matchId,$admin,$reason) {
            if (SeasonMaintenanceService::active($db)) throw new DomainException('Die Spielwelt verarbeitet gerade ein Entwicklungsupdate.');
            TrainingCenterService::atomic($db,static function()use($db,$youth,$playerId,$matchId,$admin,$reason) {
                $scope=$youth?'youth':'senior';
                $table=$youth?'youthplayer':'spieler';
                $query=static fn($sql,$args)=>RmdSpotlightService::query($db,$sql,$args);
                $player=$query("SELECT * FROM $table WHERE id=?".($youth?'':' AND status=1').' FOR UPDATE',[$playerId])[0]??null;
                $key="$scope-match:$matchId:player:$playerId";
                $run=$query('SELECT id,before_json,result_json FROM '.self::TABLE_RUN.
                    " WHERE idempotency_key=? AND status='completed' FOR UPDATE",[$key])[0]??null;
                if (!$player || !$run) throw new DomainException('Keine aktive Entwicklungsbuchung für diesen Spieler und dieses Spiel gefunden.');
                $later=$query('SELECT evaluation_type FROM '.self::TABLE_RUN.
                    " WHERE player_type=? AND player_id=? AND id>? AND status='completed'
                    AND evaluation_type NOT IN ('market_season','evolution_market') ORDER BY id LIMIT 1",[$scope,$playerId,(int)$run['id']]);
                $before=json_decode($run['before_json']??'{}',true)['development_columns']??[];
                $result=json_decode($run['result_json']??'{}',true)??[];
                if ($later || empty($result['development_state_hash']) || !$before || !hash_equals($result['development_state_hash'],
                    hash('sha256',self::json(array_intersect_key($player,$before))))) {
                    throw new DomainException('Die Buchung kann nur im zuletzt gespeicherten, unveröffentlichten Entwicklungsstand zurückgenommen werden.');
                }
                $assignments=[];
                foreach (array_keys($before) as $column) {
                    if (!in_array($column,[GamePlayerDevelopmentService::STATE,'last_performance_score','form_rating'],true)) {
                        throw new DomainException('Diese Buchung enthält bereits sichtbare Attribut- oder Stärkeänderungen.');
                    }
                    $assignments[]="$column=?";
                }
                $query("UPDATE $table SET ".implode(',',$assignments).' WHERE id=?',[...array_values($before),$playerId]);
                $result['reversal']=['at'=>time(),'admin_id'=>$admin,'reason'=>$reason,'original_key'=>$key];
                $query('UPDATE '.self::TABLE_RUN." SET status='reversed',idempotency_key=?,result_json=? WHERE id=?",
                    [$key.':reversed:'.$run['id'],self::json($result),(int)$run['id']]);
            });
        },true);
    }

    public static function runAging(DbConnection $db,int $now):void {
        if (!GamePlayerDevelopmentService::installed($db) || PlayerEvolutionCycleService::activation($db)===[]) return;
        $week=(int)date('oW',$now);
        foreach (['spieler'=>'senior','youthplayer'=>'youth'] as $table=>$scope) {
            $condition=$table==='spieler'?"P.status=1 AND ":"";
            $rows=TrainingCenterService::rows($db,"SELECT P.id FROM $table P LEFT JOIN ".self::TABLE_RUN." D
                ON D.idempotency_key=CONCAT('$scope-aging:$week:player:',P.id)
                WHERE {$condition}D.id IS NULL
                    AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(P.development_phase1,'$.aging_week')),'')<>'$week'
                ORDER BY P.id LIMIT 400");
            foreach ($rows as $player) self::apply($db,$scope==='youth',(int)$player['id'],'aging',$week,['processed_at'=>$now,'real_at'=>time()]);
        }
    }

    public static function rosterDevelopment(DbConnection $db,array $players,bool $youth=false): array {
        if (!$players || !GamePlayerDevelopmentService::installed($db)) return $players;
        $table=$youth?'youthplayer':'spieler';
        $ids=implode(',',array_map('intval',array_column($players,'id')));
        if ($ids==='') return $players;
        $field=GamePlayerDevelopmentService::STATE;
        $legacy=GamePlayerDevelopmentService::campaign((int)getNowAsTimestamp());
        $owner=$youth?'team_id':'verein_id';
        $starts=array_column(TrainingCenterService::rows($db,"SELECT P.id,
            COALESCE(JSON_EXTRACT(P.$field,CONCAT('$.evolution_seasons.cycle_',(
                SELECT C.id FROM saison S JOIN season_cycle C ON C.id=S.season_cycle_id
                WHERE S.liga_id IN (V.liga_id,R.liga_id) AND C.status='active'
                ORDER BY C.start_date DESC,C.id DESC LIMIT 1
            ),'.start')),JSON_EXTRACT(P.$field,'$.evolution_seasons.\"$legacy\".start')) strength_start
            FROM $table P LEFT JOIN verein V ON V.id=P.$owner LEFT JOIN verein R ON R.id=V.parent_club_id
            WHERE P.id IN ($ids)"),'strength_start','id');
        foreach ($players as &$player) {
            $start=(float)($starts[$player['id']]??0);
            if ($start>0) $player['season_strength_delta']=PlayerRatingService::visibleChange($start,(float)$player['strength']);
        }
        unset($player);
        return $players;
    }

    public static function profileDevelopment(DbConnection $db,int $id,bool $youth,bool $showAttributes,bool $showInjuries=false,bool $showPotential=false): array {
        if ($id<1 || !GamePlayerDevelopmentService::installed($db)) return [];
        $table=$youth?'youthplayer':'spieler';
        $level=$youth?'strength':'w_staerke';
        $row=TrainingCenterService::rows($db,"SELECT $level,potenzial,development_phase1 FROM $table WHERE id=$id")[0]??[];
        $previous=null;
        $history=GamePlayerDevelopmentService::seasonHistory($row);
        $state=json_decode((string)($row[GamePlayerDevelopmentService::STATE]??''),true)?:[];
        $original=$state['career_baseline']['strength']??(reset($history)['start']??null);
        $latest=array_key_last($history);
        $display=[];
        foreach ($history as $year=>$season) {
            if (!$showInjuries) unset($season['injured_weeks']);
            $season['label']=$season['label']??(is_numeric($year)?$year.'/'.($year+1):'RMD-Saison');
            $season['career_start']=$original;
            if ($showPotential && isset($row['potenzial']) && (float)$row['potenzial']>0) $season['current_potential']=(float)$row['potenzial'];
            if (!$showPotential && isset($season['updates'])) foreach ($season['updates'] as &$update) unset($update['potential']);
            unset($update);
            if ($year===$latest && empty($season['archived_at']) && isset($row[$level])) $season['current']=(float)$row[$level];
            $season['delta']=PlayerRatingService::visibleChange((float)$season['start'],(float)$season['current']);
            $season['versus_previous']=$previous===null?null:PlayerRatingService::visibleChange((float)$previous,(float)$season['current']);
            $previous=$season['current'];
            $season['average_performance']=array_sum($season['minutes'])>0
                ? (int)round($season['performance']/array_sum($season['minutes'])) : null;
            $details=[];
            if ($showAttributes) foreach ($season['attributes'] as $column=>[$before,$after]) {
                if ($before!==$after) $details[]=['label'=>PlayerGlobalAttributeService::getAttributeLabelDe(substr($column,3)),
                    'before'=>$before,'after'=>$after,'delta'=>$after-$before];
            }
            $season['attributes']=$details;
            $display[]=$season;
        }
        return array_reverse($display);
    }

    /**
     * Records a preview against a Blueprint player, without writing player values.
     * A request key allows a followed-up importer to retry the same submission.
     */
    public static function assessHistorical(DbConnection $db,bool $youth,int $playerId,array $seasons,int $mode,array $policy,string $requestKey):array {
        if (!GamePlayerDevelopmentService::installed($db)) throw new RuntimeException('Die Migration zur Spielerentwicklung fehlt.');
        if (!preg_match('/^[a-zA-Z0-9_.-]{1,72}$/D',$requestKey)) throw new InvalidArgumentException('Ungültige Bewertungsreferenz.');
        $table=$youth?'youthplayer':'spieler';
        $scope=$youth?'youth':'senior';
        if ($playerId<1) throw new InvalidArgumentException('Ungültige Spieler-ID.');
        return TrainingCenterService::atomic($db,static function() use($db,$youth,$table,$scope,$playerId,$seasons,$mode,$policy,$requestKey) {
            $row=TrainingCenterService::rows($db,"SELECT * FROM $table WHERE id=$playerId FOR UPDATE")[0]??null;
            if (!$row) throw new InvalidArgumentException('Spieler nicht gefunden.');
            $key="$scope-assessment:$playerId:$requestKey";
            $quoted=TrainingCenterService::quote($db,$key);
            $prior=TrainingCenterService::rows($db,"SELECT result_json FROM ".self::TABLE_RUN." WHERE idempotency_key=$quoted")[0]??null;
            if ($prior) return json_decode($prior['result_json'],true,512,JSON_THROW_ON_ERROR);
            $now=(int)getNowAsTimestamp();
            $profile=array_replace($row,['age'=>(int)PlayerRatingService::clamp(GamePlayerDevelopmentService::age($row,$now)?:23,12,55),'youth'=>$youth,
                'reference_strength'=>(int)PlayerRatingService::clamp((float)($row['w_staerke']??$row['strength']??PlayerRatingService::score($row)))]);
            $assessment=HistoricalPlayerAssessmentService::assess($playerId,$profile,$seasons,$mode,$policy);
            $assessment['assessed_at']=$now;
            $assessment['review_baseline']=PlayerAssessmentReviewService::fingerprint($row);
            $assessment['review_evidence']=PlayerAssessmentReviewService::evidenceFingerprint($seasons,$policy);
            $assessment['review_segments']=array_values(array_map(static function(array $entry): array {
                return ['closed'=>!empty($entry['completed']),'year'=>(int)($entry['season_end_year']??0),
                    'name'=>(string)($entry['season_end_year']??''),'team'=>(string)($entry['club']??''),
                    'coverage'=>in_array($entry['coverage']??'', ['complete','partial','events'],true)?$entry['coverage']:'unknown']
                    +array_intersect_key($entry,array_flip(['competition','minutes','rated_matches','rating','appearances','goals','assists','xg','metrics']));
            },array_filter($seasons,'is_array')));
            $reviewEvidence=PlayerAssessmentReviewService::evidence($assessment,$assessment['review_segments'],[],$row);
            $assessment['review_quality']=$reviewEvidence['quality'];
            $assessment['review_potential_supported']=$reviewEvidence['potential_supported'];
            if (isset($delta['limits'])) $result['limits']=$delta['limits'];
            $audit=['idempotency_key'=>$key,'player_type'=>$scope,'player_id'=>$playerId,'evaluation_type'=>'initial_assessment',
                'status'=>self::STATUS_COMPLETED,'factors_json'=>self::json(['mode'=>$mode,'policy'=>$policy,'version'=>PlayerRatingService::VERSION,
                    'review_splits'=>$seasons]),
                'result_json'=>self::json($assessment),'started_at'=>$now,'finished_at'=>$now];
            $db->queryInsert(array_map('strval',$audit),self::TABLE_RUN);
            return json_decode($audit['result_json'],true,512,JSON_THROW_ON_ERROR);
        });
    }

    public static function processLeagueSeasonEnd(WebSoccer $websoccer,DbConnection $db,$leagueId,$seasonId) {
        $league=(int)$leagueId;
        $season=(int)$seasonId;
        if ($league<1 || $season<1 || !GamePlayerDevelopmentService::installed($db)) return ['applied'=>false];
        $legacy='league-season:'.$season.':league:'.$league;
        $key=TrainingCenterService::quote($db,$legacy);
        $legacyValuation=TrainingCenterService::rows($db,"SELECT id FROM ".self::TABLE_RUN." WHERE idempotency_key=$key AND status='completed'");
        self::refreshLeagueReputation($db,$league);
        $updateMarket=!$legacyValuation && MarketValueStrengthSystemService::isEnabled();
        $levels=getConfig('player_development_competition_levels',[]);
        if (is_string($levels)) $levels=json_decode($levels,true)?:[];
        $level=(float)($levels[$league]??1);
        $linked=(int)(TrainingCenterService::rows($db,"SELECT season_cycle_id FROM saison WHERE id=$season")[0]['season_cycle_id']??0);
        if ($linked && SeasonMaintenanceService::ready($db)) $updateMarket=false;
        $lastLeagueMatch=(int)(TrainingCenterService::rows($db,"SELECT MAX(datum) closing_at FROM spiel
            WHERE saison_id=$season AND liga_id=$league AND berechnet='1' AND spieltyp='Ligaspiel'")[0]['closing_at']??0);
        foreach (['spieler'=>'verein_id','youthplayer'=>'team_id'] as $table=>$owner) {
            $youth=$table==='youthplayer';
            $status=$youth?'':' AND P.status=1';
            $rows=TrainingCenterService::rows($db,"SELECT P.id FROM $table P JOIN verein V ON V.id=P.$owner
                WHERE V.liga_id=$league$status ORDER BY P.id");
            foreach ($rows as $row) {
                if (!$linked) self::apply($db,$youth,(int)$row['id'],'season_close',$season,
                    ['closing_season_id'=>$season,'closing_at'=>$lastLeagueMatch?:getNowAsTimestamp()]);
                if ($updateMarket) self::apply($db,$youth,(int)$row['id'],'market_season',$season,
                    ['league'=>$league,'level'=>$youth?0.66:$level,'market_season_id'=>$season]);
            }
        }
        return ['applied'=>true,'league_id'=>$league,'season_id'=>$season];
    }


	/** Snapshot for auditable admin/import operations. */
	public static function captureSeniorSnapshot(DbConnection $db, $playerId) {
		return self::snapshot($db, 'spieler', (int) $playerId);
	}

	/** Records a completed administrative change without altering the player. */
	public static function recordSeniorAdministrativeChange(DbConnection $db, $playerId, $evaluationType, $sourceReference, array $before) {
		$playerId = (int) $playerId;
		if ($playerId < 1) return 0;
		$after = self::snapshot($db, 'spieler', $playerId);
		if (self::json($before) === self::json($after)) return 0;
		$sourceReference = trim((string) $sourceReference);
		$key = 'admin-change:' . preg_replace('/[^a-z0-9_-]+/i', '-', (string) $evaluationType)
			. ':player:' . $playerId . ':' . getNowAsTimestamp() . ':' . substr(sha1(self::json($after) . $sourceReference), 0, 12);
		$runId = self::reserve($db, $key, 'senior', $playerId, (string) $evaluationType, 0, 0, $before, array(
			'source_reference' => $sourceReference,
			'order' => array('administrative_import'),
		));
		if ($runId > 0) {
			$strengthDelta = PlayerRatingService::precise((float)($after['strength']??0)-(float)($before['strength']??0));
			self::complete($db, $runId, self::buildResult($before, $after, $strengthDelta));
		}
		return $runId;
	}

	private static function reserve(DbConnection $db, $key, $playerType, $playerId, $evaluationType, $sourceId, $seasonId, array $before, array $factors) {
		self::$lastReserveUnavailable = false;
		try {
			self::installSchema($db);
		} catch (Throwable $e) {
			self::$lastReserveUnavailable = true;
			return 0;
		}
		$esc = $db->connection->real_escape_string((string) $key);
		$sql = "INSERT IGNORE INTO `" . self::TABLE_RUN . "` "
			. "(`idempotency_key`,`player_type`,`player_id`,`evaluation_type`,`source_id`,`season_id`,`status`,`before_json`,`factors_json`,`started_at`) VALUES ('"
			. $esc . "','"
			. $db->connection->real_escape_string((string) $playerType) . "',"
			. (int) $playerId . ",'"
			. $db->connection->real_escape_string((string) $evaluationType) . "',"
			. (int) $sourceId . ","
			. (int) $seasonId . ",'"
			. self::STATUS_PROCESSING . "','"
			. $db->connection->real_escape_string(self::json($before)) . "','"
			. $db->connection->real_escape_string(self::json($factors)) . "',"
			. (int) getNowAsTimestamp() . ")";
		try {
			$inserted = @$db->connection->query($sql);
		} catch (Throwable $e) {
			$inserted = false;
		}
		if (!$inserted) {
			// The development audit log is useful, but it must not block match completion
			// when a hosted database user temporarily misses INSERT privileges.
			self::$lastReserveUnavailable = true;
			return 0;
		}
		if ($db->connection->affected_rows > 0) {
			return (int) $db->connection->insert_id;
		}

		// Ein fachlich abgeschlossener Lauf bleibt unveränderlich. Ein sauber als
		// fehlgeschlagen markierter oder seit einer Stunde hängen gebliebener Lauf
		// darf dagegen mit demselben Schlüssel kontrolliert wiederholt werden.
		try {
			$res = $db->querySelect(
				'id, status, started_at',
				self::TABLE_RUN,
				'idempotency_key = \'%s\'',
				(string) $key,
				1
			);
		} catch (Throwable $e) {
			self::$lastReserveUnavailable = true;
			return 0;
		}
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		if (!$row) {
			return 0;
		}
		$retryable = (string) $row['status'] === self::STATUS_FAILED
			|| ((string) $row['status'] === self::STATUS_PROCESSING
				&& (int) $row['started_at'] < getNowAsTimestamp() - 3600);
		if (!$retryable) {
			return 0;
		}
		$db->queryUpdate(array(
			'status' => self::STATUS_PROCESSING,
			'before_json' => self::json($before),
			'factors_json' => self::json($factors),
			'result_json' => '',
			'started_at' => (string) getNowAsTimestamp(),
			'finished_at' => '0',
			'last_error' => '',
		), self::TABLE_RUN, 'id = %d', (int) $row['id']);
		return (int) $row['id'];
	}

	private static function complete(DbConnection $db, $runId, array $result) {
		try {
			$db->queryUpdate(array(
				'status' => self::STATUS_COMPLETED,
				'result_json' => self::json($result),
				'finished_at' => (string) getNowAsTimestamp(),
				'last_error' => '',
			), self::TABLE_RUN, 'id = %d', (int) $runId);
		} catch (Throwable $e) {
			// Audit update failed; the player/match state was already written.
		}
	}

	private static function publishPlayerDeveloped(WebSoccer $websoccer, DbConnection $db, $runId,
			$playerType, $playerId, $evaluationType, $sourceId, array $result) {
		try {
			CoreDomainEventPublisherService::publishRequired(
				$websoccer,
				$db,
				DomainEventTypes::PLAYER_DEVELOPED_V1,
				(string) $playerType . '_player',
				(int) $playerId,
				'player-developed:run:' . (int) $runId,
				array(
					'development_run_id' => (int) $runId,
					'player_type' => (string) $playerType,
					'player_id' => (int) $playerId,
					'evaluation_type' => (string) $evaluationType,
					'source_id' => (int) $sourceId,
					'strength_delta' => (float) ($result['strength_delta'] ?? 0),
					'before' => (array) ($result['before'] ?? array()),
					'after' => (array) ($result['after'] ?? array())
				)
			);
		} catch (Throwable $e) {
			// Event publishing is secondary to completing the match calculation.
		}
	}

	private static function fail(DbConnection $db, $runId, Throwable $e) {
		try {
			$db->queryUpdate(array(
				'status' => self::STATUS_FAILED,
				'finished_at' => (string) getNowAsTimestamp(),
				'last_error' => substr($e->getMessage(), 0, 4000),
			), self::TABLE_RUN, 'id = %d', (int) $runId);
		} catch (Throwable $ignored) {
		}
	}

	private static function snapshot(DbConnection $db, $table, $playerId) {
		$table = $table === 'youthplayer' ? 'youthplayer' : 'spieler';
		$res = $db->querySelect('*', $table, 'id = %d', (int) $playerId, 1);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		if (!$row) {
			return array();
		}
		$strength = $table === 'youthplayer'
			? (float) ($row['strength'] ?? 0)
			: (float) ($row['w_staerke'] ?? 0);
		$attributeValues = array();
		if ($table === 'spieler' || $table === 'youthplayer') {
			for ($i = 1; $i <= 8; $i++) {
				$key = 'pa_' . $i;
				if (isset($row[$key]) && (int) $row[$key] > 0) $attributeValues[$key] = (int) $row[$key];
			}
			if ($table === 'spieler' && !count($attributeValues)) {
				foreach (array('w_staerke','w_technik','w_kondition','w_frische','w_zufriedenheit') as $key) {
					if (isset($row[$key]) && (int) $row[$key] > 0) $attributeValues[$key] = (int) $row[$key];
				}
			}
		}
		$attributeAverage = count($attributeValues) ? round(array_sum($attributeValues) / count($attributeValues), 2) : 0;
		return array(
			'strength' => $strength,
			'market_value' => (int) ($row['marktwert'] ?? 0),
			'attribute_average' => $attributeAverage,
			'attributes' => $attributeValues,
			'form' => (float) ($row['form_rating'] ?? 0),
			'fitness' => (int) ($row['w_frische'] ?? 0),
			'morale' => (int) ($row['w_zufriedenheit'] ?? 0),
			'potential' => (float) ($row['potenzial'] ?? 0),
			'development_points' => (float) ($row['development_points'] ?? 0),
		);
	}

	private static function refreshLeagueReputation(DbConnection $db, $leagueId) {
		if (!class_exists('PlayerReputationService') || !PlayerReputationService::isEnabled()) {
			return;
		}
		PlayerReputationService::ensureSchema($db);
		$res = $db->querySelect(
			'P.id',
			'spieler AS P INNER JOIN verein AS V ON V.id = P.verein_id',
			'V.liga_id = %d AND P.status = \'1\'',
			(int) $leagueId
		);
		while ($row = $res->fetch_array()) {
			try {
				PlayerReputationService::refreshForPlayer($db, (int) $row['id']);
			} catch (Throwable $e) {
				// Ein optionales Reputationsprofil darf den Saisonabschluss nicht blockieren.
			}
		}
		$res->free();
	}

	private static function buildResult(array $before, array $after, $strengthDelta) {
		return array(
			'applied' => true,
			'duplicate' => false,
			'strength_delta' => PlayerRatingService::precise((float)$strengthDelta),
			'before' => $before,
			'after' => $after,
			'definitions' => array(
				'short_term' => array('form', 'fitness', 'morale'),
				'long_term' => array('strength', 'potential', 'development_points'),
				'valuation' => array('market_value', 'reputation', 'contract', 'league', 'demand'),
			),
		);
	}

	private static function duplicateResult(DbConnection $db, $table, $playerId) {
		return array(
			'applied' => false,
			'duplicate' => true,
			'strength_delta' => 0,
			'after' => self::snapshot($db, $table, $playerId),
		);
	}

	private static function json(array $value) {
		$json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		return $json === false ? '{}' : $json;
	}
}

?>
