<?php

class NationalteamFriendlyLimitService {

	public static function assertWithinDailyLimit(DbConnection $db, $effectiveClubId, $matchTs) {
		$effectiveClubId = (int) $effectiveClubId;
		$matchTs = (int) $matchTs;
		if ($effectiveClubId < 1 || $matchTs < 1) {
			return;
		}

		$clubRes = $db->querySelect('nationalteam', 'verein', 'id = %d', $effectiveClubId, 1);
		$clubRow = $clubRes->fetch_array();
		$clubRes->free();
		if (!$clubRow || (string) ($clubRow['nationalteam'] ?? '') !== '1') {
			return;
		}
		if (class_exists('NationalTeamTournamentService')) {
			NationalTeamTournamentService::ensureSchema($db);
			$active = $db->querySelect(
				'T.id,T.name',
				'nationalteam_tournament_participant AS P INNER JOIN nationalteam_tournament AS T ON T.id = P.tournament_id',
				"P.team_id = %d AND T.status NOT IN ('cancelled','archived') AND %d BETWEEN T.start_ts AND T.end_ts",
				array($effectiveClubId, $matchTs),
				1
			);
			$tournament = $active->fetch_array();
			$active->free();
			if ($tournament) {
				throw new Exception(getMessage('friendlymatch_err_national_tournament_active', (string) $tournament['name']));
			}
		}

		$limit = (int) getConfig('nationalteam_friendly_daily_limit', 5);
		$limit = max(0, $limit);
		if ($limit < 1) {
			return;
		}

		$dayStart = strtotime(date('Y-m-d 00:00:00', $matchTs));
		$dayEnd = strtotime(date('Y-m-d 23:59:59', $matchTs));
		$res = $db->querySelect(
			'COUNT(id) AS hits',
			'spiel',
			"spieltyp = 'Freundschaft' AND (home_verein = %d OR gast_verein = %d) AND datum >= %d AND datum <= %d",
			array($effectiveClubId, $effectiveClubId, (int) $dayStart, (int) $dayEnd),
			1
		);
		$row = $res->fetch_array();
		$res->free();
		if ((int) ($row['hits'] ?? 0) >= $limit) {
			throw new Exception(getMessage('friendlymatch_err_too_many_friendlies_per_day', $limit));
		}
	}
}

?>

