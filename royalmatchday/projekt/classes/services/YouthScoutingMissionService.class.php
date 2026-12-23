<?php

class YouthScoutingMissionService {
	const TABLE_MISSION = 'youth_scout_mission';
	const TABLE_CANDIDATE = 'youth_scout_candidate';
	const TABLE_SCOUT_POOL = 'youth_scout_pool';
	const TABLE_SOURCES = 'youth_scout_country_source';

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (class_exists('DatabaseMigrationService')
				&& DatabaseMigrationService::shouldSkipLegacyRuntimeSchema($db)) {
			return;
		}
		$db->executeQuery(
			"CREATE TABLE IF NOT EXISTS `" . self::TABLE_MISSION . "` (
				`id` int(11) NOT NULL AUTO_INCREMENT,
				`team_id` int(11) NOT NULL,
				`scout_id` int(11) NOT NULL,
				`country` varchar(64) NOT NULL,
				`duration_key` varchar(16) NOT NULL DEFAULT 'medium',
				`started_at` int(11) NOT NULL,
				`due_at` int(11) NOT NULL,
				`status` varchar(32) NOT NULL DEFAULT 'running',
				`found_flag` tinyint(1) NOT NULL DEFAULT 0,
				`fee_paid` int(11) NOT NULL DEFAULT 0,
				`created_player_id` int(11) DEFAULT NULL,
				`resolved_at` int(11) DEFAULT NULL,
				PRIMARY KEY (`id`),
				KEY `idx_team_status` (`team_id`,`status`),
				KEY `idx_due` (`due_at`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
		);
		$db->executeQuery(
			"CREATE TABLE IF NOT EXISTS `" . self::TABLE_CANDIDATE . "` (
				`id` int(11) NOT NULL AUTO_INCREMENT,
				`mission_id` int(11) NOT NULL,
				`sort_order` int(11) NOT NULL DEFAULT 0,
				`country` varchar(64) NOT NULL,
				`position` varchar(32) NOT NULL,
				`age_est` varchar(24) DEFAULT NULL,
				`strength_est_min` int(11) NOT NULL DEFAULT 1,
				`strength_est_max` int(11) NOT NULL DEFAULT 1,
				`potential_stars` int(11) NOT NULL DEFAULT 1,
				`archetype` varchar(32) NOT NULL DEFAULT 'rohdiamant',
				`scout_comment` varchar(255) DEFAULT NULL,
				`firstname` varchar(64) NOT NULL,
				`lastname` varchar(64) NOT NULL,
				`age_true` int(11) NOT NULL,
				`strength_true` int(11) NOT NULL,
				`potential_true` int(11) NOT NULL,
				`decision` varchar(16) NOT NULL DEFAULT 'open',
				`created_player_id` int(11) DEFAULT NULL,
				PRIMARY KEY (`id`),
				KEY `idx_mission` (`mission_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
		);
		$db->executeQuery(
			"CREATE TABLE IF NOT EXISTS `" . self::TABLE_SCOUT_POOL . "` (
				`id` int(11) NOT NULL AUTO_INCREMENT,
				`team_id` int(11) NOT NULL,
				`scout_id` int(11) NOT NULL,
				`slot_no` int(11) NOT NULL DEFAULT 0,
				`created_at` int(11) NOT NULL,
				PRIMARY KEY (`id`),
				KEY `idx_team_slot` (`team_id`,`slot_no`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
		);
		$db->executeQuery(
			"CREATE TABLE IF NOT EXISTS `" . self::TABLE_SOURCES . "` (
				`id` int(11) NOT NULL AUTO_INCREMENT,
				`country` varchar(64) NOT NULL,
				`source_type` varchar(16) NOT NULL DEFAULT 'country',
				`source_url` varchar(1024) NOT NULL,
				`min_age` int(11) NOT NULL DEFAULT 0,
				`max_age` int(11) NOT NULL DEFAULT 0,
				`active` tinyint(1) NOT NULL DEFAULT 1,
				`created_at` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				KEY `idx_country_active` (`country`,`active`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
		);
		self::addColumnIfMissing($db, self::TABLE_SOURCES, 'source_type', "VARCHAR(16) NOT NULL DEFAULT 'country'");
		self::addColumnIfMissing($db, self::TABLE_SOURCES, 'min_age', "INT(11) NOT NULL DEFAULT 0");
		self::addColumnIfMissing($db, self::TABLE_SOURCES, 'max_age', "INT(11) NOT NULL DEFAULT 0");
		self::addColumnIfMissing($db, self::TABLE_MISSION, 'duration_days', "INT(11) NOT NULL DEFAULT 0");
		self::addColumnIfMissing($db, self::TABLE_MISSION, 'position_group', "VARCHAR(20) NOT NULL DEFAULT 'random'");
		self::addColumnIfMissing($db, self::TABLE_MISSION, 'search_focus', "VARCHAR(24) NOT NULL DEFAULT 'talent'");

		self::ensureScoutColumns($db);
		self::ensureCandidateColumns($db);
		// Adminänderungen an den Tagen gelten auch für noch laufende Aufträge.
		// duration_days hält danach den tatsächlich verwendeten Wert dauerhaft fest.
		$profiles=self::durationProfiles();foreach($profiles as $key=>$profile){$days=max(0,(int)$profile['days']);@$db->connection->query("UPDATE `".self::TABLE_MISSION."` SET `duration_days`=".$days.",`due_at`=`started_at`+".($days*86400)." WHERE `status`='running' AND `duration_key`='".$db->connection->real_escape_string($key)."' AND (`duration_days`<>".$days." OR `due_at`<>`started_at`+".($days*86400).")");}
	}

	public static function durationProfiles() {
		// Der Adminwert 0 ist bewusst erlaubt: Der Auftrag wird dann sofort
		// fällig, kostet 0 Tagesgebühren und wird beim nächsten Seitenaufruf
		// als fertiger Bericht verarbeitet.
		$shortDays = self::cfgInt('youth_scouting_days_short', 3, 0, 30, true);
		$midDays = self::cfgInt('youth_scouting_days_medium', 7, 0, 45, true);
		$longDays = self::cfgInt('youth_scouting_days_long', 14, 0, 60, true);
		$intensiveDays = self::cfgInt('youth_scouting_days_intensive', 21, 0, 90, true);
		$shortMin = self::cfgInt('youth_scouting_short_min_finds', 1, 1, 3);
		$shortMax = self::cfgInt('youth_scouting_short_max_finds', 2, 1, 3);
		// A seven-day order should be meaningful without flooding a club with
		// prospects. Cap old saved admin values here as well as in the default.
		$midMin = self::cfgInt('youth_scouting_medium_min_finds', 1, 1, 2);
		$midMax = self::cfgInt('youth_scouting_medium_max_finds', 2, 1, 2);
		$longMin = self::cfgInt('youth_scouting_long_min_finds', 2, 1, 3);
		$longMax = self::cfgInt('youth_scouting_long_max_finds', 3, 1, 3);
		$intensiveMin = self::cfgInt('youth_scouting_intensive_min_finds', 3, 1, 4);
		$intensiveMax = self::cfgInt('youth_scouting_intensive_max_finds', 4, 1, 4);if($intensiveMax<$intensiveMin)$intensiveMax=$intensiveMin;
		if ($shortMax < $shortMin) { $shortMax = $shortMin; }
		if ($midMax < $midMin) { $midMax = $midMin; }
		if ($longMax < $longMin) { $longMax = $longMin; }
		return array(
			'short' => array('days' => max(0, $shortDays), 'quality' => 0.88, 'fee' => 1.00, 'min_candidates' => $shortMin, 'max_candidates' => $shortMax),
			'medium' => array('days' => max(0, $midDays), 'quality' => 1.00, 'fee' => 1.35, 'min_candidates' => $midMin, 'max_candidates' => $midMax),
			'long' => array('days' => max(0, $longDays), 'quality' => 1.12, 'fee' => 1.75, 'min_candidates' => $longMin, 'max_candidates' => $longMax),
			'intensive' => array('days' => max(0, $intensiveDays), 'quality' => 1.22, 'fee' => 2.25, 'min_candidates' => $intensiveMin, 'max_candidates' => $intensiveMax),
		);
	}

	public static function normalizePositionGroup($value) {
		$key = strtolower(trim((string) $value));
		$aliases = array('torwart'=>'goalkeeper','tor'=>'goalkeeper','abwehr'=>'defense','mittelfeld'=>'midfield','sturm'=>'attack');
		if (isset($aliases[$key])) $key = $aliases[$key];
		return in_array($key, array('random','goalkeeper','defense','midfield','attack'), true) ? $key : 'random';
	}

	public static function normalizeSearchFocus($value) {
		$key = strtolower(trim((string) $value));
		return in_array($key, array('talent','marketvalue','athletic','technical','mentality','immediate','wonderkid'), true) ? $key : 'talent';
	}

	public static function normalizeDuration($duration) {
		$key = strtolower(trim((string) $duration));
		$profiles = self::durationProfiles();
		return isset($profiles[$key]) ? $key : 'medium';
	}

	public static function hasActiveMission(DbConnection $db, $clubId) {
		self::ensureSchema($db);
		$result = $db->querySelect(
			"COUNT(*) AS c",
			self::TABLE_MISSION,
			"team_id = %d AND status = 'running'",
			array((int) $clubId),
			1
		);
		$row = $result->fetch_array();
		$result->free();
		return ((int) ($row['c'] ?? 0)) > 0;
	}

	public static function countActiveMissions(DbConnection $db, $clubId) {
		self::ensureSchema($db);
		$result = $db->querySelect("COUNT(*) AS c", self::TABLE_MISSION,
			"team_id = %d AND status = 'running'", array((int) $clubId), 1);
		$row = $result ? $result->fetch_array() : null;
		if ($result) $result->free();
		return (int) ($row['c'] ?? 0);
	}

	public static function hasActiveMissionForScout(DbConnection $db, $clubId, $scoutId) {
		self::ensureSchema($db);
		$result = $db->querySelect('id', self::TABLE_MISSION,
			"team_id = %d AND scout_id = %d AND status = 'running'",
			array((int) $clubId, (int) $scoutId), 1);
		$row = $result ? $result->fetch_array() : null;
		if ($result) $result->free();
		return $row ? true : false;
	}

	public static function getOrCreateScoutPool(WebSoccer $websoccer, DbConnection $db, $clubId) {
		self::ensureSchema($db);
		$clubId = (int) $clubId;
		if ($clubId < 1) {
			return array();
		}
		$res = $db->querySelect(
			"s.*",
			self::TABLE_SCOUT_POOL . " AS p INNER JOIN youthscout AS s ON s.id = p.scout_id",
			"p.team_id = %d ORDER BY p.slot_no ASC",
			array($clubId),
			10
		);
		$rows = array();
		while ($r = $res->fetch_array()) { $rows[] = $r; }
		$res->free();
		if (count($rows) >= 1) {
			return $rows;
		}

		$all = YouthPlayersDataService::getScouts($websoccer, $db);
		$countAll = count($all);
		if ($countAll < 1) {
			return array();
		}
		shuffle($all);
		$minPick = min(2, $countAll);
		$maxPick = min(5, $countAll);
		$want = ($maxPick > $minPick) ? mt_rand($minPick, $maxPick) : $maxPick;
		$pick = array_slice($all, 0, $want);
		self::clearScoutPool($db, $clubId);
		$now = getNowAsTimestamp();
		$slot = 1;
		foreach ($pick as $sc) {
			$db->queryInsert(array(
				'team_id' => (string) $clubId,
				'scout_id' => (string) (int) ($sc['id'] ?? 0),
				'slot_no' => (string) $slot,
				'created_at' => (string) $now
			), self::TABLE_SCOUT_POOL);
			$slot++;
		}
		return $pick;
	}

	public static function clearScoutPool(DbConnection $db, $clubId) {
		self::ensureSchema($db);
		$db->queryDelete(self::TABLE_SCOUT_POOL, "team_id = %d", array((int) $clubId));
	}

	public static function isScoutInPool(DbConnection $db, $clubId, $scoutId) {
		self::ensureSchema($db);
		$r = $db->querySelect('id', self::TABLE_SCOUT_POOL, 'team_id = %d AND scout_id = %d', array((int) $clubId, (int) $scoutId), 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) { $r->free(); }
		return $row ? true : false;
	}

	public static function getActiveMission(DbConnection $db, $clubId) {
		self::ensureSchema($db);
		$result = $db->querySelect(
			"m.*, s.name AS scout_name, s.expertise, s.speciality, s.level, s.favorite_region",
			self::TABLE_MISSION . " AS m LEFT JOIN youthscout AS s ON s.id = m.scout_id",
			"m.team_id = %d AND m.status = 'running' ORDER BY m.due_at ASC",
			array((int) $clubId),
			1
		);
		$row = $result->fetch_array();
		$result->free();
		return $row ?: null;
	}

	public static function getActiveMissions(DbConnection $db, $clubId) {
		self::ensureSchema($db);
		$result = $db->querySelect(
			"m.*, s.name AS scout_name, s.expertise, s.speciality, s.level, s.favorite_region",
			self::TABLE_MISSION . " AS m LEFT JOIN youthscout AS s ON s.id = m.scout_id",
			"m.team_id = %d AND m.status = 'running' ORDER BY m.due_at ASC",
			array((int) $clubId), 20
		);
		$rows = array();
		while ($result && ($row = $result->fetch_array())) $rows[] = $row;
		if ($result) $result->free();
		return $rows;
	}

	public static function getReadyReport(DbConnection $db, $clubId) {
		self::ensureSchema($db);
		$result = $db->querySelect(
			"m.*, s.name AS scout_name, s.expertise, s.speciality, s.personality, s.level, s.favorite_region, s.experience, s.position_knowledge, s.potential_assessment, s.negotiation",
			self::TABLE_MISSION . " AS m LEFT JOIN youthscout AS s ON s.id = m.scout_id",
			"m.team_id = %d AND m.status = 'report_ready' ORDER BY m.due_at ASC, m.id ASC",
			array((int) $clubId),
			1
		);
		$row = $result->fetch_array();
		$result->free();
		return $row ?: null;
	}

	public static function getReportCandidates(DbConnection $db, $missionId) {
		self::ensureSchema($db);
		$result = $db->querySelect(
			"*",
			self::TABLE_CANDIDATE,
			"mission_id = %d ORDER BY sort_order ASC, id ASC",
			array((int) $missionId),
			20
		);
		$rows = array();
		while ($row = $result->fetch_array()) {
			$rows[] = $row;
		}
		$result->free();
		return $rows;
	}

	public static function finalizeDueMissions(WebSoccer $websoccer, DbConnection $db, $clubId) {
		self::ensureSchema($db);
		$now = getNowAsTimestamp();
		$result = $db->querySelect(
			"*",
			self::TABLE_MISSION,
			"team_id = %d AND status = 'running' AND due_at <= %d ORDER BY id ASC",
			array((int) $clubId, (int) $now),
			10
		);
		while ($mission = $result->fetch_array()) {
			$missionId = (int) $mission['id'];
			$status = ((int) $mission['found_flag'] > 0 && self::countCandidates($db, $missionId) > 0)
				? ScoutingStatus::REPORT_READY : ScoutingStatus::RESOLVED_EMPTY;
			$db->queryUpdate(
				array(
					'status' => $status,
					'resolved_at' => (string) $now
				),
				self::TABLE_MISSION,
				"id = %d",
				array($missionId)
			);
			if ($status === ScoutingStatus::REPORT_READY) {
				$websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_INFO, getMessage("youthteam_scouting_report_ready"), ""));
				CoreDomainEventPublisherService::publishRequired(
					$websoccer,
					$db,
					DomainEventTypes::YOUTH_PLAYER_SCOUTED_V1,
					'youth_scout_mission',
					$missionId,
					'youth-player-scouted:mission:' . $missionId,
					array(
						'mission_id' => $missionId,
						'club_id' => (int) $clubId,
						'scout_id' => (int) ($mission['scout_id'] ?? 0),
						'country' => (string) ($mission['country'] ?? ''),
						'candidate_count' => self::countCandidates($db, $missionId)
					)
				);
			} else {
				self::notifyMissionFinished($websoccer, $db, (int) $clubId, $mission, false);
			}
		}
		$result->free();
	}

	/**
	 * Retryable notification projection for a completed youth scouting mission.
	 */
	public static function applyScoutingCompletedProjection(WebSoccer $websoccer, DbConnection $db, array $payload) {
		$missionId = (int) ($payload['mission_id'] ?? 0);
		$clubId = (int) ($payload['club_id'] ?? 0);
		if ($missionId < 1 || $clubId < 1) {
			throw new InvalidArgumentException('Youth scouting event requires mission_id and club_id.');
		}
		$result = $db->querySelect('*', self::TABLE_MISSION, 'id = %d AND team_id = %d', array($missionId, $clubId), 1);
		$mission = $result->fetch_array();
		$result->free();
		if (!$mission) {
			throw new RuntimeException('Youth scouting mission no longer exists: ' . $missionId);
		}
		self::notifyMissionFinished($websoccer, $db, $clubId, $mission, true);
		return true;
	}

	public static function createMission(WebSoccer $websoccer, DbConnection $db, $clubId, array $scout, $country, $durationKey, $positionGroup = 'random', $searchFocus = 'talent') {
		self::ensureSchema($db);
		$durationKey = self::normalizeDuration($durationKey);
		$profiles = self::durationProfiles();
		$profile = $profiles[$durationKey];
		$positionGroup = self::normalizePositionGroup($positionGroup);
		$searchFocus = self::normalizeSearchFocus($searchFocus);
		$now = getNowAsTimestamp();

		$expertise = max(1, min(100, (int) ($scout['expertise'] ?? 50)));
		$network = max(1, min(100, (int) ($scout['network'] ?? $expertise)));
		$experience = max(1, min(100, (int) ($scout['experience'] ?? $expertise)));
		$positionKnowledge=max(1,min(100,(int)($scout['position_knowledge']??50)));$potentialAssessment=max(1,min(100,(int)($scout['potential_assessment']??50)));$internationality=max(1,min(100,(int)($scout['internationality']??50)));
		if($positionGroup!=='random')$expertise=(int)round($expertise*.72+$positionKnowledge*.28);$experience=(int)round($experience*.72+$potentialAssessment*.28);$network=(int)round($network*.82+$internationality*.18);
		$scoutLevel = max(1, (int) ($scout['level'] ?? 1));
		$favoriteRegion = trim((string) ($scout['favorite_region'] ?? ''));
		$region = trim((string) ($scout['region'] ?? ''));
		$regionBonusPct = (int) getConfig("youth_scouting_region_bonus_pct");
		if ($regionBonusPct < 0) {
			$regionBonusPct = 0;
		}
		$isRegionMatch = ($favoriteRegion !== '' && strcasecmp($favoriteRegion, (string) $country) === 0)
			|| ($region !== '' && strcasecmp($region, (string) $country) === 0);
		if ($isRegionMatch) {
			$network = min(100, $network + (int) round($regionBonusPct / 2));
			$expertise = min(100, $expertise + (int) round($regionBonusPct / 3));
		}
		if ($scoutLevel > 1) {
			$network = min(100, $network + min(12, (int) floor($scoutLevel / 2)));
			$expertise = min(100, $expertise + min(10, (int) floor($scoutLevel / 3)));
			$experience = min(100, $experience + min(15, (int) floor($scoutLevel / 2)));
		}
		$days = max(0, (int) ($profile['days'] ?? 0));
		$dailyFee = max(0, (int) ($scout['fee'] ?? 0));
		$fee = (int) ($dailyFee * $days);
		$dueAt = $now + ($days * 86400);

		$baseProb = (int) getConfig("youth_scouting_success_probability");
        if (CampusCenterService::ready($db)) {
            $facilityBonus=CampusCenterEffects::bonus($db,(int)$clubId,'effect_youthscouting');
            $baseProb+=min(5,$facilityBonus);
        }
		$finalProb = max(15, min(99, $baseProb + (int) round(($network - 50) * 0.20) + (int) round(($expertise - 50) * 0.12)));
		$rolledFound = SimulationHelper::selectItemFromProbabilities(array(
			1 => $finalProb,
			0 => 100 - $finalProb
		)) ? 1 : 0;
		$alwaysFind = ((int) getConfig('youth_scouting_always_find_player', 1) === 1);
		$found = $alwaysFind ? 1 : $rolledFound;

		$db->queryInsert(array(
			'team_id' => (string) (int) $clubId,
			'scout_id' => (string) (int) ($scout['id'] ?? 0),
			'country' => (string) $country,
			'duration_key' => (string) $durationKey,
			'duration_days' => (string) $days,
			'position_group' => $positionGroup,
			'search_focus' => $searchFocus,
			'started_at' => (string) $now,
			'due_at' => (string) $dueAt,
			'status' => ScoutingStatus::RUNNING,
			'found_flag' => (string) $found,
			'fee_paid' => (string) $fee
		), self::TABLE_MISSION);
		$missionId = (int) $db->getLastInsertedId();

		if ($missionId > 0 && $found) {
			$forceWeakCandidate = ($alwaysFind && $rolledFound === 0);
			$count = $forceWeakCandidate ? 1 : mt_rand((int) $profile['min_candidates'], (int) $profile['max_candidates']);
            $competition=CompetitionStrengthService::forTeam($db,0,(int)$clubId,'youth');
			for ($i = 0; $i < $count; $i++) {
				$candidate = self::buildCandidate(
					$db,
					$scout,
					$country,
					$durationKey,
					$profile,
					$expertise,
					$network,
					$experience,
					$forceWeakCandidate ? 'fehleinschaetzung' : null,
					$positionGroup,
					$searchFocus,
                    $competition
				);
				$candidate['mission_id'] = (string) $missionId;
				$candidate['sort_order'] = (string) ($i + 1);
				$db->queryInsert($candidate, self::TABLE_CANDIDATE);
				$candidateId = (int) $db->getLastInsertedId();
				if ($candidateId > 0) {
					// Keep mission start fast: no blocking remote image download here.
					$portraitUrl = trim((string) ($candidate['tm_image_url'] ?? ''));
					if (!strlen($portraitUrl)) {
						$portraitUrl = self::buildPortraitUrlForCandidate($candidate, $candidateId, (string) $country);
					}
					$db->queryUpdate(
						array('portrait_url' => $portraitUrl),
						self::TABLE_CANDIDATE,
						'id = %d',
						array($candidateId)
					);
				}
			}
		}

		return array(
			'id' => $missionId,
			'fee' => $fee,
			'due_at' => $dueAt,
			'found' => $found
			,'duration_days' => $days
		);
	}

	public static function resolveReportDecision(WebSoccer $websoccer, DbConnection $db, $clubId, $missionId, $decision, $candidateId = 0) {
		self::ensureSchema($db);
		$missionId = (int) $missionId;
		$decision = strtolower(trim((string) $decision));
		$now = getNowAsTimestamp();

		$result = $db->querySelect("*", self::TABLE_MISSION, "id = %d AND team_id = %d AND status = 'report_ready'", array($missionId, (int) $clubId), 1);
		$mission = $result->fetch_array();
		$result->free();
		if (!$mission) {
			throw new Exception(getMessage("youthteam_scouting_report_err_notfound"));
		}

		$createdPlayerId = 0;
		$signedCandidate = null;
		if (in_array($decision, array('sign','sign_academy','sign_youth'), true)) {
			$candidateId = (int) $candidateId;
			$resCand = $db->querySelect("*", self::TABLE_CANDIDATE, "id = %d AND mission_id = %d AND decision = 'open'", array($candidateId, $missionId), 1);
			$candidate = $resCand->fetch_array();
			$resCand->free();
			if (!$candidate) {
				throw new Exception(getMessage("youthteam_scouting_report_err_candidate"));
			}
			$destination = ($decision === 'sign_youth' || $decision === 'sign')
				? PlayerSquadLevel::YOUTH : PlayerSquadLevel::ACADEMY;
			if ($destination === PlayerSquadLevel::ACADEMY) {
				if (!class_exists('YouthAcademyDataService')) throw new Exception('Die Jugendakademie ist nicht verfügbar.');
				$createdPlayerId = YouthAcademyDataService::acceptScoutingCandidate($db, $clubId, $candidate);
			} else {
				$createdPlayerId = self::createYouthPlayerFromCandidate($db, $clubId, $candidate);
			}
			$signedCandidate = $candidate;
			$db->queryUpdate(
				array('decision' => $destination === PlayerSquadLevel::ACADEMY ? 'academy' : 'signed', 'created_player_id' => (string) $createdPlayerId),
				self::TABLE_CANDIDATE,
				"id = %d",
				array($candidateId)
			);
			$remaining=self::countOpenCandidates($db,$missionId);
			if($remaining>0)$db->queryUpdate(array('status'=>ScoutingStatus::REPORT_READY,'created_player_id'=>(string)$createdPlayerId),self::TABLE_MISSION,"id = %d",array($missionId));
			else $db->queryUpdate(array('status'=>ScoutingStatus::RESOLVED_SIGNED,'resolved_at'=>(string)$now,'created_player_id'=>(string)$createdPlayerId),self::TABLE_MISSION,"id = %d",array($missionId));
		} elseif ($decision === 'watchlist') {
			$candidateId=(int)$candidateId;
			$db->queryUpdate(array('watchlisted'=>'1'),self::TABLE_CANDIDATE,"id = %d AND mission_id = %d AND decision = 'open'",array($candidateId,$missionId));
		} elseif ($decision === 'reject_candidate') {
			$candidateId=(int)$candidateId;
			$db->queryUpdate(array('decision'=>'rejected'),self::TABLE_CANDIDATE,"id = %d AND mission_id = %d AND decision = 'open'",array($candidateId,$missionId));
			if(self::countOpenCandidates($db,$missionId)<1)$db->queryUpdate(array('status'=>ScoutingStatus::RESOLVED_REJECTED,'resolved_at'=>(string)$now),self::TABLE_MISSION,"id = %d",array($missionId));
		} else {
			$status = ($decision === 'continue') ? ScoutingStatus::RESOLVED_CONTINUE : ScoutingStatus::RESOLVED_REJECTED;
			$db->queryUpdate(
				array('status' => $status, 'resolved_at' => (string) $now),
				self::TABLE_MISSION,
				"id = %d",
				array($missionId)
			);
			$db->queryUpdate(
				array('decision' => 'rejected'),
				self::TABLE_CANDIDATE,
				"mission_id = %d AND decision = 'open'",
				array($missionId)
			);
		}

		$progressAllowed = !in_array($decision,array('reject_candidate','watchlist'),true) && !(in_array($decision,array('sign','sign_academy','sign_youth'),true) && self::countOpenCandidates($db,$missionId)>0);
		if($progressAllowed) self::updateScoutProgress(
			$db,
			(int) ($mission['scout_id'] ?? 0),
			(string) ($mission['duration_key'] ?? 'medium'),
			(string) ($mission['country'] ?? ''),
			$decision,
			$signedCandidate
		);
		if ($signedCandidate && (string) ($signedCandidate['archetype'] ?? '') === 'wundertalent') {
			self::publishMegaFundBuzz($websoccer, $db, $clubId, $signedCandidate);
		}
		if($signedCandidate && ((int)($signedCandidate['talent_level']??0)>=5 || (string)($signedCandidate['archetype']??'')==='wundertalent') && class_exists('MediaCenterDataService')) @MediaCenterDataService::publishYouthScoutingDiscovery($db,$clubId,$signedCandidate);

		return array(
			'mission' => $mission,
			'created_player_id' => $createdPlayerId,
			'signed_candidate' => $signedCandidate
		);
	}

	private static function countOpenCandidates(DbConnection $db,$missionId){$r=$db->querySelect('COUNT(*) c',self::TABLE_CANDIDATE,"mission_id = %d AND decision = 'open'",array((int)$missionId),1);$x=$r->fetch_array();$r->free();return (int)($x['c']??0);}

	private static function ensureScoutColumns(DbConnection $db) {
		self::addColumnIfMissing($db, 'youthscout', 'network', "INT(3) NOT NULL DEFAULT 50");
		self::addColumnIfMissing($db, 'youthscout', 'experience', "INT(3) NOT NULL DEFAULT 50");
		self::addColumnIfMissing($db, 'youthscout', 'region', "VARCHAR(64) DEFAULT NULL");
		self::addColumnIfMissing($db, 'youthscout', 'picture', "VARCHAR(255) DEFAULT NULL");
		self::addColumnIfMissing($db, 'youthscout', 'personality', "VARCHAR(24) DEFAULT 'balanced'");
		self::addColumnIfMissing($db, 'youthscout', 'level', "INT(11) NOT NULL DEFAULT 1");
		self::addColumnIfMissing($db, 'youthscout', 'xp', "INT(11) NOT NULL DEFAULT 0");
		self::addColumnIfMissing($db, 'youthscout', 'missions_completed', "INT(11) NOT NULL DEFAULT 0");
		self::addColumnIfMissing($db, 'youthscout', 'favorite_region', "VARCHAR(64) DEFAULT NULL");
		self::addColumnIfMissing($db, 'youthscout', 'negotiation', "INT(3) NOT NULL DEFAULT 50");
		self::addColumnIfMissing($db, 'youthscout', 'internationality', "INT(3) NOT NULL DEFAULT 50");
		self::addColumnIfMissing($db, 'youthscout', 'people_knowledge', "INT(3) NOT NULL DEFAULT 50");
		self::addColumnIfMissing($db, 'youthscout', 'potential_assessment', "INT(3) NOT NULL DEFAULT 50");
		self::addColumnIfMissing($db, 'youthscout', 'position_knowledge', "INT(3) NOT NULL DEFAULT 50");
		self::addColumnIfMissing($db, 'youthscout', 'talents_found', "INT(11) NOT NULL DEFAULT 0");
		self::addColumnIfMissing($db, 'youthscout', 'professionals_found', "INT(11) NOT NULL DEFAULT 0");
		self::addColumnIfMissing($db, 'youthscout', 'national_players_found', "INT(11) NOT NULL DEFAULT 0");
		self::addColumnIfMissing($db, 'youthscout', 'transfer_revenue', "BIGINT NOT NULL DEFAULT 0");
		self::addColumnIfMissing($db, 'youthplayer', 'portrait_url', "VARCHAR(1024) DEFAULT NULL");
	}

	private static function ensureCandidateColumns(DbConnection $db) {
		self::addColumnIfMissing($db, self::TABLE_CANDIDATE, 'scout_summary', "VARCHAR(255) DEFAULT NULL");
		self::addColumnIfMissing($db, self::TABLE_CANDIDATE, 'scout_report', "TEXT NULL");
		self::addColumnIfMissing($db, self::TABLE_CANDIDATE, 'portrait_url', "VARCHAR(1024) DEFAULT NULL");
		self::addColumnIfMissing($db, self::TABLE_CANDIDATE, 'potential_band_lo', "INT(11) NOT NULL DEFAULT 0");
		self::addColumnIfMissing($db, self::TABLE_CANDIDATE, 'potential_band_hi', "INT(11) NOT NULL DEFAULT 0");
		self::addColumnIfMissing($db, self::TABLE_CANDIDATE, 'potential_scout_min', "INT(11) NOT NULL DEFAULT 0");
		self::addColumnIfMissing($db, self::TABLE_CANDIDATE, 'potential_scout_max', "INT(11) NOT NULL DEFAULT 0");
		self::addColumnIfMissing($db, self::TABLE_CANDIDATE, 'scout_mini_insight', "VARCHAR(96) DEFAULT NULL");
		self::addColumnIfMissing($db, self::TABLE_CANDIDATE, 'tm_profile_url', "VARCHAR(1024) DEFAULT NULL");
		self::addColumnIfMissing($db, self::TABLE_CANDIDATE, 'tm_birthdate', "VARCHAR(32) DEFAULT NULL");
		self::addColumnIfMissing($db, self::TABLE_CANDIDATE, 'tm_positions', "VARCHAR(255) DEFAULT NULL");
		self::addColumnIfMissing($db, self::TABLE_CANDIDATE, 'tm_nationality', "VARCHAR(128) DEFAULT NULL");
		self::addColumnIfMissing($db, self::TABLE_CANDIDATE, 'tm_market_value', "INT(11) NOT NULL DEFAULT 0");
		self::addColumnIfMissing($db, self::TABLE_CANDIDATE, 'tm_image_url', "VARCHAR(1024) DEFAULT NULL");
		self::addColumnIfMissing($db, self::TABLE_CANDIDATE, 'tm_source_type', "VARCHAR(16) DEFAULT NULL");
		self::addColumnIfMissing($db, self::TABLE_CANDIDATE, 'tm_height_cm', "INT(11) NOT NULL DEFAULT 0");
		self::addColumnIfMissing($db, self::TABLE_CANDIDATE, 'tm_position_main', "VARCHAR(8) DEFAULT NULL");
		self::addColumnIfMissing($db, self::TABLE_CANDIDATE, 'tm_position_second', "VARCHAR(8) DEFAULT NULL");
		self::addColumnIfMissing($db, self::TABLE_CANDIDATE, 'tm_position_third', "VARCHAR(8) DEFAULT NULL");
		self::addColumnIfMissing($db, self::TABLE_CANDIDATE, 'talent_level', "TINYINT NOT NULL DEFAULT 1");
		self::addColumnIfMissing($db, self::TABLE_CANDIDATE, 'development_stability', "TINYINT NOT NULL DEFAULT 60");
		self::addColumnIfMissing($db, self::TABLE_CANDIDATE, 'market_value_est', "INT NOT NULL DEFAULT 0");
		self::addColumnIfMissing($db, self::TABLE_CANDIDATE, 'market_value_true', "INT NOT NULL DEFAULT 0");
		self::addColumnIfMissing($db, self::TABLE_CANDIDATE, 'market_value_accuracy', "TINYINT NOT NULL DEFAULT 50");
		self::addColumnIfMissing($db, self::TABLE_CANDIDATE, 'strong_foot', "VARCHAR(12) NOT NULL DEFAULT 'rechts'");
		self::addColumnIfMissing($db, self::TABLE_CANDIDATE, 'personality_label', "VARCHAR(40) NOT NULL DEFAULT 'Ausgeglichen'");
		self::addColumnIfMissing($db, self::TABLE_CANDIDATE, 'attributes_json', "TEXT NULL");
		self::addColumnIfMissing($db, self::TABLE_CANDIDATE, 'pa_attributes_json', "TEXT NULL");
		self::addColumnIfMissing($db, self::TABLE_CANDIDATE, 'watchlisted', "TINYINT(1) NOT NULL DEFAULT 0");
	}

	public static function buildPortraitUrlForCandidate(array $candidate, $candidateId, $country, $seedOffset = 0, $variant = 0) {
		$position = trim((string) ($candidate['position'] ?? 'Mittelfeld'));
		$seed = abs((int) $candidateId) + 1000 + (int) $seedOffset;
		$jersey = self::countryJerseyHint((string) $country);
		$appearanceHint = self::countryAppearanceHint((string) $country);
		$styleHint = self::portraitStyleVariationHint((int) $candidateId, (int) $variant);
		$prompt = 'Photorealistic chest-up portrait of a male football player'
			. ', young adult'
			. ', from ' . $country
			. ', position ' . $position
			. ', wearing modern jersey in ' . $jersey
			. ', ' . $appearanceHint
			. ', ' . $styleHint
			. ', full head visible with clearly recognizable hairstyle and natural hairline, no crop at top of head'
			. ', realistic skin, sharp eyes, stadium bokeh, no text, no watermark, no logo';
		$encodedPrompt = rawurlencode(trim($prompt));
		return 'https://image.pollinations.ai/prompt/' . $encodedPrompt
			. '?width=384&height=512&seed=' . $seed . '&model=flux&nologo=true';
	}

	private static function countryJerseyHint($country) {
		$c = strtolower((string) $country);
		if (strpos($c, 'brasil') !== false) return 'yellow shirt with green details';
		if (strpos($c, 'span') !== false) return 'red shirt with yellow details';
		if (strpos($c, 'deutsch') !== false) return 'white shirt with black details';
		if (strpos($c, 'england') !== false) return 'white shirt with red accents';
		if (strpos($c, 'ital') !== false) return 'blue shirt with white details';
		if (strpos($c, 'argentin') !== false) return 'white and sky-blue striped shirt';
		if (strpos($c, 'frankreich') !== false || strpos($c, 'france') !== false) return 'dark blue shirt with red-white accents';
		return 'national-team colors';
	}

	private static function countryAppearanceHint($country) {
		$c = strtolower((string) $country);
		if (strpos($c, 'brasil') !== false || strpos($c, 'argentin') !== false || strpos($c, 'uruguay') !== false || strpos($c, 'chile') !== false) {
			return 'natural latin facial features, authentic skin tone diversity';
		}
		if (strpos($c, 'deutsch') !== false || strpos($c, 'england') !== false || strpos($c, 'france') !== false || strpos($c, 'frankreich') !== false || strpos($c, 'ital') !== false || strpos($c, 'span') !== false) {
			return 'natural european facial features, authentic skin tone diversity';
		}
		if (strpos($c, 'nigeria') !== false || strpos($c, 'ghana') !== false || strpos($c, 'senegal') !== false || strpos($c, 'kamerun') !== false) {
			return 'natural african facial features, authentic skin tone diversity';
		}
		if (strpos($c, 'japan') !== false || strpos($c, 'korea') !== false || strpos($c, 'china') !== false || strpos($c, 'vietnam') !== false) {
			return 'natural east-asian facial features, authentic skin tone diversity';
		}
		return 'authentic regional facial features, natural skin tone diversity';
	}

	private static function portraitStyleVariationHint($candidateId, $variant) {
		$styles = array(
			'short textured haircut, clean-shaven, brown eyes',
			'medium wavy haircut, light stubble beard, hazel eyes',
			'short fade haircut, full beard, dark brown eyes',
			'curly medium haircut, no beard, freckles, green eyes',
			'undercut hairstyle, moustache and stubble, blue eyes',
			'buzz cut hairstyle, trimmed beard, amber eyes',
			'messy side-part haircut, clean-shaven, grey-green eyes',
			'longer top with taper fade, goatee beard, brown eyes'
		);
		$idx = abs((int) $candidateId + ((int) $variant * 13)) % count($styles);
		return $styles[$idx];
	}

	public static function regenerateCandidatePortraits(DbConnection $db, $onlyMissing = true, $limit = 200) {
		self::ensureSchema($db);
		$limit = max(1, min(5000, (int) $limit));
		$where = "1=1";
		if ($onlyMissing) {
			$where .= " AND (portrait_url IS NULL OR portrait_url = '' OR portrait_url NOT LIKE '/generated/youth_scout_portraits/%%' OR portrait_url LIKE '/generated/youth_scout_portraits/%%_fallback.svg')";
		}
		$where .= " ORDER BY id DESC";
		$result = $db->querySelect('*', self::TABLE_CANDIDATE, $where, array(), $limit);
		$updated = 0;
		$scanned = 0;
		while ($row = $result->fetch_array()) {
			$scanned++;
			$candidateId = (int) ($row['id'] ?? 0);
			if ($candidateId < 1) {
				continue;
			}
			$portraitUrl = self::ensureLocalPortraitForCandidate(
				$row,
				$candidateId,
				(string) ($row['country'] ?? ''),
				(string) ($row['portrait_url'] ?? '')
			);
			$db->queryUpdate(array('portrait_url' => $portraitUrl), self::TABLE_CANDIDATE, 'id = %d', array($candidateId));
			$updated++;
		}
		$result->free();
		return array('updated' => $updated, 'scanned' => $scanned, 'limit' => $limit);
	}

	public static function backfillYouthPlayerPortraits(DbConnection $db, $onlyMissing = true, $limit = 200) {
		self::ensureSchema($db);
		$limit = max(1, min(5000, (int) $limit));
		$where = "created_player_id IS NOT NULL AND created_player_id > 0 AND portrait_url IS NOT NULL AND portrait_url <> ''";
		$result = $db->querySelect('*', self::TABLE_CANDIDATE, $where . " ORDER BY id DESC", array(), $limit);
		$updated = 0;
		$scanned = 0;
		$seenPlayers = array();
		while ($row = $result->fetch_array()) {
			$scanned++;
			$playerId = (int) ($row['created_player_id'] ?? 0);
			if ($playerId < 1 || isset($seenPlayers[$playerId])) {
				continue;
			}
			$seenPlayers[$playerId] = true;
			$portraitUrl = trim((string) ($row['portrait_url'] ?? ''));
			if ($portraitUrl === '') {
				continue;
			}
			$playerRes = $db->querySelect('portrait_url', 'youthplayer', 'id = %d', array($playerId), 1);
			$playerRow = $playerRes ? $playerRes->fetch_array() : null;
			if ($playerRes) { $playerRes->free(); }
			if (!$playerRow) {
				continue;
			}
			$currentPortrait = trim((string) ($playerRow['portrait_url'] ?? ''));
			if ($onlyMissing && $currentPortrait !== '') {
				continue;
			}
			$db->queryUpdate(
				array('portrait_url' => $portraitUrl),
				'youthplayer',
				'id = %d',
				array($playerId)
			);
			$updated++;
		}
		$result->free();
		return array('updated' => $updated, 'scanned' => $scanned, 'limit' => $limit);
	}

	private static function addColumnIfMissing(DbConnection $db, $table, $column, $definition) {
		$escapedTable = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $table);
		$escapedColumn = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $column);
		if (!strlen($escapedTable) || !strlen($escapedColumn)) {
			return;
		}
		$res = @$db->connection->query(
			"SELECT COUNT(*) AS c FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . $escapedTable . "' AND COLUMN_NAME = '" . $escapedColumn . "'"
		);
		$exists = false;
		if ($res) {
			$row = $res->fetch_array();
			$res->free();
			$exists = ((int) ($row['c'] ?? 0) > 0);
		}
		if (!$exists) {
			@ $db->connection->query("ALTER TABLE `" . $table . "` ADD COLUMN `" . $column . "` " . $definition);
		}
	}

	private static function buildCandidate(DbConnection $db, array $scout, $country, $durationKey, array $profile, $expertise, $network, $experience, $forcedArchetype = null, $positionGroup = 'random', $searchFocus = 'talent', array $competition=[]) {
		$ageMin = (int) getConfig("youth_scouting_min_age");
		$ageMax = (int) getConfig("youth_min_age_professional");
		if ($ageMax < $ageMin) {
			$tmp = $ageMax;
			$ageMax = $ageMin;
			$ageMin = $tmp;
		}
		$ageTrue = $ageMin + mt_rand(0, max(0, $ageMax - $ageMin));
		$position = self::choosePositionFromGroup($positionGroup, (string) ($scout['speciality'] ?? ''));
		$archetype = $forcedArchetype ? (string) $forcedArchetype : self::chooseArchetype($network, $durationKey, (string) ($scout['personality'] ?? 'balanced'));
		if ($searchFocus === 'immediate') $archetype = 'soforthilfe';
		if ($searchFocus === 'wonderkid' && !$forcedArchetype && mt_rand(1,100) <= max(3, (int)getConfig('youth_scouting_wondertalent_probability',1) + 4)) $archetype = 'wundertalent';

		// Prefer a configured Transfermarkt source. Fictional players remain the fallback,
		// but a real source determines the profile before any game values are generated.
		$externalProfile = self::pickExternalRealPlayerProfile($db, (string) $country);
		if ($externalProfile) {
			$externalPos = self::mapTmPositionToOws((string) ($externalProfile['position_main'] ?? ''));
			if (strlen($externalPos)) $position = $externalPos;
			$externalAge = (int) ($externalProfile['age'] ?? 0);
			if ($externalAge >= $ageMin && $externalAge <= $ageMax) $ageTrue = $externalAge;
			$externalNation = trim((string) ($externalProfile['nationality'] ?? ''));
			if (strlen($externalNation)) $country = $externalNation;
		}

        $candidateSeed=bin2hex(random_bytes(12));
        $baseStrength=CompetitionStrengthService::estimate(['id'=>$candidateSeed,'generation_team'=>'youth',
            'generation_role_status'=>$archetype==='fehleinschaetzung'?'backup':''],$ageTrue,$competition);

		$potentialBase = max(35, min(99, (int) round($baseStrength + 12 + (($network - 50) * 0.25))));
		if($searchFocus==='marketvalue'){$baseStrength+=4;$potentialBase+=4;}elseif($searchFocus==='talent')$potentialBase+=6;
		if ($archetype === 'rohdiamant') {
			$baseStrength -= mt_rand(5, 11);
			$potentialBase += mt_rand(9, 16);
		} elseif ($archetype === 'soforthilfe') {
			$baseStrength += mt_rand(6, 12);
			$potentialBase += mt_rand(0, 6);
		} elseif ($archetype === 'wundertalent') {
			$baseStrength += mt_rand(2, 7);
			$potentialBase += mt_rand(15, 24);
		} elseif ($archetype === 'fehleinschaetzung') {
			$baseStrength -= mt_rand(3, 8);
			$potentialBase -= mt_rand(8, 16);
		}
		$strengthTrue = max(1,min(100,(int)$baseStrength));
        $source=null;
        if ($externalProfile && preg_match('~/spieler/(\d+)~',(string)$externalProfile['profile_url'],$tmMatch)) {
            $source=PlayerDataEngineService::linkedSource($db,(int)$tmMatch[1]);
            if (isset($source['strength']) && $source['strength']>=1 && $source['strength']<=100) $strengthTrue=(int)$source['strength'];
        }

		$potLo = 0;
		$potHi = 0;
		$potentialTrue = 70;
		if (class_exists('PlayerPotentialService')) {
			PlayerPotentialService::ensureSchema($db);
            $fmPotential=isset($source['potential_min'],$source['potential_max'])?($source['potential_min']+$source['potential_max'])/2:null;
            $initial=PlayerPotentialService::initialRating($strengthTrue,['identity_key'=>$candidateSeed,'position_main'=>$position,'fm_source'=>$source],
                ['age'=>$ageTrue,'fm_original'=>$source['strength']??null,'potential'=>$fmPotential]);
            $potentialTrue=(int)round($initial['potential']);
            $potLo=max($strengthTrue,(int)floor(min($initial['minimum'],$potentialTrue-3)));
            $potHi=min(100,(int)ceil(max($initial['maximum'],$potentialTrue+3)));
		} else {
			$potentialTrue = max(20, min(99, (int) $potentialBase));
			$potLo = min(93, $strengthTrue + mt_rand(2, 5));
			$potHi = min(95, $potLo + mt_rand(4, 10));
			if ($potHi < $potLo + 4) {
				$potHi = min(95, $potLo + 4);
			}
		}

		if ($source && isset($source['strength'])) {
            // Confirmed source potential is already incorporated above.
        } elseif ($archetype === 'rohdiamant') {
			$potHi = min(95, $potHi + mt_rand(2, 6));
			$potentialTrue = min($potHi, $potentialTrue + mt_rand(2, 7));
		} elseif ($archetype === 'soforthilfe') {
			$potLo = min($potHi - 4, $potLo + mt_rand(0, 2));
			$potentialTrue = min($potHi, max($potLo, $potentialTrue + mt_rand(0, 4)));
		} elseif ($archetype === 'wundertalent') {
			$potHi = min(95, $potHi + mt_rand(2, 6));
			$potentialTrue = min($potHi, $potentialTrue + mt_rand(5, 12));
		} elseif ($archetype === 'fehleinschaetzung') {
			$potLo = max(1, $potLo - mt_rand(2, 7));
			$potHi = min(95, $potHi + mt_rand(4, 12));
			if ($potHi <= $potLo + 3) {
				$potHi = min(95, $potLo + 5);
			}
			if (class_exists('PlayerPotentialService')) {
				$potentialTrue = PlayerPotentialService::rollYouthHiddenBetween($potLo, $potHi);
			} else {
				$potentialTrue = max($potLo, min($potHi, (int) round(($potLo + $potHi) / 2) + mt_rand(-3, 3)));
			}
		}
		$potentialTrue = max($strengthTrue, min(100, (int) $potentialTrue));
        $potLo=max($strengthTrue,min($potLo,$potentialTrue));
        $potHi=min(100,max($potHi,$potentialTrue));

		$errMin = (int) getConfig("youth_scouting_report_error_min");
		$errMax = (int) getConfig("youth_scouting_report_error_max");
		if ($errMin < 1 || $errMax < 1 || $errMax < $errMin) {
			$errMin = 2;
			$errMax = 8;
		}
		$errorSpan = max($errMin, min($errMax, $errMax - (int) floor($experience / 20)));
		$estCenter = $strengthTrue + mt_rand(0 - $errorSpan, $errorSpan);
		$estMin = max(1, min(100, $estCenter - mt_rand(3, 7)));
		$estMax = max($estMin, min(100, $estCenter + mt_rand(3, 7)));

		$firstName = $externalProfile ? (string) ($externalProfile['first_name'] ?? '') : '';
		$lastName = $externalProfile ? (string) ($externalProfile['last_name'] ?? '') : '';
		if (!strlen($firstName)) {
			$firstName = self::randomNamePart(self::resolveNameFilePath($country, 'firstnames.txt'), "Max");
		}
		if (!strlen($lastName)) {
			$lastName = self::randomNamePart(self::resolveNameFilePath($country, 'lastnames.txt'), "Mustermann");
		}
		// Brazil: allow "artistname" style single-name players more often.
		$countryLower = function_exists('mb_strtolower') ? mb_strtolower((string) $country, 'UTF-8') : strtolower((string) $country);
		if ((strpos($countryLower, 'brasil') !== false || strpos($countryLower, 'brazil') !== false) && mt_rand(1, 100) <= 35) {
			$lastName = '';
		}
		$report = self::generateScoutReport(
			array(
				'firstname' => $firstName,
				'lastname' => $lastName,
				'age' => $ageTrue,
				'country' => $country,
				'position' => $position,
				'strength' => $strengthTrue,
				'strength_est_min' => $estMin,
				'strength_est_max' => $estMax,
				'potential_band_lo' => $potLo,
				'potential_band_hi' => $potHi,
				'potential_hidden' => $potentialTrue,
				'archetype' => $archetype
			),
			array(
				'name' => (string) ($scout['name'] ?? 'Scout'),
				'expertise' => (int) $expertise
			)
		);
		$potScoutMin = (int) ($report['shown_pot_min'] ?? $potLo);
		$potScoutMax = (int) ($report['shown_pot_max'] ?? $potHi);
		if ($potScoutMax <= $potScoutMin) {
			$potScoutMax = min(99, $potScoutMin + 3);
		}
		$potStars = max(1, min(5, (int) round((($potScoutMin + $potScoutMax) / 2) / 20.0)));
		$tmBirthdate = $externalProfile ? (string) ($externalProfile['birthdate'] ?? '') : '';
		// Every prospect needs a real birthday, not just an age. Transfermarkt
		// supplies one for sourced players; fictional fallback players get a
		// internally consistent date that remains available after signing.
		if (!strlen(trim($tmBirthdate))) {
			$randomBirthdate = self::buildRandomBirthdateFromAge($ageTrue);
			$tmBirthdate = date('d.m.Y', strtotime($randomBirthdate));
		}
		$tmPositions = $externalProfile ? (string) ($externalProfile['positions'] ?? '') : '';
		$tmNationality = $externalProfile ? (string) ($externalProfile['nationality'] ?? '') : '';
		$tmMarketValue = $externalProfile ? (int) ($externalProfile['market_value'] ?? 0) : 0;
		$tmImageUrl = $externalProfile ? (string) ($externalProfile['image_url'] ?? '') : '';
		$tmProfileUrl = $externalProfile ? (string) ($externalProfile['profile_url'] ?? '') : '';
		$tmSourceType = $externalProfile ? (string) ($externalProfile['source_type'] ?? '') : '';
		$tmHeightCm = $externalProfile ? (int) ($externalProfile['height_cm'] ?? 0) : 0;
		$tmPositionMain = '';
		$tmPositionSecond = '';
		$tmPositionThird = '';
		if ($externalProfile && class_exists('YouthPlayersDataService')) {
			$tmPositionMain = YouthPlayersDataService::mapTmPositionLabelToFineCode((string) ($externalProfile['position_main'] ?? ''));
			if ($tmPositionMain === '' && strlen(trim((string) ($externalProfile['positions'] ?? '')))) {
				$parts = preg_split('/[,;\/|]+/u', (string) $externalProfile['positions']);
				if (is_array($parts) && count($parts)) {
					$tmPositionMain = YouthPlayersDataService::mapTmPositionLabelToFineCode($parts[0]);
					if (count($parts) > 1) {
						$tmPositionSecond = YouthPlayersDataService::mapTmPositionLabelToFineCode($parts[1]);
					}
					if (count($parts) > 2) {
						$tmPositionThird = YouthPlayersDataService::mapTmPositionLabelToFineCode($parts[2]);
					}
				}
			}
			if ($tmPositionMain !== '') {
				$position = YouthPlayersDataService::youthCoarsePositionGroupFromMain($tmPositionMain);
			}
		}
		if ($externalProfile) {
			$extraInfo = self::buildTmScoutReportAddon($externalProfile);
			if (strlen($extraInfo)) {
				$report['report'] = trim((string) $report['report']) . "\n\n" . $extraInfo;
			}
		}
		$talentLevel = max(1, min(5, (int) round($potentialTrue / 20)));
		$peopleKnowledge=max(1,min(100,(int)($scout['people_knowledge']??50)));$developmentStability = max(25, min(98, 40 + ($experience / 5) + ($peopleKnowledge/5) + mt_rand(-18, 18)));
		$marketValueTrue = $tmMarketValue > 0 ? $tmMarketValue : min(1000000, max(25000, (int) round((pow(max(1, $strengthTrue), 2.15) * 85) + (max(0, $potentialTrue - $strengthTrue) * 18000))));
		$marketAccuracy = max(45, min(98, (int) round(45 + ($expertise * .28) + ($experience * .18) + ((float)$profile['quality'] * 8))));
		$marketError = (100 - $marketAccuracy) / 100;
		$marketEstimate = max(10000, (int) round($marketValueTrue * (1 + mt_rand(-100, 100) / 100 * $marketError) / 5000) * 5000);
		$strongFoot = self::randomFoot();
		$personalities = array('Ausgeglichen','Ehrgeizig','Teamorientiert','Ruhig','Willensstark','Unbeständig');
		$personalityLabel = $personalities[array_rand($personalities)];
		$attributeGroups = self::buildAttributeGroups($position, $strengthTrue, $searchFocus);
		$generatedMain = (string) $tmPositionMain;
		if (!strlen($generatedMain) && class_exists('PlayerAttributeDefinitionService')) {
			$generatedMain = PlayerAttributeDefinitionService::defaultMainPositionFromGroup($position);
		}
		if (!strlen($generatedMain)) {
			$generatedMain = ($position === 'Torwart') ? 'T' : (($position === 'Abwehr') ? 'IV' : (($position === 'Sturm') ? 'MS' : 'ZM'));
		}
		$tmPositionMain = PlayerAttributeDefinitionService::normalizeMainPosition($generatedMain);
		if (!strlen($tmPositionSecond)) {
			$secondaryPositions = self::suggestSecondaryPositions($tmPositionMain, $firstName . '|' . $lastName . '|' . $country . '|' . $ageTrue);
			$tmPositionSecond = (string) ($secondaryPositions[0] ?? '');
			if (!strlen($tmPositionThird)) $tmPositionThird = (string) ($secondaryPositions[1] ?? '');
		}
        $model=['id'=>$candidateSeed,'age'=>$ageTrue,'position_main'=>$tmPositionMain,'position_second'=>$tmPositionSecond,
            'position_third'=>$tmPositionThird,'groesse'=>$tmHeightCm,'starker_fuss'=>$strongFoot,
            'generation_competition'=>$competition,'ps_1'=>null,'ps_2'=>null,'ps_3'=>null]+AttributeGenerationService::blankAttributes();
        $attributes=AttributeGenerationService::generate($model,true,'full',[],$strengthTrue,null,true);
        $paAttributes=$attributes['values']+array_intersect_key($attributes['changes'],array_flip(['ps_1','ps_2','ps_3']));
        $paAttributes[GamePlayerDevelopmentService::STATE]=AttributeGenerationService::state($model,$attributes,time());

		return array(
			'country' => (string) $country,
			'position' => (string) $position,
			'age_est' => 'ca. ' . $ageTrue,
			'strength_est_min' => (string) $estMin,
			'strength_est_max' => (string) $estMax,
			'potential_stars' => (string) $potStars,
			'archetype' => (string) $archetype,
			'scout_comment' => self::archetypeComment($archetype),
			'scout_summary' => (string) $report['summary'],
			'scout_report' => (string) $report['report'],
			'scout_mini_insight' => (string) ($report['mini_insight'] ?? ''),
			'potential_band_lo' => (string) $potLo,
			'potential_band_hi' => (string) $potHi,
			'potential_scout_min' => (string) $potScoutMin,
			'potential_scout_max' => (string) $potScoutMax,
			'firstname' => $firstName,
			'lastname' => $lastName,
			'age_true' => (string) $ageTrue,
			'strength_true' => (string) $strengthTrue,
			'potential_true' => (string) $potentialTrue,
			'tm_profile_url' => $tmProfileUrl,
			'tm_birthdate' => $tmBirthdate,
			'tm_positions' => $tmPositions,
			'tm_nationality' => $tmNationality,
			'tm_market_value' => (string) $tmMarketValue,
			'tm_position_main' => (string) $tmPositionMain,
			'tm_position_second' => (string) $tmPositionSecond,
			'tm_position_third' => (string) $tmPositionThird,
			'tm_image_url' => $tmImageUrl,
			'tm_source_type' => $tmSourceType,
			'tm_height_cm' => (string) $tmHeightCm,
			'talent_level' => (string) $talentLevel,
			'development_stability' => (string) $developmentStability,
			'market_value_est' => (string) $marketEstimate,
			'market_value_true' => (string) $marketValueTrue,
			'market_value_accuracy' => (string) $marketAccuracy,
			'strong_foot' => $strongFoot,
			'personality_label' => $personalityLabel,
			'attributes_json' => json_encode($attributeGroups, JSON_UNESCAPED_UNICODE),
			'pa_attributes_json' => json_encode($paAttributes, JSON_UNESCAPED_UNICODE),
			'decision' => 'open'
		);
	}

	private static function buildAttributeGroups($position, $strength, $focus) {
		$base=(int)$strength;
		$g=array('Technik'=>$base+mt_rand(-6,6),'Mentalität'=>$base+mt_rand(-6,6),'Athletik'=>$base+mt_rand(-6,6),'Spielintelligenz'=>$base+mt_rand(-6,6),'Kreativität'=>$base+mt_rand(-8,8));
		if($position==='Torwart'){$g['Spielintelligenz']+=4;$g['Kreativität']-=8;}
		elseif($position==='Abwehr'){$g['Mentalität']+=5;$g['Spielintelligenz']+=4;$g['Kreativität']-=4;}
		elseif($position==='Mittelfeld'){$g['Technik']+=4;$g['Spielintelligenz']+=5;$g['Kreativität']+=4;}
		else{$g['Athletik']+=4;$g['Kreativität']+=3;}
		if($focus==='technical')$g['Technik']+=8;if($focus==='athletic')$g['Athletik']+=8;if($focus==='mentality'){$g['Mentalität']+=7;$g['Spielintelligenz']+=5;}
		foreach($g as $k=>$v)$g[$k]=max(1,min(100,(int)$v));return $g;
	}

	public static function suggestSecondaryPositions($mainPosition, $seed) {
		$mainPosition = class_exists('PlayerAttributeDefinitionService') ? PlayerAttributeDefinitionService::normalizeMainPosition($mainPosition) : strtoupper(trim((string) $mainPosition));
		$nearby = array(
			'T'=>array(), 'IV'=>array('DM','LV','RV'), 'LV'=>array('LM','IV'), 'RV'=>array('RM','IV'),
			'DM'=>array('ZM','IV'), 'ZM'=>array('DM','OM','LM','RM'), 'OM'=>array('ZM','LS','RS'),
			'LM'=>array('LV','LS','ZM'), 'RM'=>array('RV','RS','ZM'), 'LS'=>array('LM','MS'),
			'RS'=>array('RM','MS'), 'MS'=>array('LS','RS','OM')
		);
		$options = $nearby[$mainPosition] ?? array();
		if (!count($options)) return array();
		$hash = (int) sprintf('%u', crc32((string) $seed . '|secondary'));
		$roll = $hash % 100;
		if ($roll >= 42) return array();
		$index = ((int) sprintf('%u', crc32((string) $seed . '|secondary-choice'))) % count($options);
		$result = array($options[$index]);
		if ($roll < 8 && count($options) > 1) $result[] = $options[($index + 1) % count($options)];
		return $result;
	}

	private static function choosePositionFromGroup($group, $speciality) {
		$group=self::normalizePositionGroup($group);
		if($group==='goalkeeper')return 'Torwart';if($group==='defense')return 'Abwehr';if($group==='midfield')return 'Mittelfeld';if($group==='attack')return 'Sturm';
		return self::choosePosition($speciality);
	}


	private static function choosePosition($speciality) {
		$speciality = (string) $speciality;
		$prob = array(
			"Torwart" => 15,
			"Abwehr" => 30,
			"Mittelfeld" => 35,
			"Sturm" => 20
		);
		if ($speciality === "Torwart") {
			$prob = array("Torwart" => 40, "Abwehr" => 30, "Mittelfeld" => 25, "Sturm" => 5);
		} elseif ($speciality === "Abwehr") {
			$prob = array("Torwart" => 10, "Abwehr" => 50, "Mittelfeld" => 30, "Sturm" => 10);
		} elseif ($speciality === "Mittelfeld") {
			$prob = array("Torwart" => 10, "Abwehr" => 15, "Mittelfeld" => 60, "Sturm" => 15);
		} elseif ($speciality === "Sturm") {
			$prob = array("Torwart" => 5, "Abwehr" => 15, "Mittelfeld" => 40, "Sturm" => 40);
		}
		return SimulationHelper::selectItemFromProbabilities($prob);
	}

	private static function chooseArchetype($network, $durationKey, $personality) {
		$wRoh = (int) getConfig("youth_scouting_archetype_rohdiamant_pct");
		$wSofort = (int) getConfig("youth_scouting_archetype_soforthilfe_pct");
		$wFehl = (int) getConfig("youth_scouting_archetype_fehleinschaetzung_pct");
		$wWonder = (int) getConfig("youth_scouting_wondertalent_probability");
		if ($wRoh < 1 && $wSofort < 1 && $wFehl < 1 && $wWonder < 1) {
			$wRoh = 50; $wSofort = 38; $wFehl = 10; $wWonder = 2;
		}
		$wWonder += (int) round(((int) $network - 50) * 0.06);
		$wRoh += (int) round(((int) $network - 50) * 0.02);
		$wSofort += (int) round(((int) $network - 50) * 0.03);
		if ($durationKey === 'long') {
			$wWonder += 2;
			$wFehl -= 2;
		}
		if (strtolower((string) $personality) === 'risikofreudig') {
			$wWonder += 2;
			$wFehl += 1;
		} elseif (strtolower((string) $personality) === 'konservativ') {
			$wSofort += 2;
			$wFehl -= 1;
		}
		return SimulationHelper::selectItemFromProbabilities(array(
			'rohdiamant' => max(1, $wRoh),
			'soforthilfe' => max(1, $wSofort),
			'wundertalent' => max(1, $wWonder),
			'fehleinschaetzung' => max(1, $wFehl),
		));
	}

	private static function archetypeComment($archetype) {
		if ($archetype === 'wundertalent') {
			return 'Außergewöhnliches Talentprofil. Sehr selten!';
		}
		if ($archetype === 'soforthilfe') {
			return 'Schon jetzt relativ reif, sofort einsetzbar.';
		}
		if ($archetype === 'fehleinschaetzung') {
			return 'Wirkt interessant, aber die Daten sind unsicher.';
		}
		return 'Roh, aber mit viel Entwicklungspotenzial.';
	}

	private static function scoutFineRoleLabel($position, $seed) {
		$roles = array(
			'Torwart' => array('Torwart'),
			'Abwehr' => array('Innenverteidiger', 'Rechtsverteidiger', 'Linksverteidiger'),
			'Mittelfeld' => array('Zentrales Mittelfeld', 'Offensives Mittelfeld', 'Defensives Mittelfeld'),
			'Sturm' => array('Mittelstürmer', 'Rechter Flügel', 'Linker Flügel'),
		);
		$p = (string) $position;
		$list = isset($roles[$p]) ? $roles[$p] : $roles['Mittelfeld'];
		$idx = abs((int) crc32((string) $seed . '|rolelbl')) % count($list);
		return (string) $list[$idx];
	}

	private static function scoutRiskHeadlineAttr($position, $seed) {
		$map = array(
			'Torwart' => array('Erwartungs-Management', 'Strafraum-Verhalten', 'Fußspiel', 'Abpraller'),
			'Abwehr' => array('Zweikampf', 'Kopfball', 'Tempo', 'Spielaufbau'),
			'Mittelfeld' => array('Passspiel', 'Übersicht', 'Laufarbeit', 'Zweikampf'),
			'Sturm' => array('Abschluss', 'Tempo', 'Dribbling', 'Pressing'),
		);
		$p = (string) $position;
		$labels = isset($map[$p]) ? $map[$p] : $map['Mittelfeld'];
		$idx = abs((int) crc32((string) $seed . '|rhat')) % count($labels);
		return (string) $labels[$idx];
	}

	private static function generateScoutReport(array $player, array $scout) {
		$country = (string) ($player['country'] ?? '');
		$pos = (string) ($player['position'] ?? 'Mittelfeld');
		$strengthTrue = (int) ($player['strength'] ?? 50);
		$estMin = (int) ($player['strength_est_min'] ?? $strengthTrue);
		$estMax = (int) ($player['strength_est_max'] ?? $strengthTrue);
		$stDisplay = (int) max(1, min(99, round(($estMin + $estMax) / 2)));
		$potLoTrue = (int) ($player['potential_band_lo'] ?? 0);
		$potHiTrue = (int) ($player['potential_band_hi'] ?? 0);
		if ($potLoTrue < 1 || $potHiTrue < $potLoTrue + 1) {
			$potLoTrue = max(1, $stDisplay + 2);
			$potHiTrue = min(95, $potLoTrue + 8);
		}
		$archetype = (string) ($player['archetype'] ?? 'rohdiamant');
		$exp = (int) ($scout['expertise'] ?? 50);
		$age = (int) ($player['age'] ?? 17);
		$name = trim((string) ($player['firstname'] ?? '') . ' ' . (string) ($player['lastname'] ?? ''));
		$hid = (string) ($player['potential_hidden'] ?? '');
		$seed = $name . '|' . $country . '|' . $pos . '|' . $hid;

		$roleLabel = self::scoutFineRoleLabel($pos, $seed);
		$riskAttr = self::scoutRiskHeadlineAttr($pos, $seed);

		$tone = self::countryTone($country);
		$style = 'solider Raumfindung';
		$strengthText = 'gute Grundtechnik';
		$risk = 'Entscheidungen unter Druck schwanken';
		if ($pos === 'Sturm') {
			$style = 'zielstrebigem Tiefenspiel';
			$strengthText = 'Abschluss und Timing im Strafraum';
			$risk = 'im Kombinationsspiel noch wechselhaft';
		} elseif ($pos === 'Abwehr') {
			$style = 'körperbetontem Verteidigen';
			$strengthText = 'Zweikampfverhalten und Kopfballspiel';
			$risk = 'bei schnellen Richtungswechseln anfällig';
		} elseif ($pos === 'Torwart') {
			$style = 'aktiver Strafraumkontrolle';
			$strengthText = 'Reflexe auf der Linie';
			$risk = 'Spieleröffnung unter Druck inkonstant';
		}
		if ($archetype === 'wundertalent') {
			$strengthText = 'außergewöhnliche Aktionen im letzten Drittel';
			$risk = 'körperliche Stabilität muss aufgebaut werden';
		} elseif ($archetype === 'fehleinschaetzung') {
			$risk = 'Leistungsniveau schwankt stark von Spiel zu Spiel';
		}

		if (!class_exists('YouthScoutReportGenerator')) {
			$fallback = 'Scoutbericht – ' . $name . "\n\n" . $name . ' (' . $roleLabel . "): Potenzial ca. " . $potLoTrue . '–' . $potHiTrue . ".\n";
			return array(
				'summary' => 'Risiko: ' . $riskAttr . ' — Hauptstärke ' . $strengthText . '. Größtes Risiko: ' . $risk . '.',
				'report' => $fallback,
				'mini_insight' => '',
				'shown_pot_min' => $potLoTrue,
				'shown_pot_max' => $potHiTrue,
			);
		}

		list($formVal, $trendVal) = YouthScoutReportGenerator::syntheticFormAndTrend($archetype, $seed, $age);

		$gen = YouthScoutReportGenerator::generate(array(
			'sp1' => $name,
			'pos' => $roleLabel,
			'st' => $stDisplay,
			'pot_min' => $potLoTrue,
			'pot_max' => $potHiTrue,
			'form' => $formVal,
			'trend' => $trendVal,
			'age' => $age,
			'scout_level' => $exp,
			'archetype' => $archetype,
			'narrative_tone' => $tone,
			'narrative_style' => $style,
			'narrative_strength_focus' => $strengthText,
		), $seed);

		$summary = 'Risiko: ' . $riskAttr . ' — Hauptstärke ' . $strengthText . '. Größtes Risiko: ' . $risk . '.';

		return array(
			'summary' => $summary,
			'report' => (string) ($gen['report'] ?? ''),
			'mini_insight' => (string) ($gen['mini_insight'] ?? ''),
			'shown_pot_min' => (int) ($gen['shown_min'] ?? $potLoTrue),
			'shown_pot_max' => (int) ($gen['shown_max'] ?? $potHiTrue),
		);
	}

	private static function countryTone($country) {
		$c = strtolower((string) $country);
		if (strpos($c, 'brasil') !== false) {
			return 'kreativen und emotionalen';
		}
		if (strpos($c, 'deutsch') !== false) {
			return 'strukturierten und nüchternen';
		}
		if (strpos($c, 'england') !== false) {
			return 'physischen und intensiven';
		}
		if (strpos($c, 'span') !== false) {
			return 'technisch-taktischen';
		}
		return 'realistischen';
	}

	private static function randomNamePart($fileName, $fallback) {
		$items = @file($fileName, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
		$itemsCount = is_array($items) ? count($items) : 0;
		if (!$itemsCount) {
			return $fallback;
		}
		return (string) $items[mt_rand(0, $itemsCount - 1)];
	}

	public static function ensureLocalPortraitForCandidate(array $candidate, $candidateId, $country, $currentUrl = '') {
		$candidateId = (int) $candidateId;
		$currentUrl = trim((string) $currentUrl);
		if ($candidateId > 0 && self::isLocalPortraitUrl($currentUrl)) {
			$localPath = BASE_FOLDER . str_replace('/', DIRECTORY_SEPARATOR, parse_url($currentUrl, PHP_URL_PATH));
			if (file_exists($localPath)) {
				return $currentUrl;
			}
		}

		$cacheDir = BASE_FOLDER . '/generated/youth_scout_portraits';
		if (!is_dir($cacheDir)) {
			@mkdir($cacheDir, 0775, true);
		}
		$webBase = '/generated/youth_scout_portraits';
		$variants = array(
			self::buildPortraitUrlForCandidate($candidate, $candidateId, $country, 0, 0),
			self::buildPortraitUrlForCandidate($candidate, $candidateId, $country, 7919, 1),
			self::buildPortraitUrlForCandidate($candidate, $candidateId, $country, 15485863, 2),
			self::buildPortraitUrlForCandidate($candidate, $candidateId, $country, 32452843, 3),
			self::buildPortraitUrlForCandidate($candidate, $candidateId, $country, 49979687, 4),
		);
		foreach ($variants as $idx => $url) {
			$binary = self::downloadPortraitBinary($url);
			if ($binary === '') {
				continue;
			}
			$ext = self::detectImageExtension($binary);
			if ($ext === '') {
				continue;
			}
			$fileName = 'cand_' . $candidateId . '_' . $idx . '.' . $ext;
			$fsPath = $cacheDir . '/' . $fileName;
			if (@file_put_contents($fsPath, $binary) !== false && file_exists($fsPath)) {
				return $webBase . '/' . $fileName;
			}
		}

		return $variants[0];
	}

	private static function isLocalPortraitUrl($url) {
		$url = trim((string) $url);
		return (strpos($url, '/generated/youth_scout_portraits/') === 0);
	}

	private static function detectImageExtension($binary) {
		if (!is_string($binary) || strlen($binary) < 8) {
			return '';
		}
		$h2 = substr($binary, 0, 2);
		$h3 = substr($binary, 0, 3);
		$h4 = substr($binary, 0, 4);
		if ($h3 === "\xFF\xD8\xFF") return 'jpg';
		if ($h4 === "\x89PNG") return 'png';
		if ($h4 === "RIFF" && strpos($binary, 'WEBP') !== false) return 'webp';
		if ($h4 === "GIF8") return 'gif';
		return '';
	}

	private static function downloadPortraitBinary($url) {
		$url = trim((string) $url);
		if ($url === '') {
			return '';
		}
		$data = '';
		if (function_exists('curl_init')) {
			$ch = curl_init($url);
			if ($ch) {
				curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
				curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
				curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
				curl_setopt($ch, CURLOPT_TIMEOUT, 4);
				curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
				curl_setopt($ch, CURLOPT_USERAGENT, 'OWS Youth Scout Portrait Cache');
				$resp = curl_exec($ch);
				$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
				curl_close($ch);
				if ($resp !== false && $code >= 200 && $code < 300) {
					$data = (string) $resp;
				}
			}
		}
		if ($data === '' && ini_get('allow_url_fopen')) {
			$ctx = stream_context_create(array('http' => array('timeout' => 4, 'ignore_errors' => true)));
			$resp = @file_get_contents($url, false, $ctx);
			if ($resp !== false) {
				$data = (string) $resp;
			}
		}
		return $data;
	}

	private static function reuseExistingCachedPortrait($cacheDir, $webBase) {
		$cacheDir = (string) $cacheDir;
		if (!is_dir($cacheDir)) {
			return '';
		}
		$files = @scandir($cacheDir);
		if (!is_array($files) || !count($files)) {
			return '';
		}
		$candidates = array();
		foreach ($files as $f) {
			$f = (string) $f;
			if ($f === '.' || $f === '..') {
				continue;
			}
			$lower = strtolower($f);
			if (strpos($lower, '_fallback.svg') !== false) {
				continue;
			}
			if (!(substr($lower, -4) === '.jpg' || substr($lower, -5) === '.jpeg' || substr($lower, -4) === '.png' || substr($lower, -5) === '.webp' || substr($lower, -4) === '.gif')) {
				continue;
			}
			$full = rtrim($cacheDir, '/\\') . '/' . $f;
			if (is_file($full)) {
				$candidates[] = $f;
			}
		}
		if (!count($candidates)) {
			return '';
		}
		$pick = $candidates[array_rand($candidates)];
		return rtrim((string) $webBase, '/\\') . '/' . $pick;
	}

	private static function resolveNameFilePath($country, $filename) {
		$country = trim((string) $country);
		$filename = trim((string) $filename);
		if ($country !== '' && $filename !== '' && class_exists('YouthPlayersDataService')) {
			$candidates = array($country);
			$ascii = str_replace(
				array('Ä', 'Ö', 'Ü', 'ä', 'ö', 'ü', 'ß'),
				array('Ae', 'Oe', 'Ue', 'ae', 'oe', 'ue', 'ss'),
				$country
			);
			if ($ascii !== $country) {
				$candidates[] = $ascii;
			}
			$plain = preg_replace('/[^a-z0-9]+/i', '', $ascii);
			if (is_string($plain) && $plain !== '') {
				$candidates[] = $plain;
			}
			$lower = function_exists('mb_strtolower') ? mb_strtolower($country, 'UTF-8') : strtolower($country);
			if ($lower === 'österreich' || $lower === 'oesterreich' || $lower === 'austria') {
				$candidates[] = 'Oesterreich';
			}
			$candidates = array_values(array_unique($candidates));
			foreach (YouthPlayersDataService::getNamesBaseDirectories() as $baseDir) {
				foreach ($candidates as $candidate) {
					$path = rtrim((string) $baseDir, "/\\") . "/" . $candidate . "/" . $filename;
					if (file_exists($path)) {
						return $path;
					}
				}
			}
		}
		return BASE_FOLDER . "/admin/config/names/" . $country . "/" . $filename;
	}

	/**
	 * Removes club source links that belong to a club already represented in the game.
	 * Country and player sources remain usable; their individual profiles are filtered below.
	 */
	public static function filterProtectedClubSourceUrls(DbConnection $db, array $urls, &$blockedCount = 0) {
		$blockedCount = 0;
		$allowed = array();
		foreach ($urls as $url) {
			$url = trim((string) $url);
			if ($url === '') continue;
			$clubId = self::extractTmClubId($url);
			$clubName = self::clubNameFromTmUrl($url);
			if (self::isProtectedGameClub($db, $clubId, $clubName)) {
				$blockedCount++;
				continue;
			}
			$allowed[] = $url;
		}
		return $allowed;
	}

	private static function isExternalProfileFromProtectedGameClub(DbConnection $db, array $profile) {
		return self::isProtectedGameClub($db, (int) ($profile['club_transfermarkt_id'] ?? 0), (string) ($profile['club_name'] ?? ''));
	}

	private static function isProtectedGameClub(DbConnection $db, $tmClubId, $clubName) {
		static $clubs = null;
		if ($clubs === null) {
			$clubs = array('ids' => array(), 'names' => array());
			$hasTmId = false;
			$col = @$db->connection->query("SHOW COLUMNS FROM verein LIKE 'transfermarkt_verein_id'");
			if ($col) { $hasTmId = $col->num_rows > 0; $col->free(); }
			$columns = $hasTmId ? 'name, transfermarkt_verein_id' : 'name';
			$result = $db->querySelect($columns, 'verein', "name IS NOT NULL AND name <> ''", array(), 5000);
			while ($club = $result->fetch_array()) {
				$id = $hasTmId ? (int) ($club['transfermarkt_verein_id'] ?? 0) : 0;
				if ($id > 0) $clubs['ids'][$id] = true;
				$nameKey = self::normalizeClubIdentity((string) ($club['name'] ?? ''));
				if ($nameKey !== '') $clubs['names'][$nameKey] = true;
			}
			$result->free();
		}
		$tmClubId = (int) $tmClubId;
		if ($tmClubId > 0 && isset($clubs['ids'][$tmClubId])) return true;
		$nameKey = self::normalizeClubIdentity((string) $clubName);
		if ($nameKey === '') return false;
		if (isset($clubs['names'][$nameKey])) return true;
		foreach ($clubs['names'] as $protectedName => $_unused) {
			if (strlen($protectedName) >= 7 && (strpos($nameKey, $protectedName) === 0 || strpos($protectedName, $nameKey) === 0)) return true;
		}
		return false;
	}

	private static function normalizeClubIdentity($name) {
		$name = html_entity_decode(trim((string) $name), ENT_QUOTES, 'UTF-8');
		$name = preg_replace('/\b(?:u|under)\s*-?\s*\d{1,2}\b/iu', ' ', $name);
		$name = preg_replace('/\b(?:a|b)[-\s]*jugend\b|\bjugend\b|\byouth\b|\breserve(?:n)?\b|\bii\b/iu', ' ', $name);
		if (function_exists('iconv')) { $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name); if ($ascii !== false) $name = $ascii; }
		$name = strtolower((string) $name);
		return preg_replace('/[^a-z0-9]+/', '', $name);
	}

	private static function extractTmClubId($url) {
		if (preg_match('#/verein/(\d+)#', (string) $url, $match)) return (int) $match[1];
		return 0;
	}

	private static function clubNameFromTmUrl($url) {
		$url = trim((string) $url);
		if (preg_match('#transfermarkt\.[^/]+/([^/?#]+)/#i', $url, $match)) return urldecode(str_replace('-', ' ', (string) $match[1]));
		return '';
	}

	private static function pickExternalRealPlayerProfile(DbConnection $db, $country) {
		self::ensureSchema($db);
		$country = trim((string) $country);
		if ($country === '') {
			return null;
		}
		static $cache = array();
		if (array_key_exists($country, $cache)) {
			$list = $cache[$country];
		} else {
			$list = self::loadExternalRealPlayerProfiles($db, $country, 120);
			$cache[$country] = $list;
		}
		if (!is_array($list) || !count($list)) {
			return null;
		}
		$pick = $list[array_rand($list)];
		return is_array($pick) ? $pick : null;
	}

	private static function loadExternalRealPlayerProfiles(DbConnection $db, $country, $limit = 120) {
		$country = trim((string) $country);
		$limit = max(10, min(180, (int) $limit));
		$res = $db->querySelect(
			'id, source_type, source_url, min_age, max_age',
			self::TABLE_SOURCES,
			"country = '%s' AND active = 1 ORDER BY id DESC",
			array($country),
			300
		);
		$sources = array();
		while ($r = $res->fetch_array()) {
			$u = trim((string) ($r['source_url'] ?? ''));
			if ($u === '') {
				continue;
			}
			$t = strtolower(trim((string) ($r['source_type'] ?? 'country')));
			if ($t !== 'country' && $t !== 'club' && $t !== 'player') {
				$t = 'country';
			}
			$sources[] = array(
				'type' => $t,
				'url' => $u,
				'min_age' => max(0, (int) ($r['min_age'] ?? 0)),
				'max_age' => max(0, (int) ($r['max_age'] ?? 0))
			);
		}
		$res->free();
		if (!count($sources)) {
			return array();
		}

		$profiles = array();
		$seen = array();
		foreach ($sources as $src) {
			$profileLinks = self::extractTransfermarktProfileLinksBySource($src);
			foreach ($profileLinks as $profileUrl) {
				$pid = self::extractTmPlayerId($profileUrl);
				$key = ($pid > 0) ? ('pid:' . $pid) : ('url:' . md5($profileUrl));
				if (isset($seen[$key])) {
					continue;
				}
				$seen[$key] = true;
				$html = self::downloadHtml($profileUrl);
				if ($html === '') {
					continue;
				}
				$p = self::parseTransfermarktPlayerProfile($html, $profileUrl);
				if (!is_array($p) || !strlen((string) ($p['first_name'] ?? ''))) {
					continue;
				}
				$age = (int) ($p['age'] ?? 0);
				$minAge = (int) ($src['min_age'] ?? 0);
				$maxAge = (int) ($src['max_age'] ?? 0);
				if ($age > 0 && $minAge > 0 && $age < $minAge) {
					continue;
				}
				if ($age > 0 && $maxAge > 0 && $age > $maxAge) {
					continue;
				}
				$p['source_type'] = (string) ($src['type'] ?? 'country');
				// Players affiliated with a club already represented in this game are protected.
				if (self::isExternalProfileFromProtectedGameClub($db, $p)) {
					continue;
				}
				if (self::looksLikeExistingPlayer($db, $p, $country)) {
					continue;
				}
				$profiles[] = $p;
				if (count($profiles) >= $limit) {
					break 2;
				}
			}
		}
		return $profiles;
	}

	private static function downloadHtml($url) {
		$url = trim((string) $url);
		if ($url === '') return '';
		$data = '';
		if (function_exists('curl_init')) {
			$ch = curl_init($url);
			if ($ch) {
				curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
				curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
				curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
				curl_setopt($ch, CURLOPT_TIMEOUT, 6);
				curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
				curl_setopt($ch, CURLOPT_USERAGENT, 'OWS Youth Scout Sources');
				$resp = curl_exec($ch);
				$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
				curl_close($ch);
				if ($resp !== false && $code >= 200 && $code < 300) {
					$data = (string) $resp;
				}
			}
		}
		if ($data === '' && ini_get('allow_url_fopen')) {
			$ctx = stream_context_create(array('http' => array('timeout' => 6, 'ignore_errors' => true, 'header' => "User-Agent: OWS Youth Scout Sources\r\n")));
			$resp = @file_get_contents($url, false, $ctx);
			if ($resp !== false) $data = (string) $resp;
		}
		return $data;
	}

	private static function extractTransfermarktProfileLinksBySource(array $source) {
		$url = trim((string) ($source['url'] ?? ''));
		$type = strtolower(trim((string) ($source['type'] ?? 'country')));
		if ($url === '') {
			return array();
		}
		if ($type === 'player') {
			return array(self::normalizeTransfermarktProfileUrl($url));
		}
		$html = self::downloadHtml($url);
		if ($html === '') {
			return array();
		}
		return self::parseTransfermarktProfileLinksFromHtml($html, 260);
	}

	private static function parseTransfermarktProfileLinksFromHtml($html, $limit = 220) {
		$html = (string) $html;
		if ($html === '') return array();
		$doc = new DOMDocument();
		@$doc->loadHTML('<?xml encoding="UTF-8">' . $html);
		$xpath = new DOMXPath($doc);
		$nodes = $xpath->query("//a[contains(@href,'/profil/spieler/') or contains(@href,'/spieler/profil/')]");
		$out = array();
		$seen = array();
		for ($i = 0; $i < $nodes->length; $i++) {
			$a = $nodes->item($i);
			if (!$a instanceof DOMElement) continue;
			$href = trim((string) $a->getAttribute('href'));
			if (!strlen($href)) continue;
			$full = self::normalizeTransfermarktProfileUrl($href);
			$id = self::extractTmPlayerId($full);
			$key = ($id > 0) ? ('pid:' . $id) : ('url:' . md5($full));
			if (isset($seen[$key])) continue;
			$seen[$key] = true;
			$out[] = $full;
			if (count($out) >= $limit) break;
		}
		return $out;
	}

	private static function normalizeTransfermarktProfileUrl($url) {
		$url = trim((string) $url);
		if (strpos($url, '//') === 0) {
			$url = 'https:' . $url;
		}
		if (!preg_match('#^https?://#i', $url)) {
			if (strpos($url, '/') !== 0) {
				$url = '/' . $url;
			}
			$url = 'https://www.transfermarkt.de' . $url;
		}
		return $url;
	}

	private static function extractTmPlayerId($url) {
		$url = (string) $url;
		if (preg_match('#/spieler/([0-9]+)#', $url, $m)) {
			return (int) $m[1];
		}
		if (preg_match('#spieler_id=([0-9]+)#', $url, $m)) {
			return (int) $m[1];
		}
		return 0;
	}

	private static function parseTransfermarktPlayerProfile($html, $profileUrl) {
		$html = (string) $html;
		$first = '';
		$last = '';
		if (class_exists('TransfermarktImportService')) {
			$nameParts = TransfermarktImportService::extractPlayerNamePartsFromProfileHtml($html);
			$first = trim((string) ($nameParts[0] ?? ''));
			$last = trim((string) ($nameParts[1] ?? ''));
			if ($last === '-' || $last === 'Unbekannt') {
				$last = '';
			}
		}
		if ($first === '') {
			$name = self::firstRegex($html, array(
				'/<meta[^>]+property="og:title"[^>]+content="([^"]+)"/i',
				'/<h1[^>]*class="data-header__headline-wrapper"[^>]*>.*?<strong>(.*?)<\/strong>/is',
				'/<title>(.*?)<\/title>/is'
			), '');
			$name = html_entity_decode(trim((string) preg_replace('/\s+/', ' ', strip_tags($name))), ENT_QUOTES, 'UTF-8');
			$name = preg_replace('/\s*\|\s*Transfermarkt.*$/i', '', (string) $name);
			$name = preg_replace('/\s*-\s*Profil.*$/i', '', (string) $name);
			$name = preg_replace('/\s+\d{2}\/\d{2}$/u', '', trim((string) $name));
			$parts = preg_split('/\s+/u', trim((string) $name), 2, PREG_SPLIT_NO_EMPTY);
			$first = is_array($parts) && count($parts) ? (string) $parts[0] : '';
			$last = (is_array($parts) && count($parts) >= 2) ? (string) $parts[1] : '';
		}
		if (class_exists('YouthPlayersDataService')) {
			$probe = array('firstname' => $first, 'lastname' => $last);
			YouthPlayersDataService::sanitizeYouthPlayerNameFields($probe);
			$first = (string) ($probe['firstname'] ?? $first);
			$last = (string) ($probe['lastname'] ?? $last);
		}

		$age = (int) self::firstRegex($html, array('/Alter:\s*<\/span>\s*<span[^>]*>(\d{1,2})/i', '/"age"\s*:\s*"(\d{1,2})"/i'), '0');
		$birth = trim((string) self::firstRegex($html, array('/Geboren(?: am)?:\s*<\/span>\s*<span[^>]*>([^<]+)/i', '/birthDate"\s*:\s*"([^"]+)"/i'), ''));
		$nation = trim((string) self::firstRegex($html, array('/Nationalit[aä]t:\s*<\/span>\s*<span[^>]*>([^<]+)/i', '/"nationality"\s*:\s*"([^"]+)"/i'), ''));
		$posMain = trim((string) self::firstRegex($html, array('/Position:\s*<\/span>\s*<span[^>]*>([^<]+)/i'), ''));
		$posAll = trim((string) self::firstRegex($html, array('/Hauptposition:\s*<\/span>\s*<span[^>]*>([^<]+)/i'), $posMain));
		$mvText = trim((string) self::firstRegex($html, array('/Marktwert:\s*<\/span>\s*<span[^>]*>([^<]+)/i'), ''));
		$mv = self::parseTransfermarktMarketValueToInt($mvText);
		$img = trim((string) self::firstRegex($html, array('/<meta[^>]+property="og:image"[^>]+content="([^"]+)"/i'), ''));
		$heightCm = (int) self::firstRegex($html, array(
			'/Gr(?:ö|oe|o)ße:\s*<\/span>\s*<span[^>]*>(\d{2,3})\s*cm/i',
			'/Körpergröße:\s*<\/span>\s*<span[^>]*>(\d{2,3})\s*cm/i',
			'/(\d{2,3})\s*cm/i'
		), '0');

		$clubUrl = self::firstRegex($html, array(
			'#data-header__club-info.*?<a[^>]+href="([^"]*/verein/\d+[^"]*)"#is',
			'#Verein:\s*</span>\s*<span[^>]*>.*?<a[^>]+href="([^"]*/verein/\d+[^"]*)"#is'
		), '');
		$clubName = self::firstRegex($html, array(
			'#data-header__club-info.*?<a[^>]+href="[^"]*/verein/\d+[^"]*"[^>]*>(.*?)</a>#is',
			'#Verein:\s*</span>\s*<span[^>]*>.*?<a[^>]+href="[^"]*/verein/\d+[^"]*"[^>]*>(.*?)</a>#is'
		), '');
		$clubName = html_entity_decode(trim((string) preg_replace('/\s+/', ' ', strip_tags($clubName))), ENT_QUOTES, 'UTF-8');
		// Club crests are often the first link in the TM header. Prefer the first linked club label.
		if ($clubName === '' && preg_match_all('#<a[^>]+href="([^"]*/verein/\d+[^"]*)"[^>]*>(.*?)</a>#is', $html, $clubMatches, PREG_SET_ORDER)) {
			foreach ($clubMatches as $clubMatch) {
				$label = html_entity_decode(trim((string) preg_replace('/\s+/', ' ', strip_tags((string) ($clubMatch[2] ?? '')))), ENT_QUOTES, 'UTF-8');
				if ($label !== '') { $clubUrl = (string) ($clubMatch[1] ?? ''); $clubName = $label; break; }
			}
		}
		$clubId = self::extractTmClubId($clubUrl);

		return array(
			'profile_url' => self::normalizeTransfermarktProfileUrl($profileUrl),
			'first_name' => $first,
			'last_name' => $last,
			'full_name' => trim($first . ' ' . $last),
			'age' => $age,
			'birthdate' => $birth,
			'position_main' => $posMain,
			'positions' => $posAll,
			'nationality' => $nation,
			'market_value' => $mv,
			'image_url' => $img,
			'height_cm' => $heightCm,
			'club_name' => $clubName,
			'club_transfermarkt_id' => $clubId
		);
	}

	private static function firstRegex($text, array $patterns, $fallback = '') {
		$text = (string) $text;
		foreach ($patterns as $p) {
			if (preg_match($p, $text, $m)) {
				return isset($m[1]) ? trim((string) $m[1]) : $fallback;
			}
		}
		return $fallback;
	}

	private static function parseTransfermarktMarketValueToInt($text) {
		$t = trim((string) $text);
		if ($t === '') {
			return 0;
		}
		$t = html_entity_decode($t, ENT_QUOTES, 'UTF-8');
		$t = str_replace(array('€', ' ', "\xc2\xa0"), '', $t);
		$mult = 1;
		if (stripos($t, 'mio') !== false || stripos($t, 'mill') !== false || stripos($t, 'm') !== false) {
			$mult = 1000000;
		} elseif (stripos($t, 'tsd') !== false || stripos($t, 'k') !== false) {
			$mult = 1000;
		}
		$num = preg_replace('/[^0-9,\.]/', '', $t);
		if ($num === '') {
			return 0;
		}
		$num = str_replace('.', '', $num);
		$num = str_replace(',', '.', $num);
		$val = (float) $num;
		return (int) round($val * $mult);
	}

	private static function mapTmPositionToOws($tmPos) {
		$p = strtolower(trim((string) $tmPos));
		if ($p === '') return '';
		if (strpos($p, 'tor') !== false || strpos($p, 'goal') !== false || strpos($p, 'keeper') !== false) return 'Torwart';
		if (strpos($p, 'abwehr') !== false || strpos($p, 'verteid') !== false || strpos($p, 'back') !== false || strpos($p, 'def') !== false) return 'Abwehr';
		if (strpos($p, 'sturm') !== false || strpos($p, 'angriff') !== false || strpos($p, 'wing') !== false || strpos($p, 'forward') !== false || strpos($p, 'striker') !== false) return 'Sturm';
		return 'Mittelfeld';
	}

	private static function buildTmScoutReportAddon(array $p) {
		$lines = array();
		$name = trim((string) ($p['full_name'] ?? ''));
		if ($name !== '') $lines[] = 'Transfermarkt-Profil: ' . $name;
		$age = (int) ($p['age'] ?? 0);
		if ($age > 0) $lines[] = 'Alter: ' . $age;
		$birth = trim((string) ($p['birthdate'] ?? ''));
		if ($birth !== '') $lines[] = 'Geburtsdatum: ' . $birth;
		$pos = trim((string) ($p['positions'] ?? ''));
		if ($pos !== '') $lines[] = 'Position(en): ' . $pos;
		$nat = trim((string) ($p['nationality'] ?? ''));
		if ($nat !== '') $lines[] = 'Nationalitaet: ' . $nat;
		$height = (int) ($p['height_cm'] ?? 0);
		if ($height > 0) $lines[] = 'Koerpergroesse: ' . $height . ' cm';
		$mv = (int) ($p['market_value'] ?? 0);
		if ($mv > 0) $lines[] = 'Marktwert: ' . MarketValuePresentationService::format($mv, 'EUR');
		return implode("\n", $lines);
	}

	private static function looksLikeExistingPlayer(DbConnection $db, array $p, $countryFallback = '') {
		$first = trim((string) ($p['first_name'] ?? ''));
		$last = trim((string) ($p['last_name'] ?? ''));
		if ($first === '') {
			return false;
		}
		$nation = trim((string) ($p['nationality'] ?? ''));
		if ($nation === '') {
			$nation = trim((string) $countryFallback);
		}
		$wherePro = "vorname = '%s' AND nachname = '%s'";
		$paramsPro = array($first, $last);
		if ($nation !== '') {
			$wherePro .= " AND nation = '%s'";
			$paramsPro[] = $nation;
		}
		$r1 = $db->querySelect('COUNT(*) AS c', 'spieler', $wherePro, $paramsPro, 1);
		$row1 = $r1->fetch_array();
		$r1->free();
		if ((int) ($row1['c'] ?? 0) > 0) {
			return true;
		}
		$whereYouth = "firstname = '%s' AND lastname = '%s'";
		$paramsYouth = array($first, $last);
		if ($nation !== '') {
			$whereYouth .= " AND nation = '%s'";
			$paramsYouth[] = $nation;
		}
		$r2 = $db->querySelect('COUNT(*) AS c', 'youthplayer', $whereYouth, $paramsYouth, 1);
		$row2 = $r2->fetch_array();
		$r2->free();
		return ((int) ($row2['c'] ?? 0) > 0);
	}

	private static function countCandidates(DbConnection $db, $missionId) {
		$result = $db->querySelect("COUNT(*) AS c", self::TABLE_CANDIDATE, "mission_id = %d", array((int) $missionId), 1);
		$row = $result->fetch_array();
		$result->free();
		return (int) ($row['c'] ?? 0);
	}

	private static function createYouthPlayerFromCandidate(DbConnection $db, $clubId, array $candidate) {
		$hid = (int) ($candidate['potential_true'] ?? 50);
		$blo = (int) ($candidate['potential_band_lo'] ?? 0);
		$bhi = (int) ($candidate['potential_band_hi'] ?? 0);
		if ($blo < 1 || $bhi < 1 || $bhi < $blo) {
			if (class_exists('PlayerPotentialService')) {
				PlayerPotentialService::ensureSchema($db);
				list($blo, $bhi, $hid2) = PlayerPotentialService::computeYouthPotentialBandAndHidden(
					(int) ($candidate['strength_true'] ?? 30),
					($hid >= 1 && $hid <= 99) ? $hid : null
				);
				if ($hid < 1) {
					$hid = $hid2;
				}
			} else {
				$st = (int) ($candidate['strength_true'] ?? 30);
				$blo = min(93, $st + mt_rand(2, 5));
				$bhi = min(95, $blo + mt_rand(4, 10));
				if ($bhi < $blo + 4) {
					$bhi = min(95, $blo + 4);
				}
			}
		}
		$hid = max(1, min(99, $hid));
		$blo = max(1, min(99, $blo));
		$bhi = max($blo, min(99, $bhi));

		$firstName = (string) ($candidate['firstname'] ?? 'Max');
		$lastName = (string) ($candidate['lastname'] ?? 'Mustermann');
		if (class_exists('YouthPlayersDataService')) {
			$nameProbe = array('firstname' => $firstName, 'lastname' => $lastName);
			YouthPlayersDataService::sanitizeYouthPlayerNameFields($nameProbe);
			$firstName = (string) ($nameProbe['firstname'] ?? $firstName);
			$lastName = (string) ($nameProbe['lastname'] ?? $lastName);
		}

		// Keep the youth age inside the configured youth range so scouted players never
		// end up with a nonsensical value (e.g. "1 year") because of missing config or odd candidate data.
		$minYouthAge = (int) getConfig("youth_scouting_min_age");
		$maxYouthAge = (int) getConfig("youth_min_age_professional");
		if ($minYouthAge < 14) {
			$minYouthAge = 14;
		}
		if ($maxYouthAge < $minYouthAge) {
			$maxYouthAge = max($minYouthAge, 19);
		}
		$youthAge = (int) ($candidate['age_true'] ?? 16);
		if ($youthAge < 1) {
			$youthAge = 16;
		}
		$youthAge = max($minYouthAge, min($maxYouthAge, $youthAge));

		$insert = array(
			"team_id" => (string) (int) $clubId,
			"firstname" => $firstName,
			"lastname" => $lastName,
			"age" => (string) $youthAge,
			"position" => (string) ($candidate['position'] ?? 'Mittelfeld'),
			"nation" => (string) ($candidate['country'] ?? ''),
			"groesse" => (string) mt_rand(165, 198),
			"starker_fuss" => (string)($candidate['strong_foot'] ?? self::randomFoot()),
			"strength" => (string) (int) ($candidate['strength_true'] ?? 30),
			"potenzial" => (string) $hid,
			"portrait_url" => (string) ($candidate['portrait_url'] ?? '')
		);
		$tmHeight = (int) ($candidate['tm_height_cm'] ?? 0);
		if ($tmHeight >= 150 && $tmHeight <= 210) {
			$insert['groesse'] = (string) $tmHeight;
		}
		$tmMv = (int) ($candidate['market_value_true'] ?? $candidate['tm_market_value'] ?? 0);
		if ($tmMv > 0) {
			$insert['marktwert'] = (string) $tmMv;
		}
		$hasBirthdayColumn = false;
		$colRes = @$db->connection->query("SHOW COLUMNS FROM `youthplayer` LIKE 'geburtstag'");
		if ($colRes && $colRes->num_rows > 0) {
			$hasBirthdayColumn = true;
		}
		if ($colRes) {
			$colRes->free();
		}
		if ($hasBirthdayColumn) {
			$isoBirth = null;
			$tmBirth = trim((string) ($candidate['tm_birthdate'] ?? ''));
			if ($tmBirth !== '') {
				$candidateIso = self::parseBirthdateToIso($tmBirth);
				if ($candidateIso !== null) {
					// Only trust the real (Transfermarkt) birthdate when it keeps the player inside the
					// youth age range, so the stored birthday and the displayed age stay consistent
					// instead of "wandering" apart.
					$birthAge = self::ageFromIsoBirthdate($candidateIso);
					if ($birthAge >= $minYouthAge && $birthAge <= $maxYouthAge) {
						$isoBirth = $candidateIso;
						$youthAge = $birthAge;
					}
				}
			}
			if ($isoBirth === null) {
				$isoBirth = self::buildRandomBirthdateFromAge($youthAge);
			}
			$insert['geburtstag'] = $isoBirth;
		}
		// Keep the age column in sync with the stored birthday.
		$insert['age'] = (string) $youthAge;
		if (class_exists('PlayerPotentialService')) {
			PlayerPotentialService::ensureSchema($db);
			$insert['potenzial_band_min'] = (string) $blo;
			$insert['potenzial_band_max'] = (string) $bhi;
			$insert['potenzial_trend'] = '0';
			$insert['talent_factor'] = sprintf('%.4f', PlayerPotentialService::rollTalentFactor());
			$insert['form_rating'] = '0.0000';
			$talent = max(35, min(100, (int) round(($hid * 0.78) + max(0, 19 - $youthAge) * 2.0 + max(0, $hid - (int) ($insert['strength'] ?? 30)) * 0.45)));
			$insert['talent'] = (string) $talent;
			$insert['development_rate'] = (string) max(70, min(180, (int) round(70 + ($talent * 0.75))));
			$insert['pro_readiness'] = (string) max(1, min(100, (int) round((int) ($insert['strength'] ?? 30) + max(0, $youthAge - 16) * 6)));
		}
		$db->queryInsert($insert, "youthplayer");
		$newYouthId = (int) $db->getLastInsertedId();
		if ($newYouthId > 0 && class_exists('YouthPlayersDataService')) {
			$fine = YouthPlayersDataService::finePositionsFromScoutCandidate($candidate);
			$posCols = array();
			if (strlen($fine['position_main'])) {
				$posCols['position_main'] = $fine['position_main'];
				$insert['position'] = YouthPlayersDataService::youthCoarsePositionGroupFromMain($fine['position_main']);
				try {
					$db->queryUpdate(array('position' => (string) $insert['position']), 'youthplayer', 'id = %d', $newYouthId);
				} catch (Exception $e) {
					// ignore
				}
			}
			if (strlen($fine['position_second'])) {
				$posCols['position_second'] = $fine['position_second'];
			}
			if (strlen($fine['position_third'])) {
				$posCols['position_third'] = $fine['position_third'];
			}
			if (count($posCols)) {
				try {
					$db->queryUpdate($posCols, 'youthplayer', 'id = %d', $newYouthId);
				} catch (Exception $e) {
					// ignore
				}
			} elseif (!strlen($fine['position_main'])) {
				YouthPlayersDataService::applyYouthFinePositionsAfterInsert(
					$db,
					$newYouthId,
					(string) ($candidate['position'] ?? 'Mittelfeld'),
					(string) ($candidate['firstname'] ?? '') . (string) ($candidate['lastname'] ?? '')
				);
			}
			$rowProbe = array_merge($insert, array('id' => $newYouthId), $posCols);
			YouthPlayersDataService::ensureYouthPlayerSkillColumns($db);
			PlayerGlobalAttributeService::ensureYouthplayerSchema($db);
			$row=RmdSpotlightService::query($db,'SELECT * FROM youthplayer WHERE id=?',[$newYouthId])[0]??[];
			$stored=json_decode((string)($candidate['pa_attributes_json']??''),true)?:[];
			$keys=AttributeGenerationService::blankAttributes()+array_fill_keys(['ps_1','ps_2','ps_3',GamePlayerDevelopmentService::STATE],null);
			$columns=array_intersect_key($stored,$keys,$row);
			if (AttributeGenerationService::supports($row) && empty($columns[GamePlayerDevelopmentService::STATE])) {
				$generated=AttributeGenerationService::generate($row,true,'full',[],(int)$insert['strength'],null,true);
				$columns=$generated['changes'];
				$columns[GamePlayerDevelopmentService::STATE]=AttributeGenerationService::state($row,$generated,time());
			}
			if ($columns) $db->queryUpdate($columns,'youthplayer','id = %d',$newYouthId);
			if ((int) ($rowProbe['marktwert'] ?? 0) < 1) {
				YouthPlayersDataService::resolveYouthMarktwert($rowProbe, true, $db);
			}
		}
        if ($newYouthId>0) RmdYouthCompetitionPlan::noticeSquad($db,(int)$insert['team_id'],RmdTestSeasonCenter::seasonTimestamp($db));
		return $newYouthId;
	}

	private static function randomFoot() {
		$feet = array('links', 'rechts', 'beidfuessig');
		$weights = array(30, 65, 5);
		$r = mt_rand(1, 100);
		$sum = 0;
		foreach ($weights as $i => $w) {
			$sum += $w;
			if ($r <= $sum) {
				return $feet[$i];
			}
		}
		return 'rechts';
	}

	private static function buildRandomBirthdateFromAge($age) {
		$age = max(1, (int) $age);
		// Anchor exactly $age years in the past, then shift further back by up to ~a year so the
		// birthday has already occurred. This keeps the computed age (also used by the birthday-based
		// age display) exactly equal to $age instead of randomly being one year off.
		$base = strtotime('-' . $age . ' years');
		if ($base === false) {
			$base = time();
		}
		$base -= mt_rand(0, 364) * 86400;
		return date('Y-m-d', $base);
	}

	/**
	 * Berechnet das Alter aus einem ISO-Datum (Y-m-d). Nutzt dieselbe Referenz wie
	 * buildRandomBirthdateFromAge() und die Alters-Anzeige, damit Alter und Geburtstag konsistent bleiben.
	 *
	 * @param string $iso
	 * @return int
	 */
	private static function ageFromIsoBirthdate($iso) {
		$ts = strtotime((string) $iso);
		if ($ts === false || $ts < 1) {
			return 0;
		}
		$age = (int) date('Y') - (int) date('Y', $ts);
		if ((int) date('md') < (int) date('md', $ts)) {
			$age--;
		}
		return max(0, $age);
	}

	/**
	 * Parst Birthdate robust und verhindert "heute"-Fallbacks durch strtotime().
	 *
	 * @param string $raw
	 * @return string|null ISO (Y-m-d)
	 */
	private static function parseBirthdateToIso($raw) {
		$raw = trim((string) $raw);
		if ($raw === '') {
			return null;
		}
		if (preg_match('/(\d{2})\.(\d{2})\.(\d{4})/', $raw, $m)) {
			return sprintf('%04d-%02d-%02d', (int) $m[3], (int) $m[2], (int) $m[1]);
		}
		if (preg_match('/(\d{4})-(\d{2})-(\d{2})/', $raw, $m)) {
			return sprintf('%04d-%02d-%02d', (int) $m[1], (int) $m[2], (int) $m[3]);
		}
		return null;
	}

	private static function cfgInt($key, $defaultValue, $min, $max, $allowZero = false) {
		$v = (int) getConfig($key, $defaultValue);
		if ($allowZero && $v === 0) {
			return 0;
		}
		if ($v <= 0) {
			$v = (int) $defaultValue;
		}
		return max((int) $min, min((int) $max, $v));
	}

	private static function updateScoutProgress(DbConnection $db, $scoutId, $durationKey, $country, $decision, $candidate) {
		$scoutId = (int) $scoutId;
		if ($scoutId < 1) return;
		$res = $db->querySelect('*', 'youthscout', 'id = %d', $scoutId, 1);
		$scout = $res ? $res->fetch_array() : null;
		if ($res) { $res->free(); }
		if (!$scout) return;

		$xpGain = ($durationKey === 'short') ? 8 : (($durationKey === 'intensive') ? 28 : (($durationKey === 'long') ? 20 : 13));
		if (in_array($decision,array('sign','sign_academy','sign_youth'),true)) {
			$xpGain += 10;
			if (is_array($candidate) && (string) ($candidate['archetype'] ?? '') === 'wundertalent') {
				$xpGain += 18;
			}
		}
		$missions = (int) ($scout['missions_completed'] ?? 0) + 1;
		$xp = (int) ($scout['xp'] ?? 0) + $xpGain;
		$level = max(1, (int) ($scout['level'] ?? 1));
		$need = self::xpForNextLevel($level);
		while ($xp >= $need && $level < 99) {
			$xp -= $need;
			$level++;
			$need = self::xpForNextLevel($level);
		}
		$favorite = (string) ($scout['favorite_region'] ?? '');
		if ($favorite === '' || ($missions % 8 === 0 && strlen((string) $country))) {
			$favorite = (string) $country;
		}
		$db->queryUpdate(array(
			'missions_completed' => (string) $missions,
			'talents_found' => (string)((int)($scout['talents_found']??0)+(is_array($candidate)?1:0)),
			'xp' => (string) $xp,
			'level' => (string) $level,
			'favorite_region' => $favorite
		), 'youthscout', 'id = %d', $scoutId);
	}

	private static function xpForNextLevel($level) {
		$level = max(1, (int) $level);
		return 50 + ($level * 12);
	}

	private static function publishMegaFundBuzz(WebSoccer $websoccer, DbConnection $db, $clubId, array $candidate) {
		$clubId = (int) $clubId;
		if ($clubId < 1) return;
		$playerName = trim((string) ($candidate['firstname'] ?? '') . ' ' . (string) ($candidate['lastname'] ?? ''));
		$country = (string) ($candidate['country'] ?? '');
		$text = 'Mega-Fund! ' . $playerName . ' (' . $country . ') gilt als Ausnahmetalent.';

		// No auto-posting to social feed for youth scouting findings.
		if (!class_exists('FanForumService')) {
			$ff = dirname(__FILE__) . '/FanForumService.class.php';
			if (file_exists($ff)) {
				require_once($ff);
			}
		}
		if (class_exists('FanForumService')) {
			@FanForumService::onJournalistRumor($db, $clubId, 0, 'Mega-Talent entdeckt: ' . $playerName . ' sorgt für Hype im Umfeld.');
		}
		// No auto-posting to league news for youth scouting findings.
	}

	private static function notifyMissionFinished(WebSoccer $websoccer, DbConnection $db, $clubId, array $mission, $hasReport) {
		$clubId = (int) $clubId;
		if ($clubId < 1) {
			return;
		}
		$r = $db->querySelect('user_id', 'verein', 'id = %d', $clubId, 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) { $r->free(); }
		$userId = (int) ($row['user_id'] ?? 0);
		if ($userId < 1) {
			return;
		}

		$country = (string) ($mission['country'] ?? '');
		$scoutId = (int) ($mission['scout_id'] ?? 0);
		$scoutName = 'Scout';
		if ($scoutId > 0) {
			$sr = $db->querySelect('name', 'youthscout', 'id = %d', $scoutId, 1);
			$srow = $sr ? $sr->fetch_array() : null;
			if ($sr) { $sr->free(); }
			$scoutName = trim((string) ($srow['name'] ?? ''));
			if (!strlen($scoutName)) {
				$scoutName = 'Scout';
			}
		}

		if (class_exists('NotificationsDataService')) {
			$messageKey = $hasReport ? 'youthteam_scouting_report_ready_notification' : 'youthteam_scouting_report_empty_notification';
			NotificationsDataService::createNotification(
				$websoccer,
				$db,
				$userId,
				$messageKey,
				array('country' => $country, 'scout' => $scoutName),
				'youth_scouting',
				'youth-scouting',
				'',
				$clubId
			);
		}

		if (getConfig('messages_enabled')) {
			$subjectKey = $hasReport ? 'youthteam_scouting_mail_subject_ready' : 'youthteam_scouting_mail_subject_empty';
			$bodyKey = $hasReport ? 'youthteam_scouting_mail_body_ready' : 'youthteam_scouting_mail_body_empty';
			$countryLabel = trim((string) $country);
			if ($countryLabel === '') {
				$countryLabel = 'dem Einsatzgebiet';
			}
			$mailScoutName = trim((string) $scoutName);
			if ($mailScoutName === '') {
				$mailScoutName = 'Scout';
			}
			$subject = getMessage($subjectKey, array($countryLabel));
			// Mail body templates contain two placeholders: country + scout name.
			$body = getMessage($bodyKey, array($countryLabel, $mailScoutName));
			// Some older message templates store escaped "\n"; convert before persisting.
			$body = str_replace("\\n", "\n", (string) $body);
			$briefe = array(
				'empfaenger_id' => (string) $userId,
				'absender_id' => null,
				'absender_name' => $scoutName,
				'datum' => (string) getNowAsTimestamp(),
				'betreff' => (string) $subject,
				'nachricht' => MessagesDataService::buildStructuredMessageContent($body, [
					'category'=>'scouts','priority'=>$hasReport?'important':'info',
					'facts'=>[['label'=>'Einsatzgebiet','value'=>$countryLabel],['label'=>'Scout','value'=>$mailScoutName],
						['label'=>'Ergebnis','value'=>$hasReport?'Bericht verfügbar':'Keine Empfehlungen']],
					'actions'=>[['label'=>'Jugendscouting öffnen','page'=>'youth-scouting','primary'=>true]],
				]),
				'gelesen' => '0',
				'typ' => 'eingang',
			);
			MessagesDataService::mergeBriefeVereinId($db, $briefe, $clubId);
			$db->queryInsert($briefe, 'briefe');
		}
	}
}

?>
