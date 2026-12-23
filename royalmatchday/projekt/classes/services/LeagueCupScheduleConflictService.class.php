<?php
/**
 * Verschiebt komplette Ligaspieltage, wenn ein zentraler Pokal-/International-Slot
 * oder der konfigurierte Mindestabstand zu einem Pflichtspiel kollidiert.
 *
 * Für laufende Saisons ausführbar (reine Datum-Updates an `spiel`). Keine automatische Ausführung;
 * Admin-Seite „Liga/Pokal-Termine“ triggert den Lauf.
 */
class LeagueCupScheduleConflictService {

	/**
	 * @param DbConnection $db
	 * @param int $seasonId
	 * @param int $ligaId
	 * @return array{shifted:int,scanned:int,minimum_rest_days:int,matchdays_shifted:int,matchday_interval_days:int}
	 */
	public static function shiftLeagueMatchesForCupBusyDays(DbConnection $db, $seasonId, $ligaId, $matchdayIntervalDays = 0) {
		$seasonId = (int) $seasonId;
		$ligaId = (int) $ligaId;
		if ($seasonId < 1 || $ligaId < 1) {
			return array('shifted' => 0, 'scanned' => 0, 'minimum_rest_days' => 0, 'matchdays_shifted' => 0, 'matchday_interval_days' => 0);
		}

		$minimumRestDays = class_exists('CompetitionConfigurationService')
			? CompetitionConfigurationService::getMinimumRestDaysForLeague($db, $ligaId)
			: max(0, (int) getConfig('competition_minimum_rest_days', 2));
		$cupBusy = self::_buildCupBusyMap($db, $seasonId);
		$competitionSlots = self::_buildCompetitionSlotMap($db, $seasonId, $ligaId);

		$res = $db->querySelect(
			'id, spieltag, home_verein, gast_verein, datum',
			'spiel',
			"saison_id = %d AND liga_id = %d AND spieltyp = 'Ligaspiel' AND (berechnet IS NULL OR berechnet <> '1') AND datum > 0",
			array($seasonId, $ligaId),
			10000
		);
		$rows = array();
		while ($r = $res->fetch_array()) {
			$rows[] = $r;
		}
		$res->free();

		$scanned = count($rows);
		if (!$scanned) {
			return array('shifted' => 0, 'scanned' => 0, 'minimum_rest_days' => $minimumRestDays, 'matchdays_shifted' => 0, 'matchday_interval_days' => 0);
		}

		$groups = array();
		foreach ($rows as $row) {
			$matchday = (int) ($row['spieltag'] ?? 0);
			$key = $matchday > 0 ? $matchday : ('time-' . (int) ($row['datum'] ?? 0));
			if (!isset($groups[$key])) {
				$groups[$key] = array('matchday' => $matchday, 'rows' => array(), 'first_ts' => 0);
			}
			$groups[$key]['rows'][] = $row;
			$ts = (int) ($row['datum'] ?? 0);
			if ($groups[$key]['first_ts'] < 1 || ($ts > 0 && $ts < $groups[$key]['first_ts'])) {
				$groups[$key]['first_ts'] = $ts;
			}
		}
		$groups = array_values($groups);
		usort($groups, function($a, $b) {
			$ma = (int) ($a['matchday'] ?? 0);
			$mb = (int) ($b['matchday'] ?? 0);
			if ($ma > 0 && $mb > 0 && $ma !== $mb) {
				return $ma - $mb;
			}
			return (int) ($a['first_ts'] ?? 0) - (int) ($b['first_ts'] ?? 0);
		});

		$requestedIntervalDays = (int) $matchdayIntervalDays;
		$matchdayIntervalDays = max(1, $requestedIntervalDays);
		if ($requestedIntervalDays < 1) {
			$matchdayIntervalDays = self::_inferMatchdayIntervalDays($groups);
		}
		$intervalSeconds = $matchdayIntervalDays * 86400;
		$shifted = 0;
		$matchdaysShifted = 0;
		$previousGroupTs = 0;
		foreach ($groups as $group) {
			$baseTs = $previousGroupTs > 0
				? $previousGroupTs + $intervalSeconds
				: (int) ($group['first_ts'] ?? 0);
			if ($baseTs < 1) {
				continue;
			}
			$ts = $baseTs;
			$guard = 0;
			while ($guard < 120 && self::_groupBlocked((array) $group['rows'], $cupBusy, $competitionSlots, $ts, $minimumRestDays)) {
				$ts += $intervalSeconds;
				$guard++;
			}
			$groupChanged = false;
			foreach ((array) $group['rows'] as $row) {
				$mid = (int) ($row['id'] ?? 0);
				$oldTs = (int) ($row['datum'] ?? 0);
				if ($mid > 0 && $oldTs !== $ts) {
					$db->queryUpdate(array('datum' => (string) $ts), 'spiel', 'id = %d', $mid);
					$shifted++;
					$groupChanged = true;
				}
			}
			if ($groupChanged) {
				$matchdaysShifted++;
			}
			$previousGroupTs = $ts;
		}

		return array(
			'shifted' => $shifted,
			'scanned' => $scanned,
			'minimum_rest_days' => $minimumRestDays,
			'matchdays_shifted' => $matchdaysShifted,
			'matchday_interval_days' => $matchdayIntervalDays,
		);
	}

	private static function _inferMatchdayIntervalDays(array $groups) {
		$starts = array();
		foreach ($groups as $group) {
			$matchday = (int) ($group['matchday'] ?? 0);
			$ts = (int) ($group['first_ts'] ?? 0);
			if ($matchday > 0 && $ts > 0) {
				$starts[$matchday] = $ts;
			}
		}
		ksort($starts);
		$counts = array();
		$previous = 0;
		foreach ($starts as $ts) {
			if ($previous > 0) {
				$days = (int) round(($ts - $previous) / 86400);
				if ($days > 0 && $days <= 30) {
					$counts[$days] = isset($counts[$days]) ? $counts[$days] + 1 : 1;
				}
			}
			$previous = $ts;
		}
		if (!count($counts)) {
			return 3;
		}
		arsort($counts);
		return max(1, (int) key($counts));
	}

	private static function _groupBlocked(array $rows, array $cupBusy, array $competitionSlots, $ts, $minimumRestDays) {
		if (!empty($competitionSlots[date('Y-m-d', (int) $ts)])) {
			return true;
		}
		foreach ($rows as $row) {
			foreach (array('home_verein', 'gast_verein') as $field) {
				$teamId = (int) ($row[$field] ?? 0);
				if (self::_teamTooCloseToCup($cupBusy, $teamId, $ts, $minimumRestDays)) {
					return true;
				}
			}
		}
		return false;
	}

	private static function _buildCompetitionSlotMap(DbConnection $db, $seasonId, $ligaId) {
		$out = array();
		$seasonName = '';
		$seasonRes = $db->querySelect('name', 'saison', 'id = %d', (int) $seasonId, 1);
		$seasonRow = $seasonRes ? $seasonRes->fetch_array() : null;
		if ($seasonRes) {
			$seasonRes->free();
		}
		$seasonName = trim((string) ($seasonRow['name'] ?? ''));
		if ($seasonName === '') {
			return $out;
		}

		$cupName = class_exists('NationalCupService')
			? trim((string) NationalCupService::getCupNameForLeagueSeason($db, (int) $ligaId, $seasonName))
			: '';
		if ($cupName !== '') {
			$result = $db->querySelect(
				'DISTINCT R.firstround_date',
				'cup_round AS R INNER JOIN cup AS C ON C.id = R.cup_id',
				"C.name = '%s' AND R.firstround_date > 0",
				$cupName,
				100
			);
			while ($row = $result->fetch_array()) {
				$ts = (int) ($row['firstround_date'] ?? 0);
				if ($ts > 0) {
					$out[date('Y-m-d', $ts)] = true;
				}
			}
			$result->free();
		}

		$seasonIds = array();
		$allSeasons = $db->querySelect('id', 'saison', "name = '%s'", $seasonName, 1000);
		while ($row = $allSeasons->fetch_array()) {
			$id = (int) ($row['id'] ?? 0);
			if ($id > 0) {
				$seasonIds[] = $id;
			}
		}
		$allSeasons->free();
		$seasonIds = array_values(array_unique($seasonIds));
		if (count($seasonIds)) {
			$result = $db->querySelect(
				'DISTINCT datum',
				'spiel',
				"saison_id IN (" . implode(',', $seasonIds) . ") AND spieltyp = 'Pokalspiel' AND datum > 0",
				array(),
				5000
			);
			while ($row = $result->fetch_array()) {
				$ts = (int) ($row['datum'] ?? 0);
				if ($ts > 0) {
					$out[date('Y-m-d', $ts)] = true;
				}
			}
			$result->free();
		}

		return $out;
	}

	/**
	 * @return array<int,array<int,int>> team id => timestamps
	 */
	private static function _buildCupBusyMap(DbConnection $db, $seasonId) {
		$seasonId = (int) $seasonId;
		$out = array();
		$seasonIds = array($seasonId);
		$seasonRes = $db->querySelect('name', 'saison', 'id = %d', $seasonId, 1);
		$seasonRow = $seasonRes ? $seasonRes->fetch_array() : null;
		if ($seasonRes) {
			$seasonRes->free();
		}
		$seasonName = trim((string) ($seasonRow['name'] ?? ''));
		if ($seasonName !== '') {
			$allSeasons = $db->querySelect('id', 'saison', "name = '%s'", $seasonName, 1000);
			while ($row = $allSeasons->fetch_array()) {
				$id = (int) ($row['id'] ?? 0);
				if ($id > 0) {
					$seasonIds[] = $id;
				}
			}
			$allSeasons->free();
		}
		$seasonIds = array_values(array_unique(array_filter(array_map('intval', $seasonIds))));
		$res = $db->querySelect(
			'home_verein, gast_verein, datum',
			'spiel',
			"saison_id IN (" . implode(',', $seasonIds) . ") AND spieltyp = 'Pokalspiel' AND (berechnet IS NULL OR berechnet <> '1') AND datum > 0",
			array(),
			50000
		);
		while ($r = $res->fetch_array()) {
			$ts = (int) ($r['datum'] ?? 0);
			if ($ts < 1) {
				continue;
			}
			foreach (array('home_verein', 'gast_verein') as $k) {
				$tid = (int) ($r[$k] ?? 0);
				if ($tid > 0) {
					if (!isset($out[$tid])) {
						$out[$tid] = array();
					}
					$out[$tid][] = $ts;
				}
			}
		}
		$res->free();
		return $out;
	}

	private static function _teamTooCloseToCup(array $cupBusy, $teamId, $ts, $minimumRestDays) {
		$teamId = (int) $teamId;
		if ($teamId < 1 || $ts < 1) {
			return false;
		}
		$minimumSeconds = max(0, (int) $minimumRestDays) * 86400;
		foreach ((array) ($cupBusy[$teamId] ?? array()) as $cupTs) {
			$distance = abs((int) $cupTs - (int) $ts);
			if ($minimumSeconds === 0 ? $distance < 86400 : $distance < $minimumSeconds) {
				return true;
			}
		}
		return false;
	}

}
