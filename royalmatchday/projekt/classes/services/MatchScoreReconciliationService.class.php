<?php

/**
 * Gleicht Spielstände in spiel mit dem Liveticker (matchreport) ab und baut Ligastatistiken neu auf.
 */
class MatchScoreReconciliationService {

	/**
	 * @return array{home:int,guest:int}|null
	 */
	public static function countGoalsFromMatchReport(DbConnection $db, $matchId) {
		$matchId = (int) $matchId;
		if ($matchId < 1) {
			return null;
		}

		$home = 0;
		$guest = 0;
		$hadGoal = false;

		$hasStructuredEvents = class_exists('StandardMatchEventService')
			&& StandardMatchEventService::storageColumnsAvailable($db);
		$columns = 'R.minute, R.active_home, T.aktion, R.goals';
		if ($hasStructuredEvents) {
			$columns .= ', R.event_type, R.event_context';
		}
		$r = $db->querySelect(
			$columns,
			'matchreport AS R INNER JOIN spiel_text AS T ON T.id = R.message_id',
			'R.match_id = %d AND R.minute < 121 ORDER BY R.minute ASC, R.id ASC',
			$matchId
		);
		while ($row = $r->fetch_array()) {
			if (!self::isGoalReportRow($row, $hasStructuredEvents)) {
				continue;
			}
			$hadGoal = true;
			if (self::goalBelongsToHome($row, $hasStructuredEvents)) {
				$home++;
			} else {
				$guest++;
			}
		}
		$r->free();

		if (!$hadGoal) {
			return null;
		}

		return array(
			'home' => $home,
			'guest' => $guest,
		);
	}

	/**
	 * Schreibt die chronologisch berechneten Zwischenstände in die Tor-Zeilen zurück.
	 * Alte Ticker können falsche R.goals-Werte enthalten (z. B. 93' zeigt 0:1 statt 2:2).
	 */
	public static function normalizeGoalReportScores(DbConnection $db, $matchId) {
		$matchId = (int) $matchId;
		if ($matchId < 1) {
			return 0;
		}

		$home = 0;
		$guest = 0;
		$updates = array();

		$hasStructuredEvents = class_exists('StandardMatchEventService')
			&& StandardMatchEventService::storageColumnsAvailable($db);
		$columns = 'R.id, R.active_home, T.aktion, R.goals';
		if ($hasStructuredEvents) {
			$columns .= ', R.event_type, R.event_context';
		}
		$r = $db->querySelect(
			$columns,
			'matchreport AS R INNER JOIN spiel_text AS T ON T.id = R.message_id',
			'R.match_id = %d AND R.minute < 121 ORDER BY R.minute ASC, R.id ASC',
			$matchId
		);
		while ($row = $r->fetch_array()) {
			if (!self::isGoalReportRow($row, $hasStructuredEvents)) {
				continue;
			}
			if (self::goalBelongsToHome($row, $hasStructuredEvents)) {
				$home++;
			} else {
				$guest++;
			}
			$score = $home . ':' . $guest;
			if ((string) ($row['goals'] ?? '') !== $score) {
				$updates[(int) ($row['id'] ?? 0)] = $score;
			}
		}
		$r->free();

		$fixed = 0;
		foreach ($updates as $reportId => $score) {
			if ($reportId < 1) {
				continue;
			}
			$db->queryUpdate(array('goals' => $score), 'matchreport', 'id = %d', $reportId);
			$fixed++;
		}
		return $fixed;
	}

	/**
	 * Der Liveticker ist eine Ausgabe der Simulation und niemals die Quelle des
	 * offiziellen Ergebnisses. Die Methode bleibt für ältere Aufrufer als No-op.
	 */
	public static function applyReportScoresToSimulationMatch(DbConnection $db, SimulationMatch $match) {
		return false;
	}

	/**
	 * Korrigiert ein abgeschlossenes Spiel in der DB und optional die Saison-Tabelle.
	 *
	 * @return bool true wenn home_tore/gast_tore geändert wurden
	 */
	public static function reconcileFinishedMatch(DbConnection $db, $matchId, $rebuildSeasonStats = true) {
		$matchId = (int) $matchId;
		if ($matchId < 1) {
			return false;
		}

		$res = $db->querySelect(
			'home_verein, gast_verein, home_tore, gast_tore, berechnet, saison_id, spieltyp',
			'spiel',
			'id = %d',
			$matchId,
			1
		);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		if (!$row || (string) ($row['berechnet'] ?? '0') !== '1') {
			return false;
		}

		$playerStats = self::countGoalsFromPlayerStats($db, $matchId,
			(int) ($row['home_verein'] ?? 0), (int) ($row['gast_verein'] ?? 0));
		if ($playerStats === null) {
			return false;
		}
		// Eigentore stehen absichtlich nicht als eigenes Tor in spiel_berechnung.
		// Für den Abgleich müssen sie deshalb aus dem strukturierten Ereignis zur
		// angreifenden Mannschaft addiert werden.
		$ownGoals = self::countOwnGoalsFromMatchReport($db, $matchId);
		$playerStats['home'] += (int) $ownGoals['home'];
		$playerStats['guest'] += (int) $ownGoals['guest'];

		$dbHome = (int) ($row['home_tore'] ?? 0);
		$dbGuest = (int) ($row['gast_tore'] ?? 0);
		$rh = (int) $playerStats['home'];
		$rg = (int) $playerStats['guest'];
		if ($rh === $dbHome && $rg === $dbGuest) {
			return false;
		}

		$db->queryUpdate(
			array('home_tore' => (string) $rh, 'gast_tore' => (string) $rg),
			'spiel',
			'id = %d',
			$matchId
		);

		if ($rebuildSeasonStats
			&& (string) ($row['spieltyp'] ?? '') === 'Ligaspiel'
			&& (int) ($row['saison_id'] ?? 0) > 0) {
			self::rebuildSeasonLeagueStats($db, (int) $row['saison_id']);
		}

		return true;
	}

	/** @return array{home:int,guest:int}|null */
	private static function countGoalsFromPlayerStats(DbConnection $db, $matchId, $homeTeamId, $guestTeamId) {
		if ($matchId < 1 || $homeTeamId < 1 || $guestTeamId < 1) {
			return null;
		}
		$r = $db->querySelect(
			'team_id, COUNT(*) AS rows_count, COALESCE(SUM(tore), 0) AS goals',
			'spiel_berechnung',
			'spiel_id = %d AND team_id IN (%d, %d) GROUP BY team_id',
			array($matchId, $homeTeamId, $guestTeamId)
		);
		$rows = 0;
		$goals = array($homeTeamId => 0, $guestTeamId => 0);
		while ($stat = $r->fetch_array()) {
			$teamId = (int) ($stat['team_id'] ?? 0);
			if (isset($goals[$teamId])) {
				$rows += (int) ($stat['rows_count'] ?? 0);
				$goals[$teamId] = (int) ($stat['goals'] ?? 0);
			}
		}
		$r->free();
		if ($rows < 1) {
			return null;
		}
		return array('home' => $goals[$homeTeamId], 'guest' => $goals[$guestTeamId]);
	}

	/** @return array{home:int,guest:int} */
	private static function countOwnGoalsFromMatchReport(DbConnection $db, $matchId) {
		$out = array('home' => 0, 'guest' => 0);
		$hasStructuredEvents = class_exists('StandardMatchEventService')
			&& StandardMatchEventService::storageColumnsAvailable($db);
		$columns = 'R.active_home, T.aktion';
		if ($hasStructuredEvents) {
			$columns .= ', R.event_type, R.event_context';
		}
		$r = $db->querySelect(
			$columns,
			'matchreport AS R INNER JOIN spiel_text AS T ON T.id = R.message_id',
			"R.match_id = %d AND T.aktion = 'Tor_Eigentor' AND R.minute < 121",
			(int) $matchId
		);
		while ($row = $r->fetch_array()) {
			$out[self::goalBelongsToHome($row, $hasStructuredEvents) ? 'home' : 'guest']++;
		}
		$r->free();
		return $out;
	}

	private static function goalBelongsToHome(array $row, $hasStructuredEvents) {
		if ($hasStructuredEvents) {
			$context = json_decode((string) ($row['event_context'] ?? ''), true);
			$eventTeam = is_array($context) ? strtolower(trim((string) ($context['event_team'] ?? ''))) : '';
			if ($eventTeam === 'home' || $eventTeam === 'away') {
				return $eventTeam === 'home';
			}
		}
		return (string) ($row['active_home'] ?? '0') === '1';
	}

	/**
	 * Gleicht alle berechneten Ligaspiele einer Saison ab (Tabellenansicht).
	 */
	public static function reconcileSeasonLeagueMatches(DbConnection $db, $seasonId, $leagueId = 0) {
		$seasonId = (int) $seasonId;
		$leagueId = (int) $leagueId;
		if ($seasonId < 1) {
			return 0;
		}
		if (!self::shouldRunSeasonReconcile($seasonId, $leagueId)) {
			return 0;
		}

		$cond = "saison_id = %d AND spieltyp = 'Ligaspiel' AND berechnet = '1' ORDER BY datum ASC, id ASC";
		$params = array($seasonId);
		if ($leagueId > 0) {
			$cond = "saison_id = %d AND liga_id = %d AND spieltyp = 'Ligaspiel' AND berechnet = '1' ORDER BY datum ASC, id ASC";
			$params = array($seasonId, $leagueId);
		}

		$fixed = 0;
		$r = $db->querySelect('id', 'spiel', $cond, $params);
		while ($row = $r->fetch_array()) {
			if (self::reconcileFinishedMatch($db, (int) ($row['id'] ?? 0), false)) {
				$fixed++;
			}
		}
		$r->free();

		if ($fixed > 0) {
			self::rebuildSeasonLeagueStats($db, $seasonId);
		}

		self::markSeasonReconciled($seasonId, $leagueId);

		return $fixed;
	}

	private static function shouldRunSeasonReconcile($seasonId, $leagueId) {
		if (!defined('BASE_FOLDER')) {
			return true;
		}
		$cacheDir = BASE_FOLDER . '/cache';
		if (!is_dir($cacheDir)) {
			@mkdir($cacheDir, 0775, true);
		}
		$path = $cacheDir . '/match-score-reconcile-' . (int) $seasonId . '-' . (int) $leagueId . '.ts';
		if (!is_file($path)) {
			return true;
		}
		$last = (int) @file_get_contents($path);
		return ($last < 1 || (time() - $last) >= 300);
	}

	private static function markSeasonReconciled($seasonId, $leagueId) {
		if (!defined('BASE_FOLDER')) {
			return;
		}
		$cacheDir = BASE_FOLDER . '/cache';
		if (!is_dir($cacheDir)) {
			@mkdir($cacheDir, 0775, true);
		}
		$path = $cacheDir . '/match-score-reconcile-' . (int) $seasonId . '-' . (int) $leagueId . '.ts';
		@file_put_contents($path, (string) time());
	}

	/**
	 * Gleicht alle Ligaspiele eines Spieltags ab (z. B. für „Live – Spiele“).
	 */
	public static function reconcileMatchdayLeagueMatches(DbConnection $db, $seasonId, $matchday, $leagueId = 0) {
		$seasonId = (int) $seasonId;
		$matchday = (int) $matchday;
		$leagueId = (int) $leagueId;
		if ($seasonId < 1 || $matchday < 1) {
			return 0;
		}

		$cond = "saison_id = %d AND spieltag = %d AND spieltyp = 'Ligaspiel' AND berechnet = '1'";
		$params = array($seasonId, $matchday);
		if ($leagueId > 0) {
			$cond .= ' AND liga_id = %d';
			$params[] = $leagueId;
		}

		$fixed = 0;
		$seasonRebuild = false;
		$r = $db->querySelect('id', 'spiel', $cond, $params);
		while ($row = $r->fetch_array()) {
			if (self::reconcileFinishedMatch($db, (int) ($row['id'] ?? 0), false)) {
				$fixed++;
				$seasonRebuild = true;
			}
		}
		$r->free();

		if ($seasonRebuild) {
			self::rebuildSeasonLeagueStats($db, $seasonId);
		}

		return $fixed;
	}

	/**
	 * Prüft die zuletzt beendeten Ligaspiele (Cron-Hintergrund).
	 */
	public static function reconcileRecentFinishedLeagueMatches(DbConnection $db, $limit = 20) {
		$limit = max(1, min(100, (int) $limit));
		$fixed = 0;
		$seasonIds = array();

		$r = $db->querySelect(
			'id, saison_id',
			'spiel',
			"spieltyp = 'Ligaspiel' AND berechnet = '1' ORDER BY datum DESC, id DESC",
			$limit
		);
		while ($row = $r->fetch_array()) {
			$mid = (int) ($row['id'] ?? 0);
			$sid = (int) ($row['saison_id'] ?? 0);
			if ($mid < 1) {
				continue;
			}
			if (self::reconcileFinishedMatch($db, $mid, false)) {
				$fixed++;
				if ($sid > 0) {
					$seasonIds[$sid] = true;
				}
			}
		}
		$r->free();

		foreach (array_keys($seasonIds) as $seasonId) {
			self::rebuildSeasonLeagueStats($db, (int) $seasonId);
		}

		return $fixed;
	}

	/**
	 * Setzt sa_* aller Vereine einer Liga aus berechneten Ligaspielen der Saison neu.
	 */
	public static function rebuildSeasonLeagueStats(DbConnection $db, $seasonId) {
		$seasonId = (int) $seasonId;
		if ($seasonId < 1) {
			return;
		}

		$sr = $db->querySelect('liga_id', 'saison', 'id = %d', $seasonId, 1);
		$season = $sr ? $sr->fetch_array() : null;
		if ($sr) {
			$sr->free();
		}
		if (!$season) {
			return;
		}
		$ligaId = (int) ($season['liga_id'] ?? 0);
		if ($ligaId < 1) {
			return;
		}

		$db->queryUpdate(
			array(
				'sa_spiele' => '0',
				'sa_siege' => '0',
				'sa_niederlagen' => '0',
				'sa_unentschieden' => '0',
				'sa_tore' => '0',
				'sa_gegentore' => '0',
				'sa_punkte' => '0',
			),
			'verein',
			"liga_id = %d AND nationalteam = '0'",
			$ligaId
		);

		$r = $db->querySelect(
			'home_verein, gast_verein, home_tore, gast_tore',
			'spiel',
			"saison_id = %d AND spieltyp = 'Ligaspiel' AND berechnet = '1' ORDER BY datum ASC, id ASC",
			$seasonId
		);
		while ($m = $r->fetch_array()) {
			self::applyMatchRowToTeamSeasonStats($db, $m, true);
			self::applyMatchRowToTeamSeasonStats($db, $m, false);
		}
		$r->free();
	}

	private static function applyMatchRowToTeamSeasonStats(DbConnection $db, array $matchRow, $isHome) {
		$teamId = $isHome ? (int) ($matchRow['home_verein'] ?? 0) : (int) ($matchRow['gast_verein'] ?? 0);
		if ($teamId < 1) {
			return;
		}
		$hg = (int) ($matchRow['home_tore'] ?? 0);
		$gg = (int) ($matchRow['gast_tore'] ?? 0);
		$gf = $isHome ? $hg : $gg;
		$ga = $isHome ? $gg : $hg;

		$res = $db->querySelect(
			'sa_spiele, sa_siege, sa_niederlagen, sa_unentschieden, sa_tore, sa_gegentore, sa_punkte',
			'verein',
			'id = %d',
			$teamId,
			1
		);
		$t = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		if (!$t) {
			return;
		}

		$cols = array(
			'sa_spiele' => (string) (((int) ($t['sa_spiele'] ?? 0)) + 1),
			'sa_tore' => (string) (((int) ($t['sa_tore'] ?? 0)) + $gf),
			'sa_gegentore' => (string) (((int) ($t['sa_gegentore'] ?? 0)) + $ga),
		);

		if ($hg > $gg) {
			if ($isHome) {
				$cols['sa_siege'] = (string) (((int) ($t['sa_siege'] ?? 0)) + 1);
				$cols['sa_punkte'] = (string) (((int) ($t['sa_punkte'] ?? 0)) + 3);
			} else {
				$cols['sa_niederlagen'] = (string) (((int) ($t['sa_niederlagen'] ?? 0)) + 1);
			}
		} elseif ($hg < $gg) {
			if ($isHome) {
				$cols['sa_niederlagen'] = (string) (((int) ($t['sa_niederlagen'] ?? 0)) + 1);
			} else {
				$cols['sa_siege'] = (string) (((int) ($t['sa_siege'] ?? 0)) + 1);
				$cols['sa_punkte'] = (string) (((int) ($t['sa_punkte'] ?? 0)) + 3);
			}
		} else {
			$cols['sa_unentschieden'] = (string) (((int) ($t['sa_unentschieden'] ?? 0)) + 1);
			$cols['sa_punkte'] = (string) (((int) ($t['sa_punkte'] ?? 0)) + 1);
		}

		$db->queryUpdate($cols, 'verein', 'id = %d', $teamId);
	}

	private static function isGoalReportType($type) {
		$type = trim((string) $type);
		if ($type === '') {
			return false;
		}
		if (class_exists('MatchTickerViewHelper')) {
			if (MatchTickerViewHelper::isGoalEventType($type)) {
				return true;
			}
			return MatchTickerViewHelper::isGoalEventTypeRelaxed($type);
		}
		return (bool) preg_match('/^Tor(?:_|$)/', $type);
	}

	private static function isGoalReportRow(array $row, $hasStructuredEvents) {
		if ($hasStructuredEvents) {
			$eventType = strtolower(trim((string) ($row['event_type'] ?? '')));
			if ($eventType !== '') {
				if ($eventType === 'goal') {
					return true;
				}
				if ($eventType === 'free_kick' || $eventType === 'penalty') {
					$context = json_decode((string) ($row['event_context'] ?? ''), true);
					return is_array($context) && strtolower((string) ($context['outcome'] ?? '')) === 'goal';
				}
				return false;
			}
		}
		return self::isGoalReportType((string) ($row['aktion'] ?? ''));
	}
}
