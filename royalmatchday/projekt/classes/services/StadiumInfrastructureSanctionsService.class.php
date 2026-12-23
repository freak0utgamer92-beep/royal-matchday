<?php

class StadiumInfrastructureSanctionsService {

	const AREAS = array('media', 'floodlight', 'security', 'ambience', 'parking', 'transport');

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (!self::hasColumn($db, 'stadiumbuilding', 'infra_area')) {
			$db->connection->query("ALTER TABLE `stadiumbuilding` ADD COLUMN `infra_area` varchar(32) DEFAULT NULL");
		}
		if (!self::hasColumn($db, 'stadiumbuilding', 'infra_level')) {
			$db->connection->query("ALTER TABLE `stadiumbuilding` ADD COLUMN `infra_level` tinyint(3) NOT NULL DEFAULT 0");
		}
		if (!self::hasIndex($db, 'stadiumbuilding', 'idx_stadiumbuilding_infra')) {
			$db->connection->query("ALTER TABLE `stadiumbuilding` ADD INDEX `idx_stadiumbuilding_infra` (`infra_area`,`infra_level`)");
		}
		if (!self::hasTable($db, 'federation_international_block')) {
			$db->connection->query(
				"CREATE TABLE `federation_international_block` (
					`id` int(10) NOT NULL AUTO_INCREMENT,
					`team_id` int(10) NOT NULL,
					`source_season_id` int(10) NOT NULL DEFAULT 0,
					`source_league_id` int(10) NOT NULL DEFAULT 0,
					`created_at` int(11) NOT NULL DEFAULT 0,
					`consumed` tinyint(1) NOT NULL DEFAULT 0,
					PRIMARY KEY (`id`),
					KEY `idx_fib_team` (`team_id`),
					KEY `idx_fib_consumed` (`consumed`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8"
			);
		}
		if (!self::hasTable($db, 'stadium_infra_sanction_log')) {
			$db->connection->query(
				"CREATE TABLE `stadium_infra_sanction_log` (
					`id` int(10) NOT NULL AUTO_INCREMENT,
					`season_id` int(10) NOT NULL DEFAULT 0,
					`league_id` int(10) NOT NULL DEFAULT 0,
					`team_id` int(10) NOT NULL DEFAULT 0,
					`failed_national` tinyint(3) NOT NULL DEFAULT 0,
					`failed_international` tinyint(3) NOT NULL DEFAULT 0,
					`points_deduction` int(10) NOT NULL DEFAULT 0,
					`fine_amount` int(11) NOT NULL DEFAULT 0,
					`forced_relegation` tinyint(1) NOT NULL DEFAULT 0,
					`international_exclusion` tinyint(1) NOT NULL DEFAULT 0,
					`notes` varchar(255) DEFAULT NULL,
					`created_at` int(11) NOT NULL DEFAULT 0,
					PRIMARY KEY (`id`),
					KEY `idx_sisl_season` (`season_id`),
					KEY `idx_sisl_league` (`league_id`),
					KEY `idx_sisl_team` (`team_id`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8"
			);
		}
	}

	public static function applyForSeason(WebSoccer $websoccer, DbConnection $db, $seasonId, $leagueId, bool $transactional = false) {
		self::ensureSchema($db);
		if ((int) getConfig('infra_sanctions_enabled') !== 1) {
			return array();
		}

		$league = self::getLeague($db, $leagueId);
		if (!$league || ((int) $league['is_reserve'] === 1)) {
			return array();
		}

		$teams = self::getTeamsInRankingOrder($db, $leagueId);
		if (!count($teams)) {
			return array();
		}

		$requiredNational = self::getRequiredNationalLevel($league);
		$requiredInternational = max(1, (int) getConfig('infra_required_level_international'));
		$forcedRelegation = array();
		$pointsPenalty = array();
		$outcomes = array();

		foreach ($teams as $team) {
			$teamId = (int) $team['id'];
			// KI-Vereine koennen das Vereinsgelaende nicht selbst ausbauen. Sie duerfen
			// deshalb niemals durch diese Pruefung sportlich sanktioniert werden.
			if (self::isAiControlledTeam($db, $teamId)) {
				continue;
			}
			$levels = self::getAreaLevelsOfTeam($db, $teamId);
			$failedNational = self::countFailedCriteria($levels, $requiredNational);
			$failedInternational = self::countFailedCriteria($levels, $requiredInternational);

			$fine = 0;
			$deduction = 0;
			$forced = false;
			$intlExcluded = false;
			$noteParts = array();

			// International: exclusion flag message + fine.
			if ($failedInternational > 0
					&& (int) getConfig('infra_penalty_international_exclusion_enabled', 0) === 1
					&& class_exists('FederationDataService')) {
				FederationDataService::emitAssociationMessage($db, array(
					'league_id' => $leagueId,
					'club_id' => $teamId,
					'scope' => 'international'
				), 'competition_excluded', 'de', array(
					'ma1' => $team['name'],
					'liga' => $league['name']
				), 'competition');
				FederationDataService::addSocialEvent($db, (int) self::getResponsibleFederationId($db, $leagueId, true), 'competition_excluded',
					'International ausgeschlossen',
					$team['name'] . ' ist fuer die kommende internationale Saison gesperrt.');
				$db->queryInsert(array(
					'team_id' => (string) $teamId,
					'source_season_id' => (string) (int) $seasonId,
					'source_league_id' => (string) (int) $leagueId,
					'created_at' => (string) getNowAsTimestamp(),
					'consumed' => '0'
				), 'federation_international_block');
				$fine += max(0, (int) getConfig('infra_penalty_international_fine'));
				$intlExcluded = true;
				$noteParts[] = 'Intl. Ausschluss';
			}

			// National sanctions by failed criteria count.
			if ($failedNational >= 6) {
				if ((int) getConfig('infra_penalty_force_relegation_enabled', 0) === 1
						&& (int) getConfig('infra_penalty_all6_force_relegate') === 1) {
					$targetLeagueId = self::findSecondLeagueId($db, $league);
					if ($targetLeagueId > 0) {
						$forcedRelegation[$teamId] = $targetLeagueId;
						$forced = true;
						$noteParts[] = 'Zwangsabstieg';
						if (class_exists('FederationDataService')) {
							FederationDataService::emitAssociationMessage($db, array(
								'league_id' => $leagueId,
								'club_id' => $teamId,
								'scope' => 'national'
							), 'infrastructure_license_denied', 'de', array(
								'ma1' => $team['name'],
								'liga' => $league['name']
							), 'infrastructure');
							FederationDataService::addSocialEvent($db, (int) self::getResponsibleFederationId($db, $leagueId, false), 'infrastructure',
								'Lizenzentzug / Zwangsabstieg',
								$team['name'] . ' muss wegen 6 Infrastruktur-Verstoessen absteigen.');
						}
					}
				}
			} elseif ($failedNational >= 3) {
				$deduction = max(0, (int) getConfig('infra_penalty_3to5_points'));
				$fine += max(0, (int) getConfig('infra_penalty_3to5_fine'));
				$noteParts[] = '3-5 Verstoesse';
			} elseif ($failedNational === 2) {
				$deduction = max(0, (int) getConfig('infra_penalty_2_points'));
				$fine += max(0, (int) getConfig('infra_penalty_2_fine'));
				$noteParts[] = '2 Verstoesse';
			} elseif ($failedNational === 1) {
				$fine += max(0, (int) getConfig('infra_penalty_1_fine'));
				$noteParts[] = '1 Verstoss';
			}

			if ($deduction > 0) {
				$pointsPenalty[$teamId] = $deduction;
				if (class_exists('FederationDataService')) {
					FederationDataService::emitAssociationMessage($db, array(
						'league_id' => $leagueId,
						'club_id' => $teamId,
						'scope' => 'national'
					), 'sportgericht_points', 'de', array(
						'ma1' => $team['name'],
						'punkte' => $deduction,
						'liga' => $league['name']
					), 'sportgericht');
					FederationDataService::addSocialEvent($db, (int) self::getResponsibleFederationId($db, $leagueId, false), 'sportgericht_points',
						'Punkteabzug',
						$team['name'] . ' erhaelt einen Punkteabzug von ' . (int) $deduction . ' Punkten.');
				}
			}
			if ($fine > 0) {
				BankAccountDataService::debitAmount($websoccer, $db, $teamId, $fine, 'infra_sanction_fine_subject', getConfig('projectname'),0,0,$transactional);
				if (class_exists('FederationDataService')) {
					FederationDataService::emitAssociationMessage($db, array(
						'league_id' => $leagueId,
						'club_id' => $teamId,
						'scope' => 'national'
					), 'sportgericht_fine', 'de', array(
						'ma1' => $team['name'],
						'betrag' => (string) $fine,
						'liga' => $league['name']
					), 'sportgericht');
					FederationDataService::addSocialEvent($db, (int) self::getResponsibleFederationId($db, $leagueId, false), 'sportgericht_fine',
						'Geldstrafe',
						$team['name'] . ' zahlt eine Geldstrafe von ' . (int) $fine . ' EUR.');
					$federationId = (int) self::getResponsibleFederationId($db, $leagueId, false);
					if ($federationId > 0) {
						$fundFlow = FederationDataService::distributeIncomeWithSink(
							$websoccer,
							$db,
							$federationId,
							$leagueId,
							$teamId,
							$fine,
							'income_fine',
							'Sportgericht-Geldstrafe',
							array(),
                            $transactional
						);
						FederationDataService::emitAssociationMessage($db, array(
							'league_id' => $leagueId,
							'club_id' => $teamId,
							'scope' => 'national'
						), 'fund_income', 'de', array(
							'ma1' => $team['name'],
							'betrag' => (string) ($fundFlow['income'] ?? 0),
							'liga' => $league['name']
						), 'sportgericht');
						FederationDataService::emitAssociationMessage($db, array(
							'league_id' => $leagueId,
							'club_id' => $teamId,
							'scope' => 'national'
						), 'fund_redistribution', 'de', array(
							'ma1' => $team['name'],
							'betrag' => (string) ($fundFlow['payout'] ?? 0),
							'liga' => $league['name']
						), 'sportgericht');
						FederationDataService::emitAssociationMessage($db, array(
							'league_id' => $leagueId,
							'club_id' => $teamId,
							'scope' => 'national'
						), 'fund_admin_sink', 'de', array(
							'ma1' => $team['name'],
							'betrag' => (string) ($fundFlow['sink'] ?? 0),
							'liga' => $league['name']
						), 'sportgericht');
						FederationDataService::addSocialEvent(
							$db,
							$federationId,
							'fund_flow_fine',
							'Verbandskasse: Geldstrafenfluss',
							'Einnahme: ' . (int) ($fundFlow['income'] ?? 0) . ' EUR, Umverteilung: ' . (int) ($fundFlow['payout'] ?? 0) . ' EUR, Verwaltung/Sink: ' . (int) ($fundFlow['sink'] ?? 0) . ' EUR.'
						);
					}
				}
			}
			if ($deduction > 0 || $fine > 0 || $forced || $intlExcluded) {
				self::sendInboxMessageToTeamManager($db, $teamId, $league, $failedNational, $failedInternational, $deduction, $fine, $forced, $intlExcluded);
			}

			self::logSanction($db, array(
				'season_id' => (int) $seasonId,
				'league_id' => (int) $leagueId,
				'team_id' => $teamId,
				'failed_national' => $failedNational,
				'failed_international' => $failedInternational,
				'points_deduction' => $deduction,
				'fine_amount' => $fine,
				'forced_relegation' => $forced ? 1 : 0,
				'international_exclusion' => $intlExcluded ? 1 : 0,
				'notes' => implode(', ', $noteParts)
			));

			$outcomes[$teamId] = array(
				'failed_national' => $failedNational,
				'failed_international' => $failedInternational,
				'fine' => $fine,
				'points' => $deduction
			);
		}

		if (count($forcedRelegation)) {
			foreach ($forcedRelegation as $teamId => $targetLeagueId) {
				$replacement = self::pickBestTeamFromLeague($db, $targetLeagueId, array_keys($forcedRelegation));
				if ($replacement) {
					$db->queryUpdate(array('liga_id' => (string) $leagueId), 'verein', 'id = %d', (int) $replacement['id']);
				}
			}
		}

		return array(
			'forced_relegation' => $forcedRelegation,
			'points_penalty' => $pointsPenalty,
			'outcomes' => $outcomes
		);
	}

	public static function recordedSeasonEffects(DbConnection $db, int $seasonId, int $leagueId): array {
		$effects = ['forced_relegation' => [], 'points_penalty' => []];
		$league = self::getLeague($db, $leagueId);
		if (!$league || (int)$league['is_reserve'] === 1) return $effects;
		$target = self::findSecondLeagueId($db, $league);
		$rows = $db->querySelect('team_id,points_deduction,forced_relegation', 'stadium_infra_sanction_log',
			'season_id=%d AND league_id=%d', [$seasonId,$leagueId]);
		while ($row = $rows->fetch_array()) {
			$team = (int)$row['team_id'];
			if ((int)$row['points_deduction'] > 0) $effects['points_penalty'][$team] = (int)$row['points_deduction'];
			if ($row['forced_relegation'] && $target > 0) $effects['forced_relegation'][$team] = $target;
		}
		$rows->free();
		return $effects;
	}

	public static function countFailedCriteria(array $levels, $requiredLevel) {
		$requiredLevel = max(1, (int) $requiredLevel);
		$failed = 0;
		foreach (self::AREAS as $area) {
			$level = isset($levels[$area]) ? (int) $levels[$area] : 0;
			if ($level < $requiredLevel) {
				$failed++;
			}
		}
		return $failed;
	}

	private static function getLeague(DbConnection $db, $leagueId) {
		$result = $db->querySelect('id,name,land,country_code,is_reserve', 'liga', 'id = %d', (int) $leagueId, 1);
		$row = $result->fetch_array();
		$result->free();
		return $row;
	}

	private static function getTeamsInRankingOrder(DbConnection $db, $leagueId) {
		$teams = array();
		$result = $db->querySelect('id,name,sa_punkte,sa_tore,sa_gegentore,sa_siege,sa_unentschieden', 'verein',
			'liga_id = %d AND sa_spiele > 0 ORDER BY sa_punkte DESC, (sa_tore - sa_gegentore) DESC, sa_siege DESC, sa_unentschieden DESC, sa_tore DESC', (int) $leagueId);
		while ($row = $result->fetch_array()) {
			$teams[] = $row;
		}
		$result->free();
		return $teams;
	}

	private static function isAiControlledTeam(DbConnection $db, $teamId) {
		$result = $db->querySelect('COALESCE(user_id_actual,user_id,0) AS manager_id', 'verein', 'id = %d', (int) $teamId, 1);
		$row = $result ? $result->fetch_array() : null;
		if ($result) $result->free();
		return !$row || (int) ($row['manager_id'] ?? 0) < 1;
	}

	private static function getAreaLevelsOfTeam(DbConnection $db, $teamId) {
        if (CampusFacilityOperations::ready($db)) return CampusCenterEffects::licensing($db,(int)$teamId);
		$levels = array();
		foreach (self::AREAS as $area) {
			$levels[$area] = 0;
		}

		$sql = "SELECT B.infra_area, MAX(B.infra_level) AS max_level
				FROM buildings_of_team AS T
				INNER JOIN stadiumbuilding AS B ON B.id = T.building_id
				WHERE T.team_id = " . (int) $teamId . "
				  AND T.construction_deadline < " . (int) getNowAsTimestamp() . "
				  AND B.infra_area IS NOT NULL
				  AND B.infra_area != ''
				GROUP BY B.infra_area";
		$result = $db->connection->query($sql);
		if ($result) {
			while ($row = $result->fetch_assoc()) {
				$area = (string) $row['infra_area'];
				if (isset($levels[$area])) {
					$levels[$area] = max(0, (int) $row['max_level']);
				}
			}
			$result->free();
		}
		return $levels;
	}

	private static function distributeFinePool(WebSoccer $websoccer, DbConnection $db, $leagueId, $poolAmount, array $penalizedTeamIds) {
		$penalizedSet = array();
		foreach ($penalizedTeamIds as $id) {
			$penalizedSet[(int) $id] = true;
		}

		$recipients = array();
		$result = $db->querySelect('id', 'verein', 'liga_id = %d AND status = 1', (int) $leagueId);
		while ($row = $result->fetch_array()) {
			$teamId = (int) $row['id'];
			if (!isset($penalizedSet[$teamId])) {
				$recipients[] = $teamId;
			}
		}
		$result->free();

		$count = count($recipients);
		if ($count < 1) {
			return;
		}

		$share = (int) floor($poolAmount / $count);
		if ($share < 1) {
			return;
		}

		foreach ($recipients as $teamId) {
			BankAccountDataService::creditAmount($websoccer, $db, $teamId, $share, 'infra_sanction_distribution_subject', getConfig('projectname'));
		}
	}

	private static function sendInboxMessageToTeamManager(DbConnection $db, $teamId, array $league, $failedNational, $failedInternational, $points, $fine, $forcedRelegation, $intlExclusion) {
		$result = $db->querySelect('COALESCE(user_id_actual,user_id) AS uid,name', 'verein', 'id = %d', (int) $teamId, 1);
		$team = $result->fetch_array();
		$result->free();
		if (!$team || (int) $team['uid'] < 1) {
			return;
		}
		$lines = array();
		$lines[] = 'Offizielle Verbandsmitteilung zur Vereinsgelaende-Pruefung.';
		$lines[] = 'Verein: ' . $team['name'];
		$lines[] = 'Liga: ' . $league['name'];
		$lines[] = 'Fehlende Kriterien (national): ' . (int) $failedNational . '/6';
		$lines[] = 'Fehlende Kriterien (international): ' . (int) $failedInternational . '/6';
		if ($points > 0) {
			$lines[] = 'Punkteabzug naechste Saison: -' . (int) $points;
		}
		if ($fine > 0) {
			$lines[] = 'Geldstrafe: ' . (int) $fine . ' EUR';
		}
		if ($forcedRelegation) {
			$lines[] = 'Massnahme: Zwangsabstieg in die 2. Liga.';
		}
		if ($intlExclusion) {
			$lines[] = 'Massnahme: Ausschluss aus internationalem Wettbewerb (nur kommende Saison).';
		}
		$columns = array(
			'empfaenger_id' => (string) (int) $team['uid'],
			'absender_id' => '',
			'absender_name' => 'Verband',
			'datum' => (string) getNowAsTimestamp(),
			'betreff' => substr('Verbandsentscheidung Vereinsgelaende', 0, 50),
			'nachricht' => implode("\n", $lines),
			'gelesen' => '0',
			'typ' => 'eingang'
		);
		$db->queryInsert($columns, 'briefe');
	}

	private static function logSanction(DbConnection $db, array $row) {
		$db->queryInsert(array(
			'season_id' => (string) (int) $row['season_id'],
			'league_id' => (string) (int) $row['league_id'],
			'team_id' => (string) (int) $row['team_id'],
			'failed_national' => (string) (int) $row['failed_national'],
			'failed_international' => (string) (int) $row['failed_international'],
			'points_deduction' => (string) (int) $row['points_deduction'],
			'fine_amount' => (string) (int) $row['fine_amount'],
			'forced_relegation' => (string) (int) $row['forced_relegation'],
			'international_exclusion' => (string) (int) $row['international_exclusion'],
			'notes' => isset($row['notes']) ? substr((string) $row['notes'], 0, 255) : '',
			'created_at' => (string) getNowAsTimestamp()
		), 'stadium_infra_sanction_log');
	}

	private static function getResponsibleFederationId(DbConnection $db, $leagueId, $international) {
		if (!class_exists('FederationDataService')) {
			return 0;
		}
		$assoc = FederationDataService::getResponsibleAssociation($db, array(
			'league_id' => (int) $leagueId,
			'scope' => $international ? 'international' : 'national'
		));
		if (!$assoc || empty($assoc['primary']['id'])) {
			return 0;
		}
		return (int) $assoc['primary']['id'];
	}

	private static function getRequiredNationalLevel(array $leagueRow) {
		$name = strtolower(trim((string) $leagueRow['name']));
		$tier2Patterns = array('2.', ' ii', 'second', 'segunda', 'serie b', 'ligue 2', 'championship');
		foreach ($tier2Patterns as $pattern) {
			if (strpos($name, $pattern) !== false) {
				return max(1, (int) getConfig('infra_required_level_national_2'));
			}
		}
		return max(1, (int) getConfig('infra_required_level_national_1'));
	}

	private static function findSecondLeagueId(DbConnection $db, array $league) {
		$country = isset($league['country_code']) && strlen((string) $league['country_code']) ? (string) $league['country_code'] : (string) $league['land'];
		$escapedCountry = $db->connection->real_escape_string($country);
		$escapedNamePattern = $db->connection->real_escape_string('%2%');
		$sql = "SELECT id,name
				FROM liga
				WHERE id != " . (int) $league['id'] . "
				  AND is_reserve = 0
				  AND (country_code = '" . $escapedCountry . "' OR land = '" . $escapedCountry . "')
				ORDER BY CASE WHEN name LIKE '" . $escapedNamePattern . "' THEN 0 ELSE 1 END, id ASC
				LIMIT 1";
		$result = $db->connection->query($sql);
		$row = $result ? $result->fetch_assoc() : null;
		if ($result) {
			$result->free();
		}
		return $row ? (int) $row['id'] : 0;
	}

	private static function pickBestTeamFromLeague(DbConnection $db, $leagueId, array $excludeTeamIds) {
		$excludeSql = '';
		$ids = array();
		foreach ($excludeTeamIds as $id) {
			$ids[] = (int) $id;
		}
		if (count($ids)) {
			$excludeSql = ' AND id NOT IN (' . implode(',', $ids) . ')';
		}
		$sql = "SELECT id,name
				FROM verein
				WHERE liga_id = " . (int) $leagueId . "
				  AND sa_spiele > 0" . $excludeSql . "
				ORDER BY sa_punkte DESC, (sa_tore - sa_gegentore) DESC, sa_siege DESC, sa_unentschieden DESC, sa_tore DESC
				LIMIT 1";
		$result = $db->connection->query($sql);
		$row = $result ? $result->fetch_assoc() : null;
		if ($result) {
			$result->free();
		}
		return $row;
	}

	private static function hasColumn(DbConnection $db, $table, $column) {
		$result = $db->connection->query("SHOW COLUMNS FROM `" . $table . "` LIKE '" . $db->connection->real_escape_string($column) . "'");
		$exists = ($result && $result->num_rows > 0);
		if ($result) {
			$result->free();
		}
		return $exists;
	}

	private static function hasTable(DbConnection $db, $table) {
		$result = $db->connection->query("SHOW TABLES LIKE '" . $db->connection->real_escape_string($table) . "'");
		$exists = ($result && $result->num_rows > 0);
		if ($result) {
			$result->free();
		}
		return $exists;
	}

	private static function hasIndex(DbConnection $db, $table, $indexName) {
		$result = $db->connection->query("SHOW INDEX FROM `" . $table . "` WHERE `Key_name` = '" . $db->connection->real_escape_string($indexName) . "'");
		$exists = ($result && $result->num_rows > 0);
		if ($result) {
			$result->free();
		}
		return $exists;
	}
}

?>
