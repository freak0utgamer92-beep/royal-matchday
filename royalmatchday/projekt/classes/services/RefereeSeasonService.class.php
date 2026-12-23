<?php
/******************************************************
 * Saisonende: Schiri-Bewertung, Auf-/Abstieg, Sperren, KI-Attribut-Evolution.
 ******************************************************/

class RefereeSeasonService {

	private static function _cfg($key, $default = '') {
		global $conf;
		return isset($conf[$key]) ? $conf[$key] : $default;
	}

	private static function _cfgFloat($key, $default = 0.0) {
		return (float) self::_cfg($key, (string) $default);
	}

	private static function _cfgInt($key, $default = 0) {
		return (int) self::_cfg($key, (string) (int) $default);
	}

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (!$db || !$db->connection) {
			return;
		}
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `referee_season_processed` (
			`saison_id` int(10) NOT NULL,
			`liga_id` int(10) NOT NULL DEFAULT 0,
			`processed_at` int(10) NOT NULL DEFAULT 0,
			PRIMARY KEY (`saison_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		@$db->connection->query("CREATE TABLE IF NOT EXISTS `referee_season_eval` (
			`id` int(10) NOT NULL AUTO_INCREMENT,
			`referee_id` int(10) NOT NULL,
			`saison_id` int(10) NOT NULL,
			`liga_id` int(10) NOT NULL DEFAULT 0,
			`matches_rated` int(10) NOT NULL DEFAULT 0,
			`avg_rating` decimal(5,2) NOT NULL DEFAULT 0,
			`avg_top_rating` decimal(5,2) DEFAULT NULL,
			`top_matches` int(10) NOT NULL DEFAULT 0,
			`wrong_decisions` int(10) NOT NULL DEFAULT 0,
			`var_wrong` int(10) NOT NULL DEFAULT 0,
			`var_total` int(10) NOT NULL DEFAULT 0,
			`league_avg_rating` decimal(5,2) DEFAULT NULL,
			`action` varchar(32) NOT NULL DEFAULT 'none',
			`level_before` varchar(4) NOT NULL DEFAULT 'C',
			`level_after` varchar(4) NOT NULL DEFAULT 'C',
			`suspended_days` smallint(5) NOT NULL DEFAULT 0,
			`intl_changed` tinyint(1) NOT NULL DEFAULT 0,
			`ai_log` text,
			`created_at` int(10) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			KEY `idx_rse_ref` (`referee_id`),
			KEY `idx_rse_sai` (`saison_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		if (class_exists('RefereeDecisionLogService')) {
			RefereeDecisionLogService::ensureSchema($db);
		}
	}

	/**
	 * Nach Abschluss einer Liga-Saison (Admin „Saison beenden“).
	 */
    public static function prepareForSeasonClose(DbConnection $db): void {
        if (!class_exists('RefereeDataService') || !RefereeDataService::isEnabled()) return;
        RefereeDataService::ensureSchema($db);
        self::ensureSchema($db);
    }

	public static function onLeagueSeasonCompleted($website, DbConnection $db, $saisonId, $ligaId) {
		if (!class_exists('RefereeDataService') || !RefereeDataService::isEnabled()) {
			return;
		}
        self::prepareForSeasonClose($db);
		self::processCompletedSeason($website, $db, (int) $saisonId, (int) $ligaId, FALSE);
	}

	/**
	 * Job: alle beendeten Saisons ohne Eintrag in referee_season_processed.
	 */
	public static function processUnprocessedEndedSeasons($website, DbConnection $db, $limit = 5) {
		if (!class_exists('RefereeDataService') || !RefereeDataService::isEnabled()) {
			return;
		}
		RefereeDataService::ensureSchema($db);
		self::ensureSchema($db);
		$lim = max(1, min(20, (int) $limit));
		$sql = 'SELECT S.id AS sid, S.liga_id AS lid FROM saison AS S
			LEFT JOIN referee_season_processed AS P ON P.saison_id = S.id
			WHERE S.beendet = \'1\' AND P.saison_id IS NULL
			ORDER BY S.id ASC LIMIT ' . $lim;
		$r = @$db->connection->query($sql);
		if (!$r) {
			return;
		}
		while ($row = $r->fetch_array()) {
			self::processCompletedSeason($website, $db, (int) $row['sid'], (int) $row['lid'], FALSE);
		}
		$r->free();
	}

	/**
	 * @param bool $forceAdmin Ignoriert „bereits verarbeitet“ (nur mit Bedacht).
	 */
	public static function processCompletedSeason($website, DbConnection $db, $saisonId, $ligaId, $forceAdmin = FALSE) {
		if ($saisonId < 1) {
			return;
		}
		self::ensureSchema($db);

		if (!$forceAdmin) {
			$chk = $db->querySelect('saison_id', 'referee_season_processed', 'saison_id = %d', $saisonId, 1);
			if ($chk->fetch_array()) {
				$chk->free();
				return;
			}
			$chk->free();
		} else {
			self::_restoreSeasonCountersBeforeReprocess($db, $saisonId, $ligaId);
			$db->queryDelete('referee_season_processed', 'saison_id = %d', $saisonId);
			$db->queryDelete('referee_season_eval', 'saison_id = %d', $saisonId);
		}

		$leagueAvg = self::_leagueAvgRating($db, $saisonId, $ligaId);

		$refIds = self::_distinctRefereesForSeason($db, $saisonId, $ligaId);
		if (!count($refIds)) {
			$db->queryInsert(array(
				'saison_id' => $saisonId,
				'liga_id' => $ligaId,
				'processed_at' => getNowAsTimestamp(),
			), 'referee_season_processed');
			return;
		}

		foreach ($refIds as $rid) {
			self::_evaluateOneReferee($db, $rid, $saisonId, $ligaId, $leagueAvg);
		}

		$db->queryInsert(array(
			'saison_id' => $saisonId,
			'liga_id' => $ligaId,
			'processed_at' => getNowAsTimestamp(),
		), 'referee_season_processed');
	}

	private static function _leagueAvgRating(DbConnection $db, $saisonId, $ligaId) {
		$sql = 'SELECT AVG(RMR.rating) AS a FROM referee_match_rating RMR
			INNER JOIN spiel M ON M.id = RMR.spiel_id
			WHERE M.saison_id = ' . (int) $saisonId;
		if ($ligaId > 0) {
			$sql .= ' AND M.liga_id = ' . (int) $ligaId;
		}
		$r = @$db->connection->query($sql);
		if (!$r || !($row = $r->fetch_array())) {
			if ($r) {
				$r->free();
			}
			return null;
		}
		$a = $row['a'];
		$r->free();
		return ($a !== null && strlen((string) $a)) ? (float) $a : null;
	}

	/**
	 * @return int[]
	 */
	private static function _distinctRefereesForSeason(DbConnection $db, $saisonId, $ligaId) {
		$ids = array();
		$sql = 'SELECT DISTINCT RMR.referee_id AS id FROM referee_match_rating RMR
			INNER JOIN spiel M ON M.id = RMR.spiel_id
			WHERE M.saison_id = ' . (int) $saisonId;
		if ($ligaId > 0) {
			$sql .= ' AND M.liga_id = ' . (int) $ligaId;
		}
		$r = @$db->connection->query($sql);
		if ($r) {
			while ($row = $r->fetch_array()) {
				if (!empty($row['id'])) {
					$ids[] = (int) $row['id'];
				}
			}
			$r->free();
		}
		$sql2 = 'SELECT DISTINCT M.referee_id AS id FROM spiel M
			WHERE M.saison_id = ' . (int) $saisonId . ' AND M.referee_id IS NOT NULL AND M.referee_id > 0';
		if ($ligaId > 0) {
			$sql2 .= ' AND M.liga_id = ' . (int) $ligaId;
		}
		$r2 = @$db->connection->query($sql2);
		if ($r2) {
			while ($row = $r2->fetch_array()) {
				$i = (int) $row['id'];
				if ($i > 0 && !in_array($i, $ids, TRUE)) {
					$ids[] = $i;
				}
			}
			$r2->free();
		}
		return $ids;
	}

	private static function _evaluateOneReferee(DbConnection $db, $refereeId, $saisonId, $ligaId, $leagueAvg) {
		$ref = RefereeDataService::getRowById($db, $refereeId);
		if (!$ref) {
			return;
		}
		$levelBefore = isset($ref['career_level']) ? (string) $ref['career_level'] : 'C';

		$sql = 'SELECT RMR.rating, M.spieltyp, M.pokalname, M.pokalrunde, M.spieltag
			FROM referee_match_rating RMR
			INNER JOIN spiel M ON M.id = RMR.spiel_id
			WHERE RMR.referee_id = ' . (int) $refereeId . ' AND M.saison_id = ' . (int) $saisonId;
		if ($ligaId > 0) {
			$sql .= ' AND M.liga_id = ' . (int) $ligaId;
		}
		$ratings = array();
		$topRatings = array();
		$r = @$db->connection->query($sql);
		if ($r) {
			while ($row = $r->fetch_array()) {
				$rv = (float) $row['rating'];
				$ratings[] = $rv;
				$imp = RefereeDataService::matchImportance(array(
					'type' => isset($row['spieltyp']) ? $row['spieltyp'] : '',
					'cup_name' => isset($row['pokalname']) ? $row['pokalname'] : '',
					'cup_roundname' => isset($row['pokalrunde']) ? $row['pokalrunde'] : '',
				));
				if ($imp >= 65) {
					$topRatings[] = $rv;
				}
			}
			$r->free();
		}
		$n = count($ratings);
		$avg = $n > 0 ? array_sum($ratings) / $n : 0.0;
		$avgTop = count($topRatings) ? array_sum($topRatings) / count($topRatings) : null;
		$topN = count($topRatings);

		$decAgg = array('wrong' => 0, 'var_wrong' => 0, 'var_total' => 0, 'offside_wrong' => 0);
		if (class_exists('RefereeDecisionLogService')) {
			$decAgg = RefereeDecisionLogService::aggregateForRefereeSeason($db, $refereeId, $saisonId, $ligaId);
		}

		$promoteAvg = self::_cfgFloat('ref_season_promote_avg', 7.5);
		$demoteAvg = self::_cfgFloat('ref_season_demote_avg', 5.0);
		$minM = self::_cfgInt('ref_season_min_matches', 4);
		$maxWrongRatio = self::_cfgFloat('ref_season_promote_max_wrong_ratio', 0.22);
		$scandalVar = self::_cfgInt('ref_season_scandal_var_wrong', 2);
		$evolution = self::_cfgInt('ref_evolution_enabled', 1) === 1;

		$wrong = (int) $decAgg['wrong'];
		$varWrong = (int) $decAgg['var_wrong'];
		$varTotal = (int) $decAgg['var_total'];

		$action = 'none';
		$levelAfter = $levelBefore;
		$suspendDays = 0;
		$intlChanged = 0;

		$wrongRatio = $n > 0 ? ($wrong / $n) : 0.0;

		$betterThanLeague = ($leagueAvg === null || $avg >= $leagueAvg - 0.35);

		if ($n >= $minM) {
			if ($avg <= $demoteAvg || $wrongRatio >= 0.42 || $varWrong >= max(3, $scandalVar + 1)) {
				$action = 'demote';
				$levelAfter = self::_levelDown($levelBefore);
			} elseif ($varWrong >= $scandalVar && $avg < 6.5) {
				$action = 'scandal_suspend';
				$levelAfter = self::_levelDown($levelBefore);
				$suspendDays = 14;
			} elseif ($avg >= $promoteAvg && $wrong <= max(0, (int) floor($n * $maxWrongRatio))
				&& $betterThanLeague
				&& ($avgTop === null || $avgTop >= 6.8 || $topN < 2)) {
				if ($avg >= $promoteAvg && ($topN < 2 || $avgTop >= 7.0)) {
					$action = 'promote';
					$levelAfter = self::_levelUp($levelBefore);
				}
			}
		} elseif ($n > 0 && $avg <= $demoteAvg - 0.5) {
			$action = 'demote_soft';
			$levelAfter = self::_levelDown($levelBefore);
		}

		$aiLog = array();
		if ($evolution) {
			$aiLog = self::_applyAiEvolution($db, $refereeId, $ref, $n, $avg, $wrongRatio, $varTotal, $varWrong);
		}

		$intlBefore = strtolower((string) ($ref['international_category'] ?? (!empty($ref['international_allowed']) ? 'international' : 'none')));
		$intlAfter = $intlBefore;
		$intlExperience = max((int) ($ref['international_experience'] ?? 0), (int) ($ref['matches_international'] ?? 0));
		$stress = (int) ($ref['attr_stressresistenz'] ?? 50);
		if ($n >= max(6, $minM) && $avg >= 7.65 && $wrongRatio <= $maxWrongRatio && $stress >= 58) {
			if ($intlBefore === 'none' && in_array($levelAfter, array('A','B'), true)) $intlAfter = 'international';
			elseif ($intlBefore === 'international' && $intlExperience >= 20 && $avg >= 7.75) $intlAfter = 'first';
			elseif ($intlBefore === 'first' && $intlExperience >= 60 && $avg >= 8.0 && $stress >= 75 && ($avgTop === null || $avgTop >= 7.4)) $intlAfter = 'elite';
		} elseif ($n >= $minM && ($avg <= $demoteAvg || $wrongRatio >= 0.42 || $varWrong >= max(3, $scandalVar + 1))) {
			$intlAfter = self::_internationalCategoryDown($intlBefore);
		}
		if ($intlAfter !== $intlBefore) {
			$intlUpdate = array(
				'international_category' => $intlAfter,
				'international_allowed' => $intlAfter === 'none' ? 0 : 1,
			);
			if ($intlBefore === 'none' && $intlAfter !== 'none' && (int) ($ref['international_since'] ?? 0) < 1) $intlUpdate['international_since'] = (int) date('Y', getNowAsTimestamp());
			$db->queryUpdate($intlUpdate, 'referee', 'id = %d', $refereeId);
			$intlChanged = 1;
			$aiLog[] = 'International: ' . strtoupper($intlBefore) . ' → ' . strtoupper($intlAfter);
		}

		if ($action === 'promote' || $action === 'demote' || $action === 'demote_soft' || $action === 'scandal_suspend') {
			$db->queryUpdate(array('career_level' => $levelAfter), 'referee', 'id = %d', $refereeId);
			$poolTarget = self::_moveDomesticPool($db, $refereeId, $ref, $ligaId, $action === 'promote');
			if ($poolTarget > 0) $aiLog[] = 'Nationaler Ligapool → Liga-ID ' . $poolTarget;
		}
		if ($suspendDays > 0) {
			$until = getNowAsTimestamp() + $suspendDays * 86400;
			$db->queryUpdate(array('suspended_until' => $until), 'referee', 'id = %d', $refereeId);
		}

		self::_subtractSeasonRatingCounters($db, $refereeId, $saisonId, $ligaId);

		$db->queryInsert(array(
			'referee_id' => $refereeId,
			'saison_id' => $saisonId,
			'liga_id' => $ligaId,
			'matches_rated' => $n,
			'avg_rating' => round($avg, 2),
			'avg_top_rating' => ($avgTop === null) ? null : round($avgTop, 2),
			'top_matches' => $topN,
			'wrong_decisions' => $wrong,
			'var_wrong' => $varWrong,
			'var_total' => $varTotal,
			'league_avg_rating' => ($leagueAvg === null) ? null : round($leagueAvg, 2),
			'action' => $action,
			'level_before' => $levelBefore,
			'level_after' => $levelAfter,
			'suspended_days' => $suspendDays,
			'intl_changed' => $intlChanged,
			'ai_log' => count($aiLog) ? implode("\n", $aiLog) : null,
			'created_at' => getNowAsTimestamp(),
		), 'referee_season_eval');
	}

	/**
	 * Vor Admin-Neulauf: Saison-Punkte wieder anrechnen (wurden beim ersten Lauf abgezogen).
	 */
	private static function _restoreSeasonCountersBeforeReprocess(DbConnection $db, $saisonId, $ligaId) {
		$sql = 'SELECT RMR.referee_id AS rid, SUM(ROUND(RMR.rating*10)) AS s, COUNT(*) AS c FROM referee_match_rating RMR
			INNER JOIN spiel M ON M.id = RMR.spiel_id
			WHERE M.saison_id = ' . (int) $saisonId;
		if ($ligaId > 0) {
			$sql .= ' AND M.liga_id = ' . (int) $ligaId;
		}
		$sql .= ' GROUP BY RMR.referee_id';
		$r = @$db->connection->query($sql);
		if (!$r) {
			return;
		}
		while ($row = $r->fetch_array()) {
			$rid = (int) $row['rid'];
			if ($rid < 1) {
				continue;
			}
			$addP = (int) $row['s'];
			$addC = (int) $row['c'];
			if ($addC < 1) {
				continue;
			}
			$ref = RefereeDataService::getRowById($db, $rid);
			if (!$ref) {
				continue;
			}
			$db->queryUpdate(array(
				'rating_season_points' => (int) $ref['rating_season_points'] + $addP,
				'rating_season_matches' => (int) $ref['rating_season_matches'] + $addC,
			), 'referee', 'id = %d', $rid);
		}
		$r->free();
	}

	private static function _subtractSeasonRatingCounters(DbConnection $db, $refereeId, $saisonId, $ligaId) {
		$sql = 'SELECT SUM(ROUND(RMR.rating*10)) AS s, COUNT(*) AS c FROM referee_match_rating RMR
			INNER JOIN spiel M ON M.id = RMR.spiel_id
			WHERE RMR.referee_id = ' . (int) $refereeId . ' AND M.saison_id = ' . (int) $saisonId;
		if ($ligaId > 0) {
			$sql .= ' AND M.liga_id = ' . (int) $ligaId;
		}
		$r = @$db->connection->query($sql);
		if (!$r || !($row = $r->fetch_array())) {
			if ($r) {
				$r->free();
			}
			return;
		}
		$subP = (int) $row['s'];
		$subC = (int) $row['c'];
		$r->free();
		if ($subC < 1) {
			return;
		}
		$ref = RefereeDataService::getRowById($db, $refereeId);
		if (!$ref) {
			return;
		}
		$newP = max(0, (int) $ref['rating_season_points'] - $subP);
		$newC = max(0, (int) $ref['rating_season_matches'] - $subC);
		$db->queryUpdate(array(
			'rating_season_points' => $newP,
			'rating_season_matches' => $newC,
		), 'referee', 'id = %d', $refereeId);
	}

	/**
	 * @param array<string,mixed> $ref
	 * @return string[]
	 */
	private static function _applyAiEvolution(DbConnection $db, $refereeId, array $ref, $n, $avg, $wrongRatio, $varTotal, $varWrong) {
		$log = array();
		if ($n < 1) {
			return $log;
		}
		$upd = array();
		$eq = (int) $ref['attr_entscheidungsqualitaet'];
		$var = (int) $ref['attr_var_kompetenz'];
		$stress = (int) $ref['attr_stressresistenz'];
		$fair = (int) $ref['attr_fairness'];

		if ($wrongRatio > 0.28 && $n >= 5) {
			$upd['attr_entscheidungsqualitaet'] = max(0, $eq - 2);
			$log[] = 'KI: Entscheidungsqualität −2 (hohe Fehlerquote)';
		} elseif ($wrongRatio < 0.12 && $avg >= 7.2 && $n >= 5) {
			$upd['attr_entscheidungsqualitaet'] = min(100, $eq + 1);
			$log[] = 'KI: Entscheidungsqualität +1 (stabile Leistung)';
		}
		if ($varTotal >= 3) {
			$vr = $varWrong / max(1, $varTotal);
			if ($vr > 0.34) {
				$upd['attr_var_kompetenz'] = max(0, $var - 2);
				$log[] = 'KI: VAR-Kompetenz −2 (VAR-Fehlerquote)';
			} elseif ($vr < 0.12) {
				$upd['attr_var_kompetenz'] = min(100, $var + 1);
				$log[] = 'KI: VAR-Kompetenz +1';
			}
		}
		if ($avg >= 7.5 && $n >= 6) {
			$upd['attr_stressresistenz'] = min(100, $stress + 1);
			$log[] = 'KI: Stressresistenz +1';
		} elseif ($avg < 5.5 && $n >= 4) {
			$upd['attr_stressresistenz'] = max(0, $stress - 1);
			$log[] = 'KI: Stressresistenz −1';
		}
		if ($avg >= 8.0 && $wrongRatio < 0.15) {
			$upd['attr_fairness'] = min(100, $fair + 1);
			$log[] = 'KI: Fairness +1';
		}
		if (count($upd)) {
			$db->queryUpdate($upd, 'referee', 'id = %d', $refereeId);
		}
		return $log;
	}

	private static function _levelUp($c) {
		$m = array('D' => 'C', 'C' => 'B', 'B' => 'A', 'A' => 'A');
		return isset($m[$c]) ? $m[$c] : 'C';
	}

	private static function _levelDown($c) {
		$m = array('A' => 'B', 'B' => 'C', 'C' => 'D', 'D' => 'D');
		return isset($m[$c]) ? $m[$c] : 'C';
	}

	private static function _internationalCategoryDown($category) {
		$map = array('elite'=>'first','first'=>'international','international'=>'none','none'=>'none');
		return isset($map[$category]) ? $map[$category] : 'none';
	}

	private static function _moveDomesticPool(DbConnection $db, $refereeId, array $ref, $processedLeagueId, $promote) {
		$current = (int) ($ref['liga_id'] ?? 0);
		if ($current < 1 || (int) $processedLeagueId !== $current) return 0;
		$r = $db->querySelect('promote_target_league_id,relegate_target_league_id', 'liga', 'id = %d', $current, 1);
		$league = $r ? $r->fetch_array() : null;
		if ($r) $r->free();
		if (!$league) return 0;
		$target = $promote ? (int) ($league['promote_target_league_id'] ?? 0) : (int) ($league['relegate_target_league_id'] ?? 0);
		if ($target > 0 && class_exists('RefereeDataService')) RefereeDataService::syncDomesticLeaguePool($db, $refereeId, $target);
		return $target;
	}

	/**
	 * Manuelle Karriere-Aktion (Admin).
	 */
	public static function adminSetCareerLevel(DbConnection $db, $refereeId, $newLevel) {
		RefereeDataService::ensureSchema($db);
		$ok = array('A', 'B', 'C', 'D');
		if (!in_array($newLevel, $ok, TRUE)) {
			return FALSE;
		}
		$ref = RefereeDataService::getRowById($db, $refereeId);
		if (!$ref) {
			return FALSE;
		}
		$db->queryUpdate(array('career_level' => $newLevel), 'referee', 'id = %d', $refereeId);
		return TRUE;
	}

	public static function adminSuspend(DbConnection $db, $refereeId, $days) {
		RefereeDataService::ensureSchema($db);
		$d = max(1, min(365, (int) $days));
		$until = getNowAsTimestamp() + $d * 86400;
		$db->queryUpdate(array('suspended_until' => $until), 'referee', 'id = %d', $refereeId);
		return TRUE;
	}

	public static function adminClearSuspension(DbConnection $db, $refereeId) {
		RefereeDataService::ensureSchema($db);
		$db->queryUpdate(array('suspended_until' => 0), 'referee', 'id = %d', $refereeId);
		return TRUE;
	}
}
