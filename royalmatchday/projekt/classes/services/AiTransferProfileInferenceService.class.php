<?php
/**
 * Leitet KI-Transfer-Profile aus Spieldaten ab (Liga, Stärke, Marktwert, Erfolg).
 * Optional später: transfermarkt_verein_id für echte TM-Daten.
 */
class AiTransferProfileInferenceService {

	/**
	 * @return array{philosophy:string,risk_level:string,personality:string,score:int,hints:string}
	 */
	public static function inferProfile(DbConnection $db, $clubId) {
		$metrics = self::collectClubMetrics($db, (int) $clubId);
		return self::inferFromMetrics($metrics);
	}

	/**
	 * @return array{processed:int,updated:int}
	 */
	public static function bulkAssignProfiles(DbConnection $db, $overwriteExisting = false, $limit = 500) {
		$limit = max(1, min(2000, (int) $limit));
		$overwriteExisting = (bool) $overwriteExisting;
		AiTransferSchemaService::ensureSchema($db);
		$allMetrics = self::collectAllAiClubMetrics($db, $limit);
		$processed = 0;
		$updated = 0;
		foreach ($allMetrics as $clubId => $metrics) {
			$processed++;
			$inferred = self::inferFromMetrics($metrics);
			$exists = $db->querySelect('club_id', 'ai_club_profiles', 'club_id = %d', (int) $clubId, 1);
			$row = $exists ? $exists->fetch_array() : null;
			if ($exists) {
				$exists->free();
			}
			if ($row && !$overwriteExisting) {
				continue;
			}
			if (!$row) {
				AiTransferClubProfileService::ensureProfile($db, (int) $clubId);
			}
			$db->queryUpdate(array(
				'philosophy' => $inferred['philosophy'],
				'risk_level' => $inferred['risk_level'],
				'personality' => $inferred['personality'],
				'updated_at' => (string) getNowAsTimestamp(),
			), 'ai_club_profiles', 'club_id = %d', (int) $clubId);
			$updated++;
		}
		return array('processed' => $processed, 'updated' => $updated);
	}

	/**
	 * @return array<string,mixed>
	 */
	public static function collectClubMetrics(DbConnection $db, $clubId) {
		$clubId = (int) $clubId;
		$out = array(
			'club_id' => $clubId,
			'budget' => 0,
			'strength' => 0,
			'squad_mv' => 0,
			'squad_avg_age' => 0,
			'league_rank' => 0,
			'league_size' => 0,
			'points' => 0,
			'matches' => 0,
			'championships' => 0,
			'league_name' => '',
			'league_kurz' => '',
			'is_reserve' => 0,
			'league_tier' => 50,
			'has_tm_id' => 0,
		);
		$r = $db->querySelect(
			'V.finanz_budget,V.strength,V.sa_punkte,V.sa_spiele,V.meisterschaften,V.is_reserve,V.transfermarkt_verein_id,'
			. 'L.name AS liga_name,L.kurz AS liga_kurz,L.is_reserve AS liga_is_reserve',
			'verein AS V LEFT JOIN liga AS L ON L.id = V.liga_id',
			'V.id = %d',
			$clubId,
			1
		);
		$row = $r ? $r->fetch_array() : null;
		if ($r) {
			$r->free();
		}
		if (!$row) {
			return $out;
		}
		$out['budget'] = (int) ($row['finanz_budget'] ?? 0);
		$out['strength'] = (int) ($row['strength'] ?? 0);
		$out['points'] = (int) ($row['sa_punkte'] ?? 0);
		$out['matches'] = (int) ($row['sa_spiele'] ?? 0);
		$out['championships'] = (int) ($row['meisterschaften'] ?? 0);
		$out['is_reserve'] = ((int) ($row['is_reserve'] ?? 0) === 1 || (int) ($row['liga_is_reserve'] ?? 0) === 1) ? 1 : 0;
		$out['league_name'] = (string) ($row['liga_name'] ?? '');
		$out['league_kurz'] = (string) ($row['liga_kurz'] ?? '');
		$out['has_tm_id'] = strlen(trim((string) ($row['transfermarkt_verein_id'] ?? ''))) > 0 ? 1 : 0;
		$out['league_tier'] = self::_leagueTierFromName($out['league_name'], $out['league_kurz'], $out['is_reserve']);
		$sq = @$db->connection->query(
			'SELECT SUM(marktwert) AS mv, AVG(age) AS avgage, COUNT(*) AS cnt'
			. " FROM spieler WHERE status = '1' AND verein_id = " . $clubId
		);
		if ($sq) {
			$srow = $sq->fetch_array();
			$out['squad_mv'] = (int) ($srow['mv'] ?? 0);
			$out['squad_avg_age'] = (float) ($srow['avgage'] ?? 0);
			$sq->free();
		}
		$out['league_rank'] = self::_resolveLeagueRank($db, $clubId);
		$ligaId = 0;
		$lr = $db->querySelect('liga_id', 'verein', 'id = %d', $clubId, 1);
		$lrow = $lr ? $lr->fetch_array() : null;
		if ($lr) {
			$lr->free();
		}
		if ($lrow) {
			$ligaId = (int) ($lrow['liga_id'] ?? 0);
		}
		if ($ligaId > 0) {
			$cnt = @$db->connection->query(
				"SELECT COUNT(*) AS c FROM verein WHERE status = '1' AND liga_id = " . $ligaId
			);
			if ($cnt) {
				$crow = $cnt->fetch_array();
				$out['league_size'] = max(1, (int) ($crow['c'] ?? 1));
				$cnt->free();
			}
		}
		return $out;
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private static function collectAllAiClubMetrics(DbConnection $db, $limit) {
		$map = array();
		$q = @$db->connection->query(
			"SELECT id FROM verein WHERE status = '1' AND nationalteam != '1'"
			. " AND COALESCE(NULLIF(user_id_actual,0),user_id,0)=0 ORDER BY id ASC LIMIT " . (int) $limit
		);
		if (!$q) {
			return $map;
		}
		$ids = array();
		while ($row = $q->fetch_array()) {
			$ids[] = (int) ($row['id'] ?? 0);
		}
		$q->free();
		$mvList = array();
		foreach ($ids as $cid) {
			if ($cid < 1) {
				continue;
			}
			$m = self::collectClubMetrics($db, $cid);
			$map[$cid] = $m;
			$mvList[$cid] = (int) ($m['squad_mv'] ?? 0);
		}
		$percentiles = self::_percentileMap($mvList);
		foreach ($map as $cid => &$m) {
			$m['mv_percentile'] = (int) ($percentiles[$cid] ?? 50);
		}
		unset($m);
		return $map;
	}

	/**
	 * @param array<string,mixed> $metrics
	 * @return array{philosophy:string,risk_level:string,personality:string,score:int,hints:string}
	 */
	public static function inferFromMetrics(array $metrics) {
		$isReserve = (int) ($metrics['is_reserve'] ?? 0) === 1;
		if ($isReserve) {
			return array(
				'philosophy' => 'talent',
				'risk_level' => 'cautious',
				'personality' => 'talent_scout',
				'score' => 20,
				'hints' => 'Reserve/II',
			);
		}
		$elite = self::_computeEliteScore($metrics);
		$philosophy = 'balanced';
		$risk = 'balanced';
		$personality = 'default';
		$hints = array();
		$budget = (int) ($metrics['budget'] ?? 0);
		$strength = (int) ($metrics['strength'] ?? 0);
		$mvPct = (int) ($metrics['mv_percentile'] ?? 50);
		$avgAge = (float) ($metrics['squad_avg_age'] ?? 25);
		$rank = (int) ($metrics['league_rank'] ?? 0);
		$lsize = max(1, (int) ($metrics['league_size'] ?? 18));
		$champs = (int) ($metrics['championships'] ?? 0);
		$tier = (int) ($metrics['league_tier'] ?? 50);
		$hints[] = 'elite=' . $elite;

		if ($elite >= 72 || ($budget >= 40000000 && $strength >= 82) || ($mvPct >= 85 && $tier >= 70)) {
			$philosophy = 'stars';
			$hints[] = 'top club';
		} elseif ($elite <= 28 || $budget < 2500000 || $tier <= 22) {
			$philosophy = 'budget';
			$hints[] = 'small club';
		} elseif ($avgAge > 0 && $avgAge <= 23.5 && $elite < 65) {
			$philosophy = 'talent';
			$hints[] = 'young squad';
		}

		if ($rank > 0 && (int) ($metrics['matches'] ?? 0) >= 4) {
			if ($rank <= 3 && $elite >= 55) {
				$risk = 'aggressive';
				$hints[] = 'top ' . $rank;
			} elseif ($rank >= $lsize - 2) {
				$risk = 'cautious';
				$hints[] = 'relegation zone';
			}
		}

		if ($philosophy === 'stars') {
			$personality = ($risk === 'aggressive' && $rank === 1) ? 'panic_buyer' : 'star_hunter';
		} elseif ($philosophy === 'budget') {
			$personality = 'frugal';
		} elseif ($philosophy === 'talent') {
			$personality = 'talent_scout';
		} elseif ($budget >= 15000000 && $rank > (int) ceil($lsize * 0.6) && $elite >= 50) {
			$personality = 'panic_buyer';
			$hints[] = 'underperforming big club';
		} elseif ($champs >= 2 && $elite >= 45) {
			$personality = 'club_romantic';
			$hints[] = 'tradition club';
		}

		return array(
			'philosophy' => AiTransferClubProfileService::normalizePhilosophy($philosophy),
			'risk_level' => AiTransferClubProfileService::normalizeRiskLevel($risk),
			'personality' => AiTransferClubProfileService::normalizePersonality($personality),
			'score' => $elite,
			'hints' => implode(', ', $hints),
		);
	}

	private static function _computeEliteScore(array $metrics) {
		$mvPct = (int) ($metrics['mv_percentile'] ?? 50);
		$strength = min(100, (int) ($metrics['strength'] ?? 0));
		$budget = (int) ($metrics['budget'] ?? 0);
		$budgetScore = 0;
		if ($budget > 0) {
			$budgetScore = (int) min(100, round(log10(max(1, $budget)) * 18 - 20));
		}
		$rank = (int) ($metrics['league_rank'] ?? 0);
		$lsize = max(1, (int) ($metrics['league_size'] ?? 18));
		$rankScore = 50;
		if ($rank > 0 && (int) ($metrics['matches'] ?? 0) >= 3) {
			$rankScore = (int) max(10, min(100, round(100 - (($rank - 1) / max(1, $lsize - 1)) * 90)));
		}
		$tier = (int) ($metrics['league_tier'] ?? 50);
		$champBonus = min(15, (int) ($metrics['championships'] ?? 0) * 4);
		$elite = (int) round(
			0.35 * $mvPct
			+ 0.22 * $strength
			+ 0.18 * $budgetScore
			+ 0.15 * $rankScore
			+ 0.10 * $tier
			+ $champBonus * 0.3
		);
		return max(0, min(100, $elite));
	}

	private static function _resolveLeagueRank(DbConnection $db, $clubId) {
		$subQuery = '(SELECT COUNT(*) FROM verein AS T2 WHERE'
			. ' T2.liga_id = T1.liga_id'
			. ' AND (T2.sa_punkte > T1.sa_punkte'
			. ' OR T2.sa_punkte = T1.sa_punkte AND (T2.sa_tore - T2.sa_gegentore) > (T1.sa_tore - T1.sa_gegentore)'
			. ' OR T2.sa_punkte = T1.sa_punkte AND (T2.sa_tore - T2.sa_gegentore) = (T1.sa_tore - T1.sa_gegentore) AND T2.sa_siege > T1.sa_siege'
			. ' OR T2.sa_punkte = T1.sa_punkte AND (T2.sa_tore - T2.sa_gegentore) = (T1.sa_tore - T1.sa_gegentore) AND T2.sa_siege = T1.sa_siege AND T2.sa_tore > T1.sa_tore))';
		$result = $db->querySelect($subQuery . ' + 1 AS RNK', 'verein AS T1', 'T1.id = %d', (int) $clubId, 1);
		$row = $result ? $result->fetch_array() : null;
		if ($result) {
			$result->free();
		}
		return (int) ($row['RNK'] ?? 0);
	}

	private static function _leagueTierFromName($ligaName, $ligaKurz, $isReserve) {
		if ($isReserve) {
			return 15;
		}
		$n = strtolower(trim($ligaName . ' ' . $ligaKurz));
		if ($n === '') {
			return 50;
		}
		if (preg_match('/\b(4\.?\s*liga|vierte|amateur|kreisliga|landesliga|oberliga|regionalliga|national league\s*2)\b/u', $n)) {
			return 18;
		}
		if (preg_match('/\b(3\.?\s*liga|dritte|tercera|serie\s*c|league\s*one)\b/u', $n)) {
			return 32;
		}
		if (preg_match('/\b(2\.?\s*liga|zweite|championship|serie\s*b|ligue\s*2|segunda|eredivisie.*keuken)\b/u', $n)) {
			return 48;
		}
		if (preg_match('/\b(bundesliga|premier\s*league|la\s*liga|serie\s*a|ligue\s*1|eredivisie|primeira\s*liga|süper\s*lig|mls)\b/u', $n)
				&& !preg_match('/\b(2\.|3\.|4\.|zweit|dritt|viert|second|third)\b/u', $n)) {
			return 88;
		}
		if (preg_match('/\b(champions|europa|conference|ucl)\b/u', $n)) {
			return 95;
		}
		return 55;
	}

	/**
	 * @param array<int,int> $values clubId => value
	 * @return array<int,int> clubId => percentile 0-100
	 */
	private static function _percentileMap(array $values) {
		if (!count($values)) {
			return array();
		}
		$sorted = $values;
		asort($sorted, SORT_NUMERIC);
		$n = count($sorted);
		$rank = 0;
		$out = array();
		$lastVal = null;
		foreach ($sorted as $cid => $val) {
			if ($lastVal === null || $val !== $lastVal) {
				$rank = count($out);
			}
			$out[$cid] = ($n > 1) ? (int) round(($rank / ($n - 1)) * 100) : 50;
			$lastVal = $val;
		}
		return $out;
	}
}
