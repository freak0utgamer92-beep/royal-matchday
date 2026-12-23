<?php

/**
 * Matchcenter-Daten für Jugendspiele (Parität zu MatchCenterDataService).
 */
class YouthMatchCenterDataService {

	public static function buildForMatch(WebSoccer $websoccer, DbConnection $db, I18n $i18n, array $match, $matchId, array $reportmessages) {
		$matchId = (int) $matchId;
		$quickStats = self::buildQuickStats($db, $match, $matchId);
		$highlights = MatchCenterDataService::buildHighlights($reportmessages);
		$momentum = MatchCenterDataService::buildMomentum($reportmessages, 36);
		$timelineMessages = self::enrichTimelineMessages($db, $match, $reportmessages);

		return array(
			'quick_stats' => $quickStats,
			'highlights' => $highlights,
			'momentum' => $momentum,
			'timeline_messages' => $timelineMessages,
			'sidebar_stats' => self::buildSidebarStats($quickStats),
		);
	}

	private static function buildQuickStats(DbConnection $db, array $match, $matchId) {
		$empty = array(
			'possession_home' => 50,
			'possession_guest' => 50,
			'shots_home' => 0,
			'shots_guest' => 0,
			'chances_home' => 0,
			'chances_guest' => 0,
			'xg_home' => '',
			'xg_guest' => '',
			'cards_home' => 0,
			'cards_guest' => 0,
			'corners_home' => 0,
			'corners_guest' => 0,
		);
		if ($matchId < 1) {
			return $empty;
		}
		if (class_exists('SimulationStateHelper')) {
			SimulationStateHelper::ensureMatchAggregateSchema($db);
		}

		$cols = array(
			'SUM(shoots)' => 'shoots',
			'SUM(ballcontacts)' => 'ballcontacts',
			'SUM(goals)' => 'goals',
			'SUM(card_yellow)' => 'yellowCards',
			'SUM(card_red)' => 'redCards',
		);
		$home = self::fetchTeamAgg($db, $cols, $matchId, (int) ($match['match_home_id'] ?? 0));
		$guest = self::fetchTeamAgg($db, $cols, $matchId, (int) ($match['match_guest_id'] ?? 0));

		$ballSum = (int) $home['ballcontacts'] + (int) $guest['ballcontacts'];
		$possHome = $ballSum > 0 ? (int) round(100 * (int) $home['ballcontacts'] / $ballSum) : 50;
		$possGuest = 100 - $possHome;

		$homeCorners = self::countTickerLike($db, $matchId, true, 'Ecke%');
		$guestCorners = self::countTickerLike($db, $matchId, false, 'Ecke%');

		$homeChances = max((int) $home['goals'], (int) $home['shoots']);
		$guestChances = max((int) $guest['goals'], (int) $guest['shoots']);

		$homeCards = (int) $home['yellowCards'] + (int) $home['redCards'];
		$guestCards = (int) $guest['yellowCards'] + (int) $guest['redCards'];

		$xgHome = self::estimateXgLite($home);
		$xgGuest = self::estimateXgLite($guest);

		return array(
			'possession_home' => $possHome,
			'possession_guest' => $possGuest,
			'shots_home' => (int) $home['shoots'],
			'shots_guest' => (int) $guest['shoots'],
			'chances_home' => $homeChances,
			'chances_guest' => $guestChances,
			'xg_home' => $xgHome > 0 ? number_format($xgHome, 2, ',', '') : '',
			'xg_guest' => $xgGuest > 0 ? number_format($xgGuest, 2, ',', '') : '',
			'cards_home' => $homeCards,
			'cards_guest' => $guestCards,
			'corners_home' => $homeCorners,
			'corners_guest' => $guestCorners,
		);
	}

	private static function fetchTeamAgg(DbConnection $db, array $cols, $matchId, $teamId) {
		$row = array(
			'shoots' => 0, 'ballcontacts' => 0, 'goals' => 0, 'yellowCards' => 0, 'redCards' => 0,
		);
		if ($teamId < 1) {
			return $row;
		}
		$res = $db->querySelect($cols, 'youthmatch_player', 'match_id = %d AND team_id = %d', array($matchId, $teamId));
		$fetched = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		if (!$fetched) {
			return $row;
		}
		foreach ($row as $k => $v) {
			$row[$k] = isset($fetched[$k]) ? (int) $fetched[$k] : 0;
		}
		return $row;
	}

	private static function estimateXgLite(array $stats) {
		$shots = (int) ($stats['shoots'] ?? 0);
		$goals = (int) ($stats['goals'] ?? 0);
		if ($shots < 1 && $goals < 1) {
			return 0.0;
		}
		return round($goals * 0.72 + $shots * 0.06, 2);
	}

	private static function countTickerLike(DbConnection $db, $matchId, $isHome, $actionPattern) {
		YouthMatchesDataService::ensureYouthMatchReportTable($db);
		$val = $isHome ? '1' : '0';
		$sql = 'SELECT COUNT(*) AS c FROM youth_matchreport AS R'
			. ' INNER JOIN spiel_text AS T ON T.id = R.message_id'
			. ' WHERE R.match_id = ' . (int) $matchId
			. ' AND R.active_home = \'' . $val . '\''
			. ' AND T.aktion LIKE \'' . $db->connection->real_escape_string($actionPattern) . '\'';
		$r = @$db->connection->query($sql);
		if (!$r) {
			return 0;
		}
		$row = $r->fetch_assoc();
		$r->free();
		return (int) ($row['c'] ?? 0);
	}

	private static function buildSidebarStats(array $quickStats) {
		return array(
			array('key' => 'possession', 'home' => (int) $quickStats['possession_home'], 'guest' => (int) $quickStats['possession_guest'], 'percent' => true),
			array('key' => 'shots', 'home' => (int) $quickStats['shots_home'], 'guest' => (int) $quickStats['shots_guest']),
			array('key' => 'chances', 'home' => (int) $quickStats['chances_home'], 'guest' => (int) $quickStats['chances_guest']),
			array('key' => 'corners', 'home' => (int) $quickStats['corners_home'], 'guest' => (int) $quickStats['corners_guest']),
			array('key' => 'cards', 'home' => (int) $quickStats['cards_home'], 'guest' => (int) $quickStats['cards_guest']),
		);
	}

	public static function enrichTimelineMessages(DbConnection $db, array $match, array $reportmessages) {
		$homeId = (int) ($match['match_home_id'] ?? 0);
		$guestId = (int) ($match['match_guest_id'] ?? 0);
		$out = array();
		foreach ($reportmessages as $rm) {
			$type = (string) ($rm['type'] ?? '');
			$kind = MatchCenterDataService::classifyEventKind($type);
			$teamId = !empty($rm['active_home']) ? $homeId : $guestId;
			$rm['mc_kind'] = $kind;
			$rm['mc_player'] = self::primaryPlayerName($rm);
			$rm['mc_player_picture'] = self::resolveYouthPlayerPicture($db, $teamId, $rm['mc_player']);
			$rm['mc_team_logo'] = !empty($rm['active_home'])
				? (string) ($match['match_home_picture'] ?? '')
				: (string) ($match['match_guest_picture'] ?? '');
			$rm['mc_sub_out'] = '';
			$rm['mc_sub_in'] = '';
			if ($kind === 'sub') {
				$parts = array_map('trim', explode(';', (string) ($rm['playerNames'] ?? '')));
				$rm['mc_sub_out'] = isset($parts[0]) ? $parts[0] : '';
				$rm['mc_sub_in'] = isset($parts[1]) ? $parts[1] : '';
			}
			$out[] = $rm;
		}
		return $out;
	}

	private static function primaryPlayerName(array $rm) {
		$raw = (string) ($rm['playerNames'] ?? '');
		if ($raw === '') {
			return '';
		}
		$parts = array_map('trim', explode(';', $raw));
		return isset($parts[0]) ? (string) $parts[0] : '';
	}

	private static function resolveYouthPlayerPicture(DbConnection $db, $teamId, $playerName) {
		// Jugendspieler haben derzeit kein Profilbild-Feld — Platzhalter in der UI.
		return '';
	}
}

?>
