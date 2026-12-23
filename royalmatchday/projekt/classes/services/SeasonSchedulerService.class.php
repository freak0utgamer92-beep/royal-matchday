<?php
/**
 * Central helpers for season scheduler orchestration.
 */
class SeasonSchedulerService {
	private static function setTimeOfDay($timestamp, $hour, $minute) {
		$timestamp = (int) $timestamp;
		$hour = max(0, min(23, (int) $hour));
		$minute = max(0, min(59, (int) $minute));
		return RmdCompetitionTimes::shift(max(1,$timestamp),0,sprintf('%02d:%02d',$hour,$minute));
	}

	public static function parseHmOrDefault($value, $defaultHm) {
		if (is_array($value)) {
			$scalar = null;
			foreach ($value as $entry) {
				if (!is_array($entry)) {
					$scalar = $entry;
					break;
				}
			}
			$value = $scalar === null ? $defaultHm : $scalar;
		}
		$v = trim((string) $value);
		if (!preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $v, $m)) {
			$v = (string) $defaultHm;
			if (!preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $v, $m)) {
				return array(20, 0);
			}
		}
		return array((int) $m[1], (int) $m[2]);
	}

	public static function recommendedMinimumRestDays($matchdayIntervalDays) {
		return max(1, min(14, (int) $matchdayIntervalDays - 1));
	}

	public static function leagueMatchdayCount($teamCount, $rounds = 2) {
		$teamCount = max(2, (int) $teamCount);
		$rounds = max(1, min(10, (int) $rounds));
		// Bei ungerader Teamzahl hat jede Runde einen zusätzlichen Spieltag,
		// an dem jeweils ein Verein spielfrei ist.
		$matchdaysPerRound = ($teamCount % 2 === 0) ? ($teamCount - 1) : $teamCount;
		return $matchdaysPerRound * $rounds;
	}

	/**
	 * Verteilt Pokal und internationale Termine über den verfügbaren
	 * Liga-Zeitraum. Referenz bei 24 Teams, Hin-/Rückrunde und Liga-Abstand 3:
	 * Liga 3, Pokal 33, International 8 Tage.
	 */
	public static function recommendedCadenceForLeague(
		$teamCount,
		$rounds = 2,
		$matchdayIntervalDays = 3,
		$cupRoundCount = 5,
		$internationalPreFinalSlots = 16
	) {
		$teamCount = max(2, (int) $teamCount);
		$rounds = max(1, min(10, (int) $rounds));
		$matchdayIntervalDays = max(1, min(50, (int) $matchdayIntervalDays));
		$cupRoundCount = max(2, (int) $cupRoundCount);
		$internationalPreFinalSlots = max(2, (int) $internationalPreFinalSlots);
		$leagueMatchdays = self::leagueMatchdayCount($teamCount, $rounds);
		$leagueSpanDays = max(0, ($leagueMatchdays - 1) * $matchdayIntervalDays);

		// Vier Abstände zwischen fünf Pokalrunden. Der erste Pokaltermin liegt
		// kurz nach Saisonstart, das Finale nach dem letzten Ligaspieltag.
		$cupUsableSpan = max(1, $leagueSpanDays - $matchdayIntervalDays);
		$cupGap = (int) floor($cupUsableSpan / max(1, $cupRoundCount - 1));
		$cupGap = max($matchdayIntervalDays * 2, min(90, $cupGap));

		// 8 Ligaphasen-Spieltage plus 8 K.-o.-Termine vor den Finals. Das letzte
		// Halbfinal-Rückspiel soll noch vor dem Ligaende liegen.
		$internationalUsableSpan = max(1, $leagueSpanDays - (2 * $matchdayIntervalDays));
		$internationalGap = (int) floor($internationalUsableSpan / max(1, $internationalPreFinalSlots - 1));
		$internationalGap = max($matchdayIntervalDays + 1, min(30, $internationalGap));

		return array(
			'team_count' => $teamCount,
			'rounds' => $rounds,
			'league_matchdays' => $leagueMatchdays,
			'league_span_days' => $leagueSpanDays,
			'league_interval_days' => $matchdayIntervalDays,
			'cup_round_gap_days' => $cupGap,
			'international_interval_days' => $internationalGap,
			'final_gap_days' => max(3, $matchdayIntervalDays),
		);
	}

	public static function recommendedCupRoundGapDays($matchdayIntervalDays) {
		$recommended = self::recommendedCadenceForLeague(24, 2, $matchdayIntervalDays);
		return (int) $recommended['cup_round_gap_days'];
	}

	public static function recommendedInternationalIntervalDays($matchdayIntervalDays) {
		$recommended = self::recommendedCadenceForLeague(24, 2, $matchdayIntervalDays);
		return (int) $recommended['international_interval_days'];
	}

	/**
	 * Creates the shared competition slots around the league cadence.
	 */
	public static function buildCompetitionCadence(
		$leagueStartTs,
		$matchdayIntervalDays,
		array $cupHm,
		array $internationalHm,
		array $finalHm,
		$cupRoundGapDays = 0,
		$internationalIntervalDays = 0
	) {
		$leagueStartTs = max(1, (int) $leagueStartTs);
		$matchdayIntervalDays = max(1, (int) $matchdayIntervalDays);
		$cupStart = self::setTimeOfDay(
			RmdCompetitionTimes::shift($leagueStartTs,$matchdayIntervalDays),
			(int) ($cupHm[0] ?? 20),
			(int) ($cupHm[1] ?? 0)
		);
		$internationalStart = self::setTimeOfDay(
			RmdCompetitionTimes::shift($leagueStartTs,2*$matchdayIntervalDays),
			(int) ($internationalHm[0] ?? 21),
			(int) ($internationalHm[1] ?? 0)
		);
		$superCup = self::setTimeOfDay(
			RmdCompetitionTimes::shift($leagueStartTs,-3),
			(int) ($finalHm[0] ?? 20),
			(int) ($finalHm[1] ?? 45)
		);

		$cupRoundGapDays = (int) $cupRoundGapDays > 0
			? max(1, min(90, (int) $cupRoundGapDays))
			: self::recommendedCupRoundGapDays($matchdayIntervalDays);
		$internationalIntervalDays = (int) $internationalIntervalDays > 0
			? max(1, min(30, (int) $internationalIntervalDays))
			: self::recommendedInternationalIntervalDays($matchdayIntervalDays);

		return array(
			'minimum_rest_days' => self::recommendedMinimumRestDays($matchdayIntervalDays),
			'cup_round_gap_days' => $cupRoundGapDays,
			'international_interval_days' => $internationalIntervalDays,
			'cup_start_ts' => $cupStart,
			'international_start_ts' => $internationalStart,
			'supercup_start_ts' => $superCup,
		);
	}

	/** Move complete international slots away from league-match calendar days. */
	public static function conferenceLeagueEnabled(?DbConnection $db = null): bool {
		return (int)getConfig('intcomp_ecl_enabled',0) === 1 || ($db !== null && class_exists('DatabaseMigrationService')
			&& DatabaseMigrationService::isMigrationApplied($db,'202612100005'));
	}

	public static function conferenceLeagueName(): string {
		return (string)getConfig('intcomp_ecl_name','Conference League');
	}

	// An inactive competition must not keep the season waiting for dormant fixtures.
	public static function activeCupFixtureFilter(DbConnection $db,string $alias=''): string {
		if (self::conferenceLeagueEnabled($db)) return '';
		$name=$db->connection->real_escape_string(self::conferenceLeagueName());
		return " AND NOT ({$alias}spieltyp='Pokalspiel' AND COALESCE({$alias}pokalname,'')='$name')";
	}

	public static function shiftInternationalMatchesForLeagueBusyDays(DbConnection $db, $seasonId) {
        if (RmdSeasonCalendar::forSeason($db,(int)$seasonId)) return;
		$seasonId = (int) $seasonId;
		if ($seasonId < 1) return array('shifted_matches' => 0, 'shifted_slots' => 0);
		$res = $db->querySelect('name', 'saison', 'id = %d', $seasonId, 1);
		$row = $res ? $res->fetch_array() : null;
		if ($res) $res->free();
		$seasonName = trim((string) ($row['name'] ?? ''));
		if ($seasonName === '') return array('shifted_matches' => 0, 'shifted_slots' => 0);
		$seasonIds = array();
		$res = $db->querySelect('id', 'saison', "name = '%s'", $seasonName, 1000);
		while ($row = $res->fetch_array()) {
			$id = (int) ($row['id'] ?? 0);
			if ($id > 0) $seasonIds[] = $id;
		}
		$res->free();
		$seasonIds = array_values(array_unique($seasonIds));
		if (!count($seasonIds)) return array('shifted_matches' => 0, 'shifted_slots' => 0);
		$idList = implode(',', $seasonIds);
		$names = array(
			(string) getConfig('intcomp_cl_name', 'Champions League'),
			(string) getConfig('intcomp_el_name', 'Europa League'),

			(string) getConfig('intcomp_supercup_name', 'Super Cup')
		);
		if (self::conferenceLeagueEnabled($db)) $names[] = self::conferenceLeagueName();
		$escapedNames = array();
		foreach ($names as $name) {
			$name = trim($name);
			if ($name !== '') $escapedNames[] = "'" . $db->connection->real_escape_string($name) . "'";
		}
		if (!count($escapedNames)) return array('shifted_matches' => 0, 'shifted_slots' => 0);
		$sql = "SELECT DISTINCT datum FROM spiel WHERE saison_id IN (" . $idList . ")"
			. " AND spieltyp='Pokalspiel' AND pokalname IN (" . implode(',', $escapedNames) . ")"
			. " AND datum > 0 AND COALESCE(minutes,0)=0 AND (berechnet IS NULL OR berechnet <> '1') ORDER BY datum ASC";
		$result = @$db->connection->query($sql);
		$slots = array();
		if ($result) {
			while ($row = $result->fetch_assoc()) $slots[] = (int) ($row['datum'] ?? 0);
			$result->free();
		}
		$shiftedMatches = 0;
		$shiftedSlots = 0;
		foreach ($slots as $oldTs) {
			$newTs = $oldTs;
			$guard = 0;
			do {
				$dayStart=RmdCompetitionTimes::day($newTs)->setTime(0,0)->getTimestamp();
				$dayEnd=RmdCompetitionTimes::shift($dayStart,1,'00:00');
				$res = $db->querySelect('id', 'spiel', "saison_id IN (" . $idList . ") AND spieltyp='Ligaspiel' AND datum >= %d AND datum < %d", array($dayStart, $dayEnd), 1);
				$busy = $res ? (bool) $res->fetch_array() : false;
				if ($res) $res->free();
				if (!$busy) {
					$res = $db->querySelect(
						'id',
						'spiel',
						"saison_id IN (" . $idList . ") AND spieltyp='Pokalspiel' AND pokalname NOT IN (" . implode(',', $escapedNames) . ") AND datum >= %d AND datum < %d",
						array($dayStart, $dayEnd),
						1
					);
					$busy = $res ? (bool) $res->fetch_array() : false;
					if ($res) $res->free();
				}
				if (!$busy) break;
				$newTs=RmdCompetitionTimes::shift($newTs,1);
				$guard++;
			} while ($guard < 31);
			if ($newTs === $oldTs || $guard>=31) continue;
			$updateSql = "UPDATE spiel SET datum=" . (int) $newTs
				. " WHERE saison_id IN (" . $idList . ") AND spieltyp='Pokalspiel'"
				. " AND pokalname IN (" . implode(',', $escapedNames) . ") AND datum=" . (int) $oldTs
				. " AND COALESCE(minutes,0)=0 AND (berechnet IS NULL OR berechnet <> '1')";
			if (@$db->connection->query($updateSql)) {
				$shiftedMatches += (int) $db->connection->affected_rows;
				$shiftedSlots++;
			}
		}
		return array('shifted_matches' => $shiftedMatches, 'shifted_slots' => $shiftedSlots);
	}

	/**
	 * Places finals strictly after league end, using the scheduler cadence between events.
	 */
	public static function alignFinalSequence(
		DbConnection $db,
		$leagueEndTs,
		$seasonId,
		$nationalCupName,
		$finalHour,
		$finalMinute,
		$eventGapDays = 1,
		array $competitionTimes = array()
	) {
		$leagueEndTs = (int) $leagueEndTs;
		$seasonId = (int) $seasonId;
		if ($leagueEndTs < 1 || $seasonId < 1) return;
        if (RmdSeasonCalendar::forSeason($db,$seasonId)) return;
		// All league seasons of one master season share the same finals. Always
		// use the globally last league match, independent of loop order.
		$res = $db->querySelect('name', 'saison', 'id = %d', $seasonId, 1);
		$row = $res ? $res->fetch_array() : null;
		if ($res) $res->free();
		$seasonName = trim((string) ($row['name'] ?? ''));
		if ($seasonName !== '') {
			$ids = array();
			$res = $db->querySelect('id', 'saison', "name = '%s'", $seasonName, 1000);
			while ($row = $res->fetch_array()) { $id = (int) ($row['id'] ?? 0); if ($id > 0) $ids[] = $id; }
			$res->free();
			if (count($ids)) {
				$res = $db->querySelect('MAX(datum) AS mx', 'spiel', 'saison_id IN (' . implode(',', $ids) . ") AND spieltyp = 'Ligaspiel'", array(), 1);
				$row = $res ? $res->fetch_array() : null;
				if ($res) $res->free();
				$leagueEndTs = max($leagueEndTs, (int) ($row['mx'] ?? 0));
			}
		}

		$base = self::setTimeOfDay($leagueEndTs, $finalHour, $finalMinute);
		$eventGap = max(1, (int) $eventGapDays);

		// National cup final
		if (strlen(trim((string) $nationalCupName)) && !RmdCompetitionTimes::ready($db)) {
			$finalCupTs = RmdCompetitionTimes::shift($base,$eventGap);
			@$db->connection->query(
				"UPDATE `spiel` SET `datum` = " . (int) $finalCupTs
				. " WHERE `spieltyp` = 'Pokalspiel' AND `pokalname` = '" . $db->connection->real_escape_string((string) $nationalCupName) . "'"
				. " AND `saison_id` = " . (int) $seasonId
				. " AND `pokalrunde` = 'Finale' AND `berechnet`='0' AND COALESCE(`minutes`,0)=0"
			);
		}

		$elName = (string) getConfig('intcomp_el_name', 'Europa League');
		$clName = (string) getConfig('intcomp_cl_name', 'Champions League');
		$eclName = self::conferenceLeagueName();
		$eclEnabled = self::conferenceLeagueEnabled($db);
		if (RmdCompetitionTimes::ready($db)) return;
		$eclOffset = $eclEnabled ? 2 : 0;
		$elOffset = $eclEnabled ? 3 : 2;
		$clOffset = $eclEnabled ? 4 : 3;
		$finalEclTs = self::setTimeOfDay(RmdCompetitionTimes::shift($leagueEndTs,$eclOffset*$eventGap), (int) ($competitionTimes['ecl'][0] ?? $finalHour), (int) ($competitionTimes['ecl'][1] ?? $finalMinute));
		$finalElTs = self::setTimeOfDay(RmdCompetitionTimes::shift($leagueEndTs,$elOffset*$eventGap), (int) ($competitionTimes['el'][0] ?? $finalHour), (int) ($competitionTimes['el'][1] ?? $finalMinute));
		$finalClTs = self::setTimeOfDay(RmdCompetitionTimes::shift($leagueEndTs,$clOffset*$eventGap), (int) ($competitionTimes['cl'][0] ?? $finalHour), (int) ($competitionTimes['cl'][1] ?? $finalMinute));

		if ($eclEnabled) {
			@$db->connection->query(
				"UPDATE `spiel` SET `datum` = " . (int) $finalEclTs
				. " WHERE `spieltyp` = 'Pokalspiel' AND `saison_id` = " . (int) $seasonId
				. " AND `pokalname` = '" . $db->connection->real_escape_string($eclName) . "'"
				. " AND `pokalrunde` = 'Finale' AND `berechnet`='0' AND COALESCE(`minutes`,0)=0"
			);
		}

		@$db->connection->query(
			"UPDATE `spiel` SET `datum` = " . (int) $finalElTs
			. " WHERE `spieltyp` = 'Pokalspiel' AND `saison_id` = " . (int) $seasonId
			. " AND `pokalname` = '" . $db->connection->real_escape_string($elName) . "'"
			. " AND `pokalrunde` = 'Finale' AND `berechnet`='0' AND COALESCE(`minutes`,0)=0"
		);
		@$db->connection->query(
			"UPDATE `spiel` SET `datum` = " . (int) $finalClTs
			. " WHERE `spieltyp` = 'Pokalspiel' AND `saison_id` = " . (int) $seasonId
			. " AND `pokalname` = '" . $db->connection->real_escape_string($clName) . "'"
			. " AND `pokalrunde` = 'Finale' AND `berechnet`='0' AND COALESCE(`minutes`,0)=0"
		);
		if (class_exists('CompetitionPlanningService') && CompetitionPlanningService::isInstalled($db)) {
			CompetitionPlanningService::syncRegistry($db);
		}
	}

	/** Sends managed clubs a persistent league schedule mail after generation. */
	public static function emitLeagueScheduleInboxMessages(DbConnection $db, $seasonId, $leagueId) {
		$seasonId = (int) $seasonId; $leagueId = (int) $leagueId;
		if ($seasonId < 1 || $leagueId < 1 || !class_exists('MessagesDataService') || !getConfig('messages_enabled')) return;
		$lr = $db->querySelect('L.name AS league_name,S.name AS season_name', 'liga L INNER JOIN saison S ON S.liga_id=L.id', 'L.id=%d AND S.id=%d', array($leagueId,$seasonId), 1);
		$league = $lr ? $lr->fetch_array() : null; if ($lr) $lr->free();
		if (!$league) return;
		$teams = $db->querySelect('id,name,COALESCE(user_id_actual,user_id) AS uid', 'verein', "liga_id=%d AND status='1' AND COALESCE(user_id_actual,user_id) > 0", $leagueId);
		while ($team = $teams->fetch_array()) {
			$teamId = (int) $team['id']; $fixtures = array();
			$mr = $db->querySelect(
				'M.spieltag,M.datum,M.home_verein,M.gast_verein,H.name AS home_name,G.name AS guest_name',
				'spiel M INNER JOIN verein H ON H.id=M.home_verein INNER JOIN verein G ON G.id=M.gast_verein',
				"M.saison_id=%d AND M.liga_id=%d AND M.spieltyp='Ligaspiel' AND (M.home_verein=%d OR M.gast_verein=%d) ORDER BY M.spieltag ASC,M.datum ASC",
				array($seasonId,$leagueId,$teamId,$teamId), 5
			);
			while ($m = $mr->fetch_array()) {
				$home = ((int) $m['home_verein'] === $teamId);
				$fixtures[] = array('round'=>(int) $m['spieltag'],'date'=>date('d.m.Y',(int) $m['datum']),'time'=>date('H:i',(int) $m['datum']),'venue'=>$home?'home':'away','opponent'=>(string) ($home?$m['guest_name']:$m['home_name']));
			}
			$mr->free();
			if (!count($fixtures)) continue;
			MessagesDataService::createManagerInboxMessage($db, (int) $team['uid'], $teamId, 'Ligaleitung', 'Spielplan ' . (string) $league['season_name'], 'Der Ligaspielplan wurde veröffentlicht. Hier sehen Sie die ersten fünf Begegnungen Ihres Vereins.', array(
				'category'=>'league','priority'=>'important','action_required'=>false,'fixtures_title'=>'Die nächsten Ligaspiele','fixtures'=>$fixtures,
				'context'=>array('title'=>'Liga','name'=>(string) $league['league_name'],'subtitle'=>(string) $league['season_name'],'meta'=>'Betrifft ' . (string) $team['name']),
				'actions'=>array(array('label'=>'Vollständigen Spielplan öffnen','page'=>'alltimetable','primary'=>true))
			));
		}
		$teams->free();
	}
}
