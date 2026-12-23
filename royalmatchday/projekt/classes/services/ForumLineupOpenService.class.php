<?php
/** Live snapshot of managers whose next mandatory match has no saved lineup. */
class ForumLineupOpenService {
	const LOOKAHEAD_SECONDS = 1209600;
	const MAX_ROWS = 120;

	public static function sync(DbConnection $db) {
		if (!class_exists('WoltLabForumBridgeService') || !WoltLabForumBridgeService::isConfigured()) return array('ok' => false, 'error' => 'Forum bridge not configured');
		return WoltLabForumBridgeService::pushLineupDashboard(self::payload($db));
	}

	public static function payload(DbConnection $db) {
		$now = getNowAsTimestamp();
		$until = $now + self::LOOKAHEAD_SECONDS;
		$owner = 'H.user_id';
		$sql = "SELECT M.id AS match_id,M.datum,M.spieltyp,M.pokalname,M.pokalrunde,M.home_verein,M.gast_verein,
			H.name AS home_name,H.bild AS home_logo,H.status AS home_status,H.nationalteam AS home_national,H.is_reserve AS home_reserve," . $owner . " AS home_user,UH.nick AS home_manager,
			G.name AS guest_name,G.bild AS guest_logo,G.status AS guest_status,G.nationalteam AS guest_national,G.is_reserve AS guest_reserve,G.user_id AS guest_user,UG.nick AS guest_manager
			FROM spiel M
			INNER JOIN verein H ON H.id=M.home_verein INNER JOIN verein G ON G.id=M.gast_verein
			LEFT JOIN user UH ON UH.id=" . $owner . " LEFT JOIN user UG ON UG.id=G.user_id
			WHERE M.datum>=" . (int)$now . " AND M.datum<=" . (int)$until . "
			AND COALESCE(M.berechnet,'0')<>'1' AND COALESCE(M.blocked,'0')<>'1' AND M.spieltyp<>'Freundschaft'
			ORDER BY M.datum ASC,M.id ASC";
		$q = @$db->connection->query($sql);
		$matches = array(); $matchIds = array();
		if ($q) { while ($row = $q->fetch_assoc()) { $matches[] = $row; $matchIds[] = (int)$row['match_id']; } $q->free(); }
		if (!count($matches)) return array('updatedAt' => $now, 'count' => 0, 'items' => array(), 'liveMatches' => self::liveMatches($db, $now), 'todayMatches' => self::todayMatches($db, $now));
		$lineups = self::lineups($db, $matchIds);
		$seen = array(); $items = array();
		foreach ($matches as $m) {
			foreach (array('home','guest') as $side) {
				$teamId = (int)$m[$side . '_verein'];
				if ($teamId < 1 || isset($seen[$teamId])) continue;
				if ((int)$m[$side . '_user'] < 1 || (string)$m[$side . '_status'] !== '1' || (string)$m[$side . '_national'] === '1' || (int)$m[$side . '_reserve'] === 1) continue;
				$seen[$teamId] = true;
				$lineup = $lineups[(int)$m['match_id']][$teamId] ?? array();
				if (self::isSubmitted($lineup)) continue;
				$op = $side === 'home' ? 'guest' : 'home';
				$items[] = array(
					'teamId' => $teamId, 'teamName' => (string)$m[$side . '_name'], 'teamLogo' => (string)$m[$side . '_logo'],
					'manager' => (string)$m[$side . '_manager'], 'opponentName' => (string)$m[$op . '_name'], 'opponentLogo' => (string)$m[$op . '_logo'],
					'matchId' => (int)$m['match_id'], 'matchAt' => (int)$m['datum'],
					'competition' => self::competition($m),
				);
				if (count($items) >= self::MAX_ROWS) break 2;
			}
		}
		return array('updatedAt' => $now, 'count' => count($items), 'items' => $items, 'liveMatches' => self::liveMatches($db, $now), 'todayMatches' => self::todayMatches($db, $now));
	}

	private static function lineups(DbConnection $db, array $ids) {
		$ids = array_values(array_filter(array_unique(array_map('intval', $ids)))); if (!count($ids)) return array();
		$starter = array(); for ($i=1;$i<=11;$i++) $starter[] = 'COALESCE(spieler' . $i . ',0)';
		$sql = 'SELECT match_id,verein_id,COALESCE(trainer_control,0) trainer_control,(' . implode('+', $starter) . ') AS starters FROM aufstellung WHERE match_id IN (' . implode(',', $ids) . ')';
		$q = @$db->connection->query($sql); $out = array();
		if ($q) { while ($row=$q->fetch_assoc()) $out[(int)$row['match_id']][(int)$row['verein_id']]=$row; $q->free(); }
		return $out;
	}
	private static function isSubmitted(array $lineup) { return ((int)($lineup['starters'] ?? 0) > 0 || (int)($lineup['trainer_control'] ?? 0) === 1); }
	private static function competition(array $m) { if (trim((string)$m['pokalname']) !== '') return trim((string)$m['pokalname']); return trim((string)$m['spieltyp']) ?: 'Pflichtspiel'; }
	/** Compact data for the first two cards of the forum dashboard. */
	private static function liveMatches(DbConnection $db, $now) {
		$sql = "SELECT M.id,M.minutes,M.home_tore,M.gast_tore,H.name AS home_name,H.bild AS home_logo,G.name AS guest_name,G.bild AS guest_logo
			FROM spiel M INNER JOIN verein H ON H.id=M.home_verein INNER JOIN verein G ON G.id=M.gast_verein
			WHERE COALESCE(M.berechnet,'0')<>'1' AND COALESCE(M.blocked,'0')<>'1' AND COALESCE(M.minutes,0)>0
			ORDER BY M.datum DESC,M.id DESC LIMIT 3";
		return self::matchRows($db, $sql, true);
	}

	private static function todayMatches(DbConnection $db, $now) {
		$dayEnd = strtotime(date('Y-m-d 23:59:59', (int)$now));
		$sql = "SELECT M.id,M.datum,H.name AS home_name,H.bild AS home_logo,G.name AS guest_name,G.bild AS guest_logo
			FROM spiel M INNER JOIN verein H ON H.id=M.home_verein INNER JOIN verein G ON G.id=M.gast_verein
			WHERE M.datum>=" . (int)$now . " AND M.datum<=" . (int)$dayEnd . " AND COALESCE(M.berechnet,'0')<>'1' AND COALESCE(M.blocked,'0')<>'1'
			ORDER BY M.datum ASC,M.id ASC LIMIT 3";
		return self::matchRows($db, $sql, false);
	}

	private static function matchRows(DbConnection $db, $sql, $live) {
		$q = @$db->connection->query($sql); $out = array();
		if (!$q) return $out;
		while ($row = $q->fetch_assoc()) {
			$out[] = array(
				'matchId' => (int)$row['id'], 'homeName' => (string)$row['home_name'], 'homeLogo' => (string)$row['home_logo'],
				'guestName' => (string)$row['guest_name'], 'guestLogo' => (string)$row['guest_logo'],
				'minute' => $live ? (int)$row['minutes'] : 0, 'homeGoals' => $live ? (int)$row['home_tore'] : null,
				'guestGoals' => $live ? (int)$row['gast_tore'] : null, 'matchAt' => $live ? 0 : (int)$row['datum'],
			);
		}
		$q->free(); return $out;
	}
}
?>
