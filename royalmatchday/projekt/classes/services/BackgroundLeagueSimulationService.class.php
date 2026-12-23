<?php

class BackgroundLeagueSimulationService {
	const PLAYER_MINIMUM = 18;
	private static $_tableColumns = array();
	private static $_tableExists = array();

	public static function ensureSchema(DbConnection $db) {
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		self::ensurePlayerFlagColumn($db);
	}

	public static function ensurePlayerFlagColumn(DbConnection $db) {
		$result = @$db->connection->query("SHOW COLUMNS FROM `spieler` LIKE 'background_player'");
		$exists = $result && (int) $result->num_rows > 0;
		if ($result) $result->free();
		if (!$exists) {
			@$db->connection->query("ALTER TABLE `spieler` ADD COLUMN `background_player` tinyint(1) NOT NULL DEFAULT 0 AFTER `status`");
		}
		$idx = @$db->connection->query("SHOW INDEX FROM `spieler` WHERE Key_name = 'idx_spieler_background_player'");
		$idxExists = $idx && (int) $idx->num_rows > 0;
		if ($idx) $idx->free();
		if (!$idxExists) {
			@$db->connection->query("ALTER TABLE `spieler` ADD INDEX `idx_spieler_background_player` (`background_player`)");
		}
	}

	public static function simulateDueMatches(WebSoccer $websoccer, DbConnection $db, $limit = 80, $deadline = 0.0) {
		if (RmdTestSeasonRun::blocksRegularWork($db) || RmdTestSeasonCenter::fullMatchEngine($db)) return 0;
		self::ensureSchema($db);
		$matches = self::loadOpenBackgroundMatches($db, 0, getNowAsTimestamp(), $limit);
        if (!$matches) return 0;
		self::synchronizeAllPlayerFlags($db);
		$count = 0;
		$attempted = 0;
		foreach ($matches as $match) {
			// This stage runs before the watched matches and used to be unbounded. A
			// backlog kept the request alive until the host killed it, leaving the
			// scheduler row at 'running' with no error ever recorded.
			if ($attempted > 0 && $deadline > 0.0 && microtime(true) >= $deadline) break;
			$attempted++;
			if (self::simulateMatch($websoccer, $db, $match)) {
				$count++;
			}
		}
		return $count;
	}

	public static function simulateOpenMatchesForSeason(WebSoccer $websoccer, DbConnection $db, $seasonId, $limit = 2000) {
		if (RmdTestSeasonRun::blocksRegularWork($db)) return 0;
		self::ensureSchema($db);
		$seasonId = (int) $seasonId;
		if ($seasonId <= 0) {
			return 0;
		}
		$fullMatchEngine = RmdTestSeasonCenter::fullMatchEngine($db);
		$matches = self::loadOpenBackgroundMatches($db, $seasonId, getNowAsTimestamp(),
			$fullMatchEngine ? min(10, (int)$limit) : $limit);
		$deadline = microtime(true) + MatchSimulationExecutor::MAX_BATCH_SECONDS;
		$count = 0;
		foreach ($matches as $match) {
			if ($fullMatchEngine && microtime(true) >= $deadline) break;
			if (self::simulateMatch($websoccer, $db, $match)) {
				$count++;
			}
		}
		return $count;
	}

	public static function simulateMatchById(WebSoccer $websoccer, DbConnection $db, $matchId) {
		if (RmdTestSeasonRun::blocksRegularWork($db)) return false;
		self::ensureSchema($db);
		self::synchronizeAllPlayerFlags($db);
		$match = self::loadOpenBackgroundMatchById($db, (int) $matchId);
		if (!$match || (int)$match['datum']>getNowAsTimestamp()) {
			return false;
		}
		return self::simulateMatch($websoccer, $db, $match);
	}

	public static function ensureMinimumSquadsForLeague(DbConnection $db, $leagueId) {
		if (RmdTestSeasonCenter::fullMatchEngine($db)) return 0;
		self::ensureSchema($db);
		$leagueId = (int) $leagueId;
		if ($leagueId <= 0 || !LeagueVisibilityService::reducedLeague($db,$leagueId)) {
			return 0;
		}
		$created = 0;
		$result = $db->querySelect('id,name,land', 'verein', "liga_id = %d AND status = '1'", $leagueId);
		while ($team = $result->fetch_array()) {
			$created += self::ensureMinimumSquadForTeam($db, (int) $team['id'], (string) ($team['land'] ?? ''));
		}
		$result->free();
		self::synchronizePlayerFlagsForLeague($db, $leagueId);
		return $created;
	}

	public static function processSeasonEndMaintenance(WebSoccer $websoccer, DbConnection $db, $leagueId, $seasonId) {
		self::ensureSchema($db);
		$leagueId = (int) $leagueId;
		$seasonId = (int) $seasonId;
		if ($leagueId <= 0 || $seasonId <= 0 || !LeagueVisibilityService::reducedLeague($db,$leagueId)) {
			return array('applied' => false, 'skipped' => true);
		}
		$runId = self::reserveMaintenanceRun($db, $leagueId, $seasonId);
		if ($runId === 0) {
			return array('applied' => false, 'duplicate' => true);
		}
		try {
			RmdCalendarContractService::refreshLeague($db,$leagueId,getNowAsTimestamp());
			$developedPlayers = self::applyBackgroundSeasonDevelopment($db, $leagueId, $seasonId);
			$createdPlayers = self::ensureMinimumSquadsForLeague($db, $leagueId);
			self::synchronizePlayerFlagsForLeague($db, $leagueId);
			$result = array(
				'applied' => true,
				'league_id' => $leagueId,
				'season_id' => $seasonId,
				'contracts_ticked' => 0,
				'contracts_renewed' => 0,
				'players_developed' => $developedPlayers,
				'players_created' => $createdPlayers,
			);
			self::completeMaintenanceRun($db, $runId, $result);
			return $result;
		} catch (Throwable $e) {
			self::failMaintenanceRun($db, $runId, $e);
			error_log('[background-maintenance-error] league_id=' . $leagueId . ' season_id=' . $seasonId . ' ' . get_class($e) . ': ' . $e->getMessage());
			throw $e;
		}
	}

	public static function synchronizeAllPlayerFlags(DbConnection $db) {
		self::ensurePlayerFlagColumn($db);
		$transferRestriction = self::hasColumn($db, 'liga', 'public_transfer_access')
			? " OR COALESCE(L.public_transfer_access,1) = 0"
			: '';
		$db->executeQuery(
			"UPDATE `spieler` P INNER JOIN `verein` V ON V.id = P.verein_id INNER JOIN `liga` L ON L.id = V.liga_id "
			. "SET P.background_player = CASE WHEN COALESCE(L.visibility_mode,'active') = 'disabled' "
			. $transferRestriction . " THEN 1 ELSE 0 END "
			. "WHERE P.status = '1'"
		);
		if (self::hasColumn($db, 'spieler', 'transfermarkt')) {
			$db->executeQuery(
				"UPDATE `spieler` P INNER JOIN `verein` V ON V.id = P.verein_id INNER JOIN `liga` L ON L.id = V.liga_id "
				. "SET P.transfermarkt = '0' "
				. "WHERE P.status = '1' AND (COALESCE(L.visibility_mode,'active') = 'disabled' "
				. $transferRestriction . ")"
			);
		}
		$db->executeQuery(
			"UPDATE `spieler` SET `background_player` = 0 WHERE status != '1' OR verein_id IS NULL OR verein_id = 0"
		);
	}

	public static function synchronizePlayerFlagsForLeague(DbConnection $db, $leagueId) {
		self::ensurePlayerFlagColumn($db);
		$leagueId = (int) $leagueId;
		if ($leagueId <= 0) {
			return;
		}
		$background = self::leagueVisibilityMode($db,$leagueId)==='disabled' || !self::leagueAllowsPublicTransfers($db,$leagueId) ? 1 : 0;
		$db->queryUpdate(array('background_player' => (string) $background), 'spieler AS P INNER JOIN verein AS V ON V.id = P.verein_id', 'V.liga_id = %d AND P.status = \'1\'', $leagueId);
	}

	public static function applyClubLeagueVisibility(DbConnection $db, $teamId, $targetLeagueId, bool $schemaReady=false) {
		if (!$schemaReady) self::ensurePlayerFlagColumn($db);
		$teamId = (int) $teamId;
		$targetLeagueId = (int) $targetLeagueId;
		if ($teamId <= 0 || $targetLeagueId <= 0) {
			return array('hidden' => false, 'manager_detached' => false);
		}
		$hidden = self::isHiddenLeague($db, $targetLeagueId);
		$transferRestricted = !self::leagueAllowsPublicTransfers($db, $targetLeagueId);
		if ($hidden) {
			$hadManager = self::teamHasManager($db, $teamId);
			$teamUpdate = self::filterColumns($db, 'verein', array('user_id' => ''));
			if (count($teamUpdate)) {
				$db->queryUpdate($teamUpdate, 'verein', 'id = %d', $teamId);
			}
            $restricted=$transferRestricted || self::leagueVisibilityMode($db,$targetLeagueId)==='disabled';
			$playerUpdate = self::filterColumns($db, 'spieler', $restricted
                ? ['background_player'=>'1','transfermarkt'=>'0'] : ['background_player'=>'0']);
			if (count($playerUpdate)) {
				$db->queryUpdate($playerUpdate, 'spieler', 'verein_id = %d AND status = \'1\'', $teamId);
			}
			return array('hidden' => true, 'manager_detached' => $hadManager);
		}
		$playerData = array('background_player' => $transferRestricted ? '1' : '0');
		if ($transferRestricted) {
			$playerData['transfermarkt'] = '0';
		}
		$playerUpdate = self::filterColumns($db, 'spieler', $playerData);
		if (count($playerUpdate)) {
			$db->queryUpdate($playerUpdate, 'spieler', 'verein_id = %d AND status = \'1\'', $teamId);
		}
		return array('hidden' => false, 'manager_detached' => false);
	}

	public static function isBackgroundLeague(DbConnection $db, $leagueId) {
		return self::leagueVisibilityMode($db, $leagueId) === 'background';
	}

	public static function isHiddenLeague(DbConnection $db, $leagueId) {
		$mode = self::leagueVisibilityMode($db, $leagueId);
		return $mode === 'background' || $mode === 'disabled';
	}

	private static function leagueVisibilityMode(DbConnection $db, $leagueId) {
		$result = $db->querySelect("COALESCE(visibility_mode,'active') AS visibility_mode", 'liga', 'id = %d', (int) $leagueId, 1);
		$row = $result ? $result->fetch_array() : null;
		if ($result) $result->free();
		return $row ? (string) ($row['visibility_mode'] ?? 'active') : 'active';
	}

	private static function leagueAllowsPublicTransfers(DbConnection $db, $leagueId) {
		if (self::isHiddenLeague($db, $leagueId)) {
			return false;
		}
		if (!self::hasColumn($db, 'liga', 'public_transfer_access')) {
			return true;
		}
		$result = $db->querySelect('public_transfer_access', 'liga', 'id = %d', (int) $leagueId, 1);
		$row = $result ? $result->fetch_array() : null;
		if ($result) $result->free();
		return !$row || (int) ($row['public_transfer_access'] ?? 1) === 1;
	}

	private static function teamHasManager(DbConnection $db, $teamId) {
		$result = $db->querySelect('user_id', 'verein', 'id = %d', (int) $teamId, 1);
		$row = $result ? $result->fetch_array() : null;
		if ($result) $result->free();
		return $row && (int) ($row['user_id'] ?? 0) > 0;
	}

	public static function isReducedMatchById(DbConnection $db, $matchId) {
		$matchId = (int) $matchId;
		if ($matchId <= 0) {
			return false;
		}
		$result = $db->querySelect(
			"COALESCE(L.visibility_mode,'active') AS visibility_mode",
			'spiel AS M INNER JOIN verein AS HOME_T ON HOME_T.id = M.home_verein LEFT JOIN liga AS L ON L.id = COALESCE(NULLIF(M.liga_id,0), HOME_T.liga_id)',
			"M.id = %d AND M.spieltyp = 'Ligaspiel' AND ".LeagueVisibilityService::reducedMatchSql('L'),
			$matchId,
			1
		);
		$row = $result ? $result->fetch_array() : null;
		if ($result) $result->free();
		return $row && (string) ($row['visibility_mode'] ?? 'active') === 'background';
	}

	private static function loadOpenBackgroundMatches(DbConnection $db, $seasonId, $maxTimestamp, $limit) {
		$limit = max(1, min(5000, (int) $limit));
		$where = "M.spieltyp = 'Ligaspiel' AND M.berechnet != '1' AND M.blocked != '1' AND "
            . (RmdTestSeasonCenter::fullMatchEngine($db) ? "L.visibility_mode='background'" : LeagueVisibilityService::reducedMatchSql('L'));
        require_once __DIR__.'/RmdSeasonExecution.class.php';
        $where.=RmdSeasonExecution::fixturePlanningFilter($db,'M.saison_id');
		$params = array();
		if ((int) $seasonId > 0) {
			$where .= ' AND M.saison_id = %d';
			$params[] = (int) $seasonId;
		}
		if ((int) $maxTimestamp > 0) {
			$where .= ' AND M.datum <= %d';
			$params[] = (int) $maxTimestamp;
		}
		$where .= ' ORDER BY M.datum ASC, M.id ASC';
		$columns = array(
			'M.id' => 'id',
			'M.saison_id' => 'saison_id',
			'M.liga_id' => 'liga_id',
			'M.home_verein' => 'home_verein',
			'M.gast_verein' => 'gast_verein',
			'M.datum' => 'datum'
		);
		$result = $db->querySelect($columns, 'spiel AS M INNER JOIN verein AS HOME_T ON HOME_T.id = M.home_verein LEFT JOIN liga AS L ON L.id = COALESCE(NULLIF(M.liga_id,0), HOME_T.liga_id)', $where, $params, $limit);
		$matches = array();
		while ($row = $result->fetch_array()) {
			$matches[] = $row;
		}
		$result->free();
		return $matches;
	}

	private static function loadOpenBackgroundMatchById(DbConnection $db, $matchId) {
		$matchId = (int) $matchId;
		if ($matchId <= 0) {
			return null;
		}
		$columns = array(
			'M.id' => 'id',
			'M.saison_id' => 'saison_id',
			'M.liga_id' => 'liga_id',
			'M.home_verein' => 'home_verein',
			'M.gast_verein' => 'gast_verein',
			'M.datum' => 'datum'
		);
		$result = $db->querySelect(
			$columns,
			'spiel AS M INNER JOIN verein AS HOME_T ON HOME_T.id = M.home_verein LEFT JOIN liga AS L ON L.id = COALESCE(NULLIF(M.liga_id,0), HOME_T.liga_id)',
			"M.id = %d AND M.spieltyp = 'Ligaspiel' AND M.berechnet != '1' AND M.blocked != '1' AND "
                . (RmdTestSeasonCenter::fullMatchEngine($db) ? "L.visibility_mode='background'" : LeagueVisibilityService::reducedMatchSql('L')),
			$matchId,
			1
		);
		$row = $result ? $result->fetch_array() : null;
		if ($result) $result->free();
		return $row ?: null;
	}

	private static function simulateMatch(WebSoccer $websoccer, DbConnection $db, array $match) {
		$matchId = (int) ($match['id'] ?? 0);
		$homeId = (int) ($match['home_verein'] ?? 0);
		$guestId = (int) ($match['gast_verein'] ?? 0);
		if ($matchId <= 0 || $homeId <= 0 || $guestId <= 0) {
			return false;
		}
		if (RmdTestSeasonCenter::fullMatchEngine($db)) {
			MatchSimulationExecutor::simulateOpenMatchesForMatchId($websoccer,$db,$matchId,true);
			$row=RmdSpotlightService::query($db,"SELECT berechnet FROM spiel WHERE id=?",[$matchId])[0]??null;
			return (string)($row['berechnet']??'0')==='1';
		}
		$db->queryUpdate(array('blocked' => '1'), 'spiel', 'id = %d AND berechnet != \'1\'', $matchId);
		try {
			self::deleteVisibleMatchArtifacts($db, $matchId);
			self::ensureMinimumSquadForTeam($db, $homeId, '');
			self::ensureMinimumSquadForTeam($db, $guestId, '');
			$homePlayers = self::loadPlayersForTeam($db, $homeId);
			$guestPlayers = self::loadPlayersForTeam($db, $guestId);
			if (count($homePlayers) < 11 || count($guestPlayers) < 11) {
				$db->queryUpdate(array('blocked' => '0'), 'spiel', 'id = %d', $matchId);
				return false;
			}
			if (StadiumEconomyService::ready($db)) {
				SimulationAudienceCalculator::settleBackgroundLeague($websoccer,$db,$matchId,$homeId,$guestId);
			}
			$homeStrength = self::teamStrength($homePlayers);
			$guestStrength = self::teamStrength($guestPlayers);
			$homeGoals = self::rollGoals(1.25 + (($homeStrength - $guestStrength) / 32) + 0.18);
			$guestGoals = self::rollGoals(1.10 + (($guestStrength - $homeStrength) / 32));
			self::storePlayerMatchRows($db, $matchId, $homeId, $homePlayers, $homeGoals, $guestGoals);
			self::storePlayerMatchRows($db, $matchId, $guestId, $guestPlayers, $guestGoals, $homeGoals);
			self::updateTeamStats($db, $homeId, $homeGoals, $guestGoals);
			self::updateTeamStats($db, $guestId, $guestGoals, $homeGoals);
			$aggregate = self::rollAggregateStats($homeStrength, $guestStrength, $homeGoals, $guestGoals);
			$matchUpdate = array(
				'home_tore' => (string) $homeGoals,
				'gast_tore' => (string) $guestGoals,
				'minutes' => '90',
				'berechnet' => '1',
				'blocked' => '0',
				'bericht' => 'Hintergrundspiel per Fast-Simulation berechnet.'
			);
			foreach ($aggregate as $column => $value) {
				$matchUpdate[$column] = (string) $value;
			}
			$db->queryUpdate(self::filterColumns($db, 'spiel', $matchUpdate), 'spiel', 'id = %d', $matchId);
			self::deleteVisibleMatchArtifacts($db, $matchId);
			return true;
		} catch (Throwable $e) {
			$db->queryUpdate(array('blocked' => '0'), 'spiel', 'id = %d', $matchId);
			error_log('[background-sim-error] match_id=' . $matchId . ' ' . get_class($e) . ': ' . $e->getMessage());
			return false;
		}
	}

	private static function loadPlayersForTeam(DbConnection $db, $teamId) {
		$result = $db->querySelect(
			'id,vorname,nachname,kunstname,position,position_main,age,w_staerke,w_technik,w_kondition,w_frische,w_zufriedenheit,note_schnitt,sa_spiele',
			'spieler',
			"verein_id = %d AND status = '1' ORDER BY FIELD(position,'Torwart','Abwehr','Mittelfeld','Sturm'), w_staerke DESC, id ASC",
			(int) $teamId,
			18
		);
		$players = array();
		while ($row = $result->fetch_array()) {
			$players[] = $row;
		}
		$result->free();
		return $players;
	}

	private static function teamStrength(array $players) {
		$sum = 0;
		$count = 0;
		foreach (array_slice($players, 0, 11) as $player) {
			$sum += max(1, (float) ($player['w_staerke'] ?? 45));
			$count++;
		}
		return $count ? PlayerRatingService::precise($sum / $count) : 45;
	}

	private static function rollGoals($expected) {
		$expected = max(0.25, min(3.35, (float) $expected));
		$goals = 0;
		$threshold = exp(-$expected);
		$product = 1.0;
		do {
			$goals++;
			$product *= mt_rand(1, 10000) / 10000;
		} while ($product > $threshold && $goals < 8);
		return max(0, $goals - 1);
	}

	private static function storePlayerMatchRows(DbConnection $db, $matchId, $teamId, array $players, $goalsFor, $goalsAgainst) {
		$db->queryDelete('spiel_berechnung', 'spiel_id = %d AND team_id = %d', array((int) $matchId, (int) $teamId));
		$starters = array_slice($players, 0, 11);
		$bench = array_slice($players, 11, 3);
		$goalMap = self::distributeEvents($starters, (int) $goalsFor, true);
		$assistMap = self::distributeEvents($starters, max(0, (int) $goalsFor - 1), false);
		$yellowPlayerIds = self::pickRandomPlayerIds($starters, mt_rand(0, 3));
		$redPlayerIds = (mt_rand(1, 100) <= 4) ? self::pickRandomPlayerIds($starters, 1) : array();
		$injuryPlayerIds = (mt_rand(1, 100) <= 3) ? self::pickRandomPlayerIds($starters, 1) : array();
		$all = array_merge($starters, $bench);
		foreach ($all as $index => $player) {
			$playerId = (int) $player['id'];
			$isStarter = $index < 11;
			$minutes = $isStarter ? 90 : mt_rand(8, 28);
			$goals = (int) ($goalMap[$playerId] ?? 0);
			$assists = (int) ($assistMap[$playerId] ?? 0);
			$yellow = in_array($playerId, $yellowPlayerIds, true) ? 1 : 0;
			$red = in_array($playerId, $redPlayerIds, true) ? 1 : 0;
			$injury = in_array($playerId, $injuryPlayerIds, true) ? mt_rand(1, 14) : 0;
			$note = self::backgroundSchoolGrade($player, $isStarter, $goals, $assists, $goalsAgainst, $yellow, $red);
			$row = array(
				'spiel_id' => (int) $matchId,
				'spieler_id' => $playerId,
				'team_id' => (int) $teamId,
				'position' => (string) ($player['position'] ?? ''),
				'note' => round($note, 2),
				'minuten_gespielt' => $minutes,
				'karte_gelb' => $yellow,
				'karte_rot' => $red,
				'verletzt' => $injury,
				'gesperrt' => $red ? 1 : 0,
				'tore' => $goals,
				'assists' => $assists,
				'feld' => $isStarter ? '1' : 'Ersatzbank',
				'position_main' => (string) ($player['position_main'] ?? ''),
				'age' => (int) ($player['age'] ?? 0),
				'w_staerke' => (float) ($player['w_staerke'] ?? 0),
				'w_technik' => (int) ($player['w_technik'] ?? 0),
				'w_kondition' => (int) ($player['w_kondition'] ?? 0),
				'w_frische' => (int) ($player['w_frische'] ?? 0),
				'w_zufriedenheit' => (int) ($player['w_zufriedenheit'] ?? 0),
				'name' => self::playerName($player)
			);
			$db->queryInsert(self::filterColumns($db, 'spiel_berechnung', $row), 'spiel_berechnung');
			self::updatePlayerStats($db, $player, $minutes, $goals, $assists, $yellow, $red, $injury, $note);
		}
	}

	private static function distributeEvents(array $players, $count, $avoidGoalkeeper) {
		$map = array();
		$candidates = array();
		foreach ($players as $player) {
			if ($avoidGoalkeeper && (string) ($player['position'] ?? '') === 'Torwart') {
				continue;
			}
			$candidates[] = $player;
		}
		if (!count($candidates)) {
			$candidates = $players;
		}
		for ($i = 0; $i < (int) $count; $i++) {
			$p = $candidates[mt_rand(0, count($candidates) - 1)];
			$id = (int) $p['id'];
			$map[$id] = (int) ($map[$id] ?? 0) + 1;
		}
		return $map;
	}

	private static function pickRandomPlayerIds(array $players, $count) {
		$ids = array();
		if (!count($players)) {
			return $ids;
		}
		$pool = array_values($players);
		shuffle($pool);
		foreach (array_slice($pool, 0, max(0, (int) $count)) as $player) {
			$ids[] = (int) $player['id'];
		}
		return $ids;
	}

	private static function updatePlayerStats(DbConnection $db, array $player, $minutes, $goals, $assists, $yellow, $red, $injury, $note) {
		$playerId = (int) $player['id'];
		$played = ((int) $minutes > 0) ? 1 : 0;
		$oldMatches = max(0, (int) ($player['sa_spiele'] ?? 0));
		$oldAverage = self::normalizeBackgroundGrade((float) ($player['note_schnitt'] ?? 0));
		$newAverage = $played ? (($oldAverage > 0 ? (($oldAverage * $oldMatches) + $note) / ($oldMatches + 1) : $note)) : $oldAverage;
		$sets = array();
		self::addIncrementSet($db, $sets, 'spieler', 'sa_spiele', $played);
		self::addIncrementSet($db, $sets, 'spieler', 'st_spiele', $played);
		self::addIncrementSet($db, $sets, 'spieler', 'sa_tore', $goals);
		self::addIncrementSet($db, $sets, 'spieler', 'st_tore', $goals);
		self::addIncrementSet($db, $sets, 'spieler', 'sa_assists', $assists);
		self::addIncrementSet($db, $sets, 'spieler', 'st_assists', $assists);
		self::addIncrementSet($db, $sets, 'spieler', 'sa_karten_gelb', $yellow);
		self::addIncrementSet($db, $sets, 'spieler', 'st_karten_gelb', $yellow);
		self::addIncrementSet($db, $sets, 'spieler', 'sa_karten_rot', $red);
		self::addIncrementSet($db, $sets, 'spieler', 'st_karten_rot', $red);
		self::addValueSet($db, $sets, 'spieler', 'note_last', round((float) $note, 2));
		self::addValueSet($db, $sets, 'spieler', 'note_schnitt', round($newAverage, 2));
		self::addValueSet($db, $sets, 'spieler', 'last_match_date', getNowAsTimestamp());
		if ($injury > 0 && self::hasColumn($db, 'spieler', 'verletzt')) {
			$sets[] = '`verletzt` = GREATEST(`verletzt`, ' . (int) $injury . ')';
		}
		if ($red > 0 && self::hasColumn($db, 'spieler', 'gesperrt')) {
			$sets[] = '`gesperrt` = GREATEST(`gesperrt`, 1)';
		}
		if (count($sets)) {
			$db->executeQuery('UPDATE `spieler` SET ' . implode(', ', $sets) . ' WHERE `id` = ' . $playerId);
		}
	}

	private static function backgroundSchoolGrade(array $player, $isStarter, $goals, $assists, $goalsAgainst, $yellow, $red) {
		$strength = max(1, min(99, (float) ($player['w_staerke'] ?? 45)));
		$base = 3.7 - (($strength - 50) / 80);
		$grade = $base
			- ((int) $goals * 0.55)
			- ((int) $assists * 0.28)
			+ ((int) $goalsAgainst * 0.12)
			+ ((int) $yellow * 0.18)
			+ (!empty($red) ? 0.85 : 0)
			+ (empty($isStarter) ? 0.25 : 0)
			+ (mt_rand(-12, 14) / 20);
		if ((string) ($player['position'] ?? '') === 'Torwart') {
			$grade += ((int) $goalsAgainst * 0.08);
		}
		return round(max(1.0, min(6.0, $grade)), 2);
	}

	private static function normalizeBackgroundGrade($grade) {
		$grade = (float) $grade;
		if ($grade <= 0) {
			return 0.0;
		}
		if ($grade > 6.0) {
			$grade = 6.0 - ((min(9.5, $grade) - 3.0) / 6.5 * 5.0);
		}
		return round(max(1.0, min(6.0, $grade)), 2);
	}

	private static function updateTeamStats(DbConnection $db, $teamId, $goalsFor, $goalsAgainst) {
		$win = ($goalsFor > $goalsAgainst) ? 1 : 0;
		$draw = ($goalsFor === $goalsAgainst) ? 1 : 0;
		$loss = ($goalsFor < $goalsAgainst) ? 1 : 0;
		$points = $win ? (defined('POINTS_WIN') ? POINTS_WIN : 3) : ($draw ? (defined('POINTS_DRAW') ? POINTS_DRAW : 1) : (defined('POINTS_LOSS') ? POINTS_LOSS : 0));
		$sets = array();
		self::addIncrementSet($db, $sets, 'verein', 'sa_spiele', 1);
		self::addIncrementSet($db, $sets, 'verein', 'st_spiele', 1);
		self::addIncrementSet($db, $sets, 'verein', 'sa_tore', $goalsFor);
		self::addIncrementSet($db, $sets, 'verein', 'st_tore', $goalsFor);
		self::addIncrementSet($db, $sets, 'verein', 'sa_gegentore', $goalsAgainst);
		self::addIncrementSet($db, $sets, 'verein', 'st_gegentore', $goalsAgainst);
		self::addIncrementSet($db, $sets, 'verein', 'sa_siege', $win);
		self::addIncrementSet($db, $sets, 'verein', 'st_siege', $win);
		self::addIncrementSet($db, $sets, 'verein', 'sa_unentschieden', $draw);
		self::addIncrementSet($db, $sets, 'verein', 'st_unentschieden', $draw);
		self::addIncrementSet($db, $sets, 'verein', 'sa_niederlagen', $loss);
		self::addIncrementSet($db, $sets, 'verein', 'st_niederlagen', $loss);
		self::addIncrementSet($db, $sets, 'verein', 'sa_punkte', $points);
		self::addIncrementSet($db, $sets, 'verein', 'st_punkte', $points);
		if (count($sets)) {
			$db->executeQuery('UPDATE `verein` SET ' . implode(', ', $sets) . ' WHERE `id` = ' . (int) $teamId);
		}
	}

	private static function rollAggregateStats($homeStrength, $guestStrength, $homeGoals, $guestGoals) {
		return array(
			'home_corners' => max(0, mt_rand(2, 7) + (($homeStrength >= $guestStrength) ? 1 : 0) + min(2, (int) $homeGoals)),
			'gast_corners' => max(0, mt_rand(1, 6) + (($guestStrength > $homeStrength) ? 1 : 0) + min(2, (int) $guestGoals)),
			'home_freistoesse' => mt_rand(8, 18),
			'gast_freistoesse' => mt_rand(8, 18)
		);
	}

	private static function deleteVisibleMatchArtifacts(DbConnection $db, $matchId) {
		if (self::tableExists($db, 'matchreport')) {
			$db->queryDelete('matchreport', 'match_id = %d', (int) $matchId);
		}
	}

	private static function addIncrementSet(DbConnection $db, array &$sets, $table, $column, $value) {
		if (self::hasColumn($db, $table, $column)) {
			$sets[] = '`' . $column . '` = `' . $column . '` + ' . (int) $value;
		}
	}

	private static function addValueSet(DbConnection $db, array &$sets, $table, $column, $value) {
		if (self::hasColumn($db, $table, $column)) {
			$sets[] = '`' . $column . '` = ' . (is_numeric($value) ? (0 + $value) : "'" . $db->connection->real_escape_string((string) $value) . "'");
		}
	}

	private static function filterColumns(DbConnection $db, $table, array $data) {
		$filtered = array();
		foreach ($data as $column => $value) {
			if (self::hasColumn($db, $table, $column)) {
				$filtered[$column] = $value;
			}
		}
		return $filtered;
	}

	private static function hasColumn(DbConnection $db, $table, $column) {
		$columns = self::tableColumns($db, $table);
		return isset($columns[$column]);
	}

	private static function tableColumns(DbConnection $db, $table) {
		$table = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $table);
		if (!isset(self::$_tableColumns[$table])) {
			self::$_tableColumns[$table] = array();
			$result = @$db->connection->query('SHOW COLUMNS FROM `' . $table . '`');
			if ($result) {
				while ($row = $result->fetch_assoc()) {
					self::$_tableColumns[$table][(string) $row['Field']] = true;
				}
				$result->free();
			}
		}
		return self::$_tableColumns[$table];
	}

	private static function tableExists(DbConnection $db, $table) {
		$table = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $table);
		if (!isset(self::$_tableExists[$table])) {
			$result = @$db->connection->query("SHOW TABLES LIKE '" . $db->connection->real_escape_string($table) . "'");
			self::$_tableExists[$table] = ($result && (int) $result->num_rows > 0);
			if ($result) $result->free();
		}
		return self::$_tableExists[$table];
	}

	private static function ensureMinimumSquadForTeam(DbConnection $db, $teamId, $country) {
		$teamId = (int) $teamId;
		$result = $db->querySelect('COUNT(*) AS c', 'spieler', "verein_id = %d AND status = '1'", $teamId, 1);
		$row = $result->fetch_array();
		$result->free();
		$count = (int) ($row['c'] ?? 0);
		$created = 0;
		while ($count < self::PLAYER_MINIMUM) {
			self::createBackgroundPlayer($db, $teamId, $country, $count);
			$count++;
			$created++;
		}
		return $created;
	}

	private static function reserveMaintenanceRun(DbConnection $db, $leagueId, $seasonId) {
		if (!class_exists('PlayerDevelopmentPipelineService')) {
			return -1;
		}
		PlayerDevelopmentPipelineService::installSchema($db);
		if (!self::tableExists($db, PlayerDevelopmentPipelineService::TABLE_RUN)) {
			return -1;
		}
		$key = 'background-season-maintenance:' . (int) $seasonId . ':league:' . (int) $leagueId;
		$now = getNowAsTimestamp();
		$sql = "INSERT IGNORE INTO `" . PlayerDevelopmentPipelineService::TABLE_RUN . "` "
			. "(`idempotency_key`,`player_type`,`player_id`,`evaluation_type`,`source_id`,`season_id`,`status`,`before_json`,`factors_json`,`started_at`) VALUES ('"
			. $db->connection->real_escape_string($key) . "','batch'," . (int) $leagueId . ",'background_maintenance',"
			. (int) $leagueId . "," . (int) $seasonId . ",'processing','{}','"
			. $db->connection->real_escape_string(self::json(array('order' => array('contracts', 'development', 'squad_refill'))))
			. "'," . (int) $now . ")";
		if (!@$db->connection->query($sql)) {
			return -1;
		}
		if ($db->connection->affected_rows > 0) {
			return (int) $db->connection->insert_id;
		}
		$result = $db->querySelect(
			'id,status,started_at',
			PlayerDevelopmentPipelineService::TABLE_RUN,
			'idempotency_key = \'%s\'',
			$key,
			1
		);
		$row = $result ? $result->fetch_array() : null;
		if ($result) $result->free();
		if (!$row) {
			return -1;
		}
		$status = (string) ($row['status'] ?? '');
		$retryable = $status === 'failed' || ($status === 'processing' && (int) ($row['started_at'] ?? 0) < $now - 3600);
		if (!$retryable) {
			return 0;
		}
		$db->queryUpdate(array(
			'status' => 'processing',
			'before_json' => '{}',
			'factors_json' => self::json(array('order' => array('contracts', 'development', 'squad_refill'))),
			'result_json' => '',
			'started_at' => (string) $now,
			'finished_at' => '0',
			'last_error' => '',
		), PlayerDevelopmentPipelineService::TABLE_RUN, 'id = %d', (int) $row['id']);
		return (int) $row['id'];
	}

	private static function completeMaintenanceRun(DbConnection $db, $runId, array $result) {
		if ($runId < 1 || !class_exists('PlayerDevelopmentPipelineService') || !self::tableExists($db, PlayerDevelopmentPipelineService::TABLE_RUN)) {
			return;
		}
		$db->queryUpdate(array(
			'status' => 'completed',
			'result_json' => self::json($result),
			'finished_at' => (string) getNowAsTimestamp(),
			'last_error' => '',
		), PlayerDevelopmentPipelineService::TABLE_RUN, 'id = %d', (int) $runId);
	}

	private static function failMaintenanceRun(DbConnection $db, $runId, Throwable $e) {
		if ($runId < 1 || !class_exists('PlayerDevelopmentPipelineService') || !self::tableExists($db, PlayerDevelopmentPipelineService::TABLE_RUN)) {
			return;
		}
		$db->queryUpdate(array(
			'status' => 'failed',
			'finished_at' => (string) getNowAsTimestamp(),
			'last_error' => get_class($e) . ': ' . $e->getMessage(),
		), PlayerDevelopmentPipelineService::TABLE_RUN, 'id = %d', (int) $runId);
	}

	private static function applyBackgroundSeasonDevelopment(DbConnection $db, $leagueId, $seasonId) {
        if (!GamePlayerDevelopmentService::installed($db)) return 0;
        $levels=getConfig('player_development_competition_levels',[]);
        if (is_string($levels)) $levels=json_decode($levels,true)?:[];
        $level=(float)($levels[(int)$leagueId]??0.69);
		$normalizedNoteSql = "CASE WHEN SB.note > 6.0 THEN 6.0 - ((LEAST(SB.note, 9.5) - 3.0) / 6.5 * 5.0) ELSE SB.note END";
		$sql = 'SELECT P.id, S.minutes AS season_minutes, COALESCE(S.avg_note, 0) AS avg_note '
			. 'FROM `spieler` P INNER JOIN `verein` V ON V.id = P.verein_id '
			. 'INNER JOIN ('
			. 'SELECT SB.spieler_id, SUM(SB.minuten_gespielt) AS minutes, SUM(NULLIF(' . $normalizedNoteSql . ', 0) * SB.minuten_gespielt) '
			. '/ NULLIF(SUM(CASE WHEN (' . $normalizedNoteSql . ') > 0 THEN SB.minuten_gespielt ELSE 0 END), 0) AS avg_note '
			. 'FROM `spiel_berechnung` SB INNER JOIN `spiel` M ON M.id = SB.spiel_id '
            . "LEFT JOIN core_player_development_run D ON D.idempotency_key=CONCAT('senior-match:',M.id,':player:',SB.spieler_id) "
			. "WHERE D.id IS NULL AND M.berechnet='1' AND LOWER(M.spieltyp) NOT LIKE '%freundschaft%' "
            . "AND LOWER(M.spieltyp) NOT LIKE '%friendly%' AND SB.minuten_gespielt>0 "
			. 'AND M.saison_id = ' . (int) $seasonId . ' GROUP BY SB.spieler_id'
			. ') S ON S.spieler_id = P.id '
			. 'WHERE V.liga_id = ' . (int) $leagueId . " AND P.status = '1'";
		$result = $db->connection->query($sql);
		if (!$result) {
			return 0;
		}
		$developed = 0;
		while ($player = $result->fetch_assoc()) {
            $minutes=max(0,(int)$player['season_minutes']);
            if ($minutes<=0) continue;
            $grade=(float)$player['avg_note'];
            $score=$grade>0?(6-$grade)*20:50;
            $development=PlayerDevelopmentPipelineService::apply($db,false,(int)$player['id'],'background_season',(int)$seasonId,
                ['minutes'=>$minutes,'performance'=>$score,'level'=>$level,'league'=>(int)$leagueId]);
            if (!empty($development['attributes'])) $developed++;
        }
        $result->free();
        return $developed;
    }

	private static function createBackgroundPlayer(DbConnection $db, $teamId, $country, $slot) {
		$firstNames = array('Luca','Mateo','Noah','Milan','Jonas','Adam','Leo','Nico','Samir','Tomas','Ilias','David');
		$lastNames = array('Novak','Martin','Silva','Bakker','Demir','Rossi','Garcia','Meyer','Costa','Moreau','Kaya','Santos');
		$positions = array(
			array('Torwart', 'T'),
			array('Abwehr', array('LV','IV','RV')),
			array('Mittelfeld', array('LM','DM','ZM','OM','RM')),
			array('Sturm', array('LS','MS','RS'))
		);
		$group = ($slot === 0) ? $positions[0] : $positions[mt_rand(1, 3)];
		$position = $group[0];
		$mains = is_array($group[1]) ? $group[1] : array($group[1]);
		$main = $mains[mt_rand(0, count($mains) - 1)];
		$strength = mt_rand(34, 58);
		$age = mt_rand(17, 28);
		$talent = mt_rand(42, 86);
		$potential = min(99, max($strength + 3, $strength + mt_rand(5, 22) + (($age <= 20) ? mt_rand(0, 6) : 0)));
		$player = array(
			'vorname' => $firstNames[mt_rand(0, count($firstNames) - 1)],
			'nachname' => $lastNames[mt_rand(0, count($lastNames) - 1)],
			'verein_id' => $teamId,
			'team_type' => 'first',
			'position' => $position,
			'position_main' => $main,
			'nation' => strlen((string) $country) ? (string) $country : 'International',
			'w_staerke' => $strength,
			'w_technik' => mt_rand(max(20, $strength - 10), min(80, $strength + 10)),
			'w_kondition' => mt_rand(45, 85),
			'w_frische' => mt_rand(65, 100),
			'w_zufriedenheit' => mt_rand(45, 80),
			'vertrag_gehalt' => max(800, $strength * mt_rand(80, 180)),
			'vertrag_spiele' => mt_rand(1, 4),
			'marktwert' => max(50000, $strength * $strength * mt_rand(900, 1600)),
			'potenzial' => $potential,
			'potenzial_band_min' => max(1, $potential - mt_rand(4, 10)),
			'potenzial_band_max' => min(99, $potential + mt_rand(1, 5)),
			'potenzial_trend' => 0,
			'potenzial_trait' => '',
			'talent' => $talent,
			'talent_factor' => round(max(0.75, min(1.45, $talent / 70)), 4),
			'development_rate' => max(70, min(160, 80 + (int) round(($talent - 50) * 0.9))),
			'development_points' => 0,
			'age' => $age,
			'status' => '1',
			'background_player' => '1',
			'transfermarkt' => '0'
		);
		$db->queryInsert(self::filterColumns($db, 'spieler', $player), 'spieler');
	}

	private static function json(array $data) {
		$json = function_exists('json_encode') ? json_encode($data) : '';
		return is_string($json) ? $json : '{}';
	}

	private static function playerName(array $player) {
		if (strlen(trim((string) ($player['kunstname'] ?? '')))) {
			return (string) $player['kunstname'];
		}
		return trim((string) ($player['vorname'] ?? '') . ' ' . (string) ($player['nachname'] ?? ''));
	}
}

?>
