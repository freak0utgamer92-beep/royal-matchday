<?php

/**
 * Schedules match events for a shared, server-side live presentation.
 * The match engine remains authoritative; this service only controls when
 * already simulated events become visible.
 */
class LiveMatchPresentationService {
	private static $_schemaAvailable = null;

	/** Never extrapolate through a gap in a streamed event schedule. */
	public static function boundedVisibleMinute($engineMinute, $lastVisibleMinute, $storedMinute, $projectedMinute, $hasNext, $finished) {
		$candidate = $finished ? $engineMinute : ($hasNext ? $projectedMinute : $lastVisibleMinute);
		return min(max(0, (int) $engineMinute), max(0, (int) $storedMinute, (int) $candidate));
	}

	public static function boundedEventTimestamp($startedAt, $minute, $cursorAt, $hold, $secondsPerMinute, $pauseOffset, $budget) {
		return (int) floor(min($startedAt + $budget, max($startedAt + $minute * $secondsPerMinute + $pauseOffset, $cursorAt + $hold)));
	}

	private static function durationBudget() {
		return self::setting('live_match_max_duration_minutes', 25, 5, 120) * 60;
	}

	private static function effectiveSecondsPerMinute() {
		// A fixed horizon keeps the clock mapping stable when extra time becomes
		// necessary. The configured speed is an upper bound, not a longer deadline.
		$pauseBudget = self::setting('live_match_halftime_pause_seconds', 60, 0, 300)
			+ self::setting('live_match_extra_time_pause_seconds', 25, 0, 180);
		return min(self::setting('live_match_seconds_per_minute', 20, 2, 60),
			max(1, (self::durationBudget() - $pauseBudget - 60) / 140));
	}

	public static function isEnabled() {
		return (int) getConfig('live_match_output_enabled', 1) === 1;
	}

	public static function schemaAvailable(DbConnection $db) {
		if (self::$_schemaAvailable !== null) {
			return self::$_schemaAvailable;
		}
		$required = array(
			array('spiel', 'live_presentation_started_at'),
			array('spiel', 'live_presentation_finished'),
			array('spiel', 'first_half_stoppage_minutes'),
			array('spiel', 'regular_time_end_minute'),
			array('spiel', 'extra_time_end_minute'),
			array('spiel', 'extra_first_half_stoppage_minutes'),
			array('spiel', 'decision_type'),
			array('matchreport', 'live_visible_at'),
		);
		foreach ($required as $item) {
			$table = $db->connection->real_escape_string($item[0]);
			$column = $db->connection->real_escape_string($item[1]);
			$result = @$db->connection->query("SHOW COLUMNS FROM `" . $table . "` LIKE '" . $column . "'");
			$exists = $result && $result->num_rows > 0;
			if ($result) {
				$result->free();
			}
			if (!$exists) {
				self::$_schemaAvailable = false;
				return false;
			}
		}
		self::$_schemaAvailable = true;
		return true;
	}

	public static function resetSchemaCache() {
		self::$_schemaAvailable = null;
	}

	public static function processOpenMatches(WebSoccer $websoccer, DbConnection $db, $limit = 100) {
		if (!self::isEnabled() || !self::schemaAvailable($db)) {
			return 0;
		}
		$now = (int) $websoccer->getNowAsTimestamp();
		$limit = max(1, min(500, (int) $limit));
		$sql = "SELECT `id` FROM `spiel` WHERE `datum` <= " . $now
			. " AND (`berechnet` != '1' OR `live_presentation_finished` != 1)"
			. " ORDER BY `datum` ASC,`id` ASC LIMIT " . $limit;
		$result = $db->connection->query($sql);
		if (!$result) {
			throw new RuntimeException('Live-Match-Queue konnte offene Spiele nicht laden: ' . $db->connection->error);
		}
		$count = 0;
		while ($row = $result->fetch_assoc()) {
			self::scheduleMatch($db, (int) $row['id'], $now);
			$count++;
		}
		$result->free();
		return $count;
	}

	public static function scheduleMatch(DbConnection $db, $matchId, $now = null) {
		if (!self::isEnabled() || !self::schemaAvailable($db) || (int) $matchId < 1) {
			return;
		}
		$now = $now === null ? time() : (int) $now;
		$matchId = (int) $matchId;
		$result = $db->connection->query(
			"SELECT `id`,`datum`,`minutes`,`berechnet`,`first_half_stoppage_minutes`,`regular_time_end_minute`,`extra_first_half_stoppage_minutes`,"
			. "`live_presentation_started_at`,`live_presentation_finished`,`live_presented_minute` "
			. "FROM `spiel` WHERE `id`=" . $matchId . " LIMIT 1"
		);
		$match = $result ? $result->fetch_assoc() : null;
		if ($result) $result->free();
		if (!$match) return;

		$startedAt = (int) $match['live_presentation_started_at'];
		$kickoffAt = (int) $match['datum'];
		$needsTimelineRepair = $startedAt < 1
			|| ($kickoffAt > 0 && $startedAt > $kickoffAt + 60);
		if ($needsTimelineRepair) {
			// Die Präsentation gehört auf die reale Anstoßzeit, nicht auf den
			// Zeitpunkt, an dem ein Job oder Browser die Partie erstmals entdeckt.
			// Andernfalls startet ein verspätet entdecktes Spiel bei 0' neu, obwohl
			// Simulation und Startseite längst in der zweiten Halbzeit sind.
			$startedAt = $kickoffAt > 0 ? min($now, $kickoffAt) : $now;
			$db->queryUpdate(array(
				'live_presentation_started_at' => (string) $startedAt,
				'live_presentation_finished' => '0',
			), 'spiel', 'id = %d', $matchId);
			if ((int) $match['minutes'] > 0) {
				$db->connection->query(
					"UPDATE `matchreport` SET `live_visible_at`=0,`live_presented_at`=0 WHERE `match_id`=" . $matchId
				);
			}
		}

		$cursorAt = $startedAt;
		$cursorType = '';
		$cursorMinute = 0;
		$structuredColumns = StandardMatchEventService::storageColumnsAvailable($db) ? ',R.`event_context`' : '';
		$lastResult = $db->connection->query(
			"SELECT R.`live_visible_at`,R.`minute`,T.`aktion`" . $structuredColumns . " FROM `matchreport` R "
			. "INNER JOIN `spiel_text` T ON T.`id`=R.`message_id` "
			. "WHERE R.`match_id`=" . $matchId . " AND R.`live_visible_at`>0 "
			. "ORDER BY R.`live_visible_at` DESC,R.`id` DESC LIMIT 1"
		);
		if ($lastResult && ($last = $lastResult->fetch_assoc())) {
			$cursorAt = max($cursorAt, (int) $last['live_visible_at']);
			$cursorMinute = (int) $last['minute'];
			$cursorType = self::presentationType($last);
		}
		if ($lastResult) $lastResult->free();

		$pending = $db->connection->query(
			"SELECT R.`id`,R.`minute`,T.`aktion`" . $structuredColumns . " FROM `matchreport` R "
			. "INNER JOIN `spiel_text` T ON T.`id`=R.`message_id` "
			. "WHERE R.`match_id`=" . $matchId . " AND R.`live_visible_at`=0 "
			. "ORDER BY R.`minute` ASC,R.`id` ASC"
		);
		if (!$pending) {
			throw new RuntimeException('Live-Match-Ereignisse konnten nicht geladen werden: ' . $db->connection->error);
		}
		// The duration ceiling also applies to existing installations configured
		// at 20 seconds/minute; otherwise 90 minutes already need 30 real minutes.
		$secondsPerMinute = self::effectiveSecondsPerMinute();
		$halfPause = self::setting('live_match_halftime_pause_seconds', 60, 0, 300);
		$extraPause = self::setting('live_match_extra_time_pause_seconds', 25, 0, 180);
		$firstHalfEnd = 45 + max(0, (int) ($match['first_half_stoppage_minutes'] ?? 0));
		$regularEnd = max(90 + max(0, (int) ($match['first_half_stoppage_minutes'] ?? 0)),
			(int) ($match['regular_time_end_minute'] ?? 0));
		$extraFirstEnd = $regularEnd + 15 + max(0, (int) ($match['extra_first_half_stoppage_minutes'] ?? 0));
		while ($event = $pending->fetch_assoc()) {
			$minute = max(0, (int) $event['minute']);
			$target = $startedAt + ($minute * $secondsPerMinute);
			// Pausen verschieben die gesamte folgende Halbzeit auf der absoluten
			// Server-Zeitachse. So bleibt nach der Pause wieder der normale Abstand
			// pro Spielminute erhalten, statt die Minuten 47-56 im Schnelllauf
			// nachzuholen.
			if ($minute > $firstHalfEnd) $target += $halfPause;
			if ($minute > $extraFirstEnd) $target += $extraPause;
			// Even routine messages need enough time to be read. This is a floor,
			// so goal, VAR and substitution durations remain longer where configured.
			$hold = max(self::setting('live_match_event_gap_seconds', 4, 2, 30), self::holdSeconds($cursorType));
			$visibleAt = self::boundedEventTimestamp($startedAt, $minute, $cursorAt, $hold,
				$secondsPerMinute, $target - $startedAt - $minute * $secondsPerMinute, self::durationBudget());
			// Vergangene Soll-Zeitpunkte bleiben vergangen. Sie künstlich wieder
			// hinter "jetzt" einzureihen erzeugt bei einem verspäteten Job einen
			// minutenlangen Rückstand und verrät Tore über den bereits neueren Score.
			$db->queryUpdate(array(
				'live_visible_at' => (string) $visibleAt,
				'live_presented_at' => (string) $visibleAt,
			), 'matchreport', 'id = %d', (int) $event['id']);
			$cursorAt = $visibleAt;
			$cursorMinute = $minute;
			$cursorType = self::presentationType($event);
		}
		$pending->free();
		self::refreshStoredState($db, $matchId, $now);
	}

	public static function displayState(DbConnection $db, $matchId, $now = null) {
		$state = array('minute' => 0, 'minute_label' => '0', 'home_goals' => 0, 'guest_goals' => 0, 'finished' => false);
		if (!self::isEnabled() || !self::schemaAvailable($db) || (int) $matchId < 1) return $state;
		$now = $now === null ? time() : (int) $now;
		$matchId = (int) $matchId;
		$result = $db->connection->query(
			"SELECT `datum`,`minutes`,`berechnet`,`home_tore`,`gast_tore`,`first_half_stoppage_minutes`,"
			. "`regular_time_end_minute`,`extra_time_end_minute`,`extra_first_half_stoppage_minutes`,`decision_type`,"
			. "`live_presentation_started_at`,`live_presentation_finished`,`live_presented_minute` "
			. "FROM `spiel` WHERE `id`=" . $matchId . " LIMIT 1"
		);
		$match = $result ? $result->fetch_assoc() : null;
		if ($result) $result->free();
		if (!$match || (int)$match['datum']>$now) return $state;
		if ((int) $match['live_presentation_finished'] === 1) {
			return array(
				'minute' => (int) $match['minutes'],
				'minute_label' => self::minuteLabel((int) $match['minutes'], $match),
				'home_goals' => (int) $match['home_tore'],
				'guest_goals' => (int) $match['gast_tore'],
				'finished' => (int) $match['berechnet'] === 1,
			);
		}
		// A dense ticker must never keep a precomputed match on the dashboard
		// after its real presentation window. Routine rows can otherwise queue
		// behind one another after 90' and block the final flag indefinitely.
		// The schedule can be longer than the theoretical clock: a goal, VAR or
		// tactical scene intentionally keeps the ticker visible for a few seconds.
		// Never lock live coaching before that last scheduled scene was shown.
		$presentationEndAt = self::presentationEndTimestamp($db, $matchId, $match);
		if ((int) $match['berechnet'] === 1 && $presentationEndAt > 0 && $now >= $presentationEndAt) {
			$db->queryUpdate(array(
				'live_presentation_finished' => '1',
				'live_presented_minute' => (string) (int) $match['minutes'],
				'live_presented_home_goals' => (string) (int) $match['home_tore'],
				'live_presented_guest_goals' => (string) (int) $match['gast_tore'],
			), 'spiel', 'id = %d', $matchId);
			return array(
				'minute' => (int) $match['minutes'],
				'minute_label' => self::minuteLabel((int) $match['minutes'], $match),
				'home_goals' => (int) $match['home_tore'],
				'guest_goals' => (int) $match['gast_tore'],
				'finished' => true,
			);
		}

		$hasStructuredEvents = class_exists('StandardMatchEventService')
			&& StandardMatchEventService::storageColumnsAvailable($db);
		$eventColumns = $hasStructuredEvents ? ",R.`event_type`,R.`event_context`" : "";
		$rows = $db->connection->query(
			"SELECT R.`minute`,R.`active_home`,R.`goals`,R.`live_visible_at`,T.`aktion`" . $eventColumns . " FROM `matchreport` R "
			. "INNER JOIN `spiel_text` T ON T.`id`=R.`message_id` "
			. "WHERE R.`match_id`=" . $matchId . " AND R.`live_visible_at`>0 AND R.`live_visible_at`<=" . $now
			. " ORDER BY R.`minute` ASC,R.`id` ASC",
			MYSQLI_USE_RESULT
		);
		$lastVisibleAt = (int) $match['live_presentation_started_at'];
		$lastVisibleMinute = 0;
		while ($rows && ($row = $rows->fetch_assoc())) {
			$state['minute'] = max($state['minute'], (int) $row['minute']);
			$lastVisibleMinute = max($lastVisibleMinute, (int) $row['minute']);
			$lastVisibleAt = max($lastVisibleAt, (int) $row['live_visible_at']);
			if (self::isRealGoalRow($row, $hasStructuredEvents)) {
				// Laufende Spielstände werden ausschließlich aus den sichtbaren,
				// kanonischen Torereignissen aufgebaut. Das historische goals-Feld
				// kann den Stand vor dem Ereignis enthalten (Standards/Elfmeter) und
				// darf die Kopfzeile deshalb weder überspringen noch zurücksetzen.
				if (self::goalBelongsToHome($row, $hasStructuredEvents)) {
					$state['home_goals']++;
				} else {
					$state['guest_goals']++;
				}
			}
		}
		if ($rows) $rows->free();

		$nextResult = $db->connection->query(
			"SELECT `minute`,`live_visible_at` FROM `matchreport` WHERE `match_id`=" . $matchId
			. " AND `live_visible_at`>" . $now . " ORDER BY `live_visible_at` ASC,`id` ASC LIMIT 1"
		);
		$next = $nextResult ? $nextResult->fetch_assoc() : null;
		if ($nextResult) $nextResult->free();
		if ((int) getConfig('live_match_dynamic_clock', 1) === 1) {
			if ($next && (int) $next['minute'] > $state['minute']) {
				$span = max(1, (int) $next['live_visible_at'] - $lastVisibleAt);
				$ratio = min(1, max(0, ($now - $lastVisibleAt) / $span));
				$state['minute'] += (int) floor(((int) $next['minute'] - $state['minute']) * $ratio);
			} elseif (!$next) {
				$elapsed = max(0, $now - $lastVisibleAt);
				$state['minute'] += (int) floor($elapsed / self::effectiveSecondsPerMinute());
			}
		}
		$firstHalfEnd = 45 + max(0, (int) ($match['first_half_stoppage_minutes'] ?? 0));
		if ($lastVisibleMinute <= $firstHalfEnd && $state['minute'] > $firstHalfEnd
				&& $next && (int) $next['minute'] > $firstHalfEnd
				&& $now < (int) $next['live_visible_at']) {
			$state['minute'] = $firstHalfEnd;
		}
		$state['minute'] = min((int) $match['minutes'], max(0, (int) $state['minute']));
		$unscheduledResult = $db->connection->query(
			"SELECT COUNT(*) AS c FROM `matchreport` WHERE `match_id`=" . $matchId . " AND `live_visible_at`=0"
		);
		$unscheduled = 0;
		if ($unscheduledResult && ($countRow = $unscheduledResult->fetch_assoc())) {
			$unscheduled = (int) $countRow['c'];
		}
		if ($unscheduledResult) $unscheduledResult->free();
		$state['finished'] = (int) $match['berechnet'] === 1 && !$next && $unscheduled === 0;
		$state['minute'] = self::boundedVisibleMinute((int) $match['minutes'], $lastVisibleMinute,
			(int) ($match['live_presented_minute'] ?? 0), $state['minute'], (bool) $next, $state['finished']);
		if ($state['finished']) {
			$state['minute'] = (int) $match['minutes'];
			$state['home_goals'] = (int) $match['home_tore'];
			$state['guest_goals'] = (int) $match['gast_tore'];
		}
		$state['minute_label'] = self::minuteLabel((int) $state['minute'], $match);
		return $state;
	}

	/**
	 * Converts the engine's continuous minute into a football clock label.
	 * First-half stoppage is part of the raw engine minute and must therefore
	 * be removed again from regular second-half display minutes.
	 */
	public static function minuteLabel($minute, array $match) {
		$minute = max(0, (int) $minute);
		$firstAdded = max(0, (int) ($match['first_half_stoppage_minutes']
			?? $match['match_first_half_stoppage_minutes'] ?? 0));
		$firstEnd = 45 + $firstAdded;
		if ($minute > 45 && $minute <= $firstEnd) {
			return '45+' . ($minute - 45);
		}

		$regularBaseEnd = 90 + $firstAdded;
		$regularEnd = max($regularBaseEnd, (int) ($match['regular_time_end_minute']
			?? $match['match_regular_time_end_minute'] ?? 0));
		if ($minute > $regularBaseEnd && $minute <= $regularEnd) {
			return '90+' . ($minute - $regularBaseEnd);
		}
		if ($minute > $firstEnd && $minute <= $regularBaseEnd) {
			return (string) ($minute - $firstAdded);
		}

		$decisionType = strtolower(trim((string) ($match['decision_type']
			?? $match['match_decision_type'] ?? '')));
		if (($decisionType === 'extra_time' || $decisionType === 'penalties') && $minute > $regularEnd) {
			return (string) (90 + ($minute - $regularEnd));
		}
		return (string) $minute;
	}

	public static function applyToMatchRecord(DbConnection $db, array $match) {
		$matchId = (int) ($match['match_id'] ?? 0);
		if ($matchId < 1 || !self::isEnabled() || !self::schemaAvailable($db)) return $match;
		$state = self::displayState($db, $matchId);
		$match['match_engine_minutes'] = (int) ($match['match_minutes'] ?? 0);
		$match['match_engine_simulated'] = (int) ($match['match_simulated'] ?? 0);
		$match['match_engine_goals_home'] = (int) ($match['match_goals_home'] ?? 0);
		$match['match_engine_goals_guest'] = (int) ($match['match_goals_guest'] ?? 0);
		$match['match_minutes'] = $state['minute'];
		$match['match_minute_label'] = $state['minute_label'];
		$match['match_goals_home'] = $state['home_goals'];
		$match['match_goals_guest'] = $state['guest_goals'];
		$match['match_simulated'] = $state['finished'] ? 1 : 0;
		$match['match_live_presentation'] = 1;
		return $match;
	}

	public static function presentationType(array $row) {
		$event = json_decode((string)($row['event_context']??''),true);
		$v = $event['ticker_v2']??null;
		if (!$v) return (string)($row['aktion']??'');
		$type=$v['event_type'];$outcome=$v['event_subtype'];
		$flags=$v['scene_context']['flags']??array();
		if($type==='penalty' && !empty($flags['penalty_shootout']))return $outcome==='goal'?'Elfmeterschiessen_Treffer':'Elfmeterschiessen_Verschossen';
		if($type==='goal_line_review' || in_array($flags['goal_line_decision']??'',array('goal','no_goal'),true))return 'Torlinientechnik';
		if(in_array($flags['var_decision']??'',array('confirmed','overturned'),true))return 'VAR';
		if($type==='match_boundary')return array('half_time'=>'Halbzeit','full_time'=>'Schlusspfiff','kickoff'=>'Anpfiff','second_half'=>'Wiederanpfiff','stoppage_time'=>'Nachspielzeit')[$outcome]??'Spielinformation';
		return array('goal'=>'Tor','var_review'=>'VAR','penalty'=>'Elfmeter','yellow_card'=>'Karte_gelb','red_card'=>'Karte_rot','second_yellow_card'=>'Karte_gelb_rot','injury'=>'Verletzung','substitution'=>'Auswechslung')[$type]??$type;
	}

	private static function isRealGoalType($type) {
		$type = trim((string) $type);
		if ($type === '' || stripos($type, 'Torwart') === 0
				|| stripos($type, 'kein_Tor') !== false || stripos($type, 'kein Tor') !== false) {
			return false;
		}
		return class_exists('MatchTickerViewHelper')
			&& MatchTickerViewHelper::isGoalEventType($type);
	}

	private static function isRealGoalRow(array $row, $hasStructuredEvents) {
		if ($hasStructuredEvents) {
			$eventType = strtolower(trim((string) ($row['event_type'] ?? '')));
			if ($eventType !== '') {
				if ($eventType === 'goal') return true;
				if ($eventType === 'free_kick' || $eventType === 'penalty') {
					$context = json_decode((string) ($row['event_context'] ?? ''), true);
					if(!empty($context['flags']['penalty_shootout']))return false;
					return is_array($context) && strtolower((string) ($context['outcome'] ?? '')) === 'goal';
				}
				return false;
			}
		}
		return self::isRealGoalType((string) ($row['aktion'] ?? ''));
	}

	private static function goalBelongsToHome(array $row, $hasStructuredEvents) {
		if ($hasStructuredEvents) {
			$context = json_decode((string) ($row['event_context'] ?? ''), true);
			$eventTeam = is_array($context) ? strtolower(trim((string) ($context['event_team'] ?? ''))) : '';
			if ($eventTeam === 'home') return true;
			if ($eventTeam === 'away' || $eventTeam === 'guest') return false;
		}
		return (int) ($row['active_home'] ?? 0) === 1;
	}

	private static function refreshStoredState(DbConnection $db, $matchId, $now) {
		$state = self::displayState($db, $matchId, $now);
		$db->queryUpdate(array(
			'live_presented_minute' => (string) $state['minute'],
			'live_presented_home_goals' => (string) $state['home_goals'],
			'live_presented_guest_goals' => (string) $state['guest_goals'],
			'live_presentation_finished' => $state['finished'] ? '1' : '0',
		), 'spiel', 'id = %d', (int) $matchId);
	}

	/** Absolute end of the live presentation, including the half-time pause. */
	private static function presentationEndTimestamp(DbConnection $db, $matchId, array $match) {
		$startedAt = (int) ($match['live_presentation_started_at'] ?? 0);
		if ($startedAt < 1) return 0;
		$secondsPerMinute = self::effectiveSecondsPerMinute();
		$firstHalfEnd = 45 + max(0, (int) ($match['first_half_stoppage_minutes'] ?? 0));
		$regularEnd = max(90 + max(0, (int) ($match['first_half_stoppage_minutes'] ?? 0)),
			(int) ($match['regular_time_end_minute'] ?? 0));
		$finalMinute = max($regularEnd, (int) ($match['minutes'] ?? 0));
		$extraEnd = (int) ($match['extra_time_end_minute'] ?? 0);
		if ($extraEnd > $regularEnd) $finalMinute = max($finalMinute, $extraEnd);
		$end = $startedAt + ($finalMinute * $secondsPerMinute);
		if ($finalMinute > $firstHalfEnd) $end += self::setting('live_match_halftime_pause_seconds', 60, 0, 300);
		$extraFirstEnd = $regularEnd + 15 + max(0, (int) ($match['extra_first_half_stoppage_minutes'] ?? 0));
		if ($finalMinute > $extraFirstEnd) $end += self::setting('live_match_extra_time_pause_seconds', 25, 0, 180);
		// scheduleMatch() serialises visible events, so its last timestamp is the
		// authoritative end of the presentation. The old clock-only calculation
		// could mark a match as finished around 50'–60' while later rows still ran.
		$lastVisibleAt = 0;
		$pendingRows = 0;
		$result = $db->connection->query(
			"SELECT MAX(`live_visible_at`) AS `last_visible_at`,"
			. " SUM(CASE WHEN `live_visible_at`=0 THEN 1 ELSE 0 END) AS `pending_rows`"
			. " FROM `matchreport` WHERE `match_id`=" . (int) $matchId
		);
		if ($result && ($row = $result->fetch_assoc())) {
			$lastVisibleAt = (int) ($row['last_visible_at'] ?? 0);
			$pendingRows = (int) ($row['pending_rows'] ?? 0);
		}
		if ($result) $result->free();
		if ($pendingRows > 0) {
			// Rows not scheduled yet are handled by the normal completion path below.
			return PHP_INT_MAX;
		}
		return min($startedAt + self::durationBudget(), max($end, $lastVisibleAt) + 15);
	}

	private static function holdSeconds($type) {
		$type = (string) $type;
		$gap = self::setting('live_match_event_gap_seconds', 4, 2, 30);
		if (stripos($type, 'VAR') !== false) return self::setting('live_match_var_duration_seconds', 12, 2, 60);
		if (stripos($type, 'Torlinientechnik') !== false) return self::setting('live_match_glt_duration_seconds', 7, 2, 30);
		if (strpos($type, 'Elfmeterschiessen_') === 0) return self::setting('live_match_shootout_gap_seconds', 11, 3, 45);
		if (class_exists('MatchTickerViewHelper') && MatchTickerViewHelper::isGoalEventType($type)) {
			return self::setting('live_match_goal_popup_seconds', 9, 3, 30);
		}
		if (strpos($type, 'Formation_Geaendert') === 0) return self::setting('live_match_formation_popup_seconds', 7, 2, 30);
		if ($type === 'Auswechslung') return self::setting('live_match_substitution_popup_seconds', 6, 2, 30);
		if (strpos($type, 'Karte_') === 0) return self::setting('live_match_cards_popup_seconds', 5, 2, 30);
		if (strpos($type, 'Verletzung') === 0 || strpos($type, 'Torwart_Verletzung') === 0) {
			return self::setting('live_match_injury_popup_seconds', 8, 2, 40);
		}
		if ($type === 'Taktikaenderung') return self::setting('live_match_tactic_popup_seconds', 7, 2, 30);
		if (strpos($type, 'Nachspielzeit_') === 0) return self::setting('live_match_stoppage_popup_seconds', 5, 2, 30);
		return $gap;
	}

	private static function setting($key, $default, $min, $max) {
		return max((int) $min, min((int) $max, (int) getConfig($key, $default)));
	}
}
