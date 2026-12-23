<?php

class StadiumFinalHostingService {
	const T_BID = 'stadium_final_bid';
	const T_HOST = 'stadium_final_host';
	const T_OVERRIDE = 'stadium_final_host_override';
	const T_RUNTIME = 'stadium_final_host_runtime';

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `" . self::T_BID . "` (
			`id` int(10) NOT NULL AUTO_INCREMENT,
			`season_id` int(10) NOT NULL DEFAULT 0,
			`team_id` int(10) NOT NULL DEFAULT 0,
			`competition_code` varchar(8) NOT NULL DEFAULT '',
			`bid_fee` int(11) NOT NULL DEFAULT 0,
			`status` varchar(16) NOT NULL DEFAULT 'pending',
			`score` decimal(8,2) NOT NULL DEFAULT 0.00,
			`created_at` int(11) NOT NULL DEFAULT 0,
			`updated_at` int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uniq_sf_bid` (`season_id`,`team_id`),
			KEY `idx_sf_bid` (`season_id`,`competition_code`,`status`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `" . self::T_HOST . "` (
			`id` int(10) NOT NULL AUTO_INCREMENT,
			`season_id` int(10) NOT NULL DEFAULT 0,
			`competition_code` varchar(8) NOT NULL DEFAULT '',
			`team_id` int(10) NOT NULL DEFAULT 0,
			`stadium_id` int(10) NOT NULL DEFAULT 0,
			`awarded_by` varchar(16) NOT NULL DEFAULT 'auto',
			`created_at` int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uniq_sf_host` (`season_id`,`competition_code`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `" . self::T_OVERRIDE . "` (
			`id` int(10) NOT NULL AUTO_INCREMENT,
			`season_id` int(10) NOT NULL DEFAULT 0,
			`competition_code` varchar(8) NOT NULL DEFAULT '',
			`team_id` int(10) NOT NULL DEFAULT 0,
			`created_at` int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uniq_sf_override` (`season_id`,`competition_code`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `" . self::T_RUNTIME . "` (
			`runtime_key` varchar(64) NOT NULL,
			`runtime_value` varchar(255) NOT NULL DEFAULT '',
			PRIMARY KEY (`runtime_key`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
	}

	public static function getDefs() {
		return array(
			'nc' => array('label'=>'Nationaler Pokal','cap'=>(int)getConfig('stadium_final_nc_capacity_min',25000),'infra'=>(int)getConfig('stadium_final_nc_infra_min',2),'fee'=>(int)getConfig('stadium_final_nc_bid_fee',1000000),'prize'=>(int)getConfig('stadium_final_nc_prize',4000000)),
			'cl' => array('label' => (string) getConfig('intcomp_cl_name', 'Champions League'), 'cap' => (int) getConfig('stadium_final_cl_capacity_min', 60000), 'infra' => (int) getConfig('stadium_final_cl_infra_min', 3), 'fee' => (int) getConfig('stadium_final_cl_bid_fee', 5000000), 'prize' => (int) getConfig('stadium_final_cl_prize', 15000000)),
			'el' => array('label' => (string) getConfig('intcomp_el_name', 'Europa League'), 'cap' => (int) getConfig('stadium_final_el_capacity_min', 40000), 'infra' => (int) getConfig('stadium_final_el_infra_min', 2), 'fee' => (int) getConfig('stadium_final_el_bid_fee', 3000000), 'prize' => (int) getConfig('stadium_final_el_prize', 8000000)),
			'ecl' => array('label'=>(string)getConfig('intcomp_ecl_name','Conference League'),'cap'=>(int)getConfig('stadium_final_ecl_capacity_min',30000),'infra'=>(int)getConfig('stadium_final_ecl_infra_min',2),'fee'=>(int)getConfig('stadium_final_ecl_bid_fee',1500000),'prize'=>(int)getConfig('stadium_final_ecl_prize',5000000)),
			'sc' => array('label' => (string) getConfig('intcomp_supercup_name', 'Super Cup'), 'cap' => (int) getConfig('stadium_final_sc_capacity_min', 30000), 'infra' => (int) getConfig('stadium_final_sc_infra_min', 2), 'fee' => (int) getConfig('stadium_final_sc_bid_fee', 1500000), 'prize' => (int) getConfig('stadium_final_sc_prize', 4000000))
		);
	}

	public static function domesticSeason(DbConnection $db,int $season): int {
		if (!$season) return 0;
		$ids = implode(',',SeasonCycleService::seasonIds($db,$season));
		$result = $db->querySelect('S.id','saison S JOIN liga L ON L.id=S.liga_id JOIN saison Source ON Source.id=' . $season .
			' JOIN liga Origin ON Origin.id=Source.liga_id',
			"S.id IN ($ids) AND L.land=Origin.land AND L.national_cup_eligible=1 AND L.is_reserve=0 ORDER BY L.league_level,L.id",[],1);
		$row = $result->fetch_assoc();
		$result->free();
		return (int)($row['id'] ?? 0);
	}

	public static function domesticVenue(DbConnection $db,int $season,int $home,int $guest): int {
		$anchor = self::domesticSeason($db,$season);
		if (!$anchor) return 0;
		try {
			$result = $db->connection->query("SELECT H.stadium_id FROM stadium_final_host H JOIN stadion S ON S.id=H.stadium_id
				WHERE H.season_id=$anchor AND H.competition_code='nc' AND H.team_id NOT IN ($home,$guest) LIMIT 1");
		} catch (mysqli_sql_exception $error) {
			if ((int)$error->getCode() === 1146) return 0;
			throw $error;
		}
		if (!$result) return 0;
		$row = $result->fetch_assoc();
		$result->free();
		return (int)($row['stadium_id'] ?? 0);
	}

	private static function getOpenSeason(DbConnection $db, $leagueId) {
		$r = $db->querySelect('id,name', 'saison', "liga_id = %d AND beendet = '0' ORDER BY id DESC", (int) $leagueId, 1);
		$row = $r->fetch_array();
		$r->free();
		return $row ? $row : null;
	}

	private static function infraLevel(DbConnection $db, $teamId) {
        if (CampusFacilityOperations::ready($db)) return min(CampusCenterEffects::licensing($db,(int)$teamId));
		$areas = array('media' => 0, 'floodlight' => 0, 'security' => 0, 'ambience' => 0, 'parking' => 0, 'transport' => 0);
		$sql = "SELECT B.infra_area, MAX(B.infra_level) AS max_level
				FROM buildings_of_team AS T
				INNER JOIN stadiumbuilding AS B ON B.id = T.building_id
				WHERE T.team_id = " . (int) $teamId . " AND T.construction_deadline < " . (int) getNowAsTimestamp() . "
				  AND B.infra_area IS NOT NULL AND B.infra_area != ''
				GROUP BY B.infra_area";
		$res = @$db->connection->query($sql);
		if ($res) {
			while ($row = $res->fetch_assoc()) {
				$area = (string) ($row['infra_area'] ?? '');
				if (isset($areas[$area])) $areas[$area] = max(0, (int) ($row['max_level'] ?? 0));
			}
			$res->free();
		}
		return min($areas);
	}

	private static function eligibilityData(WebSoccer $websoccer, DbConnection $db, $teamId) {
		$r = $db->querySelect('id,name,liga_id', 'verein', 'id = %d AND status = 1 AND nationalteam != \'1\'', (int) $teamId, 1);
		$team = $r->fetch_array();
		$r->free();
		if (!$team) return null;
		$stadium = StadiumsDataService::getStadiumByTeamId($websoccer, $db, (int) $teamId);
		if (!$stadium) return null;
		$capacity = (int) $stadium['places_stands'] + (int) $stadium['places_seats'] + (int) $stadium['places_stands_grand'] + (int) $stadium['places_seats_grand'] + (int) $stadium['places_vip'];
		$construction = StadiumsDataService::getCurrentConstructionOrderOfTeam($websoccer, $db, (int) $teamId);
		$modular = class_exists('StadiumExpansionDataService') ? StadiumExpansionDataService::getActiveProject($db, (int) $teamId) : null;
		$insolv = class_exists('FederationFinanceOrderService') ? FederationFinanceOrderService::isInsolvencyAdminActive($db, (int) $teamId) : false;
		return array(
			'team' => $team,
			'stadium' => $stadium,
			'capacity' => $capacity,
			'infra' => self::infraLevel($db, (int) $teamId),
			'no_construction' => (!$construction && !$modular),
			'not_insolvent' => !$insolv
		);
	}

	private static function getBid(DbConnection $db, $seasonId, $teamId) {
		$r = $db->querySelect('id,competition_code,status', self::T_BID, 'season_id = %d AND team_id = %d', array((int) $seasonId, (int) $teamId), 1);
		$row = $r->fetch_array();
		$r->free();
		return $row ? $row : null;
	}

	private static function checkEligibility(WebSoccer $websoccer, DbConnection $db, $teamId, $seasonId, $compCode, array $def) {
		$d = self::eligibilityData($websoccer, $db, $teamId);
		if (!$d) return array('ok' => false, 'reason' => 'stadium_final_err_no_data');
		if ((int) $d['capacity'] < (int) $def['cap']) return array('ok' => false, 'reason' => 'stadium_final_err_capacity');
		if ((int) $d['infra'] < (int) $def['infra']) return array('ok' => false, 'reason' => 'stadium_final_err_infra');
		if (empty($d['no_construction'])) return array('ok' => false, 'reason' => 'stadium_final_err_construction');
		if (empty($d['not_insolvent'])) return array('ok' => false, 'reason' => 'stadium_final_err_insolvency');
		$existing = self::getBid($db, $seasonId, $teamId);
		if ($existing && (string) ($existing['competition_code'] ?? '') !== (string) $compCode) return array('ok' => false, 'reason' => 'stadium_final_err_one_competition');
		return array('ok' => true, 'reason' => '');
	}

	public static function getTeamDashboard(WebSoccer $websoccer, DbConnection $db, $teamId) {
		self::ensureSchema($db);
		$r = $db->querySelect('liga_id', 'verein', 'id = %d', (int) $teamId, 1);
		$t = $r->fetch_array();
		$r->free();
		$season = self::getOpenSeason($db, (int) ($t['liga_id'] ?? 0));
		$seasonId = (int) ($season['id'] ?? 0);
		$defs = self::getDefs();
		$existing = self::getBid($db, $seasonId, $teamId);
		$eligData = self::eligibilityData($websoccer, $db, $teamId);
		$overview = array(
			'stadium_name' => (string) (($eligData && isset($eligData['stadium']['name'])) ? $eligData['stadium']['name'] : ''),
			'capacity' => (int) (($eligData && isset($eligData['capacity'])) ? $eligData['capacity'] : 0),
			'infra' => (int) (($eligData && isset($eligData['infra'])) ? $eligData['infra'] : 0),
			'no_construction' => !empty($eligData['no_construction']),
			'not_insolvent' => !empty($eligData['not_insolvent'])
		);
		$rows = array();
		foreach ($defs as $code => $def) {
			$bidSeason = $code === 'nc' ? self::domesticSeason($db,$seasonId) : $seasonId;
			$bid = $bidSeason === $seasonId ? $existing : ($bidSeason ? self::getBid($db,$bidSeason,$teamId) : null);
			$el = $bidSeason ? self::checkEligibility($websoccer,$db,$teamId,$bidSeason,$code,$def)
				: ['ok'=>false,'reason'=>'stadium_final_err_no_open_season'];
			$applied = ($bid && (string) ($bid['competition_code'] ?? '') === (string) $code);
			$critCapacity = ($overview['capacity'] >= (int) $def['cap']);
			$critInfra = ($overview['infra'] >= (int) $def['infra']);
			$critClubStatus = ($overview['no_construction'] && $overview['not_insolvent']);
			$criteriaMet = (int) $critCapacity + (int) $critInfra + (int) $critClubStatus;
			$rows[] = array(
				'code' => $code,
				'label' => (string) $def['label'],
				'capacity_min' => (int) $def['cap'],
				'infra_min' => (int) $def['infra'],
				'fee' => (int) $def['fee'],
				'prize' => (int) $def['prize'],
				'eligible' => !empty($el['ok']),
				'reason' => (string) $el['reason'],
				'applied' => $applied,
				'status' => $applied ? (string) ($bid['status'] ?? 'pending') : '',
				'criteria_met' => $criteriaMet,
				'criteria_total' => 3,
				'criterion_capacity' => $critCapacity,
				'criterion_infra' => $critInfra,
				'criterion_club_status' => $critClubStatus
			);
		}
		$topApplicants = array();
		$ar = $db->querySelect('B.team_id,B.competition_code,V.name AS team_name', self::T_BID . ' AS B INNER JOIN verein AS V ON V.id = B.team_id', "B.season_id = %d AND B.status = 'pending' ORDER BY B.id ASC", (int) $seasonId, 100);
		while ($a = $ar->fetch_array()) $topApplicants[] = $a;
		$ar->free();
		$latestResult = null;
		$rr = $db->querySelect('B.competition_code,B.status,B.updated_at,S.name AS season_name', self::T_BID . ' AS B INNER JOIN saison AS S ON S.id = B.season_id', 'B.team_id = %d AND B.status IN (\'won\',\'lost\') ORDER BY B.updated_at DESC, B.id DESC', (int) $teamId, 1);
		$lr = $rr->fetch_array();
		$rr->free();
		if ($lr) $latestResult = $lr;
		return array('enabled' => true, 'season_id' => $seasonId, 'season_name' => (string) ($season['name'] ?? ''), 'rows' => $rows, 'overview' => $overview, 'existing_bid' => $existing, 'top_applicants' => $topApplicants, 'latest_result' => $latestResult);
	}

	public static function applyBid(WebSoccer $websoccer, DbConnection $db, $teamId, $competitionCode) {
		self::ensureSchema($db);
		$competitionCode = strtolower(trim((string) $competitionCode));
		$defs = self::getDefs();
		if (!isset($defs[$competitionCode])) {
			throw new Exception(getMessage('stadium_final_err_invalid_competition'));
		}
		$db->connection->begin_transaction();
		try {
		$r = $db->querySelect('liga_id,name,finanz_budget', 'verein', 'id = %d FOR UPDATE', (int) $teamId);
		$team = $r->fetch_array();
		$r->free();
		if (!$team) {
			throw new Exception(getMessage('feature_requires_team'));
		}
		$season = self::getOpenSeason($db, (int) ($team['liga_id'] ?? 0));
		$seasonId = (int) ($season['id'] ?? 0);
		if ($competitionCode === 'nc') $seasonId = self::domesticSeason($db,$seasonId);
		if ($seasonId < 1) {
			throw new Exception(getMessage('stadium_final_err_no_open_season'));
		}
		if (self::getBid($db,$seasonId,$teamId)) throw new RuntimeException('Für diese Saison liegt bereits eine Finalbewerbung vor.');
		$def = $defs[$competitionCode];
		$eligibility = self::checkEligibility($websoccer, $db, $teamId, $seasonId, $competitionCode, $def);
		if (empty($eligibility['ok'])) {
			throw new Exception(getMessage((string) $eligibility['reason']));
		}
		$fee = (int) $def['fee'];
		if ((int)$team['finanz_budget'] < $fee) throw new RuntimeException('Das Vereinsbudget deckt die Bewerbungsgebühr nicht.');
		if ($fee > 0) {
			BankAccountDataService::bookDebit($websoccer,$db,(int)$teamId,$fee,'stadium_final_bid_fee_subject',(string)$def['label'],
				['season_id'=>$seasonId,'source_system'=>'stadium','idempotency_key'=>'stadium:bid:' . $teamId . ':' . $seasonId],true);
		}
			$db->queryInsert(array(
				'season_id' => (string) $seasonId,
				'team_id' => (string) (int) $teamId,
				'competition_code' => (string) $competitionCode,
				'bid_fee' => (string) $fee,
				'status' => 'pending',
				'score' => '0',
				'created_at' => (string) getNowAsTimestamp(),
				'updated_at' => (string) getNowAsTimestamp()
			), self::T_BID);
		$db->connection->commit();
		} catch (Throwable $error) {
			$db->connection->rollback();
			throw $error;
		}
		return array('season_id' => $seasonId, 'competition_code' => $competitionCode, 'competition_label' => (string) $def['label']);
	}

	private static function computeBidScore(array $def, array $teamRow, array $eligibility) {
		$capMin = max(1, (int) $def['cap']);
		$infraMin = max(1, (int) $def['infra']);
		$capacity = max(0, (int) ($eligibility['capacity'] ?? 0));
		$infra = max(0, (int) ($eligibility['infra'] ?? 0));
		$capacityFactor = min(1.8, $capacity / $capMin);
		$infraFactor = min(2.0, $infra / $infraMin);
		$fansRaw = max(0, (int) ($teamRow['fans'] ?? 0));
		$fansFactor = min(1.25, 0.85 + ($fansRaw / 200000.0));
		$prestigeRaw = max(0, (int) ($teamRow['prestige'] ?? 0));
		$prestigeFactor = min(1.30, 0.80 + ($prestigeRaw / 100.0));
		$randomFactor = mt_rand(80, 125) / 100.0;
		$score = ($capacityFactor * 0.45 + $infraFactor * 0.30 + $fansFactor * 0.15 + $prestigeFactor * 0.10) * $randomFactor * 100.0;
		return round($score, 2);
	}

	private static function getTargetSeasonAfterCompleted(DbConnection $db, $completedSeasonId, $leagueId) {
		$r = $db->querySelect('id', 'saison', 'liga_id = %d AND id > %d ORDER BY id ASC', [(int)$leagueId,(int)$completedSeasonId], 1);
		$row = $r->fetch_array();
		$r->free();
		if ($row && (int) ($row['id'] ?? 0) > 0) {
			return (int) $row['id'];
		}
		return 0;
	}

	public static function processSeasonStart(WebSoccer $websoccer, DbConnection $db, int $seasonId, int $leagueId): void {
		$result = $db->querySelect('id','saison',"liga_id=%d AND id<%d AND beendet='1' ORDER BY id DESC",[$leagueId,$seasonId],1);
		$previous = (int)($result->fetch_assoc()['id'] ?? 0);
		$result->free();
		if (!$previous) return;
		try {
			self::processSeasonEnd($websoccer,$db,$previous,$leagueId);
		} catch (Throwable $error) {
			error_log('Stadion-Finalvergabe für Saison ' . $seasonId . ': ' . $error->getMessage());
		}
	}

	public static function processSeasonEnd(WebSoccer $websoccer, DbConnection $db, $completedSeasonId, $leagueId, bool $transactional = false) {
		self::ensureSchema($db);
		$completedSeasonId = (int) $completedSeasonId;
		if ($completedSeasonId < 1) return;
		$leagueId = (int) $leagueId;
		$targetSeasonId = self::getTargetSeasonAfterCompleted($db, $completedSeasonId, $leagueId);
		if ($targetSeasonId < 1) return;
		$domesticSeason = self::domesticSeason($db,$completedSeasonId);
		$notifications = [];
		if (!$transactional) $db->connection->begin_transaction();
		try {
			$lock = $db->querySelect('id','saison','id=%d FOR UPDATE',[$targetSeasonId]);
			$lock->free();
			foreach (self::getDefs() as $code => $def) {
			if ($code === 'nc' && $domesticSeason !== $completedSeasonId) continue;
			$awarded = $db->querySelect('id',self::T_HOST,"season_id=%d AND competition_code='%s'",[$targetSeasonId,$code],1);
			$hasHost = (bool)$awarded->fetch_assoc();
			$awarded->free();
			if ($hasHost) continue;
			$override = $db->querySelect('team_id', self::T_OVERRIDE, "season_id = %d AND competition_code = '%s'", array($completedSeasonId, $code), 1);
			$ovr = $override->fetch_array();
			$override->free();
			$winnerTeamId = (int) ($ovr['team_id'] ?? 0);
			$awardedBy = $winnerTeamId > 0 ? 'admin' : 'auto';
			if ($winnerTeamId < 1) {
				$bids = $db->querySelect('id,team_id', self::T_BID, "season_id = %d AND competition_code = '%s' AND status = 'pending' ORDER BY id ASC", array($completedSeasonId, $code), 1000);
				$scored = array();
				while ($bid = $bids->fetch_array()) {
					$teamId = (int) ($bid['team_id'] ?? 0);
					if ($teamId < 1) continue;
					$eligibility = self::eligibilityData($websoccer, $db, $teamId);
					if (!$eligibility || $eligibility['capacity'] < $def['cap'] || $eligibility['infra'] < $def['infra']) continue;
					$teamRes = $db->querySelect('*', 'verein', 'id = %d', $teamId, 1);
					$teamRow = $teamRes->fetch_array();
					$teamRes->free();
					$score = self::computeBidScore($def, ($teamRow ? $teamRow : array()), $eligibility);
					$scored[] = array('team_id' => $teamId, 'score' => $score, 'bid_id' => (int) ($bid['id'] ?? 0));
				}
				$bids->free();
				if (count($scored)) {
					usort($scored, function($a, $b) {
						if ((float) $a['score'] === (float) $b['score']) return 0;
						return ((float) $a['score'] > (float) $b['score']) ? -1 : 1;
					});
					$winnerTeamId = (int) $scored[0]['team_id'];
				}
				foreach ($scored as $row) {
					$db->queryUpdate(array(
						'score' => (string) (float) $row['score'],
						'status' => ((int) $row['team_id'] === $winnerTeamId) ? 'won' : 'lost',
						'updated_at' => (string) getNowAsTimestamp()
					), self::T_BID, 'id = %d', (int) $row['bid_id']);
				}
			} else {
				$db->queryUpdate(array(
					'status' => 'lost',
					'updated_at' => (string) getNowAsTimestamp()
				), self::T_BID, "season_id = %d AND competition_code = '%s'", array($completedSeasonId, $code));
				$db->queryUpdate(array(
					'status' => 'won',
					'updated_at' => (string) getNowAsTimestamp()
				), self::T_BID, "season_id = %d AND competition_code = '%s' AND team_id = %d", array($completedSeasonId, $code, $winnerTeamId));
			}
			if ($winnerTeamId > 0) {
				$stadRes = $db->querySelect('stadion_id', 'verein', 'id = %d', $winnerTeamId, 1);
				$stadRow = $stadRes->fetch_array();
				$stadRes->free();
				$stadiumId = (int) ($stadRow['stadion_id'] ?? 0);
				if (!$stadiumId) continue;
				$exists = $db->querySelect('id', self::T_HOST, "season_id = %d AND competition_code = '%s'", array($targetSeasonId, $code), 1);
				$existingHost = $exists->fetch_array();
				$exists->free();
				if ($existingHost) {
					$db->queryUpdate(array(
						'team_id' => (string) $winnerTeamId,
						'stadium_id' => (string) $stadiumId,
						'awarded_by' => $awardedBy,
						'created_at' => (string) getNowAsTimestamp()
					), self::T_HOST, 'id = %d', (int) $existingHost['id']);
				} else {
					$db->queryInsert(array(
						'season_id' => (string) $targetSeasonId,
						'competition_code' => (string) $code,
						'team_id' => (string) $winnerTeamId,
						'stadium_id' => (string) $stadiumId,
						'awarded_by' => $awardedBy,
						'created_at' => (string) getNowAsTimestamp()
					), self::T_HOST);
				}
				$prize = (int) ($def['prize'] ?? 0);
				if ($prize > 0 && !$existingHost) {
					$credited = BankAccountDataService::bookCredit($websoccer,$db,$winnerTeamId,$prize,
						'stadium_final_host_reward_subject',(string)$def['label'],['season_id'=>$targetSeasonId,'source_system'=>'stadium',
							'idempotency_key'=>'stadium:final-award:' . $targetSeasonId . ':' . $code],true);
					if ($credited) {
						$user = $db->querySelect('user_id','verein','id=%d',[$winnerTeamId],1);
						$manager = (int)($user->fetch_assoc()['user_id'] ?? 0);
						$user->free();
						if ($manager) $notifications[] = [$manager,(string)$def['label'],$winnerTeamId];
					}
				}
			}
			}
			if (!$transactional) $db->connection->commit();
		} catch (Throwable $error) {
			if (!$transactional) $db->connection->rollback();
			throw $error;
		}
		foreach ($notifications as [$manager,$competition,$teamId]) {
			NotificationsDataService::createNotification($websoccer,$db,$manager,'stadium_center_final_awarded',
				['competition'=>$competition],'stadium','stadium',null,$teamId);
		}
	}

	public static function getAdminOverview(DbConnection $db, $seasonId = 0) {
		self::ensureSchema($db);
		$seasonId = (int) $seasonId;
		if ($seasonId < 1) {
			$r = $db->querySelect('id', 'saison', "beendet = '0' ORDER BY id DESC", array(), 1);
			$row = $r->fetch_array();
			$r->free();
			$seasonId = (int) ($row['id'] ?? 0);
		}
		$out = array('season_id' => $seasonId, 'bids' => array(), 'hosts' => array());
		if ($seasonId < 1) return $out;
		$br = $db->querySelect('B.id,B.team_id,B.competition_code,B.bid_fee,B.status,B.score,V.name AS team_name,S.name AS season_name', self::T_BID . ' AS B INNER JOIN verein AS V ON V.id = B.team_id INNER JOIN saison AS S ON S.id = B.season_id', 'B.season_id = %d ORDER BY B.competition_code ASC, B.score DESC, B.id ASC', $seasonId, 2000);
		while ($row = $br->fetch_array()) $out['bids'][] = $row;
		$br->free();
		$hr = $db->querySelect('H.season_id,H.competition_code,H.team_id,H.awarded_by,V.name AS team_name,S.name AS season_name', self::T_HOST . ' AS H INNER JOIN verein AS V ON V.id = H.team_id INNER JOIN saison AS S ON S.id = H.season_id', 'H.season_id = %d ORDER BY H.competition_code ASC', $seasonId, 100);
		while ($row = $hr->fetch_array()) $out['hosts'][] = $row;
		$hr->free();
		return $out;
	}

	public static function setAdminOverride(DbConnection $db, $seasonId, $competitionCode, $teamId) {
		self::ensureSchema($db);
		$seasonId = (int) $seasonId;
		$teamId = (int) $teamId;
		$competitionCode = strtolower(trim((string) $competitionCode));
		$defs = self::getDefs();
		if ($seasonId < 1 || !isset($defs[$competitionCode])) return;
		$exists = $db->querySelect('id', self::T_OVERRIDE, "season_id = %d AND competition_code = '%s'", array($seasonId, $competitionCode), 1);
		$row = $exists->fetch_array();
		$exists->free();
		if ($row) {
			$db->queryUpdate(array('team_id' => (string) $teamId, 'created_at' => (string) getNowAsTimestamp()), self::T_OVERRIDE, 'id = %d', (int) $row['id']);
		} else {
			$db->queryInsert(array(
				'season_id' => (string) $seasonId,
				'competition_code' => (string) $competitionCode,
				'team_id' => (string) $teamId,
				'created_at' => (string) getNowAsTimestamp()
			), self::T_OVERRIDE);
		}
	}
}

?>
