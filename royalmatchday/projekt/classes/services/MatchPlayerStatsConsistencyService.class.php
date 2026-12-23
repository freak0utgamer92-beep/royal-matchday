<?php

/**
 * Keeps match ticker/event data and per-player match statistics consistent.
 *
 * The modern match hub stores canonical goal events with player IDs in
 * standard_match_event. Older display paths still read goals/assists from
 * spiel_berechnung. If a simulation chunk or an import path writes the ticker
 * event but leaves spiel_berechnung stale, player profiles and lineups show
 * 0 goals/assists although the match flow contains the correct scorer.
 */
final class MatchPlayerStatsConsistencyService {
	private static $syncedMatches = array();

	public static function syncMatch(DbConnection $db, $matchId) {
		$matchId = (int) $matchId;
		if ($matchId < 1 || isset(self::$syncedMatches[$matchId])) {
			return;
		}
		self::$syncedMatches[$matchId] = true;

		if (!self::tableExists($db, 'spiel_berechnung')) {
			return;
		}

		$events = self::loadGoalEvents($db, $matchId);
		if (!count($events)) {
			return;
		}

		$goalsByPlayer = array();
		$assistsByPlayer = array();
		foreach ($events as $event) {
			$roles = (isset($event['roles']) && is_array($event['roles'])) ? $event['roles'] : array();
			$flags = (isset($event['flags']) && is_array($event['flags'])) ? $event['flags'] : array();

			$scorerId = self::extractRolePlayerId($roles, array('scorer', 'shooter', 'actor'));
			if ($scorerId < 1) {
				$scorerId = max(0, (int) ($event['actor_player_id'] ?? 0));
			}
			if ($scorerId > 0) {
				if (!isset($goalsByPlayer[$scorerId])) {
					$goalsByPlayer[$scorerId] = 0;
				}
				$goalsByPlayer[$scorerId]++;
			}

			$assistId = self::extractRolePlayerId($roles, array('assist', 'creator'));
			if ($assistId < 1) {
				$assistId = max(0, (int) ($event['target_player_id'] ?? 0));
			}
			if ($assistId > 0 && $assistId !== $scorerId
					&& (!array_key_exists('assists_goal', $flags) || !empty($flags['assists_goal']))) {
				if (!isset($assistsByPlayer[$assistId])) {
					$assistsByPlayer[$assistId] = 0;
				}
				$assistsByPlayer[$assistId]++;
			}
		}

		self::updateAllMatchPlayerStats($db, $matchId, $goalsByPlayer, $assistsByPlayer);
	}

	public static function syncCompletedMatchesForPlayer(DbConnection $db, $playerId, $currentSeasonOnly = false) {
		$playerId = (int) $playerId;
		if ($playerId < 1 || !self::tableExists($db, 'spiel_berechnung')) {
			return;
		}
		$seasonFilter = '';
		if ($currentSeasonOnly) {
			$seasonFilter = " AND M.saison_id IN (SELECT id FROM saison WHERE beendet = '0') ";
		}
		$sql = "SELECT DISTINCT M.id AS match_id
			FROM spiel_berechnung S
			INNER JOIN spiel M ON M.id = S.spiel_id
			WHERE S.spieler_id = " . $playerId . "
				AND M.berechnet = '1'
				" . $seasonFilter . "
			ORDER BY M.id DESC
			LIMIT 250";
		$result = @$db->connection->query($sql);
		if (!$result) {
			return;
		}
		while ($row = $result->fetch_assoc()) {
			self::syncMatch($db, (int) ($row['match_id'] ?? 0));
		}
		$result->free();
	}

	private static function loadGoalEvents(DbConnection $db, $matchId) {
		$matchId = (int) $matchId;
		$ledgerPath = dirname(__FILE__) . '/StandardMatchEventLedgerService.class.php';
		if (!class_exists('StandardMatchEventLedgerService', false) && is_file($ledgerPath)) {
			require_once $ledgerPath;
		}
		if (class_exists('StandardMatchEventLedgerService', false)) {
			try {
				$loaded = StandardMatchEventLedgerService::loadEvents($db, $matchId, 10000);
				if (is_array($loaded) && count($loaded)) {
					$events = array();
					foreach ($loaded as $event) {
						$type = (string) ($event['event_type'] ?? '');
						$outcome = (string) ($event['outcome'] ?? '');
						if ($type === 'goal' || $outcome === 'goal') {
							$events[] = $event;
						}
					}
					return $events;
				}
			} catch (Throwable $ignored) {
			}
		}
		return self::loadGoalEventsFromMatchReport($db, $matchId);
	}

	private static function loadGoalEventsFromMatchReport(DbConnection $db, $matchId) {
		$matchId = (int) $matchId;
		if (!self::tableExists($db, 'matchreport') || !self::tableExists($db, 'spiel_text')) {
			return array();
		}
		$matchRow = null;
		$mr = $db->querySelect('home_verein, gast_verein', 'spiel', 'id = %d', array($matchId), 1);
		if ($mr) {
			$matchRow = $mr->fetch_array();
			$mr->free();
		}
		if (!$matchRow) {
			return array();
		}
		$homeId = (int) ($matchRow['home_verein'] ?? 0);
		$guestId = (int) ($matchRow['gast_verein'] ?? 0);
		$result = $db->querySelect(
			'R.minute, R.playernames, R.active_home, T.aktion AS msgtype, T.nachricht AS message_template',
			'matchreport AS R INNER JOIN spiel_text AS T ON R.message_id = T.id',
			'R.match_id = %d ORDER BY R.minute ASC, R.id ASC',
			array($matchId)
		);
		$events = array();
		while ($row = $result->fetch_array()) {
			$type = (string) ($row['msgtype'] ?? '');
			if (!class_exists('MatchTickerViewHelper') || !MatchTickerViewHelper::isGoalEventType($type)) {
				continue;
			}
			$teamId = ((string) ($row['active_home'] ?? '0') === '1') ? $homeId : $guestId;
			$rawNames = (string) ($row['playernames'] ?? '');
			$scorerName = MatchTickerViewHelper::extractScorerPlayerName($type, $rawNames, (string) ($row['message_template'] ?? ''));
			$assistName = MatchTickerViewHelper::extractAssistPlayerName($type, $rawNames);
			$scorerId = self::resolvePlayerIdByName($db, $teamId, $scorerName);
			if ($scorerId < 1) {
				continue;
			}
			$assistId = self::resolvePlayerIdByName($db, $teamId, $assistName);
			$roles = array(
				'scorer' => array('id' => $scorerId, 'name' => $scorerName, 'team_id' => $teamId),
				'shooter' => array('id' => $scorerId, 'name' => $scorerName, 'team_id' => $teamId),
				'actor' => array('id' => $scorerId, 'name' => $scorerName, 'team_id' => $teamId),
			);
			if ($assistId > 0 && $assistId !== $scorerId) {
				$roles['assist'] = array('id' => $assistId, 'name' => $assistName, 'team_id' => $teamId);
				$roles['creator'] = $roles['assist'];
			}
			$events[] = array(
				'event_type' => 'goal',
				'outcome' => 'goal',
				'roles' => $roles,
				'flags' => array('assists_goal' => $assistId > 0 && $assistId !== $scorerId),
			);
		}
		$result->free();
		return $events;
	}

	private static function updateAllMatchPlayerStats(DbConnection $db, $matchId, array $goalsByPlayer, array $assistsByPlayer) {
		$result = $db->querySelect(
			'spieler_id',
			'spiel_berechnung',
			'spiel_id = %d',
			array($matchId)
		);
		if (!$result) {
			return;
		}
		while ($row = $result->fetch_array()) {
			$playerId = (int) ($row['spieler_id'] ?? 0);
			if ($playerId < 1) {
				continue;
			}
			self::updateMatchPlayerStats(
				$db,
				$matchId,
				$playerId,
				isset($goalsByPlayer[$playerId]) ? (int) $goalsByPlayer[$playerId] : 0,
				isset($assistsByPlayer[$playerId]) ? (int) $assistsByPlayer[$playerId] : 0
			);
		}
		$result->free();
	}

	private static function updateMatchPlayerStats(DbConnection $db, $matchId, $playerId, $goals, $assists) {
		$result = $db->querySelect(
			'tore, assists',
			'spiel_berechnung',
			'spiel_id = %d AND spieler_id = %d',
			array($matchId, $playerId),
			1
		);
		$row = $result ? $result->fetch_array() : null;
		if ($result) {
			$result->free();
		}
		if (!$row) {
			return;
		}

		$newGoals = max(0, (int) $goals);
		$newAssists = max(0, (int) $assists);
		if ($newGoals === (int) ($row['tore'] ?? 0) && $newAssists === (int) ($row['assists'] ?? 0)) {
			return;
		}
		$db->queryUpdate(
			array('tore' => (string) $newGoals, 'assists' => (string) $newAssists),
			'spiel_berechnung',
			'spiel_id = %d AND spieler_id = %d',
			array($matchId, $playerId)
		);
	}

	private static function extractRolePlayerId(array $roles, array $keys) {
		foreach ($keys as $key) {
			if (isset($roles[$key]) && is_array($roles[$key]) && isset($roles[$key]['id'])) {
				$id = (int) $roles[$key]['id'];
				if ($id > 0) {
					return $id;
				}
			}
		}
		return 0;
	}

	private static function resolvePlayerIdByName(DbConnection $db, $teamId, $playerName) {
		$teamId = (int) $teamId;
		$playerName = trim((string) $playerName);
		if ($teamId < 1 || $playerName === '') {
			return 0;
		}
		$result = $db->querySelect(
			'id',
			'spieler',
			'verein_id = %d AND status = \'1\' AND (kunstname = \'%s\' OR CONCAT(vorname,\' \',nachname) = \'%s\' OR nachname = \'%s\')',
			array($teamId, $playerName, $playerName, $playerName),
			1
		);
		$row = $result ? $result->fetch_array() : null;
		if ($result) {
			$result->free();
		}
		return $row ? (int) ($row['id'] ?? 0) : 0;
	}

	private static function tableExists(DbConnection $db, $tableName) {
		$tableName = preg_replace('/[^A-Za-z0-9_]/', '', (string) $tableName);
		if ($tableName === '') {
			return false;
		}
		$result = @$db->connection->query("SHOW TABLES LIKE '" . $db->connection->real_escape_string($tableName) . "'");
		$exists = $result && (int) $result->num_rows > 0;
		if ($result) {
			$result->free();
		}
		return $exists;
	}
}

?>
