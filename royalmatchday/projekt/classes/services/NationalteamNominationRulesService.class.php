<?php

/**
 * Rules for national team nominations, especially WM/EM squad locks.
 */
class NationalteamNominationRulesService {

	public static function getCurrentSeasonId(DbConnection $db) {
		$r = $db->querySelect('id', 'saison', "beendet = '0' ORDER BY id DESC", array(), 1);
		$row = $r->fetch_array();
		$r->free();
		return (int) ($row['id'] ?? 0);
	}

	public static function getMaxSquadSizeForTeam(DbConnection $db, $teamId) {
		$teamId = (int) $teamId;
		if ($teamId < 1) return 26;
		$seasonId = self::getCurrentSeasonId($db);
		if ($seasonId < 1) return 26;

		$res = $db->querySelect(
			'COUNT(id) AS c',
			'spiel',
			"saison_id = %d AND pokalname IN ('Weltmeisterschaft','Europameisterschaft') AND (home_verein = %d OR gast_verein = %d)",
			array($seasonId, $teamId, $teamId),
			1
		);
		$row = $res->fetch_array();
		$res->free();
		return 26;
	}

	public static function getRequiredGoalkeepersForTeam(DbConnection $db, $teamId, $isU19 = false) {
		if ($isU19) {
			return 3;
		}
		$teamId = (int) $teamId;
		if ($teamId < 1) return 3;
		$seasonId = self::getCurrentSeasonId($db);
		if ($seasonId < 1) return 3;
		$res = $db->querySelect(
			'COUNT(id) AS c',
			'spiel',
			"saison_id = %d AND pokalname IN ('Weltmeisterschaft','Europameisterschaft') AND (home_verein = %d OR gast_verein = %d)",
			array($seasonId, $teamId, $teamId),
			1
		);
		$row = $res->fetch_array();
		$res->free();
		return 3;
	}

	/**
	 * Returns lock info for WM/EM tournament nominations.
	 * locked = true if the first group matchday has started (based on match timestamp).
	 *
	 * @return array{locked:bool,competition_name:string}
	 */
	public static function getTournamentLockInfoForTeam(DbConnection $db, $teamId) {
		$teamId = (int) $teamId;
		$out = array('locked' => false, 'competition_name' => '');
		if ($teamId < 1) return $out;
		$seasonId = self::getCurrentSeasonId($db);
		if ($seasonId < 1) return $out;

		$res = $db->querySelect(
			'MIN(datum) AS first_ts, pokalname',
			'spiel',
			"saison_id = %d AND pokalname IN ('Weltmeisterschaft','Europameisterschaft') AND pokalrunde LIKE 'Gruppenphase Spieltag %%' AND (home_verein = %d OR gast_verein = %d) GROUP BY pokalname",
			array($seasonId, $teamId, $teamId),
			2
		);
		$now = (int) getNowAsTimestamp();
		while ($row = $res->fetch_array()) {
			$firstTs = (int) ($row['first_ts'] ?? 0);
			$pokalname = (string) ($row['pokalname'] ?? '');
			if ($firstTs > 0 && strlen($pokalname)) {
				$out['competition_name'] = $pokalname;
				if ($now >= $firstTs) {
					$out['locked'] = true;
					break;
				}
			}
		}
		$res->free();
		return $out;
	}
}

?>
