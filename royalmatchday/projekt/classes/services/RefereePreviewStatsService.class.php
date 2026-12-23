<?php
/******************************************************
 * Schiri-Kennzahlen: optional gefiltert auf Spiele mit bestimmten Vereinen (Vorschau).
 * Ohne Filter = globale Karriere-Statistik (z. B. öffentliche Übersichtsseite).
 ******************************************************/

class RefereePreviewStatsService {
	private static function _esc(DbConnection $db, $value) {
		return mysqli_real_escape_string($db->connection, (string) $value);
	}

	private static function _competitionWhereSql(DbConnection $db, array $context = array()) {
		$mode = strtolower(trim((string) ($context['mode'] ?? 'all')));
		if ($mode === '' || $mode === 'all') {
			return '';
		}
		if ($mode === 'league') {
			$lid = (int) ($context['league_id'] ?? 0);
			$sql = " AND M.spieltyp = 'Ligaspiel'";
			if ($lid > 0) {
				$sql .= ' AND M.liga_id = ' . $lid;
			}
			return $sql;
		}
		if ($mode === 'friendly') {
			return " AND M.spieltyp = 'Freundschaft'";
		}
		if ($mode === 'cup') {
			$cupName = trim((string) ($context['cup_name'] ?? ''));
			$sql = " AND M.spieltyp = 'Pokalspiel'";
			if ($cupName !== '') {
				$sql .= " AND LOWER(TRIM(COALESCE(M.pokalname,''))) = LOWER('" . self::_esc($db, $cupName) . "')";
			}
			return $sql;
		}
		if ($mode === 'cl') {
			$cfg = trim((string) getConfig('intcomp_cl_name', 'Champions League'));
			return " AND M.spieltyp = 'Pokalspiel' AND LOWER(TRIM(COALESCE(M.pokalname,''))) = LOWER('" . self::_esc($db, $cfg) . "')";
		}
		if ($mode === 'el') {
			$cfg = trim((string) getConfig('intcomp_el_name', 'Europa League'));
			return " AND M.spieltyp = 'Pokalspiel' AND LOWER(TRIM(COALESCE(M.pokalname,''))) = LOWER('" . self::_esc($db, $cfg) . "')";
		}
		if ($mode === 'ecl') {
			$cfg = trim((string) getConfig('intcomp_ecl_name', 'Conference League'));
			return " AND M.spieltyp = 'Pokalspiel' AND LOWER(TRIM(COALESCE(M.pokalname,''))) = LOWER('" . self::_esc($db, $cfg) . "')";
		}
		if ($mode === 'supercup') {
			$cfg = trim((string) getConfig('intcomp_supercup_name', 'Super Cup'));
			return " AND M.spieltyp = 'Pokalspiel' AND LOWER(TRIM(COALESCE(M.pokalname,''))) = LOWER('" . self::_esc($db, $cfg) . "')";
		}
		if ($mode === 'wm') {
			return " AND M.spieltyp = 'Pokalspiel' AND (LOWER(COALESCE(M.pokalname,'')) LIKE '%weltmeister%' OR LOWER(COALESCE(M.pokalname,'')) LIKE '%world cup%' OR LOWER(COALESCE(M.pokalname,'')) LIKE '% wm%')";
		}
		if ($mode === 'em') {
			return " AND M.spieltyp = 'Pokalspiel' AND (LOWER(COALESCE(M.pokalname,'')) LIKE '%europameister%' OR LOWER(COALESCE(M.pokalname,'')) LIKE '%euro%')";
		}
		return '';
	}

	/**
	 * SQL-Zusatz: nur Spiele, in denen mindestens einer der beiden Vereine spielt.
	 *
	 * @return string leer wenn Filter nicht anwendbar
	 */
	private static function _teamPairFilterSql($teamHomeId, $teamGuestId) {
		$a = (int) $teamHomeId;
		$b = (int) $teamGuestId;
		if ($a < 1 || $b < 1) {
			return '';
		}
		return ' AND (M.home_verein IN (' . $a . ',' . $b . ') OR M.gast_verein IN (' . $a . ',' . $b . '))';
	}

	/**
	 * @param int|null $filterTeamHome Nur Spiele mit diesem Heim- oder Gastverein-Paar filtern (Vorschau)
	 * @param int|null $filterTeamGuest
	 * @return array<string,mixed>|null null wenn Filter gewünscht aber IDs ungültig
	 */
	public static function getCareerStats(DbConnection $db, $refereeId, $filterTeamHome = null, $filterTeamGuest = null, array $context = array()) {
		$rid = (int) $refereeId;
		if ($rid < 1 || !$db || !$db->connection) {
			return null;
		}
		$extra = '';
		if ($filterTeamHome !== null && $filterTeamGuest !== null) {
			$extra = self::_teamPairFilterSql($filterTeamHome, $filterTeamGuest);
			if ($extra === '') {
				return null;
			}
		}
		$extra .= self::_competitionWhereSql($db, $context);

		if (class_exists('RefereeDataService')) {
			RefereeDataService::ensureSchema($db);
		}
		if (class_exists('RefereeDecisionLogService')) {
			RefereeDecisionLogService::ensureSchema($db);
		}

		$out = array(
			'matches' => 0,
			'home_wins' => 0,
			'draws' => 0,
			'away_wins' => 0,
			'goals_home' => 0,
			'goals_guest' => 0,
			'goals_total' => 0,
			'avg_goals_per_match' => null,
			'yellows' => 0,
			'reds' => 0,
			'yellow_reds' => 0,
			'penalties' => 0,
			'var_checks' => 0,
			'rated_matches' => 0,
			'avg_referee_rating' => null,
		);

		$sql = 'SELECT COUNT(*) AS n,'
			. ' SUM(CASE WHEN M.home_tore > M.gast_tore THEN 1 ELSE 0 END) AS hw,'
			. ' SUM(CASE WHEN M.home_tore = M.gast_tore THEN 1 ELSE 0 END) AS dr,'
			. ' SUM(CASE WHEN M.home_tore < M.gast_tore THEN 1 ELSE 0 END) AS aw,'
			. ' COALESCE(SUM(M.home_tore),0) AS gh, COALESCE(SUM(M.gast_tore),0) AS gg'
			. ' FROM spiel M WHERE M.referee_id = ' . $rid . " AND M.berechnet = '1'" . $extra;
		$r = @$db->connection->query($sql);
		if ($r && ($row = $r->fetch_array())) {
			$out['matches'] = (int) $row['n'];
			$out['home_wins'] = (int) $row['hw'];
			$out['draws'] = (int) $row['dr'];
			$out['away_wins'] = (int) $row['aw'];
			$out['goals_home'] = (int) $row['gh'];
			$out['goals_guest'] = (int) $row['gg'];
		}
		if ($r) {
			$r->free();
		}

		$sql2 = 'SELECT COALESCE(SUM(B.karte_gelb),0) AS y, COALESCE(SUM(B.karte_rot),0) AS r'
			. ' FROM spiel_berechnung B INNER JOIN spiel M ON M.id = B.spiel_id'
			. ' WHERE M.referee_id = ' . $rid . " AND M.berechnet = '1'" . $extra;
		$r2 = @$db->connection->query($sql2);
		if ($r2 && ($row = $r2->fetch_array())) {
			$out['yellows'] = (int) $row['y'];
			$out['reds'] = (int) $row['r'];
		}
		if ($r2) {
			$r2->free();
		}

		$sql3 = 'SELECT COUNT(*) AS c FROM matchreport MR INNER JOIN spiel M ON M.id = MR.match_id'
			. ' INNER JOIN spiel_text ST ON ST.id = MR.message_id'
			. ' WHERE M.referee_id = ' . $rid . " AND M.berechnet = '1' AND LOWER(ST.aktion) LIKE '%gelb_rot%'" . $extra;
		$r3 = @$db->connection->query($sql3);
		if ($r3 && ($row = $r3->fetch_array())) {
			$out['yellow_reds'] = (int) $row['c'];
		}
		if ($r3) {
			$r3->free();
		}

		$sql4 = 'SELECT L.category, COUNT(*) AS c FROM referee_decision_log L'
			. ' INNER JOIN spiel M ON M.id = L.spiel_id'
			. ' WHERE L.referee_id = ' . $rid . " AND M.berechnet = '1'" . $extra
			. ' GROUP BY L.category';
		$r4 = @$db->connection->query($sql4);
		if ($r4) {
			while ($row = $r4->fetch_array()) {
				if ($row['category'] === 'penalty') {
					$out['penalties'] = (int) $row['c'];
				}
				if ($row['category'] === 'var') {
					$out['var_checks'] = (int) $row['c'];
				}
			}
			$r4->free();
		}

		$sql5 = 'SELECT AVG(RMR.rating) AS a, COUNT(*) AS c FROM referee_match_rating RMR'
			. ' INNER JOIN spiel M ON M.id = RMR.spiel_id'
			. ' WHERE RMR.referee_id = ' . $rid . " AND M.berechnet = '1'" . $extra;
		$r5 = @$db->connection->query($sql5);
		if ($r5 && ($row = $r5->fetch_array())) {
			$out['rated_matches'] = (int) $row['c'];
			if ($out['rated_matches'] > 0 && $row['a'] !== null && strlen((string) $row['a'])) {
				$out['avg_referee_rating'] = round((float) $row['a'], 2);
			}
		}
		if ($r5) {
			$r5->free();
		}

		$out['goals_total'] = $out['goals_home'] + $out['goals_guest'];
		$out['avg_goals_per_match'] = $out['matches'] > 0
			? round($out['goals_total'] / $out['matches'], 2) : null;

		return $out;
	}

	public static function getCareerStatsBulk(DbConnection $db, array $refereeIds, array $context = array(), $includeDetailedEvents = false) {
		$out = array();
		$ids = array_values(array_unique(array_map('intval', $refereeIds)));
		$ids = array_values(array_filter($ids, function ($id) { return $id > 0; }));
		if (!count($ids) || !$db || !$db->connection) {
			return $out;
		}
		$in = implode(',', $ids);
		$extra = self::_competitionWhereSql($db, $context);

		foreach ($ids as $rid) {
			$out[$rid] = array(
				'matches' => 0, 'home_wins' => 0, 'draws' => 0, 'away_wins' => 0,
				'goals_home' => 0, 'goals_guest' => 0, 'goals_total' => 0,
				'avg_goals_per_match' => null, 'yellows' => 0, 'reds' => 0, 'yellow_reds' => 0,
				'penalties' => 0, 'var_checks' => 0, 'rated_matches' => 0, 'avg_referee_rating' => null,
			);
		}

		$sql = 'SELECT M.referee_id AS rid, COUNT(*) AS n,'
			. ' SUM(CASE WHEN M.home_tore > M.gast_tore THEN 1 ELSE 0 END) AS hw,'
			. ' SUM(CASE WHEN M.home_tore = M.gast_tore THEN 1 ELSE 0 END) AS dr,'
			. ' SUM(CASE WHEN M.home_tore < M.gast_tore THEN 1 ELSE 0 END) AS aw,'
			. ' COALESCE(SUM(M.home_tore),0) AS gh, COALESCE(SUM(M.gast_tore),0) AS gg'
			. ' FROM spiel M WHERE M.berechnet = \'1\' AND M.referee_id IN (' . $in . ')' . $extra
			. ' GROUP BY M.referee_id';
		$r = @$db->connection->query($sql);
		if ($r) {
			while ($row = $r->fetch_array()) {
				$rid = (int) ($row['rid'] ?? 0);
				if (!isset($out[$rid])) continue;
				$out[$rid]['matches'] = (int) ($row['n'] ?? 0);
				$out[$rid]['home_wins'] = (int) ($row['hw'] ?? 0);
				$out[$rid]['draws'] = (int) ($row['dr'] ?? 0);
				$out[$rid]['away_wins'] = (int) ($row['aw'] ?? 0);
				$out[$rid]['goals_home'] = (int) ($row['gh'] ?? 0);
				$out[$rid]['goals_guest'] = (int) ($row['gg'] ?? 0);
			}
			$r->free();
		}

		// The directory only needs compact post-match totals. Reading every player
		// event from spiel_berechnung is needlessly expensive for 100+ referees.
		$sql2 = 'SELECT RMR.referee_id AS rid, COALESCE(SUM(RMR.yellows_total),0) AS y,'
			. ' COALESCE(SUM(RMR.reds_total),0) AS r, AVG(RMR.rating) AS a, COUNT(*) AS c'
			. ' FROM referee_match_rating RMR INNER JOIN spiel M ON M.id = RMR.spiel_id'
			. ' WHERE M.berechnet = \'1\' AND RMR.referee_id IN (' . $in . ')' . $extra
			. ' GROUP BY RMR.referee_id';
		$r2 = @$db->connection->query($sql2);
		if ($r2) {
			while ($row = $r2->fetch_array()) {
				$rid = (int) ($row['rid'] ?? 0);
				if (!isset($out[$rid])) continue;
				$out[$rid]['yellows'] = (int) ($row['y'] ?? 0);
				$out[$rid]['reds'] = (int) ($row['r'] ?? 0);
				$out[$rid]['rated_matches'] = (int) ($row['c'] ?? 0);
				if ($out[$rid]['rated_matches'] > 0 && $row['a'] !== null && strlen((string) $row['a'])) {
					$out[$rid]['avg_referee_rating'] = round((float) $row['a'], 2);
				}
			}
			$r2->free();
		}

		if ($includeDetailedEvents) {
		$sql3 = 'SELECT M.referee_id AS rid, COUNT(*) AS c FROM matchreport MR INNER JOIN spiel M ON M.id = MR.match_id'
			. ' INNER JOIN spiel_text ST ON ST.id = MR.message_id'
			. ' WHERE M.berechnet = \'1\' AND M.referee_id IN (' . $in . ") AND LOWER(ST.aktion) LIKE '%gelb_rot%'" . $extra
			. ' GROUP BY M.referee_id';
		$r3 = @$db->connection->query($sql3);
		if ($r3) {
			while ($row = $r3->fetch_array()) {
				$rid = (int) ($row['rid'] ?? 0);
				if (!isset($out[$rid])) continue;
				$out[$rid]['yellow_reds'] = (int) ($row['c'] ?? 0);
			}
			$r3->free();
		}

		$sql4 = 'SELECT L.referee_id AS rid, L.category, COUNT(*) AS c FROM referee_decision_log L'
			. ' INNER JOIN spiel M ON M.id = L.spiel_id'
			. ' WHERE M.berechnet = \'1\' AND L.referee_id IN (' . $in . ')' . $extra
			. ' GROUP BY L.referee_id, L.category';
		$r4 = @$db->connection->query($sql4);
		if ($r4) {
			while ($row = $r4->fetch_array()) {
				$rid = (int) ($row['rid'] ?? 0);
				if (!isset($out[$rid])) continue;
				$cat = (string) ($row['category'] ?? '');
				if ($cat === 'penalty') $out[$rid]['penalties'] = (int) ($row['c'] ?? 0);
				if ($cat === 'var') $out[$rid]['var_checks'] = (int) ($row['c'] ?? 0);
			}
			$r4->free();
		}
		}

		foreach ($out as $rid => $st) {
			$out[$rid]['goals_total'] = (int) $st['goals_home'] + (int) $st['goals_guest'];
			$out[$rid]['avg_goals_per_match'] = ((int) $st['matches'] > 0)
				? round(((int) $out[$rid]['goals_total']) / (int) $st['matches'], 2) : null;
		}
		return $out;
	}
}
