<?php

class IndividualTrainingService {
	const TABLE = 'player_individual_training';
	const TABLE_LOG = 'player_individual_training_log';



	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `" . self::TABLE . "` (
			`id` int(10) NOT NULL AUTO_INCREMENT,
			`player_id` int(10) NOT NULL DEFAULT 0,
			`team_id` int(10) NOT NULL DEFAULT 0,
			`season_id` int(10) NOT NULL DEFAULT 0,
			`training_type` varchar(16) NOT NULL DEFAULT '',
			`intensity` varchar(16) NOT NULL DEFAULT 'normal',
			`days_total` smallint(5) NOT NULL DEFAULT 0,
			`days_processed` smallint(5) NOT NULL DEFAULT 0,
			`progress_total` decimal(6,2) NOT NULL DEFAULT 0.00,
			`date_start` int(11) NOT NULL DEFAULT 0,
			`date_end` int(11) NOT NULL DEFAULT 0,
			`cooldown_until` int(11) NOT NULL DEFAULT 0,
			`last_processed_day` int(8) NOT NULL DEFAULT 0,
			`total_cost` int(11) NOT NULL DEFAULT 0,
			`status` varchar(16) NOT NULL DEFAULT 'active',
			`created_at` int(11) NOT NULL DEFAULT 0,
			`updated_at` int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			KEY `idx_pit_team_status` (`team_id`,`status`),
			KEY `idx_pit_player_status` (`player_id`,`status`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `" . self::TABLE_LOG . "` (
			`id` int(10) NOT NULL AUTO_INCREMENT,
			`training_id` int(10) NOT NULL DEFAULT 0,
			`player_id` int(10) NOT NULL DEFAULT 0,
			`day_stamp` int(8) NOT NULL DEFAULT 0,
			`outcome` varchar(8) NOT NULL DEFAULT 'none',
			`delta` decimal(6,2) NOT NULL DEFAULT 0.00,
			`old_value` tinyint(3) NOT NULL DEFAULT 50,
			`new_value` tinyint(3) NOT NULL DEFAULT 50,
			`created_at` int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			KEY `idx_pitl_training` (`training_id`),
			KEY `idx_pitl_player_day` (`player_id`,`day_stamp`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

		self::addPlayerColumnIfMissing($db, 'standard_corner', "tinyint(3) NOT NULL DEFAULT 50");
		self::addPlayerColumnIfMissing($db, 'standard_freekick', "tinyint(3) NOT NULL DEFAULT 50");
		self::addPlayerColumnIfMissing($db, 'standard_penalty', "tinyint(3) NOT NULL DEFAULT 50");
		self::addPlayerColumnIfMissing($db, 'individual_training_cooldown_until', "int(11) NOT NULL DEFAULT 0");
	}

	private static function addPlayerColumnIfMissing(DbConnection $db, $column, $definition) {
		$res = @$db->connection->query("SHOW COLUMNS FROM `spieler` LIKE '" . $db->connection->real_escape_string($column) . "'");
		$exists = ($res && $res->num_rows > 0);
		if ($res) {
			$res->free();
		}
		if (!$exists) {
			@$db->connection->query("ALTER TABLE `spieler` ADD COLUMN `" . $column . "` " . $definition);
		}
	}

	public static function getTrainingTypeDefinitions() {
        $definitions = [
            'corner'=>['label'=>'Ecken','category'=>'Standards','column'=>'standard_corner','factor'=>(float)getConfig('individual_training_factor_corner',0.7)],
            'freekick'=>['label'=>'Freistöße','category'=>'Standards','column'=>'standard_freekick','factor'=>(float)getConfig('individual_training_factor_freekick',1.5)],
            'penalty'=>['label'=>'Elfmeter','category'=>'Standards','column'=>'standard_penalty','factor'=>(float)getConfig('individual_training_factor_penalty',2.2)],
        ];
        $attributes=[
            'Technik'=>['short_pass'=>'passspiel_kurz','long_pass'=>'passspiel_lang','control'=>'ballkontrolle','dribble'=>'dribbling','cross'=>'flankenpraezision','first_touch'=>'ballannahme'],
            'Offensive'=>['finish'=>'abschluss','attack_runs'=>'offensivlaufwege','positioning'=>'positionierung'],
            'Defensive'=>['duel'=>'zweikampf','tackle'=>'tackling','def_position'=>'defensives_stellungsspiel','defensive'=>'defensivverhalten'],
            'Physis'=>['speed'=>'schnelligkeit','endurance'=>'ausdauer','balance'=>'koerperbalance','robustness'=>'robustheit'],
            'Torwart'=>['reflexes'=>'reaktionsgeschwindigkeit','gk_position'=>'stellungsspiel','box_control'=>'strafraumbeherrschung','distribution'=>'abschlaege'],
        ];
        foreach ($attributes as $category=>$goals) foreach ($goals as $goal=>$attribute) {
            $definitions[$goal]=['label'=>PlayerGlobalAttributeService::getAttributeLabelDe($attribute),
                'category'=>$category,'column'=>PlayerGlobalAttributeService::getDbColumnForKey($attribute),'factor'=>1.0,'attribute'=>$attribute];
        }
        foreach (['corner','freekick','penalty'] as $kind) $definitions[$kind]['labelKey']='individual_training_type_'.$kind;
        return $definitions;
	}

	public static function getIntensityDefinitions() {
		return array(
			'light' => array('labelKey' => 'individual_training_intensity_light', 'factor' => (float) getConfig('individual_training_intensity_light_factor', 0.8), 'progress' => -5.0, 'risk' => -5.0),
			'normal' => array('labelKey' => 'individual_training_intensity_normal', 'factor' => (float) getConfig('individual_training_intensity_normal_factor', 1.0), 'progress' => 0.0, 'risk' => 0.0),
			'hard' => array('labelKey' => 'individual_training_intensity_hard', 'factor' => (float) getConfig('individual_training_intensity_hard_factor', 1.4), 'progress' => 6.0, 'risk' => 8.0)
		);
	}

	public static function getCurrentSeasonIdForTeam(DbConnection $db, $teamId) {
		$r = $db->querySelect('liga_id', 'verein', 'id = %d', (int) $teamId, 1);
		$team = $r->fetch_array();
		$r->free();
		if (!$team || (int) $team['liga_id'] < 1) {
			return 0;
		}
		$s = $db->querySelect('id', 'saison', "liga_id = %d AND beendet = '0' ORDER BY id DESC", (int) $team['liga_id'], 1);
		$row = $s->fetch_array();
		$s->free();
		return (int) ($row ? $row['id'] : 0);
	}

	public static function getPlayersForTeam(DbConnection $db, $teamId) {
		self::ensureSchema($db);
		$out = array();
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return $out;
		}
		$res = $db->querySelect(
			'id,vorname,nachname,kunstname,age,geburtstag,team_type,w_staerke,w_frische,w_zufriedenheit,note_last,einzeltraining,individual_training_cooldown_until,standard_corner,standard_freekick,standard_penalty,verein_id',
			'spieler',
			'verein_id = %d AND status = 1 ORDER BY team_type ASC, w_staerke DESC, id ASC',
			$teamId
		);
		while ($row = $res->fetch_array()) {
			// Security: Ensure this player actually belongs to the requested team
			if ((int) $row['verein_id'] !== $teamId) {
				continue;
			}
			if (!(int) $row['age'] && !empty($row['geburtstag'])) {
				$row['age'] = (int) date_diff(new DateTime($row['geburtstag']), new DateTime())->y;
			}
			// Reset cooldown if it's in the past
			$cooldownUntil = (int) $row['individual_training_cooldown_until'];
			if ($cooldownUntil > 0 && $cooldownUntil <= getNowAsTimestamp()) {
				// Auto-reset stale cooldown
				$db->queryUpdate(array('individual_training_cooldown_until' => '0'), 'spieler', 'id = %d', (int) $row['id']);
				$row['individual_training_cooldown_until'] = 0;
			}
			$out[] = $row;
		}
		$res->free();
		return $out;
	}

	public static function getTeamActiveTrainings(DbConnection $db, $teamId) {
        $teamId = (int)$teamId;
        if ($teamId<1) return [];
        return TrainingCenterService::rows($db,"SELECT T.*,COALESCE(P.vorname,Y.firstname) vorname,
            COALESCE(P.nachname,Y.lastname) nachname,P.kunstname
            FROM ".self::TABLE." T
            LEFT JOIN spieler P ON T.player_scope='senior' AND P.id=T.player_id AND P.verein_id=T.team_id
            LEFT JOIN youthplayer Y ON T.player_scope='youth' AND Y.id=T.player_id AND Y.team_id=T.team_id
            WHERE T.team_id=$teamId AND T.status='active' AND (P.id IS NOT NULL OR Y.id IS NOT NULL)
            ORDER BY T.date_end LIMIT 500");
	}

	private static function getSquadCostFactor($teamType) {
		if ($teamType === 'u19') {
			return 0.5;
		}
		if ($teamType === 'reserve') {
			return 1.0;
		}
		return 1.0;
	}

	public static function computeDailyCost(array $player, $trainingType, $intensity) {
		$types = self::getTrainingTypeDefinitions();
		$intensities = self::getIntensityDefinitions();
		if (!isset($types[$trainingType]) || !isset($intensities[$intensity])) {
			return 0;
		}
		$base = (float) getConfig('individual_training_base_cost', 1000);
		$strength = max(1, (int) $player['w_staerke']);
		$cost = $base * $strength * (float) $types[$trainingType]['factor'] * (float) $intensities[$intensity]['factor'] * self::getSquadCostFactor((string) $player['team_type']);
		$cost = max((float) getConfig('individual_training_min_cost', 5000), min((float) getConfig('individual_training_max_cost', 500000), $cost));
		return (int) round($cost);
	}

    public static function availableTypes(DbConnection $db,bool $youth): array {
        static $cache;
        $cache=$cache??new WeakMap();
        $table=$youth?'youthplayer':'spieler';
        $columns=$cache[$db->connection]??[];
        if (isset($columns[$table])) return $columns[$table];
        $fields=array_column(TrainingCenterService::rows($db,"SHOW COLUMNS FROM $table"),'Field');
        $columns[$table]=array_filter(self::getTrainingTypeDefinitions(),static fn($type)=>in_array($type['column'],$fields,true));
        $cache[$db->connection]=$columns;
        return $columns[$table];
    }

    public static function eligibleGoal(array $definition,string $position): bool {
        if ($definition['category']==='Torwart' && PlayerAttributeDefinitionService::normalizeMainPosition($position)!=='T') return false;
        return !isset($definition['attribute']) || !PlayerGlobalAttributeService::shouldSkipAttributeForMainPosition($definition['attribute'],$position);
    }

    private static function requireBilling(DbConnection $db): void {
        static $cache;
        $cache??=new WeakMap();
        if (empty($cache[$db->connection])) {
            $fields=array_column(TrainingCenterService::rows($db,'SHOW COLUMNS FROM '.self::TABLE),'Field');
            if (!in_array('consumed_cost',$fields,true) || !in_array('billing_team_id',$fields,true)) {
                throw new RuntimeException('Bitte DB-Migration 202611200006 für die Einzeltrainingsabrechnung ausführen.');
            }
            $cache[$db->connection]=true;
        }
    }

    public static function consumedCost(array $training): int {
        $total=max(0,(int)($training['total_cost']??0));
        if (isset($training['consumed_cost'])) return min($total,max(0,(int)$training['consumed_cost']));
        $days=max(1,(int)($training['days_total']??0));
        return $total-intdiv($total*max(0,$days-(int)($training['days_processed']??0)),$days);
    }

    public static function applyMatchFocus(DbConnection $db,int $kickoff,bool $youth,SimulationTeam ...$teams):void {
        if ($kickoff<1 || !TrainingCenterService::installed($db)) return;
        $scope=$youth?'youth':'senior';
        $since=$kickoff-2*86400;
        $types=self::getTrainingTypeDefinitions();
        foreach ($teams as $team) {
            if ($team->isNationalTeam) continue;
            $id=(int)$team->id;
            $byPlayer=[];
            foreach (TrainingCenterService::rows($db,"SELECT T.player_id,T.training_type FROM ".self::TABLE." T
                JOIN ".self::TABLE_LOG." L ON L.training_id=T.id AND L.player_id=T.player_id
                WHERE T.team_id=$id AND T.player_scope='$scope' AND L.outcome='session'
                    AND L.created_at >= $since AND L.created_at < $kickoff
                ORDER BY L.created_at DESC,L.id DESC") as $item) {
                $column=$types[$item['training_type']]['column']??'';
                if ($column!=='') $byPlayer[$item['player_id']]??=$column;
            }
            foreach (array_merge(...array_merge(array_values($team->positionsAndPlayers),[$team->playersOnBench])) as $player) {
                $player->individualPreparation=$byPlayer[$player->id]??'';
            }
        }
    }

    public static function startForSquad(WebSoccer $websoccer, DbConnection $db, int $teamId, string $squad, array $parameters): void {
        self::requireBilling($db);
		$types = self::availableTypes($db,$squad==='youth');
		$intensities = self::getIntensityDefinitions();
		$type = strtolower(trim((string) $parameters['training_type']));
		$intensity = strtolower(trim((string) $parameters['intensity']));
		$duration = (int) $parameters['duration'];
		$durationMin = (int) getConfig('individual_training_min_duration_days', 1);
		$durationMax = (int) getConfig('individual_training_max_duration_days', 14);
		if ($duration<$durationMin || $duration>$durationMax) throw new Exception('Ungültige Trainingsdauer.');

		if (!isset($types[$type])) {
			throw new Exception(getMessage('individual_training_err_invalid_type'));
		}
		if (!isset($intensities[$intensity])) {
			throw new Exception(getMessage('individual_training_err_invalid_intensity'));
		}

		$csv = trim((string) $parameters['player_ids']);
		$ids = array();
		if (strlen($csv)) {
			$parts = explode(',', $csv);
			foreach ($parts as $part) {
				$pid = (int) trim($part);
				if ($pid > 0) {
					$ids[$pid] = $pid;
				}
			}
		}
		if (!count($ids)) {
			throw new Exception(getMessage('individual_training_err_no_players'));
		}

		$roster = array_column(TrainingCenterService::roster($db,$teamId,$squad,(int)getNowAsTimestamp()),null,'id');
        $scope = $squad === 'youth' ? 'youth' : 'senior';
        $scopeSql = TrainingCenterService::quote($db,$scope);
		$seasonId = self::getCurrentSeasonIdForTeam($db,$teamId);
        if ($squad==='youth') $seasonId=YouthLeagueDataService::getCurrentSeasonId($db);
		$seasonLimit = (int) getConfig('individual_training_season_limit_per_player', 3);
		$cooldownDays = (int) getConfig('individual_training_cooldown_days', 70);
		$start = getNowAsTimestamp();
        $requested=$parameters['start_date']??'';
        if ($requested!=='') {
            if (!is_string($requested)) throw new Exception('Ungültiges Startdatum.');
            [$start,$end]=TrainingPhysicalService::interval($requested,$duration,$start);
        } else $end=$start+$duration*86400;
        $todayStamp=(int)date('Ymd',getNowAsTimestamp());
        if (date('Ymd',$start)>$todayStamp) $todayStamp=0;
		$cooldownUntil = $end + ($cooldownDays * 86400);

        $teamBudget = (int)(TrainingCenterService::rows($db,"SELECT finanz_budget FROM verein WHERE id=$teamId FOR UPDATE")[0]['finanz_budget']??0);
		$totalCost = 0;
		$validated = array();
		foreach ($ids as $pid) {
			if (!isset($roster[$pid]) || $roster[$pid]['injured']) continue;
            $player=$roster[$pid];
            if (!self::eligibleGoal($types[$type],(string)$player['position'])) continue;
            if (TrainingPhysicalService::conflict($db,$scope==='youth',$pid,$start,$end)) {
                throw new Exception($player['name'].' hat für diesen Zeitraum bereits eine Fitness- oder Regenerationsmaßnahme.');
            }
            $existing=TrainingCenterService::rows($db,"SELECT status,cooldown_until,season_id FROM ".self::TABLE."
                WHERE player_scope=$scopeSql AND player_id=$pid AND (status='active' OR status='completed')");
            if (array_filter($existing, static fn($row)=>$row['status']==='active' || (int)$row['cooldown_until']>$start)) continue;
            if ($seasonId>0 && $seasonLimit>0 && count(array_filter($existing,static fn($row)=>(int)$row['season_id']===$seasonId)) >= $seasonLimit) continue;
            if ($intensity==='hard' && ($player['risk']>=2 || $squad==='youth')) continue;
            $profile = $scope==='youth' ? "SELECT strength w_staerke,'u19' team_type FROM youthplayer WHERE id=$pid"
                : "SELECT w_staerke,team_type FROM spieler WHERE id=$pid";
            $player += TrainingCenterService::rows($db,$profile)[0]??[];
			$daily = IndividualTrainingService::computeDailyCost($player, $type, $intensity);
			$cost = $daily * $duration;
			$totalCost += $cost;
			$validated[] = array('player' => $player, 'cost' => $cost);
		}

		if (count($validated)!==count($ids)) {
			throw new Exception(getMessage('individual_training_err_none_eligible'));
		}
		if ($totalCost > $teamBudget) {
			throw new Exception(getMessage('individual_training_err_budget'));
		}

		$typeLabel = $types[$type]['label'];
		foreach ($validated as $item) {
			$player = $item['player'];
			$pid = (int) $player['id'];
			$db->queryInsert(array(
				'player_id' => (string) $pid,
                'player_scope' => $scope,
				'team_id' => (string) $teamId,
				'season_id' => (string) $seasonId,
				'training_type' => (string) $type,
				'intensity' => (string) $intensity,
				'days_total' => (string) $duration,
				'days_processed' => '0',
				'progress_total' => '0',
				'date_start' => (string) $start,
				'date_end' => (string) $end,
				'cooldown_until' => (string) $cooldownUntil,
				'last_processed_day' => (string) $todayStamp,
				'total_cost' => (string) (int) $item['cost'],
                'consumed_cost'=>'0','billing_team_id'=>(string)$teamId,
				'status' => 'active',
				'created_at' => (string) $start,
				'updated_at' => (string) $start
			), IndividualTrainingService::TABLE);
			if ($scope==='senior') $db->queryUpdate(array('einzeltraining' => '1'), 'spieler', 'id = %d', $pid);
			BankAccountDataService::debitAmount($websoccer, $db, $teamId, (int) $item['cost'], 'individual_training_cost_subject', $typeLabel, $scope==='senior'?$pid:0, $scope==='youth'?$pid:0, true);
		}

    }

	public static function processDailyProgress(WebSoccer $websoccer, DbConnection $db) {
		self::ensureSchema($db);
        $now = (int)getNowAsTimestamp();
        $today = (int)date('Ymd',$now);
		$res = $db->querySelect('*', self::TABLE, "status = 'active' AND date_start <= %d AND last_processed_day < %d ORDER BY id ASC", array($now, $today), 5000);
		$rows = array();
		while ($r = $res->fetch_array()) {
			$rows[] = $r;
		}
		$res->free();

        if ($rows) self::requireBilling($db);
        $riskBySquad=[];
        foreach ($rows as $candidate) {
            $id=(int)$candidate['id'];
            TrainingCenterService::atomic($db,static function() use ($db,$websoccer,$id,$today,$now,&$riskBySquad) {
                $training=TrainingCenterService::rows($db,"SELECT * FROM ".self::TABLE." WHERE id=$id AND status='active' AND last_processed_day<$today FOR UPDATE")[0] ?? null;
                if (!$training) return;
                if ((int)$training['days_total'] <= (int)$training['days_processed']) {
                    self::completeTraining($websoccer,$db,$training);
                    return;
                }
                $team=(int)$training['team_id'];
                $youth=$training['player_scope']==='youth';
                $squad=$youth?'youth':((int)(TrainingCenterService::rows($db,"SELECT is_reserve FROM verein WHERE id=$team")[0]['is_reserve']??0)?'reserve':'pro');
                $playerId=(int)$training['player_id'];
                $table=$youth?'youthplayer':'spieler';
                $owner=$youth?'team_id':'verein_id';
                $current=TrainingCenterService::rows($db,"SELECT $owner team_id,verletzt,w_frische FROM $table WHERE id=$playerId FOR UPDATE")[0]??null;
                if (!$current || (int)$current['team_id']!==$team) {
                    self::cancelAndRefundTrainings($websoccer,$db,$team,[$id],'Trainingszentrale',true,$youth?'youth':'senior');
                    if ($current && !$youth) $db->queryUpdate(['einzeltraining'=>'0'],'spieler','id = %d',$playerId);
                    return;
                }
                $start=(new DateTimeImmutable(date('Y-m-d',$now)))->getTimestamp();
                $tomorrow=(new DateTimeImmutable(date('Y-m-d',$now)))->modify('+1 day')->getTimestamp();
                if (TrainingPhysicalService::conflict($db,$youth,$playerId,$now,$now+1) || $current['verletzt'] || $current['w_frische']<55 || TrainingCenterService::calendar($db,$team,$squad,$start,$tomorrow)
                    || (!$youth && TrainingCenterService::camp($db,$team,$start,$tomorrow))) {
                    $db->queryUpdate(['last_processed_day'=>(string)$today,'updated_at'=>(string)$now],self::TABLE,'id = %d',$id);
                    return;
                }
                if (!isset($riskBySquad[$squad][$team])) {
                    $riskBySquad[$squad][$team]=array_column(TrainingCenterService::roster($db,$team,$squad,$now),'risk','id');
                }
                $risk=(int)($riskBySquad[$squad][$team][$playerId]??0);
                if ($training['intensity']==='hard' && $risk>=2) {
                    $db->queryUpdate(['last_processed_day'=>(string)$today,'updated_at'=>(string)$now],self::TABLE,'id = %d',$id);
                    return;
                }
                self::recordSession($websoccer,$db,$training,$today,$now);
                // One light physical adjustment shares the same seven-day load ledger as the team plan.
                $points=['light'=>1,'normal'=>2,'hard'=>4][$training['intensity']]??0;
                $date=TrainingCenterService::quote($db,date('Y-m-d',$now));
                $scope=TrainingCenterService::quote($db,$squad);
                TrainingCenterService::query($db,"INSERT INTO training_center_load VALUES($team,$scope,$playerId,$date,0,$points)");
                TrainingCenterService::query($db,"UPDATE $table SET w_frische=GREATEST(1,w_frische-".(int)ceil($points/2).") WHERE id=$playerId");
            });
        }
	}

    public static function changeIntensity(WebSoccer $env, DbConnection $db, int $team, string $squad, int $id, string $intensity, int $now): void {
        self::requireBilling($db);
        if (!isset(self::getIntensityDefinitions()[$intensity]) || ($squad==='youth' && $intensity==='hard')) {
            throw new Exception('Ungültige Intensität für diese Mannschaft.');
        }
        $scope=$squad==='youth'?'youth':'senior';
        $training=TrainingCenterService::rows($db,"SELECT * FROM ".self::TABLE." WHERE id=$id AND team_id=$team
            AND player_scope='$scope' AND status='active' FOR UPDATE")[0]??null;
        if (!$training) throw new Exception('Dieses Einzeltraining ist nicht mehr aktiv.');
        if ($training['intensity']===$intensity) return;
        $playerId=(int)$training['player_id'];
        $table=$squad==='youth'?'youthplayer':'spieler';
        $owner=$squad==='youth'?'team_id':'verein_id';
        $profile=$squad==='youth'?"strength w_staerke,'u19' team_type":"w_staerke,team_type";
        $player=TrainingCenterService::rows($db,"SELECT $profile,verletzt FROM $table WHERE id=$playerId AND $owner=$team FOR UPDATE")[0]??null;
        if (!$player || $player['verletzt']) throw new Exception('Der Spieler steht zurzeit nicht für Einzeltraining zur Verfügung.');
        $roster=array_column(TrainingCenterService::roster($db,$team,$squad,$now),null,'id');
        if (!isset($roster[$playerId]) || ($intensity==='hard' && $roster[$playerId]['risk']>=2)) {
            throw new Exception('Diese Intensität ist bei der aktuellen Belastung nicht verfügbar.');
        }
        $days=max(1,(int)$training['days_total']);
        $remaining=max(0,$days-(int)$training['days_processed']);
        if (!$remaining) throw new Exception('Dieses Trainingsziel wurde bereits abgeschlossen.');
        $payer=(int)($training['billing_team_id']??$team);
        $consumed=self::consumedCost($training);
        $newTotal=$consumed+self::computeDailyCost($player,$training['training_type'],$intensity)*$remaining;
        $change=$newTotal-(int)$training['total_cost'];
        $budget=(int)(TrainingCenterService::rows($db,"SELECT finanz_budget FROM verein WHERE id=$payer FOR UPDATE")[0]['finanz_budget']??0);
        if ($change>$budget) throw new Exception('Für diese Intensität reicht das Vereinsbudget nicht aus.');
        $references=$squad==='youth'?[0,$playerId]:[$playerId,0];
        if ($change>0) BankAccountDataService::debitAmount($env,$db,$payer,$change,'individual_training_cost_subject','Trainingszentrale',...array_merge($references,[true]));
        if ($change<0) BankAccountDataService::creditAmount($env,$db,$payer,-$change,'individual_training_refund_subject','Trainingszentrale',...array_merge($references,[true]));
        $db->queryUpdate(['intensity'=>$intensity,'total_cost'=>$newTotal,'consumed_cost'=>$consumed,'billing_team_id'=>$payer,'updated_at'=>$now],self::TABLE,'id = %d',$id);
    }

    private static function recordSession(WebSoccer $websoccer,DbConnection $db,array $training,int $today,int $now):void {
        $consumed=self::consumedCost($training);
        $total=(int)$training['total_cost'];
        $days=(int)$training['days_processed'];
        $remaining=max(1,(int)$training['days_total']-$days);
        $consumed+=intdiv(max(0,$total-$consumed),$remaining);
        $db->queryInsert([
            'training_id'=>$training['id'],'player_id'=>$training['player_id'],'day_stamp'=>$today,
            'outcome'=>'session','delta'=>0,'old_value'=>0,'new_value'=>0,'created_at'=>$now,
        ],self::TABLE_LOG);
        $db->queryUpdate(['days_processed'=>$days+1,'consumed_cost'=>$consumed,
            'billing_team_id'=>(int)($training['billing_team_id']??$training['team_id']),
            'last_processed_day'=>$today,'updated_at'=>$now],self::TABLE,'id = %d',(int)$training['id']);
        if ($remaining===1) self::completeTraining($websoccer,$db,$training);
    }

	private static function completeTraining(WebSoccer $websoccer, DbConnection $db, array $training) {
		$trRes = $db->querySelect('id,team_id,player_id,status,cooldown_until,training_type,player_scope', self::TABLE, 'id = %d', (int) $training['id'], 1);
		$currentTraining = $trRes->fetch_array();
		$trRes->free();
		if (!$currentTraining || (string) ($currentTraining['status'] ?? '') !== 'active') {
			return;
		}

		$db->queryUpdate(array(
			'status' => 'completed',
			'updated_at' => (string) getNowAsTimestamp()
		), self::TABLE, 'id = %d', (int) $currentTraining['id']);
        $youth=($currentTraining['player_scope']??'senior')==='youth';
		if (!$youth) $db->queryUpdate(array(
			'einzeltraining' => '0',
			'individual_training_cooldown_until' => (string) (int) $currentTraining['cooldown_until']
		), 'spieler', 'id = %d', (int) $currentTraining['player_id']);

		$teamRes = $db->querySelect('user_id', 'verein', 'id = %d', (int) $currentTraining['team_id'], 1);
		$team = $teamRes->fetch_array();
		$teamRes->free();
		$userId = (int) ($team['user_id'] ?? 0);
		if ($userId > 0) {
			$plRes = $db->querySelect($youth?'firstname vorname,lastname nachname,NULL kunstname':'vorname,nachname,kunstname',
                $youth?'youthplayer':'spieler','id = %d',(int)$currentTraining['player_id'],1);
			$player = $plRes->fetch_array();
			$plRes->free();
			$playerName = '';
			if ($player) {
				$playerName = (string) ($player['kunstname'] ?? '');
				if (!strlen($playerName)) {
					$playerName = trim((string) ($player['vorname'] ?? '') . ' ' . (string) ($player['nachname'] ?? ''));
				}
			}
			if (!strlen($playerName)) {
				$playerName = 'Spieler #' . (int) $currentTraining['player_id'];
			}
			NotificationsDataService::createNotification(
				$websoccer,
				$db,
				$userId,
				'individual_training_notification_completed',
				array(
					'player' => $playerName,
					'type' => (string) ($currentTraining['training_type'] ?? '')
				),
				'individual-training',
				'training',
				null,
				(int) $currentTraining['team_id']
			);
		}
	}

	/**
	 * Cancels active individual trainings and refunds full costs.
	 * Also reverts any already applied standard progress from training logs.
	 *
	 * @param WebSoccer $websoccer
	 * @param DbConnection $db
	 * @param int $teamId
	 * @param array $trainingIds
	 * @param string $sender
	 * @return array cancelled, refunded
	 */
	public static function cancelAndRefundTrainings(WebSoccer $websoccer, DbConnection $db, $teamId, array $trainingIds, $sender = '', bool $insideTransaction=false, string $scope='senior') {
        if (!$insideTransaction) return TrainingCenterService::atomic($db,static fn()=>
            self::cancelAndRefundTrainings($websoccer,$db,$teamId,$trainingIds,$sender,true,$scope));
        self::requireBilling($db);
		self::ensureSchema($db);
		$teamId = (int) $teamId;
		$sender = trim((string) $sender);
		if (!strlen($sender)) {
			$sender = getMessage('individual_training_refund_sender_default');
		}

		$ids = array();
		foreach ($trainingIds as $id) {
			$id = (int) $id;
			if ($id > 0) {
				$ids[$id] = $id;
			}
		}
		if (!count($ids)) {
			return array('cancelled' => 0, 'refunded' => 0);
		}

        $scopeSql=$db->connection->real_escape_string($scope);
        $table=$scope==='youth'?'youthplayer':'spieler';
		$cancelled = 0;
		$refunded = 0;
		foreach ($ids as $trainingId) {
			$res = $db->querySelect('*', self::TABLE, "id = %d AND team_id = %d AND status = 'active' AND player_scope='$scopeSql'".($insideTransaction?' FOR UPDATE':''), array($trainingId, $teamId));
			$training = $res->fetch_array();
			$res->free();
			if (!$training) {
				continue;
			}

			$playerId = (int) $training['player_id'];
            $key=$scope==='youth'?'team_id':'verein_id';
            $owner=$db->querySelect($key.' AS owner',$table,'id = %d'.($insideTransaction?' FOR UPDATE':''),$playerId);
            $person=$owner->fetch_array();
            $owner->free();
            $stillOwned=$person && (int)$person['owner']===$teamId;

			if ($scope==='senior' && $stillOwned) $db->queryUpdate(array(
				'einzeltraining' => '0',
				'individual_training_cooldown_until' => '0'
			), 'spieler', 'id = %d', $playerId);

            $consumed=self::consumedCost($training);
            $payer=(int)($training['billing_team_id']??$teamId);
            $db->queryUpdate(['status'=>'cancelled','consumed_cost'=>$consumed,'billing_team_id'=>$payer,
                'updated_at'=>(int)getNowAsTimestamp()],self::TABLE,'id = %d',$trainingId);
            $refund=max(0,(int)$training['total_cost']-$consumed);
			if ($refund > 0) {
				BankAccountDataService::creditAmount(
					$websoccer,
					$db,
					$payer,
					$refund,
					'individual_training_refund_subject',
					$sender,
					$scope==='senior'?$playerId:0,
					$scope==='youth'?$playerId:0,
					$insideTransaction
				);
				$refunded += $refund;
			}
			$cancelled++;
		}

		return array('cancelled' => $cancelled, 'refunded' => $refunded);
	}
}

?>
