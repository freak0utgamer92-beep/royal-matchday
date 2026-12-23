<?php

class NationalTeamTournamentService {
	const T_RANKING = 'nationalteam_ranking';
	const T_CONFIG = 'nationalteam_tournament_season_config';
	const T_PAYOUT = 'nationalteam_tournament_payout_log';
	const T_ARCHIVE = 'nationalteam_tournament_archive';
	const T_POOL_LOG = 'nationalteam_tournament_pool_log';
	const T_TOURNAMENT = 'nationalteam_tournament';
	const T_PARTICIPANT = 'nationalteam_tournament_participant';
	const T_DRAW = 'nationalteam_tournament_draw';
	const T_BRACKET = 'nationalteam_tournament_bracket';
	const T_EVENT = 'nationalteam_tournament_event_log';
	const T_COUNTRY = 'nationalteam_country';
	const T_RANKING_HISTORY = 'nationalteam_ranking_history';
	const T_RANKING_PROCESSED = 'nationalteam_ranking_processed_match';
	const T_META = 'nationalteam_tournament_meta';
	const T_CYCLE = 'nationalteam_tournament_cycle';

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		static $schemaReady = false;
		if ($schemaReady) return;
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `" . self::T_RANKING . "` (
			`team_id` int(10) NOT NULL,
			`points` int(11) NOT NULL DEFAULT 0,
			`matches` int(10) NOT NULL DEFAULT 0,
			`wins` int(10) NOT NULL DEFAULT 0,
			`draws` int(10) NOT NULL DEFAULT 0,
			`losses` int(10) NOT NULL DEFAULT 0,
			`gf` int(10) NOT NULL DEFAULT 0,
			`ga` int(10) NOT NULL DEFAULT 0,
			`updated_at` int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`team_id`),
			KEY `idx_nt_rank_points` (`points`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		@$db->connection->query("CREATE TABLE IF NOT EXISTS `" . self::T_CONFIG . "` (
			`id` int(10) NOT NULL AUTO_INCREMENT,
			`season_id` int(10) NOT NULL DEFAULT 0,
			`competition` varchar(16) NOT NULL DEFAULT '',
			`competition_name` varchar(64) NOT NULL DEFAULT '',
			`start_ts` int(11) NOT NULL DEFAULT 0,
			`matchday_interval_days` int(11) NOT NULL DEFAULT 3,
			`group_time_offset_minutes` int(11) NOT NULL DEFAULT 0,
			`team_count` int(11) NOT NULL DEFAULT 0,
			`participation_fee_total` int(11) NOT NULL DEFAULT 0,
			`created_at` int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uniq_ntcfg` (`season_id`,`competition`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		@$db->connection->query("CREATE TABLE IF NOT EXISTS `" . self::T_PAYOUT . "` (
			`id` int(10) NOT NULL AUTO_INCREMENT,
			`season_id` int(10) NOT NULL DEFAULT 0,
			`competition_name` varchar(64) NOT NULL DEFAULT '',
			`payout_key` varchar(64) NOT NULL DEFAULT '',
			`team_id` int(10) NOT NULL DEFAULT 0,
			`amount` int(11) NOT NULL DEFAULT 0,
			`created_at` int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uniq_nt_payout` (`season_id`,`competition_name`,`payout_key`,`team_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		@$db->connection->query("CREATE TABLE IF NOT EXISTS `" . self::T_ARCHIVE . "` (
			`id` int(10) NOT NULL AUTO_INCREMENT,
			`season_id` int(10) NOT NULL DEFAULT 0,
			`season_name` varchar(32) NOT NULL DEFAULT '',
			`competition` varchar(16) NOT NULL DEFAULT '',
			`competition_name` varchar(64) NOT NULL DEFAULT '',
			`winner_team_id` int(10) NOT NULL DEFAULT 0,
			`finalist_team_id` int(10) NOT NULL DEFAULT 0,
			`top_scorer_player_id` int(10) NOT NULL DEFAULT 0,
			`top_scorer_goals` int(10) NOT NULL DEFAULT 0,
			`top_assist_player_id` int(10) NOT NULL DEFAULT 0,
			`top_assist_assists` int(10) NOT NULL DEFAULT 0,
			`best_player_id` int(10) NOT NULL DEFAULT 0,
			`created_at` int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uniq_nt_arch` (`season_id`,`competition`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		@$db->connection->query("CREATE TABLE IF NOT EXISTS `" . self::T_POOL_LOG . "` (
			`id` int(10) NOT NULL AUTO_INCREMENT,
			`season_id` int(10) NOT NULL DEFAULT 0,
			`competition` varchar(16) NOT NULL DEFAULT '',
			`pool_key` varchar(32) NOT NULL DEFAULT '',
			`federation_id` int(10) NOT NULL DEFAULT 0,
			`amount` bigint(20) NOT NULL DEFAULT 0,
			`created_at` int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uniq_nt_pool` (`season_id`,`competition`,`pool_key`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		@$db->connection->query("CREATE TABLE IF NOT EXISTS `" . self::T_TOURNAMENT . "` (
			`id` int(10) NOT NULL AUTO_INCREMENT,
			`season_id` int(10) NOT NULL,
			`competition_type` varchar(16) NOT NULL,
			`age_category` varchar(16) NOT NULL DEFAULT 'senior',
			`name` varchar(64) NOT NULL,
			`status` varchar(32) NOT NULL DEFAULT 'draft',
			`team_count` int(10) NOT NULL,
			`qualification_cutoff_ts` int(11) NOT NULL DEFAULT 0,
			`draw_ts` int(11) NOT NULL DEFAULT 0,
			`squad_deadline_ts` int(11) NOT NULL DEFAULT 0,
			`start_ts` int(11) NOT NULL DEFAULT 0,
			`end_ts` int(11) NOT NULL DEFAULT 0,
			`group_md1_ts` int(11) NOT NULL DEFAULT 0,
			`group_md2_ts` int(11) NOT NULL DEFAULT 0,
			`group_md3_ts` int(11) NOT NULL DEFAULT 0,
			`round_of_16_ts` int(11) NOT NULL DEFAULT 0,
			`quarterfinal_ts` int(11) NOT NULL DEFAULT 0,
			`semifinal_ts` int(11) NOT NULL DEFAULT 0,
			`third_place_ts` int(11) NOT NULL DEFAULT 0,
			`final_ts` int(11) NOT NULL DEFAULT 0,
			`match_time_offset_minutes` int(11) NOT NULL DEFAULT 0,
			`ranking_system_version` varchar(16) NOT NULL DEFAULT '2.0',
			`group_count` int(10) NOT NULL DEFAULT 0,
			`teams_per_group` int(10) NOT NULL DEFAULT 4,
			`advance_mode` varchar(32) NOT NULL DEFAULT 'top2',
			`third_place_match` tinyint(1) NOT NULL DEFAULT 0,
			`prize_budget` bigint(20) NOT NULL DEFAULT 0,
			`draw_revision` int(10) NOT NULL DEFAULT 0,
			`published_at` int(11) NOT NULL DEFAULT 0,
			`created_at` int(11) NOT NULL DEFAULT 0,
			`completed_at` int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uniq_nt_tournament` (`season_id`,`competition_type`),
			KEY `idx_nt_tournament_status` (`status`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		@$db->connection->query("CREATE TABLE IF NOT EXISTS `" . self::T_PARTICIPANT . "` (
			`id` int(10) NOT NULL AUTO_INCREMENT,
			`tournament_id` int(10) NOT NULL,
			`team_id` int(10) NOT NULL,
			`ranking_team_id` int(10) NOT NULL DEFAULT 0,
			`world_rank` int(10) NOT NULL DEFAULT 0,
			`ranking_points` decimal(12,2) NOT NULL DEFAULT 0,
			`continental_rank` int(10) NOT NULL DEFAULT 0,
			`qualification_type` varchar(32) NOT NULL DEFAULT 'world_ranking',
			`pot_number` tinyint(3) NOT NULL DEFAULT 0,
			`group_name` varchar(8) NOT NULL DEFAULT '',
			`qualified_at` int(11) NOT NULL DEFAULT 0,
			`status` varchar(24) NOT NULL DEFAULT 'qualified',
			PRIMARY KEY (`id`),
			UNIQUE KEY `uniq_nt_participant` (`tournament_id`,`team_id`),
			KEY `idx_nt_participant_group` (`tournament_id`,`group_name`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		@$db->connection->query("CREATE TABLE IF NOT EXISTS `" . self::T_DRAW . "` (
			`id` int(10) NOT NULL AUTO_INCREMENT,
			`tournament_id` int(10) NOT NULL,
			`revision` int(10) NOT NULL DEFAULT 1,
			`team_id` int(10) NOT NULL,
			`pot_number` tinyint(3) NOT NULL,
			`group_code` varchar(8) NOT NULL,
			`draw_position` tinyint(3) NOT NULL,
			`created_at` int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uniq_nt_draw` (`tournament_id`,`revision`,`team_id`),
			KEY `idx_nt_draw_group` (`tournament_id`,`revision`,`group_code`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		@$db->connection->query("CREATE TABLE IF NOT EXISTS `" . self::T_BRACKET . "` (
			`id` int(10) NOT NULL AUTO_INCREMENT,
			`tournament_id` int(10) NOT NULL,
			`round_name` varchar(32) NOT NULL,
			`slot_number` tinyint(3) NOT NULL,
			`source_home` varchar(32) NOT NULL DEFAULT '',
			`source_away` varchar(32) NOT NULL DEFAULT '',
			`home_team_id` int(10) NOT NULL DEFAULT 0,
			`away_team_id` int(10) NOT NULL DEFAULT 0,
			`match_id` int(10) NOT NULL DEFAULT 0,
			`winner_team_id` int(10) NOT NULL DEFAULT 0,
			`winner_to_round` varchar(32) NOT NULL DEFAULT '',
			`winner_to_slot` tinyint(3) NOT NULL DEFAULT 0,
			`loser_to_round` varchar(32) NOT NULL DEFAULT '',
			`loser_to_slot` tinyint(3) NOT NULL DEFAULT 0,
			`created_at` int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uniq_nt_bracket` (`tournament_id`,`round_name`,`slot_number`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		@$db->connection->query("CREATE TABLE IF NOT EXISTS `" . self::T_EVENT . "` (
			`id` int(10) NOT NULL AUTO_INCREMENT,
			`tournament_id` int(10) NOT NULL DEFAULT 0,
			`event_type` varchar(40) NOT NULL,
			`message` varchar(500) NOT NULL DEFAULT '',
			`payload` text,
			`created_at` int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			KEY `idx_nt_event_tournament` (`tournament_id`,`created_at`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		@$db->connection->query("CREATE TABLE IF NOT EXISTS `" . self::T_COUNTRY . "` (
			`team_id` int(10) NOT NULL,
			`country_id` int(10) NOT NULL,
			`age_category` varchar(16) NOT NULL DEFAULT 'senior',
			`linked_team_id` int(10) NOT NULL DEFAULT 0,
			`link_source` varchar(24) NOT NULL DEFAULT 'manual',
			`updated_at` int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`team_id`),
			KEY `idx_nt_country` (`country_id`,`age_category`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		@$db->connection->query("CREATE TABLE IF NOT EXISTS `" . self::T_RANKING_HISTORY . "` (
			`id` bigint(20) NOT NULL AUTO_INCREMENT,
			`team_id` int(10) NOT NULL,
			`old_points` decimal(12,2) NOT NULL DEFAULT 0,
			`new_points` decimal(12,2) NOT NULL DEFAULT 0,
			`point_change` decimal(12,2) NOT NULL DEFAULT 0,
			`old_rank` int(10) NOT NULL DEFAULT 0,
			`new_rank` int(10) NOT NULL DEFAULT 0,
			`match_id` int(10) NOT NULL DEFAULT 0,
			`reason` varchar(80) NOT NULL DEFAULT '',
			`created_at` int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			KEY `idx_nt_rankhist_team` (`team_id`,`created_at`),
			KEY `idx_nt_rankhist_match` (`match_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		@$db->connection->query("CREATE TABLE IF NOT EXISTS `" . self::T_RANKING_PROCESSED . "` (
			`match_id` int(10) NOT NULL,
			`season_id` int(10) NOT NULL DEFAULT 0,
			`home_team_id` int(10) NOT NULL DEFAULT 0,
			`away_team_id` int(10) NOT NULL DEFAULT 0,
			`match_weight` decimal(8,4) NOT NULL DEFAULT 0,
			`processed_at` int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`match_id`),
			KEY `idx_nt_processed_pair` (`season_id`,`home_team_id`,`away_team_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		@$db->connection->query("CREATE TABLE IF NOT EXISTS `" . self::T_META . "` (
			`meta_key` varchar(64) NOT NULL,
			`meta_value` varchar(255) NOT NULL DEFAULT '',
			`updated_at` int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`meta_key`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		@$db->connection->query("CREATE TABLE IF NOT EXISTS `" . self::T_CYCLE . "` (
			`id` tinyint(1) NOT NULL DEFAULT 1,
			`enabled` tinyint(1) NOT NULL DEFAULT 0,
			`cycle_start_season_id` int(10) NOT NULL DEFAULT 0,
			`qualification_days_before_start` int(10) NOT NULL DEFAULT 21,
			`draw_days_before_start` int(10) NOT NULL DEFAULT 14,
			`squad_days_before_start` int(10) NOT NULL DEFAULT 5,
			`updated_at` int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");
		@$db->connection->query("INSERT IGNORE INTO `" . self::T_CYCLE . "` (`id`) VALUES (1)");

		self::ensureColumn($db, self::T_RANKING, 'points', 'decimal(12,2) NOT NULL DEFAULT 1000');
		@$db->connection->query("ALTER TABLE `" . self::T_RANKING . "` MODIFY COLUMN `points` decimal(12,2) NOT NULL DEFAULT 1000");
		self::ensureColumn($db, self::T_RANKING, 'rating_version', "varchar(16) NOT NULL DEFAULT '2.0'");
		self::ensureColumn($db, self::T_RANKING, 'last_match_id', 'int(10) NOT NULL DEFAULT 0');
		self::ensureColumn($db, 'spiel', 'winner_team_id', 'int(10) NOT NULL DEFAULT 0');
		self::ensureColumn($db, 'spiel', 'nationalteam_tournament_id', 'int(10) NOT NULL DEFAULT 0');
		self::ensureColumn($db, 'spiel', 'neutral_venue', 'tinyint(1) NOT NULL DEFAULT 0');
		self::ensureColumn($db, 'spiel', 'decision_type', "varchar(16) NOT NULL DEFAULT ''");
		self::ensureColumn($db, 'spiel', 'source_home', "varchar(32) NOT NULL DEFAULT ''");
		self::ensureColumn($db, 'spiel', 'source_away', "varchar(32) NOT NULL DEFAULT ''");
		self::ensureColumn($db, 'spiel', 'winner_to_match_id', 'int(10) NOT NULL DEFAULT 0');
		self::ensureColumn($db, 'spiel', 'loser_to_match_id', 'int(10) NOT NULL DEFAULT 0');
		self::ensureColumn($db, self::T_ARCHIVE, 'third_place_team_id', 'int(10) NOT NULL DEFAULT 0');
		if (self::getMeta($db, 'winner_team_backfill_v1') !== 'done') {
			@$db->connection->query("UPDATE `spiel` SET `winner_team_id` = CASE WHEN `home_tore` > `gast_tore` THEN `home_verein` WHEN `gast_tore` > `home_tore` THEN `gast_verein` ELSE 0 END,
				`decision_type` = CASE WHEN `home_tore` = `gast_tore` THEN 'draw' ELSE 'legacy_result' END
				WHERE `berechnet` = '1' AND `winner_team_id` = 0");
			self::setMeta($db, 'winner_team_backfill_v1', 'done');
		}
		self::autoLinkNationalTeamCountries($db);
		$schemaReady = true;
	}

	private static function ensureColumn(DbConnection $db, $table, $column, $definition) {
		$table = preg_replace('/[^a-zA-Z0-9_]+/', '', (string) $table);
		$column = preg_replace('/[^a-zA-Z0-9_]+/', '', (string) $column);
		if ($table === '' || $column === '') return;
		$res = @$db->connection->query("SHOW COLUMNS FROM `" . $table . "` LIKE '" . $db->connection->escape_string($column) . "'");
		$exists = ($res && (int) $res->num_rows > 0);
		if ($res) $res->free();
		if (!$exists) {
			@$db->connection->query("ALTER TABLE `" . $table . "` ADD COLUMN `" . $column . "` " . $definition);
		}
	}

	public static function getWorldRanking(DbConnection $db, $limit = 64) {
		self::ensureSchema($db);
		$rows = array();
		$r = $db->querySelect(
			'R.team_id,R.points,R.matches,R.wins,R.draws,R.losses,R.gf,R.ga,V.name',
			self::T_RANKING . " AS R INNER JOIN verein AS V ON V.id = R.team_id",
			"V.nationalteam = '1' AND V.status = '1' AND V.name NOT LIKE '%% U19' AND R.matches > 0 ORDER BY R.points DESC, (R.gf-R.ga) DESC, R.gf DESC, V.name ASC",
			array(),
			(int) max(1, min(256, (int) $limit))
		);
		while ($row = $r->fetch_array()) $rows[] = $row;
		$r->free();
		return $rows;
	}

	public static function refreshRankings(DbConnection $db) {
		self::ensureSchema($db);
		// Ranking 2.0 is incremental. On the first run the legacy lifetime table is
		// replaced once, afterwards only matches not present in T_RANKING_PROCESSED
		// are handled.
		if (self::getMeta($db, 'ranking_system_version') !== '2.0') {
			$db->queryDelete(self::T_RANKING_HISTORY, '1=1', array());
			$db->queryDelete(self::T_RANKING_PROCESSED, '1=1', array());
			$db->queryDelete(self::T_RANKING, '1=1', array());
			self::setMeta($db, 'ranking_system_version', '2.0');
		}

		$teams = array();
		$res = $db->querySelect('id', 'verein', "nationalteam = '1' AND status = '1' AND name NOT LIKE '%% U19'", array(), 1000);
		while ($t = $res->fetch_array()) {
			$id = (int) ($t['id'] ?? 0);
			if ($id < 1) continue;
			$existing = $db->querySelect('*', self::T_RANKING, 'team_id = %d', $id, 1);
			$row = $existing->fetch_array();
			$existing->free();
			if (!$row) {
				$row = array(
					'team_id' => $id, 'points' => 1000.00, 'matches' => 0, 'wins' => 0,
					'draws' => 0, 'losses' => 0, 'gf' => 0, 'ga' => 0, 'last_match_id' => 0
				);
				$db->queryInsert(array(
					'team_id' => (string) $id,
					'points' => '1000.00',
					'matches' => '0', 'wins' => '0', 'draws' => '0', 'losses' => '0',
					'gf' => '0', 'ga' => '0', 'updated_at' => (string) getNowAsTimestamp(),
					'rating_version' => '2.0', 'last_match_id' => '0'
				), self::T_RANKING);
			}
			$teams[$id] = $row;
		}
		$res->free();

		$currentSeason = self::getCurrentSeasonId($db);
		self::applySeasonRatingDecay($db, $teams, $currentSeason);

		$from = "spiel AS M
			INNER JOIN verein AS H ON H.id = M.home_verein
			INNER JOIN verein AS G ON G.id = M.gast_verein
			LEFT JOIN " . self::T_RANKING_PROCESSED . " AS P ON P.match_id = M.id";
		$r = $db->querySelect(
			'M.id,M.saison_id,M.datum,M.spieltyp,M.pokalname,M.pokalrunde,M.home_verein,M.gast_verein,M.home_tore,M.gast_tore,M.winner_team_id,M.neutral_venue',
			$from,
			"P.match_id IS NULL AND M.berechnet = '1' AND H.nationalteam = '1' AND G.nationalteam = '1' AND H.name NOT LIKE '%% U19' AND G.name NOT LIKE '%% U19' ORDER BY M.datum ASC, M.id ASC",
			array(),
			100000
		);
		$friendlyPairCounts = array();
		$friendlyTeamCounts = array();
		while ($m = $r->fetch_array()) {
			$matchId = (int) ($m['id'] ?? 0);
			$seasonId = (int) ($m['saison_id'] ?? 0);
			$h = (int) ($m['home_verein'] ?? 0);
			$g = (int) ($m['gast_verein'] ?? 0);
			if ($matchId < 1 || $h < 1 || $g < 1 || !isset($teams[$h]) || !isset($teams[$g])) {
				continue;
			}

			$seasonAge = max(0, $currentSeason - $seasonId);
			$ageFactor = ($seasonAge === 0) ? 1.0 : (($seasonAge === 1) ? 0.75 : (($seasonAge === 2) ? 0.50 : (($seasonAge === 3) ? 0.25 : 0.0)));
			$isFriendly = (trim((string) ($m['spieltyp'] ?? '')) === 'Freundschaft');
			$repeatFactor = 1.0;
			if ($isFriendly) {
				$pair = $seasonId . ':' . min($h, $g) . ':' . max($h, $g);
				$homeKey = $seasonId . ':' . $h;
				$awayKey = $seasonId . ':' . $g;
				$friendlyPairCounts[$pair] = isset($friendlyPairCounts[$pair]) ? $friendlyPairCounts[$pair] + 1 : 1;
				$friendlyTeamCounts[$homeKey] = isset($friendlyTeamCounts[$homeKey]) ? $friendlyTeamCounts[$homeKey] + 1 : 1;
				$friendlyTeamCounts[$awayKey] = isset($friendlyTeamCounts[$awayKey]) ? $friendlyTeamCounts[$awayKey] + 1 : 1;
				$repeatFactor = max(0.25, 1.0 / (float) $friendlyPairCounts[$pair]);
				if ($friendlyTeamCounts[$homeKey] > 6 || $friendlyTeamCounts[$awayKey] > 6) {
					$repeatFactor *= 0.25;
				}
			}

			$competitionFactor = self::matchWeight(
				(string) ($m['spieltyp'] ?? ''),
				(string) ($m['pokalname'] ?? ''),
				(string) ($m['pokalrunde'] ?? '')
			);
			$weight = $competitionFactor * $ageFactor * $repeatFactor;
			if ($weight <= 0.0) {
				self::markRankingMatchProcessed($db, $m, 0.0);
				continue;
			}

			$homeOld = (float) ($teams[$h]['points'] ?? 1000.0);
			$awayOld = (float) ($teams[$g]['points'] ?? 1000.0);
			$neutral = ((int) ($m['neutral_venue'] ?? 0) === 1);
			$homeAdvantage = $neutral ? 0.0 : 55.0;
			$expectedHome = 1.0 / (1.0 + pow(10.0, (($awayOld - ($homeOld + $homeAdvantage)) / 400.0)));
			$expectedAway = 1.0 - $expectedHome;
			$ht = (int) ($m['home_tore'] ?? 0);
			$gt = (int) ($m['gast_tore'] ?? 0);
			$winnerId = (int) ($m['winner_team_id'] ?? 0);
			if ($ht > $gt) {
				$actualHome = 1.0; $actualAway = 0.0;
			} elseif ($gt > $ht) {
				$actualHome = 0.0; $actualAway = 1.0;
			} elseif ($winnerId === $h) {
				$actualHome = 0.75; $actualAway = 0.25;
			} elseif ($winnerId === $g) {
				$actualHome = 0.25; $actualAway = 0.75;
			} else {
				$actualHome = 0.5; $actualAway = 0.5;
			}

			$goalDiff = abs($ht - $gt);
			$marginFactor = 1.0 + min(1.0, max(0, $goalDiff - 1) * 0.15);
			$k = 24.0 * $weight * $marginFactor;
			$homeDelta = round($k * ($actualHome - $expectedHome), 2);
			$awayDelta = round($k * ($actualAway - $expectedAway), 2);
			$teams[$h]['points'] = max(100.0, round($homeOld + $homeDelta, 2));
			$teams[$g]['points'] = max(100.0, round($awayOld + $awayDelta, 2));
			$teams[$h]['matches'] = (int) ($teams[$h]['matches'] ?? 0) + 1;
			$teams[$g]['matches'] = (int) ($teams[$g]['matches'] ?? 0) + 1;
			$teams[$h]['gf'] = (int) ($teams[$h]['gf'] ?? 0) + $ht;
			$teams[$h]['ga'] = (int) ($teams[$h]['ga'] ?? 0) + $gt;
			$teams[$g]['gf'] = (int) ($teams[$g]['gf'] ?? 0) + $gt;
			$teams[$g]['ga'] = (int) ($teams[$g]['ga'] ?? 0) + $ht;
			if ($ht > $gt || ($ht === $gt && $winnerId === $h)) {
				$teams[$h]['wins'] = (int) ($teams[$h]['wins'] ?? 0) + 1;
				$teams[$g]['losses'] = (int) ($teams[$g]['losses'] ?? 0) + 1;
			} elseif ($gt > $ht || ($ht === $gt && $winnerId === $g)) {
				$teams[$g]['wins'] = (int) ($teams[$g]['wins'] ?? 0) + 1;
				$teams[$h]['losses'] = (int) ($teams[$h]['losses'] ?? 0) + 1;
			} else {
				$teams[$h]['draws'] = (int) ($teams[$h]['draws'] ?? 0) + 1;
				$teams[$g]['draws'] = (int) ($teams[$g]['draws'] ?? 0) + 1;
			}
			$teams[$h]['last_match_id'] = $matchId;
			$teams[$g]['last_match_id'] = $matchId;
			self::persistRankingTeam($db, $teams[$h]);
			self::persistRankingTeam($db, $teams[$g]);
			self::writeRankingHistory($db, $h, $homeOld, (float) $teams[$h]['points'], $matchId, self::rankingReason($m));
			self::writeRankingHistory($db, $g, $awayOld, (float) $teams[$g]['points'], $matchId, self::rankingReason($m));
			self::markRankingMatchProcessed($db, $m, $weight);
		}
		$r->free();
	}

	private static function matchWeight($spieltyp, $pokalname, $round = '') {
		$p = strtolower(trim((string) $pokalname));
		$r = strtolower(trim((string) $round));
		$isFinal = ($r === 'finale');
		$isKnockout = ($isFinal || strpos($r, 'finale') !== false);
		if ($isFinal && (strpos($p, 'weltmeister') !== false || strpos($p, 'europameister') !== false)) return 3.50;
		if (strpos($p, 'weltmeister') !== false || strpos($p, 'world cup') !== false) return $isKnockout ? 3.00 : 2.50;
		if (strpos($p, 'europameister') !== false || strpos($p, 'euro cup') !== false) return $isKnockout ? 2.50 : 2.00;
		if (trim((string) $spieltyp) === 'Freundschaft') return 1.00;
		return 1.50;
	}

	public static function generateTournamentForSeason(WebSoccer $websoccer, DbConnection $db, $seasonId, $competition, array $options = array()) {
		self::ensureSchema($db);
		self::refreshRankings($db);
		$seasonId = (int) $seasonId;
		$competition = strtolower(trim((string) $competition));
		if (!in_array($competition, array('wc', 'ec', 'wc_u19', 'ec_u19'), true) || $seasonId < 1) {
			throw new Exception('Ungültige Saison oder Turnierart.');
		}

		$spec = self::competitionSpec($competition);
		$cupName = $spec['name'];
		$isU19 = ($spec['age_category'] === 'u19');
		$teamCount = (int) $spec['team_count']; // senior and U19 use the defined final-tournament formats
		$existing = $db->querySelect('id,status', self::T_TOURNAMENT, "season_id = %d AND competition_type = '%s'", array($seasonId, $competition), 1);
		$existingRow = $existing->fetch_array();
		$existing->free();
		if ($existingRow) {
			throw new Exception('Für diese Saison existiert dieses Nationalmannschaftsturnier bereits.');
		}
		if (!$isU19) {
			$other = ($competition === 'wc') ? 'ec' : 'wc';
			$sim = $db->querySelect('id', self::T_TOURNAMENT, "season_id = %d AND competition_type = '%s' AND status NOT IN ('cancelled','archived')", array($seasonId, $other), 1);
			$simRow = $sim->fetch_array();
			$sim->free();
			if ($simRow) throw new Exception('WM und EM dürfen nicht in derselben Saison stattfinden.');
		}

		$interval = max(1, (int) ($options['matchday_interval_days'] ?? 4));
		$base = (int) ($options['start_ts'] ?? 0);
		if ($base < 1) $base = getNowAsTimestamp() + 3600;
		$qualificationCutoff = (int) ($options['qualification_cutoff_ts'] ?? getNowAsTimestamp());
		$drawTs = (int) ($options['draw_ts'] ?? max($qualificationCutoff, $base - (14 * 86400)));
		$squadDeadlineTs = (int) ($options['squad_deadline_ts'] ?? max($drawTs, $base - (5 * 86400)));
		$groupOffsetMin = max(0, (int) ($options['group_time_offset_minutes'] ?? 0));
		$prizeBudget = max(0, (int) ($options['prize_budget'] ?? ($options['participation_fee_total'] ?? 0)));
		$thirdPlace = !empty($options['third_place_match']) ? 1 : 0;
		$md1 = $base;
		$md2 = (int) ($options['group_md2_ts'] ?? ($md1 + ($interval * 86400)));
		$md3 = (int) ($options['group_md3_ts'] ?? ($md2 + ($interval * 86400)));
		$r16 = (int) ($options['round_of_16_ts'] ?? ($md3 + (3 * 86400)));
		$qf = (int) ($options['quarterfinal_ts'] ?? ($r16 + (6 * 86400)));
		$sf = (int) ($options['semifinal_ts'] ?? ($qf + (4 * 86400)));
		$thirdTs = (int) ($options['third_place_ts'] ?? ($sf + (4 * 86400)));
		$finalTs = (int) ($options['final_ts'] ?? ($sf + (5 * 86400)));
		self::assertTournamentSchedule($qualificationCutoff, $drawTs, $squadDeadlineTs, $md1, $md2, $md3, $r16, $qf, $sf, $finalTs);
		if ($qualificationCutoff <= getNowAsTimestamp()) {
			$qualificationPreview = self::previewQualification($db, $competition);
			if (empty($qualificationPreview['qualified'])) {
				throw new Exception(
					'Turnier kann nicht erzeugt werden: ' . (int) $qualificationPreview['missing_count']
					. ' gerankte Teams fehlen, ' . count($qualificationPreview['unmapped'])
					. ' Länderzuordnungen und ' . count($qualificationPreview['missing_u19'])
					. ' U19-Verknüpfungen sind offen. Es wird nicht nach Datenbank-ID aufgefüllt.'
				);
			}
		}

		$status = ($qualificationCutoff > getNowAsTimestamp()) ? 'qualification_pending' : 'draft';
		$db->queryInsert(array(
			'season_id' => (string) $seasonId,
			'competition_type' => $competition,
			'age_category' => $spec['age_category'],
			'name' => $cupName,
			'status' => $status,
			'team_count' => (string) $teamCount,
			'qualification_cutoff_ts' => (string) $qualificationCutoff,
			'draw_ts' => (string) $drawTs,
			'squad_deadline_ts' => (string) $squadDeadlineTs,
			'start_ts' => (string) $base,
			'end_ts' => (string) $finalTs,
			'group_md1_ts' => (string) $md1,
			'group_md2_ts' => (string) $md2,
			'group_md3_ts' => (string) $md3,
			'round_of_16_ts' => (string) $r16,
			'quarterfinal_ts' => (string) $qf,
			'semifinal_ts' => (string) $sf,
			'third_place_ts' => (string) $thirdTs,
			'final_ts' => (string) $finalTs,
			'match_time_offset_minutes' => (string) $groupOffsetMin,
			'ranking_system_version' => '2.0',
			'group_count' => (string) $spec['group_count'],
			'teams_per_group' => '4',
			'advance_mode' => $spec['advance_mode'],
			'third_place_match' => (string) $thirdPlace,
			'prize_budget' => (string) $prizeBudget,
			'created_at' => (string) getNowAsTimestamp()
		), self::T_TOURNAMENT);
		$tournamentId = (int) $db->connection->insert_id;

		// Keep the old config table populated for installations which still read it.
		$db->queryDelete(self::T_CONFIG, "season_id = %d AND competition = '%s'", array($seasonId, $competition));
		$db->queryInsert(array(
			'season_id' => (string) $seasonId,
			'competition' => $competition,
			'competition_name' => $cupName,
			'start_ts' => (string) $base,
			'matchday_interval_days' => (string) $interval,
			'group_time_offset_minutes' => (string) $groupOffsetMin,
			'team_count' => (string) $teamCount,
			'participation_fee_total' => (string) $prizeBudget,
			'created_at' => (string) getNowAsTimestamp()
		), self::T_CONFIG);
		self::logTournamentEvent($db, $tournamentId, 'tournament_created', 'Turnierdatensatz und vollständiger Kalender wurden angelegt.', array('status' => $status));

		if ($qualificationCutoff <= getNowAsTimestamp()) {
			self::lockTournamentParticipants($db, $tournamentId);
			if ($drawTs <= getNowAsTimestamp()) {
				self::performTournamentDraw($db, $tournamentId);
				if (!empty($options['publish']) || !array_key_exists('publish', $options)) {
					self::publishTournament($db, $tournamentId);
				}
			}
			self::injectParticipationPool($db, $seasonId, $competition, $cupName, $prizeBudget);
		}
		return $tournamentId;
	}

	public static function processAutomationForCurrentSeason(WebSoccer $websoccer, DbConnection $db) {
		self::ensureSchema($db);
		$seasonId = self::getCurrentSeasonId($db);
		if ($seasonId < 1) return;
		self::ensureTournamentFromCycle($websoccer, $db, $seasonId);
		self::processAutomationForSeason($websoccer, $db, $seasonId);
	}

	public static function processAutomationForSeason(WebSoccer $websoccer, DbConnection $db, $seasonId) {
		$seasonId = (int) $seasonId;
		if ($seasonId < 1) return;
		self::refreshRankings($db);
		$list = $db->querySelect('*', self::T_TOURNAMENT, "season_id = %d AND status NOT IN ('completed','archived','cancelled') ORDER BY id ASC", $seasonId, 20);
		while ($tournament = $list->fetch_array()) {
			self::processTournamentLifecycle($db, $tournament);
		}
		$list->free();
		// Legacy tournaments without a central record continue to progress.
		self::advanceTournament($db, $seasonId, 'Weltmeisterschaft');
		self::advanceTournament($db, $seasonId, 'Europameisterschaft');
		self::advanceTournament($db, $seasonId, 'U19-Weltmeisterschaft');
		self::advanceTournament($db, $seasonId, 'U19-Europameisterschaft');
		self::tryPayParticipationFeeAfterFinal($websoccer, $db, $seasonId, 'Weltmeisterschaft');
		self::tryPayParticipationFeeAfterFinal($websoccer, $db, $seasonId, 'Europameisterschaft');
		self::tryPayParticipationFeeAfterFinal($websoccer, $db, $seasonId, 'U19-Weltmeisterschaft');
		self::tryPayParticipationFeeAfterFinal($websoccer, $db, $seasonId, 'U19-Europameisterschaft');
		self::updateArchiveIfFinalDone($db, $seasonId, 'wc');
		self::updateArchiveIfFinalDone($db, $seasonId, 'ec');
		self::updateArchiveIfFinalDone($db, $seasonId, 'wc_u19');
		self::updateArchiveIfFinalDone($db, $seasonId, 'ec_u19');
	}

	public static function getArchiveRows(DbConnection $db, $competition, $limit = 60) {
		self::ensureSchema($db);
		$competition = substr(trim((string) $competition), 0, 16);
		$rows = array();
		$r = $db->querySelect('*', self::T_ARCHIVE, "competition = '%s' ORDER BY season_id DESC", array($competition), (int) max(1, min(200, (int) $limit)));
		while ($row = $r->fetch_array()) $rows[] = $row;
		$r->free();
		return $rows;
	}

	public static function getArchiveRow(DbConnection $db, $seasonId, $competition) {
		self::ensureSchema($db);
		$seasonId = (int) $seasonId;
		$competition = substr(trim((string) $competition), 0, 16);
		if ($seasonId < 1 || $competition === '') return null;
		$r = $db->querySelect('*', self::T_ARCHIVE, 'season_id = %d AND competition = \'%s\'', array($seasonId, $competition), 1);
		$row = $r->fetch_array();
		$r->free();
		return $row ? $row : null;
	}

	private static function advanceTournament(DbConnection $db, $seasonId, $cupName) {
		$tournament = self::getTournamentBySeasonAndName($db, $seasonId, $cupName);
		if ($tournament && in_array((string) ($tournament['status'] ?? ''), array('qualification_pending','participants_locked','draw_pending','draw_completed','squad_registration'), true)) {
			return;
		}
		$groupMatches = array();
		$gr = $db->querySelect('id,pokalgruppe,home_verein,gast_verein,home_tore,gast_tore,berechnet,winner_team_id', 'spiel',
			"saison_id = %d AND pokalname = '%s' AND pokalrunde LIKE 'Gruppenphase Spieltag %%' ORDER BY id ASC",
			array((int) $seasonId, $cupName), 5000);
		$allDone = true;
		while ($m = $gr->fetch_array()) {
			$groupMatches[] = $m;
			if ((string) ($m['berechnet'] ?? '0') !== '1') $allDone = false;
		}
		$gr->free();
		if (!count($groupMatches) || !$allDone) return;

		if (!self::roundExists($db, $seasonId, $cupName, 'Achtelfinale')) {
			$standings = self::buildGroupStandings($db, $groupMatches, $tournament);
			$isEuroCup = (strpos($cupName, 'Europameisterschaft') !== false);
			$pairs = $isEuroCup ? self::buildEuroRoundOf16Pairs($standings) : self::buildWorldCupRoundOf16Pairs($standings);
			if (count($pairs) !== 8) {
				self::logTournamentEvent($db, (int) ($tournament['id'] ?? 0), 'progression_blocked', 'Achtelfinale konnte wegen unvollständiger Gruppenwertung nicht erstellt werden.', array());
				return;
			}
			self::createKnockoutRound($db, $seasonId, $cupName, 'Achtelfinale', $pairs, $tournament);
			return;
		}
		self::advanceKnockout($db, $seasonId, $cupName, 'Achtelfinale', 'Viertelfinale', $tournament);
		self::advanceKnockout($db, $seasonId, $cupName, 'Viertelfinale', 'Halbfinale', $tournament);
		self::advanceKnockout($db, $seasonId, $cupName, 'Halbfinale', 'Finale', $tournament);
	}

	private static function buildGroupStandings(DbConnection $db, array $matches, $tournament = null) {
		$tableByGroup = array();
		foreach ($matches as $m) {
			$group = (string) ($m['pokalgruppe'] ?? '');
			$h = (int) ($m['home_verein'] ?? 0);
			$g = (int) ($m['gast_verein'] ?? 0);
			$ht = (int) ($m['home_tore'] ?? 0);
			$gt = (int) ($m['gast_tore'] ?? 0);
			if ($group === '' || $h < 1 || $g < 1) continue;
			if (!isset($tableByGroup[$group])) $tableByGroup[$group] = array();
			if (!isset($tableByGroup[$group][$h])) $tableByGroup[$group][$h] = array('team_id' => $h, 'pts' => 0, 'h2h_pts' => 0, 'h2h_gd' => 0, 'h2h_gf' => 0, 'gd' => 0, 'gf' => 0, 'ga' => 0, 'played' => 0, 'wins' => 0, 'fairplay' => 0, 'world_rank' => 9999);
			if (!isset($tableByGroup[$group][$g])) $tableByGroup[$group][$g] = array('team_id' => $g, 'pts' => 0, 'h2h_pts' => 0, 'h2h_gd' => 0, 'h2h_gf' => 0, 'gd' => 0, 'gf' => 0, 'ga' => 0, 'played' => 0, 'wins' => 0, 'fairplay' => 0, 'world_rank' => 9999);
			$tableByGroup[$group][$h]['played']++; $tableByGroup[$group][$g]['played']++;
			$tableByGroup[$group][$h]['gf'] += $ht; $tableByGroup[$group][$g]['gf'] += $gt;
			$tableByGroup[$group][$h]['ga'] += $gt; $tableByGroup[$group][$g]['ga'] += $ht;
			$tableByGroup[$group][$h]['gd'] += ($ht - $gt); $tableByGroup[$group][$g]['gd'] += ($gt - $ht);
			if ($ht > $gt) { $tableByGroup[$group][$h]['pts'] += 3; $tableByGroup[$group][$h]['wins']++; }
			elseif ($gt > $ht) { $tableByGroup[$group][$g]['pts'] += 3; $tableByGroup[$group][$g]['wins']++; }
			else { $tableByGroup[$group][$h]['pts'] += 1; $tableByGroup[$group][$g]['pts'] += 1; }
		}
		$matchIds = array();
		foreach ($matches as $m) if ((int) ($m['id'] ?? 0) > 0) $matchIds[] = (int) $m['id'];
		if (count($matchIds)) {
			$sql = "SELECT `team_id`,SUM(`karte_gelb`) + (3 * SUM(`karte_rot`)) AS fairplay_points
				FROM `spiel_berechnung` WHERE `spiel_id` IN (" . implode(',', $matchIds) . ") GROUP BY `team_id`";
			$cards = @$db->connection->query($sql);
			if ($cards) {
				while ($card = $cards->fetch_assoc()) {
					$teamId = (int) ($card['team_id'] ?? 0);
					foreach ($tableByGroup as $group => $rows) {
						if (isset($tableByGroup[$group][$teamId])) $tableByGroup[$group][$teamId]['fairplay'] = (int) ($card['fairplay_points'] ?? 0);
					}
				}
				$cards->free();
			}
		}
		if ($tournament) {
			$pr = $db->querySelect('team_id,world_rank', self::T_PARTICIPANT, 'tournament_id = %d', (int) $tournament['id'], 100);
			$ranks = array();
			while ($p = $pr->fetch_array()) $ranks[(int) $p['team_id']] = (int) $p['world_rank'];
			$pr->free();
			foreach ($tableByGroup as $group => $rows) {
				foreach ($rows as $teamId => $row) $tableByGroup[$group][$teamId]['world_rank'] = (int) ($ranks[$teamId] ?? 9999);
			}
		}
		foreach ($tableByGroup as $group => &$groupRows) {
			$buckets = array();
			foreach ($groupRows as $teamId => $row) $buckets[(int) $row['pts']][] = (int) $teamId;
			foreach ($buckets as $teamIds) {
				if (count($teamIds) < 2) continue;
				$set = array_fill_keys($teamIds, true);
				foreach ($matches as $m) {
					if ((string) ($m['pokalgruppe'] ?? '') !== (string) $group) continue;
					$h = (int) ($m['home_verein'] ?? 0); $g = (int) ($m['gast_verein'] ?? 0);
					if (!isset($set[$h]) || !isset($set[$g])) continue;
					$ht = (int) ($m['home_tore'] ?? 0); $gt = (int) ($m['gast_tore'] ?? 0);
					$groupRows[$h]['h2h_gf'] += $ht; $groupRows[$g]['h2h_gf'] += $gt;
					$groupRows[$h]['h2h_gd'] += ($ht - $gt); $groupRows[$g]['h2h_gd'] += ($gt - $ht);
					if ($ht > $gt) $groupRows[$h]['h2h_pts'] += 3;
					elseif ($gt > $ht) $groupRows[$g]['h2h_pts'] += 3;
					else { $groupRows[$h]['h2h_pts']++; $groupRows[$g]['h2h_pts']++; }
				}
			}
		}
		unset($groupRows);
		foreach ($tableByGroup as $group => $rows) {
			$rows = array_values($rows);
			usort($rows, function($a, $b) {
				if ((int) $a['pts'] !== (int) $b['pts']) return ((int) $b['pts'] - (int) $a['pts']);
				if ((int) $a['h2h_pts'] !== (int) $b['h2h_pts']) return ((int) $b['h2h_pts'] - (int) $a['h2h_pts']);
				if ((int) $a['h2h_gd'] !== (int) $b['h2h_gd']) return ((int) $b['h2h_gd'] - (int) $a['h2h_gd']);
				if ((int) $a['h2h_gf'] !== (int) $b['h2h_gf']) return ((int) $b['h2h_gf'] - (int) $a['h2h_gf']);
				if ((int) $a['gd'] !== (int) $b['gd']) return ((int) $b['gd'] - (int) $a['gd']);
				if ((int) $a['gf'] !== (int) $b['gf']) return ((int) $b['gf'] - (int) $a['gf']);
				if ((int) $a['wins'] !== (int) $b['wins']) return ((int) $b['wins'] - (int) $a['wins']);
				if ((int) $a['fairplay'] !== (int) $b['fairplay']) return ((int) $a['fairplay'] - (int) $b['fairplay']);
				if ((int) $a['world_rank'] !== (int) $b['world_rank']) return ((int) $a['world_rank'] - (int) $b['world_rank']);
				return strcmp(hash('sha256', (string) $a['team_id']), hash('sha256', (string) $b['team_id']));
			});
			$code = strtoupper(substr($group, -1));
			$tableByGroup[$code] = $rows;
			if ($code !== $group) unset($tableByGroup[$group]);
		}
		return $tableByGroup;
	}

	private static function buildWorldCupRoundOf16Pairs(array $s) {
		foreach (range('A', 'H') as $g) if (!isset($s[$g][1])) return array();
		return array(
			array((int) $s['A'][0]['team_id'], (int) $s['B'][1]['team_id'], '1A', '2B'),
			array((int) $s['C'][0]['team_id'], (int) $s['D'][1]['team_id'], '1C', '2D'),
			array((int) $s['E'][0]['team_id'], (int) $s['F'][1]['team_id'], '1E', '2F'),
			array((int) $s['G'][0]['team_id'], (int) $s['H'][1]['team_id'], '1G', '2H'),
			array((int) $s['B'][0]['team_id'], (int) $s['A'][1]['team_id'], '1B', '2A'),
			array((int) $s['D'][0]['team_id'], (int) $s['C'][1]['team_id'], '1D', '2C'),
			array((int) $s['F'][0]['team_id'], (int) $s['E'][1]['team_id'], '1F', '2E'),
			array((int) $s['H'][0]['team_id'], (int) $s['G'][1]['team_id'], '1H', '2G')
		);
	}

	private static function buildEuroRoundOf16Pairs(array $s) {
		foreach (range('A', 'F') as $g) if (!isset($s[$g][2])) return array();
		$thirds = array();
		foreach (range('A', 'F') as $g) {
			$row = $s[$g][2];
			$row['group'] = $g;
			$thirds[] = $row;
		}
		usort($thirds, function($a, $b) {
			if ((int) $a['pts'] !== (int) $b['pts']) return (int) $b['pts'] - (int) $a['pts'];
			if ((int) $a['gd'] !== (int) $b['gd']) return (int) $b['gd'] - (int) $a['gd'];
			if ((int) $a['gf'] !== (int) $b['gf']) return (int) $b['gf'] - (int) $a['gf'];
			if ((int) $a['wins'] !== (int) $b['wins']) return (int) $b['wins'] - (int) $a['wins'];
			if ((int) $a['fairplay'] !== (int) $b['fairplay']) return (int) $a['fairplay'] - (int) $b['fairplay'];
			return (int) $a['world_rank'] - (int) $b['world_rank'];
		});
		$best = array_slice($thirds, 0, 4);
		$byGroup = array();
		foreach ($best as $row) $byGroup[$row['group']] = $row;
		$keyParts = array_keys($byGroup);
		sort($keyParts);
		$key = implode('', $keyParts);
		// Official UEFA matrix. Values are opponents for winners B, C, E and F.
		$matrix = array(
			'ABCD'=>array('A','D','B','C'), 'ABCE'=>array('A','E','B','C'), 'ABCF'=>array('A','F','B','C'),
			'ABDE'=>array('D','E','A','B'), 'ABDF'=>array('D','F','A','B'), 'ABEF'=>array('E','F','B','A'),
			'ACDE'=>array('E','D','C','A'), 'ACDF'=>array('F','D','C','A'), 'ACEF'=>array('E','F','C','A'),
			'ADEF'=>array('E','F','D','A'), 'BCDE'=>array('E','D','B','C'), 'BCDF'=>array('F','D','C','B'),
			'BCEF'=>array('F','E','C','B'), 'BDEF'=>array('F','E','D','B'), 'CDEF'=>array('F','E','D','C')
		);
		if (!isset($matrix[$key])) return array();
		$m = $matrix[$key];
		return array(
			array((int) $s['B'][0]['team_id'], (int) $byGroup[$m[0]]['team_id'], '1B', '3' . $m[0]),
			array((int) $s['A'][0]['team_id'], (int) $s['C'][1]['team_id'], '1A', '2C'),
			array((int) $s['F'][0]['team_id'], (int) $byGroup[$m[3]]['team_id'], '1F', '3' . $m[3]),
			array((int) $s['D'][1]['team_id'], (int) $s['E'][1]['team_id'], '2D', '2E'),
			array((int) $s['E'][0]['team_id'], (int) $byGroup[$m[2]]['team_id'], '1E', '3' . $m[2]),
			array((int) $s['D'][0]['team_id'], (int) $s['F'][1]['team_id'], '1D', '2F'),
			array((int) $s['C'][0]['team_id'], (int) $byGroup[$m[1]]['team_id'], '1C', '3' . $m[1]),
			array((int) $s['A'][1]['team_id'], (int) $s['B'][1]['team_id'], '2A', '2B')
		);
	}

	private static function advanceKnockout(DbConnection $db, $seasonId, $cupName, $round, $nextRound, $tournament = null) {
		if (!self::roundExists($db, $seasonId, $cupName, $round)) return;
		if (self::roundExists($db, $seasonId, $cupName, $nextRound)) return;
		$rows = $db->querySelect('id,home_verein,gast_verein,home_tore,gast_tore,berechnet,winner_team_id', 'spiel',
			"saison_id = %d AND pokalname = '%s' AND pokalrunde = '%s' ORDER BY id ASC",
			array((int) $seasonId, $cupName, $round), 200);
		$winners = array();
		$losers = array();
		$matchIds = array();
		while ($r = $rows->fetch_array()) {
			if ((string) ($r['berechnet'] ?? '0') !== '1') { $winners = array(); break; }
			$w = self::winnerFromRow($r);
			if ($w < 1) {
				self::logTournamentEvent($db, (int) ($tournament['id'] ?? 0), 'winner_missing', 'K.-o.-Spiel #' . (int) $r['id'] . ' besitzt keinen eindeutigen Sieger aus der Match-Engine.', array('match_id' => (int) $r['id']));
				$winners = array();
				break;
			}
			$winners[] = $w;
			$losers[] = ((int) $r['home_verein'] === $w) ? (int) $r['gast_verein'] : (int) $r['home_verein'];
			$matchIds[] = (int) $r['id'];
			if ($tournament) {
				$db->queryUpdate(array('winner_team_id'=>(string) $w), self::T_BRACKET, 'tournament_id = %d AND match_id = %d', array((int) $tournament['id'], (int) $r['id']));
			}
		}
		$rows->free();
		if (!count($winners)) return;
		if ($nextRound === 'Finale') {
			if (count($winners) === 2) {
				if ($tournament && !empty($tournament['third_place_match']) && count($losers) === 2 && !self::roundExists($db, $seasonId, $cupName, 'Spiel um Platz 3')) {
					self::createKnockoutRound($db, $seasonId, $cupName, 'Spiel um Platz 3', array(array($losers[0], $losers[1], 'Verlierer HF1', 'Verlierer HF2')), $tournament);
				}
				self::createKnockoutRound($db, $seasonId, $cupName, 'Finale', array(array($winners[0], $winners[1], 'Sieger HF1', 'Sieger HF2')), $tournament, $matchIds);
			}
			return;
		}
		if ((count($winners) % 2) !== 0) return;
		$pairs = array();
		for ($i = 0; $i < count($winners); $i += 2) {
			$pairs[] = array($winners[$i], $winners[$i + 1], 'Sieger ' . ($i + 1), 'Sieger ' . ($i + 2));
		}
		self::createKnockoutRound($db, $seasonId, $cupName, $nextRound, $pairs, $tournament, $matchIds);
	}

	private static function createKnockoutRound(DbConnection $db, $seasonId, $cupName, $round, array $pairs, $tournament = null, array $sourceMatchIds = array()) {
		if (!$tournament) $tournament = self::getTournamentBySeasonAndName($db, $seasonId, $cupName);
		$dateColumn = array('Achtelfinale'=>'round_of_16_ts','Viertelfinale'=>'quarterfinal_ts','Halbfinale'=>'semifinal_ts','Spiel um Platz 3'=>'third_place_ts','Finale'=>'final_ts');
		$ts = (int) ($tournament[$dateColumn[$round] ?? ''] ?? 0);
		if ($ts < 1) return; // no server-time fallback: the calendar must be complete
		$offset = max(0, (int) ($tournament['match_time_offset_minutes'] ?? 0));
		$createdIds = array();
		foreach ($pairs as $ix => $p) {
			$sourceHome = (string) ($p[2] ?? '');
			$sourceAway = (string) ($p[3] ?? '');
			$db->queryInsert(array(
				'spieltyp' => 'Pokalspiel',
				'pokalname' => $cupName,
				'pokalrunde' => $round,
				'saison_id' => (string) (int) $seasonId,
				'datum' => (string) (int) ($ts + ($ix * $offset * 60)),
				'home_verein' => (string) (int) $p[0],
				'gast_verein' => (string) (int) $p[1],
				'elfmeter' => '1',
				'nationalteam_tournament_id' => (string) (int) ($tournament['id'] ?? 0),
				'neutral_venue' => '1',
				'source_home' => substr($sourceHome, 0, 32),
				'source_away' => substr($sourceAway, 0, 32)
			), 'spiel');
			$matchId = (int) $db->connection->insert_id;
			$createdIds[] = $matchId;
			if ($tournament) {
				$winnerToRound = ($round === 'Achtelfinale') ? 'Viertelfinale' : (($round === 'Viertelfinale') ? 'Halbfinale' : (($round === 'Halbfinale') ? 'Finale' : ''));
				$winnerToSlot = ($winnerToRound === '') ? 0 : (int) floor($ix / 2) + 1;
				$db->queryInsert(array(
					'tournament_id' => (string) (int) $tournament['id'],
					'round_name' => $round,
					'slot_number' => (string) ($ix + 1),
					'source_home' => substr($sourceHome, 0, 32),
					'source_away' => substr($sourceAway, 0, 32),
					'home_team_id' => (string) (int) $p[0],
					'away_team_id' => (string) (int) $p[1],
					'match_id' => (string) $matchId,
					'winner_to_round' => $winnerToRound,
					'winner_to_slot' => (string) $winnerToSlot,
					'loser_to_round' => ($round === 'Halbfinale' && !empty($tournament['third_place_match'])) ? 'Spiel um Platz 3' : '',
					'loser_to_slot' => ($round === 'Halbfinale' && !empty($tournament['third_place_match'])) ? '1' : '0',
					'created_at' => (string) getNowAsTimestamp()
				), self::T_BRACKET);
			}
		}
		if (count($sourceMatchIds) && count($createdIds)) {
			foreach ($sourceMatchIds as $i => $sourceId) {
				$target = $createdIds[(int) floor($i / 2)] ?? 0;
				if ($target > 0) $db->queryUpdate(array('winner_to_match_id' => (string) $target), 'spiel', 'id = %d', (int) $sourceId);
			}
		}
		if ($tournament) {
			$statusMap = array('Achtelfinale'=>'round_of_16','Viertelfinale'=>'quarterfinal','Halbfinale'=>'semifinal','Spiel um Platz 3'=>'third_place','Finale'=>'final');
			$db->queryUpdate(array('status' => $statusMap[$round]), self::T_TOURNAMENT, 'id = %d', (int) $tournament['id']);
			self::logTournamentEvent($db, (int) $tournament['id'], 'round_created', $round . ' wurde nach dem gespeicherten Turnierkalender erstellt.', array('matches' => $createdIds));
		}
	}

	private static function tryPayParticipationFeeAfterFinal(WebSoccer $websoccer, DbConnection $db, $seasonId, $cupName) {
		$seasonId = (int) $seasonId;
		$cupName = trim((string) $cupName);
		if ($seasonId < 1 || $cupName === '') return;
		if (!class_exists('FederationDataService')) return;
		self::ensureSchema($db);

		$final = $db->querySelect('id,berechnet', 'spiel',
			"saison_id = %d AND pokalname = '%s' AND pokalrunde = 'Finale' ORDER BY id DESC",
			array($seasonId, $cupName),
			1
		);
		$f = $final->fetch_array();
		$final->free();
		if (!$f || (string) ($f['berechnet'] ?? '0') !== '1') return;

		$comp = self::competitionFromCupName($cupName);
		if ($comp === '') return;
		$tournament = self::getTournamentBySeasonAndName($db, $seasonId, $cupName);
		$total = (int) ($tournament['prize_budget'] ?? 0);
		if ($total <= 0) {
			$cfgRes = $db->querySelect('participation_fee_total', self::T_CONFIG, "season_id = %d AND competition = '%s'", array($seasonId, $comp), 1);
			$cfg = $cfgRes->fetch_array();
			$cfgRes->free();
			$total = (int) ($cfg['participation_fee_total'] ?? 0);
		}
		if ($total <= 0) return;

		$teamIds = array();
		if ($tournament) {
			$r = $db->querySelect('team_id', self::T_PARTICIPANT, 'tournament_id = %d', (int) $tournament['id'], 100);
			while ($m = $r->fetch_array()) $teamIds[(int) $m['team_id']] = true;
			$r->free();
		} else {
			$r = $db->querySelect('home_verein,gast_verein', 'spiel', "saison_id = %d AND pokalname = '%s'", array($seasonId, $cupName), 10000);
			while ($m = $r->fetch_array()) {
				$h = (int) ($m['home_verein'] ?? 0);
				$g = (int) ($m['gast_verein'] ?? 0);
				if ($h > 0) $teamIds[$h] = true;
				if ($g > 0) $teamIds[$g] = true;
			}
			$r->free();
		}
		$teamIds = array_keys($teamIds);
		$count = count($teamIds);
		if ($count < 1) return;
		$per = (int) floor($total / $count);
		if ($per < 1) return;

		// host federation
		$scope = (strpos($comp, 'wc') === 0) ? 'fifa' : 'uefa';
		$assoc = FederationDataService::getResponsibleAssociation($db, array('scope' => $scope));
		$fed = $assoc['primary'];
		$federationId = (int) ($fed['id'] ?? 0);
		if ($federationId < 1) return;

		$paidAny = false;
		foreach ($teamIds as $teamId) {
			$exists = $db->querySelect('id', self::T_PAYOUT, "season_id = %d AND competition_name = '%s' AND payout_key = 'participation_fee_final' AND team_id = %d", array($seasonId, $cupName, (int) $teamId), 1);
			$e = $exists->fetch_array();
			$exists->free();
			if ($e) continue;

			$booked = CompetitionPrizeService::credit(
				$websoccer,
				$db,
				(int) $teamId,
				$per,
				'nationalteam_participation_fee_subject',
				$cupName,
				'nationalteam',
				(int) ($tournament['id'] ?? 0),
				(int) $seasonId,
				$cupName . ':participation_fee_final'
			);
			if ($booked) {
				FederationDataService::debitFederationFund($db, $federationId, $per, 'payout_prize',
					'Teilnahmegebuehr (Auszahlung nach Finale): ' . $cupName, 0, 0, (int) $teamId, $per, 0);
			}
			$db->queryInsert(array(
				'season_id' => (string) $seasonId,
				'competition_name' => substr($cupName, 0, 64),
				'payout_key' => 'participation_fee_final',
				'team_id' => (string) (int) $teamId,
				'amount' => (string) (int) $per,
				'created_at' => (string) getNowAsTimestamp()
			), self::T_PAYOUT);
			$paidAny = true;
		}
		if ($paidAny) {
			$title = ($scope === 'fifa') ? 'FIFA: Turnierprämie' : 'UEFA: Turnierprämie';
			$msg = ($scope === 'fifa')
				? 'Die FIFA hat die Teilnahmeprämie aus dem bereitgestellten Turnierbudget nach dem Finale ausgezahlt.'
				: 'Die UEFA hat die Teilnahmeprämie aus dem bereitgestellten Turnierbudget nach dem Finale ausgezahlt.';
			FederationDataService::emitAssociationMessage(
				$db,
				array('scope' => $scope),
				'nationalteam_participation_fee_payout',
				'de',
				array('ma1' => (string) $cupName, 'betrag' => '', 'liga' => ''),
				'competition'
			);
			FederationDataService::addSocialEvent($db, $federationId, 'nationalteam_participation_fee', $title, $msg);
			self::sendInboxToParticipants($db, $teamIds, (string) ($fed['name'] ?? 'Verband'), $title, $msg);
		}
	}

	private static function sendInboxToParticipants(DbConnection $db, array $teamIds, $senderName, $subject, $body) {
		$senderName = trim($senderName);
		if (!strlen($senderName)) $senderName = 'Verband';
		$subject = substr(trim($subject), 0, 50);
		$body = trim($body);
		if (!strlen($subject) || !strlen($body)) return;
		$seen = array();
		foreach ($teamIds as $teamId) {
			$teamId = (int) $teamId;
			if ($teamId < 1 || isset($seen[$teamId])) continue;
			$seen[$teamId] = true;
			$r = $db->querySelect('COALESCE(user_id_actual,user_id) AS uid,name', 'verein', 'id = %d', $teamId, 1);
			$row = $r ? $r->fetch_array() : null;
			if ($r) $r->free();
			$uid = (int) ($row['uid'] ?? 0);
			if ($uid < 1) continue;
			$lines = array();
			$lines[] = 'Offizielle Verbandsmitteilung.';
			$lines[] = 'Team: ' . (string) ($row['name'] ?? ('#' . $teamId));
			$lines[] = '';
			$lines[] = $body;
			$db->queryInsert(array(
				'empfaenger_id' => (string) $uid,
				'absender_id' => '',
				'absender_name' => $senderName,
				'datum' => (string) getNowAsTimestamp(),
				'betreff' => $subject,
				'nachricht' => implode("\n", $lines),
				'gelesen' => '0',
				'typ' => 'eingang'
			), 'briefe');
		}
	}

	private static function injectParticipationPool(DbConnection $db, $seasonId, $competition, $cupName, $amount) {
		$seasonId = (int) $seasonId;
		$competition = strtolower(trim((string) $competition));
		$amount = (int) $amount;
		if ($seasonId < 1 || !in_array($competition, array('wc', 'ec', 'wc_u19', 'ec_u19'), true) || $amount <= 0) return;
		if (!class_exists('FederationDataService')) return;
		self::ensureSchema($db);
		$chk = $db->querySelect('id', self::T_POOL_LOG, "season_id = %d AND competition = '%s' AND pool_key = 'participation_fee_total'", array($seasonId, $competition), 1);
		$row = $chk->fetch_array();
		$chk->free();
		if ($row) return;
		$scope = (strpos($competition, 'wc') === 0) ? 'fifa' : 'uefa';
		$assoc = FederationDataService::getResponsibleAssociation($db, array('scope' => $scope));
		$fed = $assoc['primary'];
		$federationId = (int) ($fed['id'] ?? 0);
		if ($federationId < 1) return;

		FederationDataService::creditFederationFund($db, $federationId, $amount, 'income_participation_fee_pool',
			'Von FIFA/UEFA bereitgestelltes Turnierbudget fuer ' . (string) $cupName, 0, 0, 0, 0, 0);
		FederationDataService::emitAssociationMessage(
			$db,
			array('scope' => $scope),
			'nationalteam_pool_income',
			'de',
			array('ma1' => (string) $cupName, 'betrag' => (string) (int) $amount, 'liga' => ''),
			'competition'
		);
		FederationDataService::addSocialEvent(
			$db,
			$federationId,
			'nationalteam_pool_income',
			($scope === 'fifa') ? 'FIFA: Turnier-Pool' : 'UEFA: Turnier-Pool',
			'Fuer ' . (string) $cupName . ' wurde ein Turnierprämienbudget in Hoehe von ' . (int) $amount . ' EUR bereitgestellt.'
		);
		$db->queryInsert(array(
			'season_id' => (string) $seasonId,
			'competition' => (string) $competition,
			'pool_key' => 'participation_fee_total',
			'federation_id' => (string) (int) $federationId,
			'amount' => (string) (int) $amount,
			'created_at' => (string) getNowAsTimestamp()
		), self::T_POOL_LOG);
	}

	private static function emitDrawMessage(DbConnection $db, $competition) {
		$competition = strtolower(trim((string) $competition));
		if (!in_array($competition, array('wc', 'ec', 'wc_u19', 'ec_u19'), true)) return;
		if (!class_exists('FederationDataService')) return;
		$scope = (strpos($competition, 'wc') === 0) ? 'fifa' : 'uefa';
		$assoc = FederationDataService::getResponsibleAssociation($db, array('scope' => $scope));
		$fed = $assoc['primary'];
		$federationId = (int) ($fed['id'] ?? 0);
		if ($federationId < 1) return;
		$title = ($scope === 'fifa') ? 'FIFA: Auslosung' : 'UEFA: Auslosung';
		$msg = ($scope === 'fifa')
			? 'Die FIFA hat die Weltmeisterschaft ausgelost und terminiert.'
			: 'Die UEFA hat die Europameisterschaft ausgelost und terminiert.';
		FederationDataService::emitAssociationMessage(
			$db,
			array('scope' => $scope),
			($scope === 'fifa') ? 'nationalteam_draw_wc' : 'nationalteam_draw_ec',
			'de',
			array('ma1' => '', 'betrag' => '', 'liga' => ''),
			'competition'
		);
		FederationDataService::addSocialEvent($db, $federationId, 'nationalteam_draw', $title, $msg);
	}

	private static function updateArchiveIfFinalDone(DbConnection $db, $seasonId, $competition) {
		self::ensureSchema($db);
		$seasonId = (int) $seasonId;
		$competition = strtolower(trim((string) $competition));
		if ($seasonId < 1 || !in_array($competition, array('wc', 'ec', 'wc_u19', 'ec_u19'), true)) return;
		$exists = $db->querySelect('id', self::T_ARCHIVE, 'season_id = %d AND competition = \'%s\'', array($seasonId, $competition), 1);
		$e = $exists->fetch_array();
		$exists->free();
		if ($e) return;

		$cupName = self::competitionSpec($competition)['name'];
		$final = $db->querySelect('id,home_verein,gast_verein,home_tore,gast_tore,berechnet,winner_team_id', 'spiel',
			"saison_id = %d AND pokalname = '%s' AND pokalrunde = 'Finale' ORDER BY id DESC",
			array($seasonId, $cupName),
			1
		);
		$f = $final->fetch_array();
		$final->free();
		if (!$f || (string) ($f['berechnet'] ?? '0') !== '1') return;
		$winner = self::winnerFromRow($f);
		if ($winner < 1) {
			$tournament = self::getTournamentBySeasonAndName($db, $seasonId, $cupName);
			self::logTournamentEvent($db, (int) ($tournament['id'] ?? 0), 'archive_blocked', 'Finale besitzt keinen eindeutigen Sieger aus der Match-Engine.', array('match_id' => (int) ($f['id'] ?? 0)));
			return;
		}
		$finalist = ((int) ($f['home_verein'] ?? 0) === $winner) ? (int) ($f['gast_verein'] ?? 0) : (int) ($f['home_verein'] ?? 0);
		$thirdPlace = 0;
		$thirdRes = $db->querySelect('home_verein,gast_verein,winner_team_id,berechnet', 'spiel',
			"saison_id = %d AND pokalname = '%s' AND pokalrunde = 'Spiel um Platz 3' ORDER BY id DESC",
			array($seasonId, $cupName), 1);
		$thirdRow = $thirdRes->fetch_array();
		$thirdRes->free();
		if ($thirdRow && (string) ($thirdRow['berechnet'] ?? '0') === '1') $thirdPlace = self::winnerFromRow($thirdRow);

		$sr = $db->querySelect('name', 'saison', 'id = %d', $seasonId, 1);
		$srow = $sr->fetch_array();
		$sr->free();
		$seasonName = (string) ($srow['name'] ?? '');

		$topScorerId = 0; $topGoals = 0;
		$topAssistId = 0; $topAssists = 0;
		$ts = $db->querySelect('B.spieler_id,SUM(B.tore) AS g', 'spiel_berechnung AS B INNER JOIN spiel AS M ON M.id = B.spiel_id',
			"M.saison_id = %d AND M.pokalname = '%s' AND M.berechnet = '1' GROUP BY B.spieler_id ORDER BY g DESC, B.spieler_id ASC",
			array($seasonId, $cupName),
			1
		);
		$trow = $ts->fetch_array();
		$ts->free();
		if ($trow) { $topScorerId = (int) ($trow['spieler_id'] ?? 0); $topGoals = (int) ($trow['g'] ?? 0); }
		$as = $db->querySelect('B.spieler_id,SUM(COALESCE(B.assists,0)) AS a', 'spiel_berechnung AS B INNER JOIN spiel AS M ON M.id = B.spiel_id',
			"M.saison_id = %d AND M.pokalname = '%s' AND M.berechnet = '1' GROUP BY B.spieler_id ORDER BY a DESC, B.spieler_id ASC",
			array($seasonId, $cupName),
			1
		);
		$arow = $as->fetch_array();
		$as->free();
		if ($arow) { $topAssistId = (int) ($arow['spieler_id'] ?? 0); $topAssists = (int) ($arow['a'] ?? 0); }

		$bp = $db->querySelect('B.spieler_id,AVG(B.note) AS n,SUM(B.minuten_gespielt) AS mins', 'spiel_berechnung AS B INNER JOIN spiel AS M ON M.id = B.spiel_id',
			"M.saison_id = %d AND M.pokalname = '%s' AND M.berechnet = '1' GROUP BY B.spieler_id HAVING mins >= 180 ORDER BY n ASC, mins DESC, B.spieler_id ASC",
			array($seasonId, $cupName),
			1
		);
		$bprow = $bp->fetch_array();
		$bp->free();
		$bestPlayerId = $bprow ? (int) ($bprow['spieler_id'] ?? 0) : 0;

		$db->queryInsert(array(
			'season_id' => (string) $seasonId,
			'season_name' => substr($seasonName, 0, 32),
			'competition' => (string) $competition,
			'competition_name' => substr($cupName, 0, 64),
			'winner_team_id' => (string) (int) $winner,
			'finalist_team_id' => (string) (int) $finalist,
			'third_place_team_id' => (string) (int) $thirdPlace,
			'top_scorer_player_id' => (string) (int) $topScorerId,
			'top_scorer_goals' => (string) (int) $topGoals,
			'top_assist_player_id' => (string) (int) $topAssistId,
			'top_assist_assists' => (string) (int) $topAssists,
			'best_player_id' => (string) (int) $bestPlayerId,
			'created_at' => (string) getNowAsTimestamp()
		), self::T_ARCHIVE);
		$tournament = self::getTournamentBySeasonAndName($db, $seasonId, $cupName);
		if ($tournament) {
			$competitionDomain = CompetitionDomain::fromState(array(
				'competition_id' => (int) $tournament['id'],
				'type' => (string) $competition,
				'status' => CompetitionDomain::ACTIVE,
				'season_id' => (int) $seasonId
			));
			$competitionDomain->assertCanTransitionTo(CompetitionDomain::COMPLETED);
			$db->queryUpdate(array('status' => 'completed', 'completed_at' => (string) getNowAsTimestamp()), self::T_TOURNAMENT, 'id = %d', (int) $tournament['id']);
			self::logTournamentEvent($db, (int) $tournament['id'], 'tournament_completed', 'Turnier abgeschlossen und archiviert.', array('winner_team_id' => $winner));
			CoreDomainEventPublisherService::publishRequired(
				WebSoccer::getInstance(),
				$db,
				DomainEventTypes::COMPETITION_COMPLETED_V1,
				'national_team_tournament',
				(int) $tournament['id'],
				'competition-completed:national-team-tournament:' . (int) $tournament['id'],
				array(
					'tournament_id' => (int) $tournament['id'],
					'competition_type' => (string) $competition,
					'competition_name' => (string) $cupName,
					'season_id' => (int) $seasonId,
					'winner_team_id' => (int) $winner,
					'finalist_team_id' => (int) $finalist,
					'third_place_team_id' => (int) $thirdPlace
				)
			);
		}
	}

	private static function winnerFromRow(array $r) {
		$h = (int) ($r['home_verein'] ?? 0);
		$g = (int) ($r['gast_verein'] ?? 0);
		$winner = (int) ($r['winner_team_id'] ?? 0);
		return ($winner === $h || $winner === $g) ? $winner : 0;
	}

	private static function roundExists(DbConnection $db, $seasonId, $cupName, $round) {
		$r = $db->querySelect('id', 'spiel', "saison_id = %d AND pokalname = '%s' AND pokalrunde = '%s'", array((int) $seasonId, $cupName, $round), 1);
		$row = $r->fetch_array();
		$r->free();
		return (bool) $row;
	}

	private static function pairTeams(array $teamIds) {
		$ids = array_values(array_map('intval', $teamIds));
		shuffle($ids);
		$pairs = array();
		while (count($ids) > 1) {
			$a = array_pop($ids);
			$b = array_pop($ids);
			$pairs[] = array($a, $b);
		}
		return $pairs;
	}

	public static function previewQualification(DbConnection $db, $competition) {
		self::ensureSchema($db);
		self::refreshRankings($db);
		$spec = self::competitionSpec($competition);
		$count = (int) $spec['team_count'];
		$uefaOnly = (strpos((string) $competition, 'ec') === 0);
		$ranking = self::getWorldRanking($db, 256);
		$selected = array();
		$eligible = array();
		$unmapped = array();
		$continentalRank = 0;
		$globalRank = 0;
		foreach ($ranking as $row) {
			$teamId = (int) ($row['team_id'] ?? 0);
			if ($teamId < 1) continue;
			if ((int) ($row['matches'] ?? 0) < 1) continue; // no valid ranking position without a ranked match
			$globalRank++;
			if ($uefaOnly) {
				$country = self::getCountryLink($db, $teamId);
				if (!$country) {
					$unmapped[] = $row;
					continue;
				}
				if (!self::isTeamInContinentalFederation($db, $teamId, 'UEFA')) continue;
				$continentalRank++;
			}
			$row['world_rank'] = $globalRank;
			$row['continental_rank'] = $uefaOnly ? $continentalRank : 0;
			$eligible[] = $row;
			if (count($selected) < $count) $selected[] = $row;
		}
		$missingU19 = array();
		if ($spec['age_category'] === 'u19') {
			foreach ($selected as $row) {
				$u19 = self::findU19TeamForSenior($db, (int) $row['team_id']);
				if ($u19 < 1) $missingU19[] = $row;
			}
		}
		return array(
			'competition' => $competition,
			'required' => $count,
			'eligible_count' => count($eligible),
			'selected' => $selected,
			'qualified' => (count($selected) === $count && !count($missingU19)),
			'missing_count' => max(0, $count - count($selected)),
			'unmapped' => $unmapped,
			'missing_u19' => $missingU19,
			'bubble_in' => array_slice($eligible, max(0, $count - 3), 3),
			'bubble_out' => array_slice($eligible, $count, 3)
		);
	}

	private static function isTeamInContinentalFederation(DbConnection $db, $teamId, $continentalCode) {
		$teamId = (int) $teamId;
		$continentalCode = strtoupper(trim((string) $continentalCode));
		if ($teamId < 1 || $continentalCode === '') return false;
		$country = self::getCountryLink($db, $teamId);
		if (!$country) return false;
		$contId = (int) ($country['continental_federation_id'] ?? 0);
		if ($contId < 1) return false;
		$cres = $db->querySelect('code', 'federation', 'id = %d', $contId, 1);
		$c = $cres->fetch_array();
		$cres->free();
		return strtoupper(trim((string) ($c['code'] ?? ''))) === $continentalCode;
	}

	private static function mapToU19TeamIds(DbConnection $db, array $aTeamIds) {
		$out = array();
		foreach ($aTeamIds as $aTeamId) {
			$aTeamId = (int) $aTeamId;
			$u19Id = self::findU19TeamForSenior($db, $aTeamId);
			if ($u19Id > 0 && !in_array($u19Id, $out, true)) {
				$out[] = $u19Id;
			}
		}
		return $out;
	}

	private static function hasVereinTeamTypeColumn(DbConnection $db) {
		static $checked = null;
		if ($checked !== null) { return $checked; }
		$checked = false;
		$res = @$db->connection->query("SHOW COLUMNS FROM `verein` LIKE 'team_type'");
		if ($res && $res->num_rows > 0) { $checked = true; }
		if ($res) { $res->free(); }
		return $checked;
	}

	private static function normalize($v) {
		$v = strtolower(trim((string) $v));
		$v = str_replace(array('ä','ö','ü','ß'), array('ae','oe','ue','ss'), $v);
		return preg_replace('/[^a-z0-9]+/', '', $v);
	}

	private static function getCurrentSeasonId(DbConnection $db) {
		$r = $db->querySelect('id', 'saison', "beendet = '0' ORDER BY id DESC", array(), 1);
		$row = $r->fetch_array();
		$r->free();
		return (int) ($row['id'] ?? 0);
	}

	private static function ensureAiNominationsForManagerlessTeams(DbConnection $db, array $teamIds, $squadSize, $requiredGoalkeepers) {
		$squadSize = max(1, (int) $squadSize);
		$requiredGoalkeepers = max(0, (int) $requiredGoalkeepers);
		foreach ($teamIds as $teamId) {
			$teamId = (int) $teamId;
			if ($teamId < 1) continue;
			if (!self::isManagerlessNationalTeam($db, $teamId)) continue;
			self::ensureNominationForTeam($db, $teamId, $squadSize, $requiredGoalkeepers);
		}
	}

	private static function isManagerlessNationalTeam(DbConnection $db, $teamId) {
		$r = $db->querySelect('user_id,nationalteam,status', 'verein', 'id = %d', (int) $teamId, 1);
		$row = $r->fetch_array();
		$r->free();
		if (!$row) return false;
		$isNational = ((string) ($row['nationalteam'] ?? '0') === '1');
		$isActive = ((string) ($row['status'] ?? '0') === '1');
		$uid = (int) ($row['user_id'] ?? 0);
		return ($isNational && $isActive && $uid < 1);
	}

	private static function ensureNominationForTeam(DbConnection $db, $teamId, $squadSize, $requiredGoalkeepers) {
		$teamId = (int) $teamId;
		if ($teamId < 1) return;
		$teamRes = $db->querySelect('name', 'verein', 'id = %d', $teamId, 1);
		$team = $teamRes->fetch_array();
		$teamRes->free();
		$nation = trim((string) ($team['name'] ?? ''));
		$ageCondition = '';
		$countryLink = self::getCountryLink($db, $teamId);
		if ($countryLink && (string) ($countryLink['age_category'] ?? '') === 'u19') {
			$ageCondition = ' AND age <= 19';
			$seniorId = (int) ($countryLink['linked_team_id'] ?? 0);
			if ($seniorId > 0) {
				$seniorRes = $db->querySelect('name', 'verein', 'id = %d', $seniorId, 1);
				$senior = $seniorRes->fetch_array();
				$seniorRes->free();
				if ($senior) $nation = trim((string) $senior['name']);
			} else {
				$nation = preg_replace('/\s+U19$/iu', '', $nation);
			}
		}
		if ($nation === '') return;

		$selected = array();
		$positionCounts = array('Torwart' => 0, 'Abwehr' => 0, 'Mittelfeld' => 0, 'Sturm' => 0);
		$existing = $db->querySelect('NP.player_id,P.position', 'nationalplayer AS NP INNER JOIN spieler AS P ON P.id = NP.player_id', 'NP.team_id = %d', $teamId, 100);
		while ($p = $existing->fetch_array()) {
			$pid = (int) ($p['player_id'] ?? 0);
			$pos = (string) ($p['position'] ?? '');
			if ($pid > 0) $selected[$pid] = true;
			if (isset($positionCounts[$pos])) $positionCounts[$pos]++;
		}
		$existing->free();
		// Preserve existing nominations. Only fill missing positional quotas.
		$quotas = array('Torwart' => max(3, $requiredGoalkeepers), 'Abwehr' => 8, 'Mittelfeld' => 8, 'Sturm' => 5);
		foreach ($quotas as $position => $quota) {
			$need = max(0, min($squadSize - count($selected), $quota - (int) $positionCounts[$position]));
			if ($need < 1) continue;
			$candidates = $db->querySelect(
				'id',
				'spieler',
				"status = 1 AND verletzt = 0 AND gesperrt_nationalteam = 0 AND nation = '%s' AND position = '%s'" . $ageCondition . "
				 ORDER BY w_staerke DESC,w_frische DESC,w_kondition DESC,
				 CASE WHEN note_last > 0 THEN note_last ELSE 99 END ASC,st_spiele DESC,marktwert DESC,id ASC",
				array($nation, $position),
				$need + 40
			);
			while ($p = $candidates->fetch_array()) {
				$pid = (int) ($p['id'] ?? 0);
				if ($pid < 1 || isset($selected[$pid])) continue;
				$selected[$pid] = true;
				$need--;
				if ($need < 1 || count($selected) >= $squadSize) break;
			}
			$candidates->free();
		}
		if (count($selected) < $squadSize) {
			$remaining = $db->querySelect(
				'id',
				'spieler',
				"status = 1 AND verletzt = 0 AND gesperrt_nationalteam = 0 AND nation = '%s'" . $ageCondition . "
				 ORDER BY w_staerke DESC,w_frische DESC,w_kondition DESC,
				 CASE WHEN note_last > 0 THEN note_last ELSE 99 END ASC,st_spiele DESC,marktwert DESC,id ASC",
				$nation,
				$squadSize + 80
			);
			while ($p = $remaining->fetch_array()) {
				$pid = (int) ($p['id'] ?? 0);
				if ($pid < 1 || isset($selected[$pid])) continue;
				$selected[$pid] = true;
				if (count($selected) >= $squadSize) break;
			}
			$remaining->free();
		}

		$existingIds = array();
		$old = $db->querySelect('player_id', 'nationalplayer', 'team_id = %d', $teamId, 100);
		while ($p = $old->fetch_array()) $existingIds[(int) $p['player_id']] = true;
		$old->free();
		foreach (array_keys($selected) as $playerId) {
			if (isset($existingIds[$playerId])) continue;
			$db->queryInsert(array(
				'team_id' => (string) $teamId,
				'player_id' => (string) (int) $playerId
			), 'nationalplayer');
		}
		self::logTournamentEvent($db, 0, 'ai_nomination_filled', 'KI-Kader wurde positionsgerecht ergänzt; bestehende Nominierungen blieben erhalten.', array('team_id' => $teamId, 'squad_size' => count($selected)));
	}

	private static function competitionSpec($competition) {
		$competition = strtolower(trim((string) $competition));
		$specs = array(
			'wc' => array('name'=>'Weltmeisterschaft','team_count'=>32,'group_count'=>8,'age_category'=>'senior','advance_mode'=>'top2'),
			'ec' => array('name'=>'Europameisterschaft','team_count'=>24,'group_count'=>6,'age_category'=>'senior','advance_mode'=>'top2_plus_best4_thirds'),
			'wc_u19' => array('name'=>'U19-Weltmeisterschaft','team_count'=>32,'group_count'=>8,'age_category'=>'u19','advance_mode'=>'top2'),
			'ec_u19' => array('name'=>'U19-Europameisterschaft','team_count'=>24,'group_count'=>6,'age_category'=>'u19','advance_mode'=>'top2_plus_best4_thirds')
		);
		if (!isset($specs[$competition])) throw new Exception('Unbekannte Turnierart: ' . $competition);
		return $specs[$competition];
	}

	private static function competitionFromCupName($cupName) {
		$map = array(
			'Weltmeisterschaft'=>'wc',
			'Europameisterschaft'=>'ec',
			'U19-Weltmeisterschaft'=>'wc_u19',
			'U19-Europameisterschaft'=>'ec_u19'
		);
		return (string) ($map[trim((string) $cupName)] ?? '');
	}

	private static function assertTournamentSchedule($cutoff, $draw, $squad, $md1, $md2, $md3, $r16, $qf, $sf, $final) {
		$values = array($cutoff,$draw,$squad,$md1,$md2,$md3,$r16,$qf,$sf,$final);
		foreach ($values as $value) if ((int) $value < 1) throw new Exception('Alle Turniertermine müssen vollständig geplant sein.');
		for ($i = 1; $i < count($values); $i++) {
			if ((int) $values[$i] < (int) $values[$i - 1]) {
				throw new Exception('Die Turniertermine müssen chronologisch aufeinander folgen.');
			}
		}
	}

	private static function getMeta(DbConnection $db, $key) {
		$r = $db->querySelect('meta_value', self::T_META, "meta_key = '%s'", (string) $key, 1);
		$row = $r->fetch_array();
		$r->free();
		return (string) ($row['meta_value'] ?? '');
	}

	private static function setMeta(DbConnection $db, $key, $value) {
		$db->queryDelete(self::T_META, "meta_key = '%s'", (string) $key);
		$db->queryInsert(array('meta_key'=>(string) $key,'meta_value'=>(string) $value,'updated_at'=>(string) getNowAsTimestamp()), self::T_META);
	}

	private static function persistRankingTeam(DbConnection $db, array $team) {
		$teamId = (int) ($team['team_id'] ?? 0);
		if ($teamId < 1) return;
		$db->queryUpdate(array(
			'points' => number_format((float) ($team['points'] ?? 1000), 2, '.', ''),
			'matches' => (string) (int) ($team['matches'] ?? 0),
			'wins' => (string) (int) ($team['wins'] ?? 0),
			'draws' => (string) (int) ($team['draws'] ?? 0),
			'losses' => (string) (int) ($team['losses'] ?? 0),
			'gf' => (string) (int) ($team['gf'] ?? 0),
			'ga' => (string) (int) ($team['ga'] ?? 0),
			'updated_at' => (string) getNowAsTimestamp(),
			'rating_version' => '2.0',
			'last_match_id' => (string) (int) ($team['last_match_id'] ?? 0)
		), self::T_RANKING, 'team_id = %d', $teamId);
	}

	private static function writeRankingHistory(DbConnection $db, $teamId, $oldPoints, $newPoints, $matchId, $reason) {
		$db->queryInsert(array(
			'team_id'=>(string) (int) $teamId,
			'old_points'=>number_format((float) $oldPoints, 2, '.', ''),
			'new_points'=>number_format((float) $newPoints, 2, '.', ''),
			'point_change'=>number_format((float) $newPoints - (float) $oldPoints, 2, '.', ''),
			'old_rank'=>(string) self::rankPositionForPoints($db, (float) $oldPoints, (int) $teamId),
			'new_rank'=>(string) self::rankPositionForPoints($db, (float) $newPoints, (int) $teamId),
			'match_id'=>(string) (int) $matchId,
			'reason'=>substr((string) $reason, 0, 80),
			'created_at'=>(string) getNowAsTimestamp()
		), self::T_RANKING_HISTORY);
	}

	private static function rankPositionForPoints(DbConnection $db, $points, $teamId) {
		$sql = "SELECT COUNT(*) + 1 AS rank_no FROM `" . self::T_RANKING . "` WHERE `points` > "
			. number_format((float) $points, 2, '.', '') . " OR (`points` = " . number_format((float) $points, 2, '.', '')
			. " AND `team_id` < " . (int) $teamId . ")";
		$r = @$db->connection->query($sql);
		$row = $r ? $r->fetch_assoc() : null;
		if ($r) $r->free();
		return max(1, (int) ($row['rank_no'] ?? 1));
	}

	private static function rankingReason(array $match) {
		$type = trim((string) ($match['spieltyp'] ?? ''));
		$cup = trim((string) ($match['pokalname'] ?? ''));
		$round = trim((string) ($match['pokalrunde'] ?? ''));
		return trim(($cup !== '' ? $cup : $type) . ($round !== '' ? ' / ' . $round : ''));
	}

	private static function markRankingMatchProcessed(DbConnection $db, array $match, $weight) {
		$db->queryInsert(array(
			'match_id'=>(string) (int) ($match['id'] ?? 0),
			'season_id'=>(string) (int) ($match['saison_id'] ?? 0),
			'home_team_id'=>(string) (int) ($match['home_verein'] ?? 0),
			'away_team_id'=>(string) (int) ($match['gast_verein'] ?? 0),
			'match_weight'=>number_format((float) $weight, 4, '.', ''),
			'processed_at'=>(string) getNowAsTimestamp()
		), self::T_RANKING_PROCESSED);
	}

	private static function applySeasonRatingDecay(DbConnection $db, array &$teams, $currentSeason) {
		$currentSeason = (int) $currentSeason;
		if ($currentSeason < 1 || (int) self::getMeta($db, 'ranking_decay_season') === $currentSeason) return;
		foreach ($teams as $teamId => &$team) {
			if ((int) ($team['matches'] ?? 0) < 1) continue;
			$old = (float) ($team['points'] ?? 1000.0);
			$new = round(1000.0 + (($old - 1000.0) * 0.75), 2);
			$team['points'] = $new;
			self::persistRankingTeam($db, $team);
			self::writeRankingHistory($db, (int) $teamId, $old, $new, 0, 'Saisonale Zeitgewichtung');
		}
		unset($team);
		self::setMeta($db, 'ranking_decay_season', (string) $currentSeason);
	}

	private static function tableExists(DbConnection $db, $table) {
		$table = preg_replace('/[^a-zA-Z0-9_]+/', '', (string) $table);
		$r = @$db->connection->query("SHOW TABLES LIKE '" . $db->connection->escape_string($table) . "'");
		$exists = ($r && (int) $r->num_rows > 0);
		if ($r) $r->free();
		return $exists;
	}

	private static function autoLinkNationalTeamCountries(DbConnection $db) {
		if (!self::tableExists($db, 'federation_country')) return;
		$countries = array();
		$r = $db->querySelect('id,name,country_code', 'federation_country', '1=1', array(), 1000);
		while ($country = $r->fetch_array()) {
			$code = strtoupper(trim((string) ($country['country_code'] ?? '')));
			$name = self::normalize((string) ($country['name'] ?? ''));
			if ($code !== '') $countries['code:' . $code] = $country;
			if ($name !== '') $countries['name:' . $name] = $country;
		}
		$r->free();
		$teams = $db->querySelect('id,name,kurz' . (self::hasVereinTeamTypeColumn($db) ? ',team_type' : ''), 'verein', "nationalteam = '1'", array(), 1000);
		while ($team = $teams->fetch_array()) {
			$teamId = (int) ($team['id'] ?? 0);
			if ($teamId < 1) continue;
			$exists = $db->querySelect('team_id', self::T_COUNTRY, 'team_id = %d', $teamId, 1);
			$existing = $exists->fetch_array();
			$exists->free();
			if ($existing) continue;
			$nameRaw = preg_replace('/\s+U19$/iu', '', trim((string) ($team['name'] ?? '')));
			$code = strtoupper(trim((string) ($team['kurz'] ?? '')));
			$country = ($code !== '' && isset($countries['code:' . $code])) ? $countries['code:' . $code] : ($countries['name:' . self::normalize($nameRaw)] ?? null);
			if (!$country) continue;
			$isU19 = ((string) ($team['team_type'] ?? '') === 'u19' || preg_match('/\sU19$/iu', (string) ($team['name'] ?? '')));
			$db->queryInsert(array(
				'team_id'=>(string) $teamId,
				'country_id'=>(string) (int) $country['id'],
				'age_category'=>$isU19 ? 'u19' : 'senior',
				'linked_team_id'=>'0',
				'link_source'=>'legacy_migration',
				'updated_at'=>(string) getNowAsTimestamp()
			), self::T_COUNTRY);
		}
		$teams->free();
		$links = $db->querySelect('team_id,country_id,age_category', self::T_COUNTRY, '1=1', array(), 2000);
		$byCountry = array();
		while ($link = $links->fetch_array()) $byCountry[(int) $link['country_id']][(string) $link['age_category']] = (int) $link['team_id'];
		$links->free();
		foreach ($byCountry as $countryId => $pair) {
			if (!empty($pair['senior']) && !empty($pair['u19'])) {
				$db->queryUpdate(array('linked_team_id'=>(string) $pair['u19']), self::T_COUNTRY, 'team_id = %d', (int) $pair['senior']);
				$db->queryUpdate(array('linked_team_id'=>(string) $pair['senior']), self::T_COUNTRY, 'team_id = %d', (int) $pair['u19']);
			}
		}
	}

	private static function getCountryLink(DbConnection $db, $teamId) {
		$r = $db->querySelect('NC.*,FC.name AS country_name,FC.country_code,FC.continental_federation_id', self::T_COUNTRY . ' AS NC INNER JOIN federation_country AS FC ON FC.id = NC.country_id', 'NC.team_id = %d', (int) $teamId, 1);
		$row = $r->fetch_array();
		$r->free();
		return $row ? $row : null;
	}

	private static function findU19TeamForSenior(DbConnection $db, $seniorTeamId) {
		$link = self::getCountryLink($db, (int) $seniorTeamId);
		if (!$link) return 0;
		if ((int) ($link['linked_team_id'] ?? 0) > 0) return (int) $link['linked_team_id'];
		$r = $db->querySelect('team_id', self::T_COUNTRY, "country_id = %d AND age_category = 'u19'", (int) $link['country_id'], 1);
		$row = $r->fetch_array();
		$r->free();
		return (int) ($row['team_id'] ?? 0);
	}

	public static function saveCountryLink(DbConnection $db, $teamId, $countryId, $ageCategory) {
		self::ensureSchema($db);
		$teamId = (int) $teamId; $countryId = (int) $countryId;
		$ageCategory = ($ageCategory === 'u19') ? 'u19' : 'senior';
		if ($teamId < 1 || $countryId < 1) throw new Exception('Nationalteam und Land müssen ausgewählt werden.');
		$db->queryDelete(self::T_COUNTRY, 'team_id = %d', $teamId);
		$db->queryInsert(array(
			'team_id'=>(string) $teamId,'country_id'=>(string) $countryId,'age_category'=>$ageCategory,
			'linked_team_id'=>'0','link_source'=>'manual','updated_at'=>(string) getNowAsTimestamp()
		), self::T_COUNTRY);
		self::autoLinkNationalTeamCountries($db);
	}

	private static function getTournamentBySeasonAndName(DbConnection $db, $seasonId, $cupName) {
		$r = $db->querySelect('*', self::T_TOURNAMENT, "season_id = %d AND name = '%s'", array((int) $seasonId, (string) $cupName), 1);
		$row = $r->fetch_array();
		$r->free();
		return $row ? $row : null;
	}

	public static function getTournament(DbConnection $db, $tournamentId) {
		self::ensureSchema($db);
		$r = $db->querySelect('*', self::T_TOURNAMENT, 'id = %d', (int) $tournamentId, 1);
		$row = $r->fetch_array();
		$r->free();
		return $row ? $row : null;
	}

	public static function getTournamentGroupTables(DbConnection $db, $seasonId, $cupName) {
		self::ensureSchema($db);
		$matches = array();
		$r = $db->querySelect('id,pokalgruppe,home_verein,gast_verein,home_tore,gast_tore,berechnet,winner_team_id', 'spiel',
			"saison_id = %d AND pokalname = '%s' AND pokalrunde LIKE 'Gruppenphase Spieltag %%' AND berechnet = '1' ORDER BY id ASC",
			array((int) $seasonId, (string) $cupName), 5000);
		while ($row = $r->fetch_array()) $matches[] = $row;
		$r->free();
		$tournament = self::getTournamentBySeasonAndName($db, (int) $seasonId, (string) $cupName);
		return self::buildGroupStandings($db, $matches, $tournament);
	}

	public static function getAdminTournaments(DbConnection $db, $limit = 50) {
		self::ensureSchema($db);
		$rows = array();
		$r = $db->querySelect('T.*,S.name AS season_name', self::T_TOURNAMENT . ' AS T LEFT JOIN saison AS S ON S.id = T.season_id', '1=1 ORDER BY T.season_id DESC,T.id DESC', array(), max(1, min(200, (int) $limit)));
		while ($row = $r->fetch_array()) $rows[] = $row;
		$r->free();
		return $rows;
	}

	public static function getTournamentParticipants(DbConnection $db, $tournamentId) {
		$rows = array();
		$r = $db->querySelect('P.*,V.name', self::T_PARTICIPANT . ' AS P INNER JOIN verein AS V ON V.id = P.team_id', 'P.tournament_id = %d ORDER BY P.pot_number ASC,P.group_name ASC,P.world_rank ASC', (int) $tournamentId, 100);
		while ($row = $r->fetch_array()) $rows[] = $row;
		$r->free();
		return $rows;
	}

	public static function getTournamentEvents(DbConnection $db, $tournamentId, $limit = 100) {
		$rows = array();
		$r = $db->querySelect('*', self::T_EVENT, 'tournament_id = %d ORDER BY id DESC', (int) $tournamentId, max(1, min(500, (int) $limit)));
		while ($row = $r->fetch_array()) $rows[] = $row;
		$r->free();
		return $rows;
	}

	private static function logTournamentEvent(DbConnection $db, $tournamentId, $type, $message, array $payload) {
		if (!self::tableExists($db, self::T_EVENT)) return;
		$db->queryInsert(array(
			'tournament_id'=>(string) (int) $tournamentId,
			'event_type'=>substr((string) $type, 0, 40),
			'message'=>substr((string) $message, 0, 500),
			'payload'=>json_encode($payload),
			'created_at'=>(string) getNowAsTimestamp()
		), self::T_EVENT);
	}

	private static function lockTournamentParticipants(DbConnection $db, $tournamentId) {
		$tournament = self::getTournament($db, $tournamentId);
		if (!$tournament) throw new Exception('Turnier nicht gefunden.');
		$existing = $db->querySelect('COUNT(*) AS c', self::T_PARTICIPANT, 'tournament_id = %d', $tournamentId, 1);
		$countRow = $existing->fetch_array();
		$existing->free();
		if ((int) ($countRow['c'] ?? 0) > 0) return;
		$preview = self::previewQualification($db, (string) $tournament['competition_type']);
		if (empty($preview['qualified'])) {
			$parts = array();
			if ((int) $preview['missing_count'] > 0) $parts[] = (int) $preview['missing_count'] . ' gerankte Teams fehlen';
			if (count($preview['unmapped'])) $parts[] = count($preview['unmapped']) . ' Teams ohne Länder-/Verbandszuordnung';
			if (count($preview['missing_u19'])) $parts[] = count($preview['missing_u19']) . ' fehlende U19-Verknüpfungen';
			throw new Exception('Teilnehmer können nicht eingefroren werden: ' . implode(', ', $parts) . '. Es wird nicht nach Datenbank-ID aufgefüllt.');
		}
		$spec = self::competitionSpec((string) $tournament['competition_type']);
		$potSize = (int) $spec['group_count'];
		foreach ($preview['selected'] as $i => $row) {
			$rankingTeamId = (int) $row['team_id'];
			$teamId = ($spec['age_category'] === 'u19') ? self::findU19TeamForSenior($db, $rankingTeamId) : $rankingTeamId;
			if ($teamId < 1) throw new Exception('U19-Verknüpfung fehlt für Weltranglisten-Team #' . $rankingTeamId . '.');
			$db->queryInsert(array(
				'tournament_id'=>(string) $tournamentId,
				'team_id'=>(string) $teamId,
				'ranking_team_id'=>(string) $rankingTeamId,
				'world_rank'=>(string) (int) ($row['world_rank'] ?? ($i + 1)),
				'ranking_points'=>number_format((float) ($row['points'] ?? 0), 2, '.', ''),
				'continental_rank'=>(string) (int) ($row['continental_rank'] ?? 0),
				'qualification_type'=>'world_ranking_cutoff',
				'pot_number'=>(string) ((int) floor($i / $potSize) + 1),
				'group_name'=>'',
				'qualified_at'=>(string) (int) $tournament['qualification_cutoff_ts'],
				'status'=>'qualified'
			), self::T_PARTICIPANT);
		}
		$db->queryUpdate(array('status'=>'participants_locked'), self::T_TOURNAMENT, 'id = %d', $tournamentId);
		self::logTournamentEvent($db, $tournamentId, 'participants_locked', 'Teilnehmer wurden am Ranking-Stichtag dauerhaft eingefroren.', array('count'=>(int) $spec['team_count']));
	}

	public static function performTournamentDraw(DbConnection $db, $tournamentId) {
		$tournament = self::getTournament($db, $tournamentId);
		if (!$tournament) throw new Exception('Turnier nicht gefunden.');
		$matches = $db->querySelect('id', 'spiel', 'nationalteam_tournament_id = %d', $tournamentId, 1);
		$match = $matches->fetch_array(); $matches->free();
		if ($match) throw new Exception('Nach Veröffentlichung des Spielplans darf die Auslosung nicht mehr geändert werden.');
		$participants = self::getTournamentParticipants($db, $tournamentId);
		if (count($participants) !== (int) $tournament['team_count']) throw new Exception('Teilnehmer-Snapshot ist unvollständig.');
		$pots = array(1=>array(),2=>array(),3=>array(),4=>array());
		foreach ($participants as $p) $pots[(int) $p['pot_number']][] = $p;
		$groupCount = (int) $tournament['group_count'];
		foreach ($pots as $pot => $rows) {
			if (count($rows) !== $groupCount) throw new Exception('Lostopf ' . $pot . ' ist unvollständig.');
			shuffle($pots[$pot]);
		}
		$revision = (int) $tournament['draw_revision'] + 1;
		for ($g = 0; $g < $groupCount; $g++) {
			$group = chr(65 + $g);
			for ($pot = 1; $pot <= 4; $pot++) {
				$p = $pots[$pot][$g];
				$db->queryInsert(array(
					'tournament_id'=>(string) $tournamentId,'revision'=>(string) $revision,
					'team_id'=>(string) (int) $p['team_id'],'pot_number'=>(string) $pot,
					'group_code'=>$group,'draw_position'=>(string) $pot,'created_at'=>(string) getNowAsTimestamp()
				), self::T_DRAW);
				$db->queryUpdate(array('group_name'=>$group), self::T_PARTICIPANT, 'id = %d', (int) $p['id']);
			}
		}
		$db->queryUpdate(array('draw_revision'=>(string) $revision,'status'=>'draw_completed'), self::T_TOURNAMENT, 'id = %d', $tournamentId);
		self::logTournamentEvent($db, $tournamentId, 'draw_completed', 'Auslosung mit vier Weltranglisten-Lostöpfen gespeichert.', array('revision'=>$revision));
	}

	public static function redrawTournament(DbConnection $db, $tournamentId) {
		self::performTournamentDraw($db, $tournamentId);
	}

	public static function correctParticipantGroup(DbConnection $db, $tournamentId, $participantId, $targetGroup) {
		$tournament = self::getTournament($db, $tournamentId);
		if (!$tournament || (int) $tournament['published_at'] > 0) throw new Exception('Gruppen können nur vor der Veröffentlichung korrigiert werden.');
		$targetGroup = strtoupper(trim((string) $targetGroup));
		if (!preg_match('/^[A-H]$/', $targetGroup) || (ord($targetGroup) - 64) > (int) $tournament['group_count']) throw new Exception('Ungültige Zielgruppe.');
		$r = $db->querySelect('*', self::T_PARTICIPANT, 'id = %d AND tournament_id = %d', array((int) $participantId, (int) $tournamentId), 1);
		$participant = $r->fetch_array(); $r->free();
		if (!$participant) throw new Exception('Teilnehmer nicht gefunden.');
		$oldGroup = (string) $participant['group_name'];
		if ($oldGroup === $targetGroup) return;
		$swap = $db->querySelect('*', self::T_PARTICIPANT, "tournament_id = %d AND group_name = '%s' AND pot_number = %d", array((int) $tournamentId, $targetGroup, (int) $participant['pot_number']), 1);
		$swapRow = $swap->fetch_array(); $swap->free();
		if (!$swapRow) throw new Exception('In der Zielgruppe fehlt der Tauschpartner aus demselben Lostopf.');
		$db->queryUpdate(array('group_name'=>$targetGroup), self::T_PARTICIPANT, 'id = %d', (int) $participant['id']);
		$db->queryUpdate(array('group_name'=>$oldGroup), self::T_PARTICIPANT, 'id = %d', (int) $swapRow['id']);
		$db->queryUpdate(array('group_code'=>$targetGroup), self::T_DRAW, 'tournament_id = %d AND revision = %d AND team_id = %d', array((int) $tournamentId, (int) $tournament['draw_revision'], (int) $participant['team_id']));
		$db->queryUpdate(array('group_code'=>$oldGroup), self::T_DRAW, 'tournament_id = %d AND revision = %d AND team_id = %d', array((int) $tournamentId, (int) $tournament['draw_revision'], (int) $swapRow['team_id']));
		self::logTournamentEvent($db, (int) $tournamentId, 'draw_manual_swap', 'Admin hat zwei Teams desselben Lostopfs zwischen Gruppen getauscht.', array(
			'team_id'=>(int) $participant['team_id'],'swap_team_id'=>(int) $swapRow['team_id'],'from'=>$oldGroup,'to'=>$targetGroup
		));
	}

	public static function correctMatchWinner(DbConnection $db, $tournamentId, $matchId, $winnerTeamId, $reason) {
		$tournament = self::getTournament($db, $tournamentId);
		if (!$tournament) throw new Exception('Turnier nicht gefunden.');
		$r = $db->querySelect('id,home_verein,gast_verein,pokalrunde,berechnet,winner_to_match_id', 'spiel', 'id = %d AND nationalteam_tournament_id = %d', array((int) $matchId, (int) $tournamentId), 1);
		$match = $r->fetch_array(); $r->free();
		if (!$match || (string) ($match['berechnet'] ?? '0') !== '1') throw new Exception('Nur ein berechnetes Turnierspiel kann korrigiert werden.');
		$winnerTeamId = (int) $winnerTeamId;
		if ($winnerTeamId !== (int) $match['home_verein'] && $winnerTeamId !== (int) $match['gast_verein']) throw new Exception('Der Sieger muss an diesem Spiel teilgenommen haben.');
		if ((int) ($match['winner_to_match_id'] ?? 0) > 0) throw new Exception('Die Folgerunde wurde bereits erstellt. Zuerst muss der abhängige Turnierbaum administrativ bereinigt werden.');
		$db->queryUpdate(array('winner_team_id'=>(string) $winnerTeamId,'decision_type'=>'manual'), 'spiel', 'id = %d', (int) $matchId);
		$db->queryUpdate(array('winner_team_id'=>(string) $winnerTeamId), self::T_BRACKET, 'tournament_id = %d AND match_id = %d', array((int) $tournamentId, (int) $matchId));
		self::logTournamentEvent($db, (int) $tournamentId, 'winner_manual_correction', 'Admin hat den eindeutigen Match-Sieger manuell korrigiert.', array(
			'match_id'=>(int) $matchId,'winner_team_id'=>$winnerTeamId,'reason'=>substr(trim((string) $reason), 0, 200)
		));
	}

	public static function publishTournament(DbConnection $db, $tournamentId) {
		$tournament = self::getTournament($db, $tournamentId);
		if (!$tournament) throw new Exception('Turnier nicht gefunden.');
		$existing = $db->querySelect('id', 'spiel', 'nationalteam_tournament_id = %d', $tournamentId, 1);
		$row = $existing->fetch_array(); $existing->free();
		if ($row) return;
		$participants = self::getTournamentParticipants($db, $tournamentId);
		if (count($participants) !== (int) $tournament['team_count']) throw new Exception('Teilnehmer-Snapshot ist unvollständig.');
		$groups = array();
		foreach ($participants as $p) $groups[(string) $p['group_name']][(int) $p['pot_number']] = (int) $p['team_id'];
		$mdPairs = array(
			1=>array(array(1,2),array(3,4)),
			2=>array(array(1,3),array(4,2)),
			3=>array(array(1,4),array(2,3))
		);
		$dates = array(1=>(int) $tournament['group_md1_ts'],2=>(int) $tournament['group_md2_ts'],3=>(int) $tournament['group_md3_ts']);
		$offset = max(0, (int) $tournament['match_time_offset_minutes']);
		foreach ($mdPairs as $md => $pairDefs) {
			$gix = 0;
			foreach ($groups as $group => $teams) {
				if (count($teams) !== 4) throw new Exception('Gruppe ' . $group . ' ist unvollständig.');
				foreach ($pairDefs as $pair) {
					$db->queryInsert(array(
						'spieltyp'=>'Pokalspiel','pokalname'=>(string) $tournament['name'],
						'pokalrunde'=>'Gruppenphase Spieltag ' . $md,'pokalgruppe'=>'Gruppe ' . $group,
						'saison_id'=>(string) (int) $tournament['season_id'],'spieltag'=>(string) $md,
						'datum'=>(string) ($dates[$md] + ($gix * $offset * 60)),
						'home_verein'=>(string) $teams[$pair[0]],'gast_verein'=>(string) $teams[$pair[1]],
						'nationalteam_tournament_id'=>(string) $tournamentId,'neutral_venue'=>'1','elfmeter'=>'0'
					), 'spiel');
				}
				$gix++;
			}
		}
		$teamIds = array();
		foreach ($participants as $p) $teamIds[] = (int) $p['team_id'];
		self::ensureAiNominationsForManagerlessTeams($db, $teamIds, 26, 3);
		$db->queryUpdate(array('status'=>'group_stage','published_at'=>(string) getNowAsTimestamp()), self::T_TOURNAMENT, 'id = %d', $tournamentId);
		self::logTournamentEvent($db, $tournamentId, 'schedule_published', 'Drei Gruppenspieltage und der vollständige K.-o.-Kalender wurden veröffentlicht.', array());
		self::emitDrawMessage($db, (string) $tournament['competition_type']);
	}

	private static function processTournamentLifecycle(DbConnection $db, array $tournament) {
		$now = getNowAsTimestamp();
		$id = (int) $tournament['id'];
		$status = (string) $tournament['status'];
		if ($status === 'qualification_pending' && $now >= (int) $tournament['qualification_cutoff_ts']) {
			self::lockTournamentParticipants($db, $id);
			$tournament = self::getTournament($db, $id);
			self::injectParticipationPool($db, (int) $tournament['season_id'], (string) $tournament['competition_type'], (string) $tournament['name'], (int) $tournament['prize_budget']);
			$status = (string) $tournament['status'];
		}
		if (in_array($status, array('participants_locked','draw_pending'), true) && $now >= (int) $tournament['draw_ts']) {
			self::performTournamentDraw($db, $id);
			$tournament = self::getTournament($db, $id);
			$status = (string) $tournament['status'];
		}
		if (in_array($status, array('draw_completed','squad_registration'), true) && $now >= (int) $tournament['start_ts']) {
			self::publishTournament($db, $id);
			$tournament = self::getTournament($db, $id);
			$status = (string) $tournament['status'];
		}
		if (in_array($status, array('group_stage','round_of_16','quarterfinal','semifinal','third_place','final'), true)) {
			self::advanceTournament($db, (int) $tournament['season_id'], (string) $tournament['name']);
		}
	}

	public static function getCycleSettings(DbConnection $db) {
		self::ensureSchema($db);
		$r = $db->querySelect('*', self::T_CYCLE, 'id = 1', array(), 1);
		$row = $r->fetch_array();
		$r->free();
		return $row ? $row : array();
	}

	public static function saveCycleSettings(DbConnection $db, $enabled, $startSeasonId) {
		self::ensureSchema($db);
		$db->queryUpdate(array(
			'enabled'=>$enabled ? '1' : '0',
			'cycle_start_season_id'=>(string) max(0, (int) $startSeasonId),
			'updated_at'=>(string) getNowAsTimestamp()
		), self::T_CYCLE, 'id = 1');
	}

	public static function expectedSeniorCompetitionForSeason(DbConnection $db, $seasonId) {
		$cycle = self::getCycleSettings($db);
		if (empty($cycle['enabled']) || (int) $cycle['cycle_start_season_id'] < 1) return '';
		$offset = ((int) $seasonId - (int) $cycle['cycle_start_season_id']) % 4;
		if ($offset < 0) $offset += 4;
		return ($offset === 1) ? 'ec' : (($offset === 3) ? 'wc' : '');
	}

	private static function ensureTournamentFromCycle(WebSoccer $websoccer, DbConnection $db, $seasonId) {
		// Creation remains admin-controlled as requested. The cycle is nevertheless
		// authoritative for validation and prevents simultaneous senior finals.
		return self::expectedSeniorCompetitionForSeason($db, $seasonId);
	}

}

?>
