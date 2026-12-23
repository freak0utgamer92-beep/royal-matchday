<?php
/******************************************************
 * Daten & Textbausteine für die erweiterte Spielvorschau.
 ******************************************************/

class MatchPreviewDataService {

	const STREAK_MIN_GAMES = 3;
	const STREAK_MAX_ITEMS = 5;
	const HISTORY_FOR_STREAKS = 28;
	const H2H_MAX = 5;
	const FORM_MATCHES = 5;

	public static function buildWinProbabilityForecast(DbConnection $db, array $match, array $histHome, array $histGuest) {
		$homeId = isset($match['match_home_id']) ? (int) $match['match_home_id'] : 0;
		$guestId = isset($match['match_guest_id']) ? (int) $match['match_guest_id'] : 0;
		if ($homeId < 1 || $guestId < 1) {
			return null;
		}
		$tr = $db->querySelect(
			'id,strength',
			'verein',
			'id = %d OR id = %d',
			array($homeId, $guestId)
		);
		$strength = array($homeId => 50, $guestId => 50);
		while ($row = $tr->fetch_array()) {
			$tid = (int) (isset($row['id']) ? $row['id'] : 0);
			if ($tid > 0) {
				$strength[$tid] = (int) (isset($row['strength']) ? $row['strength'] : 50);
			}
		}
		$tr->free();

		$homeFormPts = self::formPoints($histHome, $homeId, 5);
		$guestFormPts = self::formPoints($histGuest, $guestId, 5);
		$homeInj = self::countInjuredFirstTeamPlayers($db, $homeId);
		$guestInj = self::countInjuredFirstTeamPlayers($db, $guestId);

		$homeScore = 50.0;
		$homeScore += ((float) $strength[$homeId] - (float) $strength[$guestId]) * 0.85;
		$homeScore += ((float) $homeFormPts - (float) $guestFormPts) * 1.6;
		$homeScore += 5.0; // home advantage
		$homeScore += ((float) $guestInj - (float) $homeInj) * 0.9;
		$homeScore = max(10.0, min(90.0, $homeScore));
		$guestScore = 100.0 - $homeScore;

		$draw = 14.0 + (10.0 - min(10.0, abs($homeScore - 50.0))) * 1.6;
		$draw = max(12.0, min(32.0, $draw));

		$remain = max(0.0, 100.0 - $draw);
		$homeWin = ($homeScore / max(1.0, ($homeScore + $guestScore))) * $remain;
		$guestWin = $remain - $homeWin;

		$homePct = (int) round($homeWin);
		$drawPct = (int) round($draw);
		$guestPct = 100 - $homePct - $drawPct;
		if ($guestPct < 0) {
			$guestPct = 0;
			$drawPct = max(0, 100 - $homePct);
		}

		$type = 'open';
		if (abs($homePct - $guestPct) >= 22) {
			$type = 'favorite';
		} elseif (abs($homePct - $guestPct) >= 10) {
			$type = 'upset';
		}

		return array(
			'home_pct' => $homePct,
			'draw_pct' => $drawPct,
			'guest_pct' => $guestPct,
			'type' => $type,
			'home_form_points' => $homeFormPts,
			'guest_form_points' => $guestFormPts,
			'home_injuries' => $homeInj,
			'guest_injuries' => $guestInj
		);
	}

	private static function formPoints(array $matchesNewestFirst, $teamId, $n) {
		$slice = array_slice($matchesNewestFirst, 0, (int) $n);
		$pts = 0;
		foreach ($slice as $m) {
			$r = self::resultForTeam($m, $teamId);
			if ($r === 'W') $pts += 3;
			elseif ($r === 'D') $pts += 1;
		}
		return $pts;
	}

	private static function countInjuredFirstTeamPlayers(DbConnection $db, $teamId) {
		$r = $db->querySelect(
			'COUNT(*) AS c',
			'spieler',
			"verein_id = %d AND status = '1' AND verletzt > 0 AND (team_type = 'first' OR team_type IS NULL OR team_type = '')",
			(int) $teamId,
			1
		);
		$row = $r ? $r->fetch_array() : null;
		if ($r) { $r->free(); }
		return (int) ($row ? $row['c'] : 0);
	}

	/**
	 * Liga-ID für Wetter/Vorschau: aus Saison, sonst Heimverein.
	 */
	public static function resolveLeagueIdForMatch(DbConnection $db, array $match) {
		$seasonId = isset($match['match_season_id']) ? (int) $match['match_season_id'] : 0;
		if ($seasonId > 0) {
			$r = $db->querySelect('liga_id', 'saison', 'id = %d', $seasonId, 1);
			$row = $r->fetch_array();
			$r->free();
			if ($row && (int) $row['liga_id'] > 0) {
				return (int) $row['liga_id'];
			}
		}
		$homeId = isset($match['match_home_id']) ? (int) $match['match_home_id'] : 0;
		if ($homeId > 0) {
			$r = $db->querySelect('liga_id', 'verein', 'id = %d', $homeId, 1);
			$row = $r->fetch_array();
			$r->free();
			if ($row && (int) $row['liga_id'] > 0) {
				return (int) $row['liga_id'];
			}
		}
		return 0;
	}

	public static function appendCompetitionSql(&$whereCondition, array &$parameters, array $match) {
		if (!empty($match['match_season_id'])) {
			$whereCondition .= ' AND M.saison_id = %d';
			$parameters[] = (int) $match['match_season_id'];
		} elseif (isset($match['match_cup_name']) && strlen((string) $match['match_cup_name'])) {
			$whereCondition .= ' AND M.pokalname = \'%s\'';
			$parameters[] = $match['match_cup_name'];
		} else {
			$whereCondition .= ' AND M.spieltyp = \'Freundschaft\'';
		}
	}

	public static function getMatchesForTeam(WebSoccer $websoccer, DbConnection $db, array $match, $teamId, $limit, $orderDesc = TRUE) {
		$whereCondition = 'M.berechnet = 1 AND (HOME.id = %d OR GUEST.id = %d)';
		$parameters = array((int) $teamId, (int) $teamId);
		self::appendCompetitionSql($whereCondition, $parameters, $match);
		$whereCondition .= $orderDesc ? ' ORDER BY M.datum DESC' : ' ORDER BY M.datum ASC';
		return MatchesDataService::getMatchesByCondition($websoccer, $db, $whereCondition, $parameters, (int) $limit);
	}

	public static function getHeadToHeadMatches(WebSoccer $websoccer, DbConnection $db, array $match, $homeId, $guestId) {
		$whereCondition = 'M.berechnet = 1 AND ((M.home_verein = %d AND M.gast_verein = %d) OR (M.home_verein = %d AND M.gast_verein = %d))';
		$parameters = array((int) $homeId, (int) $guestId, (int) $guestId, (int) $homeId);
		self::appendCompetitionSql($whereCondition, $parameters, $match);
		$whereCondition .= ' ORDER BY M.datum DESC';
		return MatchesDataService::getMatchesByCondition($websoccer, $db, $whereCondition, $parameters, self::H2H_MAX);
	}

	public static function resultForTeam(array $m, $teamId) {
		$teamId = (int) $teamId;
		$isHome = ((int) $m['home_id'] === $teamId);
		$hg = (int) $m['home_goals'];
		$gg = (int) $m['guest_goals'];
		if ($hg === $gg) {
			return 'D';
		}
		if ($isHome) {
			return ($hg > $gg) ? 'W' : 'L';
		}
		return ($gg > $hg) ? 'W' : 'L';
	}

	public static function goalsFor(array $m, $teamId) {
		return ((int) $m['home_id'] === (int) $teamId) ? (int) $m['home_goals'] : (int) $m['guest_goals'];
	}

	public static function goalsAgainst(array $m, $teamId) {
		return ((int) $m['home_id'] === (int) $teamId) ? (int) $m['guest_goals'] : (int) $m['home_goals'];
	}

	/** Aktuelle Serie ohne Sieg (von letztem Spiel rückwärts gezählt). */
	public static function countWinlessStreak(array $matchesNewestFirst, $teamId) {
		$n = 0;
		foreach ($matchesNewestFirst as $m) {
			if (self::resultForTeam($m, $teamId) === 'W') {
				break;
			}
			$n++;
		}
		return $n;
	}

	/** Spiele der letzten n mit mindestens 2 Gegentoren. */
	public static function countDefensiveLeaksLastN(array $matchesNewestFirst, $teamId, $n) {
		$slice = array_slice($matchesNewestFirst, 0, $n);
		$c = 0;
		foreach ($slice as $m) {
			if (self::goalsAgainst($m, $teamId) >= 2) {
				$c++;
			}
		}
		return $c;
	}

	public static function countConsecutiveScoringGames(array $matchesNewestFirst, $teamId) {
		return self::_runWhileGoalsFor($matchesNewestFirst, $teamId, function ($g) {
			return $g >= 1;
		});
	}

	/**
	 * Tabellenplätze und Teamanzahl (Liga), sonst Nullen.
	 *
	 * @return array homeRank, guestRank, teamCount
	 */
	public static function getLeagueTableMeta(WebSoccer $websoccer, DbConnection $db, array $match) {
		$homeRank = 0;
		$guestRank = 0;
		$teamCount = 0;
		$seasonId = isset($match['match_season_id']) ? (int) $match['match_season_id'] : 0;
		if ($seasonId < 1 || (!isset($match['match_type']) || $match['match_type'] !== 'league')) {
			return array('homeRank' => 0, 'guestRank' => 0, 'teamCount' => 0);
		}
		$teams = TeamsDataService::getTeamsOfSeasonOrderedByTableCriteria($websoccer, $db, $seasonId, NULL);
		$teamCount = count($teams);
		$homeId = (int) $match['match_home_id'];
		$guestId = (int) $match['match_guest_id'];
		$ix = 1;
		foreach ($teams as $t) {
			if ((int) $t['id'] === $homeId) {
				$homeRank = $ix;
			}
			if ((int) $t['id'] === $guestId) {
				$guestRank = $ix;
			}
			$ix++;
		}
		return array('homeRank' => $homeRank, 'guestRank' => $guestRank, 'teamCount' => $teamCount);
	}

	/**
	 * Tabellenplätze (1 = Tabellenführer), nur bei Ligasaison mit Statistik.
	 *
	 * @return array homeRank,guestRank (0 = unbekannt)
	 */
	public static function getLeagueRanks(WebSoccer $websoccer, DbConnection $db, array $match) {
		$m = self::getLeagueTableMeta($websoccer, $db, $match);
		return array('homeRank' => $m['homeRank'], 'guestRank' => $m['guestRank']);
	}

	/**
	 * Verein + Manager-Kontext für die Spielvorschau (nur echte User-Teams).
	 *
	 * @return array|null user_id, popularity (Fanbeliebtheit aus user, 0–100), interim (bool), budget
	 */
	public static function getClubManagerPreviewContext(DbConnection $db, $teamId) {
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return NULL;
		}
		$r = $db->querySelect(
			'C.user_id, C.finanz_budget, C.interimmanager, U.fanbeliebtheit',
			'verein AS C LEFT JOIN user AS U ON U.id = C.user_id',
			'C.id = %d',
			$teamId,
			1
		);
		$row = $r->fetch_array();
		$r->free();
		if (!$row || !isset($row['user_id']) || (int) $row['user_id'] < 1) {
			return NULL;
		}
		$pop = isset($row['fanbeliebtheit']) ? (int) $row['fanbeliebtheit'] : 50;
		$interim = isset($row['interimmanager']) && ($row['interimmanager'] === '1' || $row['interimmanager'] === 1);
		$budget = (isset($row['finanz_budget']) && $row['finanz_budget'] !== NULL) ? (int) $row['finanz_budget'] : 0;
		return array(
			'user_id' => (int) $row['user_id'],
			'popularity' => $pop,
			'interim' => $interim,
			'budget' => $budget,
		);
	}

	/** Serie von Niederlagen vom letzten Spiel rückwärts. */
	public static function countLossStreak(array $matchesNewestFirst, $teamId) {
		$n = 0;
		foreach ($matchesNewestFirst as $m) {
			if (self::resultForTeam($m, $teamId) === 'L') {
				$n++;
			} else {
				break;
			}
		}
		return $n;
	}

	/**
	 * Letzte N Ergebnisse als Liste 'W','D','L' — chronologisch vom ältesten zum neuesten (Links→Rechts in der UI).
	 */
	public static function getFormSequence(array $matchesNewestFirst, $teamId, $n = 5) {
		$slice = array_slice($matchesNewestFirst, 0, $n);
		$slice = array_reverse($slice);
		$seq = array();
		foreach ($slice as $m) {
			$seq[] = self::resultForTeam($m, $teamId);
		}
		return $seq;
	}

	public static function formSymbols(array $results) {
		$map = array('W' => '✅', 'D' => '➖', 'L' => '❌');
		$out = array();
		foreach ($results as $r) {
			$out[] = isset($map[$r]) ? $map[$r] : '?';
		}
		return $out;
	}

	/**
	 * Form-Kurzstring für Vorschau-Platzhalter {form1}/{form2} (letzte N Spiele).
	 */
	public static function formatFormSdn(I18n $i18n, array $matchesNewestFirst, $teamId, $n = 5) {
		$c = self::countResultsInLastN($matchesNewestFirst, $teamId, $n);
		if ($c['played'] < 1) {
			return $i18n->getMessage('matchpreview_placeholder_form_empty');
		}
		return $c['w'] . '-' . $c['d'] . '-' . $c['l'] . ' ' . $i18n->getMessage('matchpreview_placeholder_form_legend');
	}

	/**
	 * Eine markante Serie als Satz (aus Serien-Berechnung), sonst neutrale Kurzform.
	 */
	public static function getPrimaryStreakPhrase(I18n $i18n, array $matchesNewestFirst, $teamId) {
		$st = self::computeStreaks($i18n, $matchesNewestFirst, $teamId);
		if (count($st['positive'])) {
			return $st['positive'][0]['text'];
		}
		if (count($st['negative'])) {
			return $st['negative'][0]['text'];
		}
		return $i18n->getMessage('matchpreview_placeholder_serie_none');
	}

	public static function countResultsInLastN(array $matchesNewestFirst, $teamId, $n = 5) {
		$slice = array_slice($matchesNewestFirst, 0, $n);
		$w = $d = $l = 0;
		foreach ($slice as $m) {
			$r = self::resultForTeam($m, $teamId);
			if ($r === 'W') {
				$w++;
			} elseif ($r === 'D') {
				$d++;
			} else {
				$l++;
			}
		}
		return array('w' => $w, 'd' => $d, 'l' => $l, 'played' => count($slice));
	}

	/**
	 * @return array positive, negative — je bis STREAK_MAX_ITEMS Einträge mit keys: icon, text_class, message_id, message_args
	 */
	public static function computeStreaks(I18n $i18n, array $matchesNewestFirst, $teamId) {
		$positive = array();
		$negative = array();
		if (!count($matchesNewestFirst)) {
			return array('positive' => $positive, 'negative' => $negative);
		}

		$runUnbeaten = self::_runWhile($matchesNewestFirst, $teamId, function ($r) {
			return ($r === 'W' || $r === 'D');
		});
		if ($runUnbeaten >= self::STREAK_MIN_GAMES) {
			$positive[] = self::_streakItem($runUnbeaten, TRUE, 'matchpreview_streak_unbeaten', array($runUnbeaten));
		}

		$runWins = self::_runWhile($matchesNewestFirst, $teamId, function ($r) {
			return ($r === 'W');
		});
		if ($runWins >= self::STREAK_MIN_GAMES) {
			$positive[] = self::_streakItem($runWins, TRUE, 'matchpreview_streak_wins_row', array($runWins));
		}

		$runScoring = self::_runWhileGoalsFor($matchesNewestFirst, $teamId, function ($g) {
			return $g >= 1;
		});
		if ($runScoring >= self::STREAK_MIN_GAMES) {
			$positive[] = self::_streakItem($runScoring, TRUE, 'matchpreview_streak_scored', array($runScoring));
		}

		$runClean = self::_runWhileGoalsAgainst($matchesNewestFirst, $teamId, function ($ga) {
			return $ga === 0;
		});
		if ($runClean >= self::STREAK_MIN_GAMES) {
			$positive[] = self::_streakItem($runClean, TRUE, 'matchpreview_streak_clean_sheet', array($runClean));
		}

		$runWinless = self::_runWhile($matchesNewestFirst, $teamId, function ($r) {
			return ($r !== 'W');
		});
		if ($runWinless >= self::STREAK_MIN_GAMES) {
			$negative[] = self::_streakItem($runWinless, FALSE, 'matchpreview_streak_winless', array($runWinless));
		}

		$runConcede = self::_runWhileGoalsAgainst($matchesNewestFirst, $teamId, function ($ga) {
			return $ga >= 1;
		});
		if ($runConcede >= self::STREAK_MIN_GAMES) {
			$negative[] = self::_streakItem($runConcede, FALSE, 'matchpreview_streak_conceded', array($runConcede));
		}

		$runNoGoal = self::_runWhileGoalsFor($matchesNewestFirst, $teamId, function ($g) {
			return $g === 0;
		});
		if ($runNoGoal >= self::STREAK_MIN_GAMES) {
			$negative[] = self::_streakItem($runNoGoal, FALSE, 'matchpreview_streak_scoreless', array($runNoGoal), TRUE);
		}

		$runTwoPlus = self::_runWhileGoalsAgainst($matchesNewestFirst, $teamId, function ($ga) {
			return $ga >= 2;
		});
		if ($runTwoPlus >= self::STREAK_MIN_GAMES) {
			$negative[] = self::_streakItem($runTwoPlus, FALSE, 'matchpreview_streak_conceded2plus', array($runTwoPlus));
		}

		usort($positive, function ($a, $b) {
			return (int) $b['_len'] - (int) $a['_len'];
		});
		usort($negative, function ($a, $b) {
			return (int) $b['_len'] - (int) $a['_len'];
		});
		$positive = array_slice($positive, 0, self::STREAK_MAX_ITEMS);
		$negative = array_slice($negative, 0, self::STREAK_MAX_ITEMS);
		foreach ($positive as &$p) {
			unset($p['_len']);
			$p['text'] = $i18n->getMessage($p['message_id'], $p['message_args']);
		}
		foreach ($negative as &$n) {
			unset($n['_len']);
			$n['text'] = $i18n->getMessage($n['message_id'], $n['message_args']);
		}
		return array('positive' => $positive, 'negative' => $negative);
	}

	private static function _streakItem($len, $isPositive, $msgId, $args, $boredIcon = FALSE) {
		$icon = '✅';
		$textClass = 'text-success';
		if ($isPositive) {
			if ($len >= 5) {
				$icon = '🔥';
			}
		} else {
			if ($boredIcon) {
				$icon = '🥱';
				$textClass = 'text-warning';
			} elseif ($len >= 5) {
				$icon = '🔻';
				$textClass = 'text-error';
			} else {
				$icon = '🚨';
				$textClass = 'text-error';
			}
		}
		return array(
			'icon' => $icon,
			'text_class' => $textClass,
			'message_id' => $msgId,
			'message_args' => $args,
			'_len' => (int) $len,
		);
	}

	private static function _runWhile(array $matchesNewestFirst, $teamId, $pred) {
		$n = 0;
		foreach ($matchesNewestFirst as $m) {
			$r = self::resultForTeam($m, $teamId);
			if (!$pred($r)) {
				break;
			}
			$n++;
		}
		return $n;
	}

	private static function _runWhileGoalsFor(array $matchesNewestFirst, $teamId, $pred) {
		$n = 0;
		foreach ($matchesNewestFirst as $m) {
			if (!$pred(self::goalsFor($m, $teamId))) {
				break;
			}
			$n++;
		}
		return $n;
	}

	private static function _runWhileGoalsAgainst(array $matchesNewestFirst, $teamId, $pred) {
		$n = 0;
		foreach ($matchesNewestFirst as $m) {
			if (!$pred(self::goalsAgainst($m, $teamId))) {
				break;
			}
			$n++;
		}
		return $n;
	}

	public static function summarizeH2h(array $h2hNewestFirst, $upcomingHomeId, $homeName, $guestName) {
		$upcomingHomeId = (int) $upcomingHomeId;
		$wHome = $d = $wGuest = $goalsHome = $goalsGuest = 0;
		$n = count($h2hNewestFirst);
		foreach ($h2hNewestFirst as $m) {
			$r = self::resultForTeam($m, $upcomingHomeId);
			if ($r === 'W') {
				$wHome++;
			} elseif ($r === 'D') {
				$d++;
			} else {
				$wGuest++;
			}
			$goalsHome += self::goalsFor($m, $upcomingHomeId);
			$goalsGuest += self::goalsAgainst($m, $upcomingHomeId);
		}
		return array(
			'total' => $n,
			'wins_home' => $wHome,
			'draws' => $d,
			'wins_guest' => $wGuest,
			'goals_home' => $goalsHome,
			'goals_guest' => $goalsGuest,
			'home_name' => $homeName,
			'guest_name' => $guestName,
		);
	}

	public static function buildStoryParagraphs(I18n $i18n, DbConnection $db, array $match, array $ranks, array $histHome, array $histGuest, array $h2hSummary, $leagueTeamCount = 0) {
		$fingerprint = self::previewStoryFingerprint($db, $match, $ranks, $histHome, $histGuest, $h2hSummary, $leagueTeamCount);
		$mid = (int) ($match['match_id'] ?? 0);
		if (class_exists('MatchPreviewTextService') && $mid > 0 && strlen($fingerprint) === 32) {
			$cached = MatchPreviewTextService::getCachedStoryParagraphs($db, $mid, $fingerprint);
			if (is_array($cached) && count($cached) > 0) {
				return self::_mergeAbsenceStoryLines($i18n, $db, $match, $cached);
			}
		}
		if (class_exists('MatchPreviewTextService')) {
			$fromDb = MatchPreviewTextService::composeStoryParagraphs($db, $i18n, $match, $ranks, $histHome, $histGuest, $h2hSummary, $leagueTeamCount);
			if (is_array($fromDb) && count($fromDb) > 0) {
				if ($mid > 0 && strlen($fingerprint) === 32) {
					MatchPreviewTextService::setCachedStoryParagraphs($db, $mid, $fingerprint, $fromDb);
				}
				return self::_mergeAbsenceStoryLines($i18n, $db, $match, $fromDb);
			}
		}
		$legacy = self::buildStoryParagraphsLegacy($i18n, $match, $ranks, $histHome, $histGuest, $h2hSummary);
		if (is_array($legacy) && count($legacy) > 0 && $mid > 0 && strlen($fingerprint) === 32 && class_exists('MatchPreviewTextService')) {
			MatchPreviewTextService::setCachedStoryParagraphs($db, $mid, $fingerprint, $legacy);
		}
		return self::_mergeAbsenceStoryLines($i18n, $db, $match, is_array($legacy) ? $legacy : array());
	}

	/**
	 * Verletzte / gesperrte Profis ergänzen (nicht im Story-Cache, damit Sperr-Status immer aktuell bleibt).
	 *
	 * @param array<int,string> $paragraphs
	 * @return array<int,string>
	 */
	private static function _mergeAbsenceStoryLines(I18n $i18n, DbConnection $db, array $match, array $paragraphs) {
		$extra = self::_buildAbsenceStoryLines($i18n, $db, $match);
		if (!count($extra)) {
			return $paragraphs;
		}
		return array_merge($paragraphs, $extra);
	}

	/**
	 * @return array<int,string>
	 */
	private static function _buildAbsenceStoryLines(I18n $i18n, DbConnection $db, array $match) {
		$lines = array();
		$raw = isset($match['match_spieltyp_raw']) ? (string) $match['match_spieltyp_raw'] : '';
		$isPokal = ($raw === 'Pokalspiel');
		$sides = array(
			array((int) ($match['match_home_id'] ?? 0), trim((string) ($match['match_home_name'] ?? ''))),
			array((int) ($match['match_guest_id'] ?? 0), trim((string) ($match['match_guest_name'] ?? ''))),
		);
		foreach ($sides as $side) {
			$tid = (int) $side[0];
			$tname = (string) $side[1];
			if ($tid < 1 || $tname === '') {
				continue;
			}
			$parts = self::_unavailablePlayerLabelsForPreview($i18n, $db, $tid, $isPokal);
			if (!count($parts)) {
				continue;
			}
			$lines[] = $i18n->getMessage('matchpreview_story_team_absences', array($tname, implode(', ', $parts)));
		}
		return $lines;
	}

	/**
	 * @return array<int,string>
	 */
	private static function _unavailablePlayerLabelsForPreview(I18n $i18n, DbConnection $db, $teamId, $isPokal) {
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return array();
		}
		$where = 'verein_id = %d AND status = \'1\' AND team_type = \'first\' AND (verletzt > 0 OR gesperrt > 0';
		$params = array($teamId);
		if ($isPokal) {
			$where .= ' OR gesperrt_cups > 0';
		}
		$where .= ') ORDER BY verletzt DESC, gesperrt DESC, nachname ASC, vorname ASC';
		$res = $db->querySelect('vorname, nachname, kunstname, verletzt, gesperrt, gesperrt_cups', 'spieler', $where, $params, 40);
		$out = array();
		while ($row = $res->fetch_array()) {
			$disp = self::_displayPlayerNameFromRow($row);
			if ($disp === '') {
				continue;
			}
			$bits = array();
			if ((int) ($row['verletzt'] ?? 0) > 0) {
				$bits[] = $i18n->getMessage('matchpreview_absence_injured');
			}
			if ((int) ($row['gesperrt'] ?? 0) > 0) {
				$bits[] = $i18n->getMessage('matchpreview_absence_league');
			}
			if ($isPokal && (int) ($row['gesperrt_cups'] ?? 0) > 0) {
				$bits[] = $i18n->getMessage('matchpreview_absence_cup');
			}
			if (!count($bits)) {
				continue;
			}
			$out[] = $disp . ' (' . implode(', ', $bits) . ')';
		}
		$res->free();
		return $out;
	}

	private static function _displayPlayerNameFromRow(array $row) {
		$k = trim((string) ($row['kunstname'] ?? ''));
		if ($k !== '') {
			return $k;
		}
		return trim(trim((string) ($row['vorname'] ?? '')) . ' ' . trim((string) ($row['nachname'] ?? '')));
	}

	/**
	 * Änderungen an Tabellenstand, Form und Vereinskontext → neue Story; gleicher Stand → gleicher Fingerprint (Reload).
	 *
	 * @return string 32-char md5
	 */
	private static function previewStoryFingerprint(DbConnection $db, array $match, array $ranks, array $histHome, array $histGuest, array $h2hSummary, $leagueTeamCount) {
		$hid = isset($match['match_home_id']) ? (int) $match['match_home_id'] : 0;
		$gid = isset($match['match_guest_id']) ? (int) $match['match_guest_id'] : 0;
		$idsH = array();
		foreach (array_slice($histHome, 0, 12) as $m) {
			$idsH[] = isset($m['id']) ? (int) $m['id'] : 0;
		}
		$idsG = array();
		foreach (array_slice($histGuest, 0, 12) as $m) {
			$idsG[] = isset($m['id']) ? (int) $m['id'] : 0;
		}
		$ctxH = $hid > 0 ? self::getClubManagerPreviewContext($db, $hid) : NULL;
		$ctxG = $gid > 0 ? self::getClubManagerPreviewContext($db, $gid) : NULL;
		$sigH = $ctxH ? array((int) $ctxH['popularity'], (int) $ctxH['budget'], !empty($ctxH['interim']) ? 1 : 0) : null;
		$sigG = $ctxG ? array((int) $ctxG['popularity'], (int) $ctxG['budget'], !empty($ctxG['interim']) ? 1 : 0) : null;
		$payload = array(
			'v' => 2,
			'mid' => (int) ($match['match_id'] ?? 0),
			'mtype' => isset($match['match_type']) ? (string) $match['match_type'] : '',
			'hr' => (int) $ranks['homeRank'],
			'gr' => (int) $ranks['guestRank'],
			'ltc' => (int) $leagueTeamCount,
			'h2h' => array(
				(int) $h2hSummary['total'],
				(int) $h2hSummary['wins_home'],
				(int) $h2hSummary['draws'],
				(int) $h2hSummary['wins_guest'],
			),
			'idsH' => $idsH,
			'idsG' => $idsG,
			'clubH' => $sigH,
			'clubG' => $sigG,
		);
		return md5(json_encode($payload));
	}

	public static function buildStoryParagraphsLegacy(I18n $i18n, array $match, array $ranks, array $histHome, array $histGuest, array $h2hSummary) {
		$lines = array();
		$hn = $match['match_home_name'];
		$gn = $match['match_guest_name'];
		$hr = (int) $ranks['homeRank'];
		$gr = (int) $ranks['guestRank'];

		// Favorit nach Tabellenplatz (nur Liga, beide Plätze bekannt)
		if ($hr > 0 && $gr > 0 && abs($hr - $gr) >= 2) {
			if ($hr < $gr) {
				$lines[] = $i18n->getMessage('matchpreview_story_favorite', array($hn, $gn));
			} elseif ($gr < $hr) {
				$lines[] = $i18n->getMessage('matchpreview_story_favorite', array($gn, $hn));
			}
		}

		$fh = self::countResultsInLastN($histHome, $match['match_home_id'], self::FORM_MATCHES);
		$fg = self::countResultsInLastN($histGuest, $match['match_guest_id'], self::FORM_MATCHES);
		if ($fh['played'] >= 3 && $fg['played'] >= 3) {
			if ($fh['w'] >= 4 && $fg['l'] >= 3) {
				$lines[] = $i18n->getMessage('matchpreview_story_form_strong_weak', array($hn, $gn));
			} elseif ($fg['w'] >= 4 && $fh['l'] >= 3) {
				$lines[] = $i18n->getMessage('matchpreview_story_form_strong_weak', array($gn, $hn));
			} elseif ($fh['w'] >= 3 && $fh['l'] === 0 && $fg['w'] < 2 && $fg['l'] >= 2) {
				$lines[] = $i18n->getMessage('matchpreview_story_form_strong_weak', array($hn, $gn));
			} elseif ($fg['w'] >= 3 && $fg['l'] === 0 && $fh['w'] < 2 && $fh['l'] >= 2) {
				$lines[] = $i18n->getMessage('matchpreview_story_form_strong_weak', array($gn, $hn));
			}
		}

		// Defensive Trends
		$defH = self::countDefensiveLeaksLastN($histHome, $match['match_home_id'], self::FORM_MATCHES);
		$defG = self::countDefensiveLeaksLastN($histGuest, $match['match_guest_id'], self::FORM_MATCHES);
		if ($defG >= 3 && $defH < 3) {
			$lines[] = $i18n->getMessage('matchpreview_story_def_weak', $gn);
		} elseif ($defH >= 3 && $defG < 3) {
			$lines[] = $i18n->getMessage('matchpreview_story_def_weak', $hn);
		}

		if ($h2hSummary['total'] >= 2) {
			$lines[] = $i18n->getMessage('matchpreview_story_h2h', array(
				(string) $h2hSummary['total'],
				$h2hSummary['home_name'],
				(string) $h2hSummary['wins_home'],
				(string) $h2hSummary['draws'],
				$h2hSummary['guest_name'],
				(string) $h2hSummary['wins_guest'],
			));
		}

		$scrH = self::_runWhileGoalsFor($histHome, $match['match_home_id'], function ($g) {
			return $g >= 1;
		});
		if ($scrH >= 6) {
			$lines[] = $i18n->getMessage('matchpreview_story_scoring_run', $hn, (string) $scrH);
		}
		$scrG = self::_runWhileGoalsFor($histGuest, $match['match_guest_id'], function ($g) {
			return $g >= 1;
		});
		if ($scrG >= 6) {
			$lines[] = $i18n->getMessage('matchpreview_story_scoring_run', $gn, (string) $scrG);
		}

		$lines = array_values(array_unique($lines));
		if (!count($lines)) {
			$lines[] = $i18n->getMessage('matchpreview_story_neutral', $hn, $gn);
		}
		$lines[] = $i18n->getMessage('matchpreview_story_disclaimer');
		return $lines;
	}

	private static function _playerDisplayName(array $row) {
		$p = isset($row['pseudonym']) ? trim((string) $row['pseudonym']) : '';
		if (strlen($p)) {
			return $p;
		}
		$fn = isset($row['vorname']) ? trim((string) $row['vorname']) : '';
		$ln = isset($row['nachname']) ? trim((string) $row['nachname']) : '';
		return trim($fn . ' ' . $ln);
	}

	/**
	 * @return array scorer, assist, form (each null or array name, value, label_args)
	 */
	public static function getTopPlayersLastMatches(WebSoccer $websoccer, DbConnection $db, array $match, $teamId, $lastN = 5) {
		$teamId = (int) $teamId;
		$empty = array('scorer' => NULL, 'assist' => NULL, 'form' => NULL, 'featured' => NULL);
		if ($teamId < 1) {
			return $empty;
		}
		$hist = self::getMatchesForTeam($websoccer, $db, $match, $teamId, $lastN, TRUE);
		$ids = array();
		foreach ($hist as $m) {
			$ids[] = (int) $m['id'];
		}
		if (!count($ids)) {
			return $empty;
		}
		$in = implode(',', $ids);

		$scorer = NULL;
		$q1 = 'SELECT P.vorname, P.nachname, P.kunstname AS pseudonym, SUM(S.tore) AS g FROM spiel_berechnung S '
			. 'INNER JOIN spieler P ON P.id = S.spieler_id '
			. 'WHERE S.team_id = ' . $teamId . ' AND S.spiel_id IN (' . $in . ') '
			. 'GROUP BY S.spieler_id HAVING g > 0 ORDER BY g DESC LIMIT 1';
		$r = @$db->connection->query($q1);
		if ($r && ($row = $r->fetch_array())) {
			$scorer = array(
				'name' => self::_playerDisplayName($row),
				'goals' => (int) $row['g'],
			);
			$r->free();
		} elseif ($r) {
			$r->free();
		}

		$assist = NULL;
		$q2 = 'SELECT P.vorname, P.nachname, P.kunstname AS pseudonym, SUM(S.assists) AS a FROM spiel_berechnung S '
			. 'INNER JOIN spieler P ON P.id = S.spieler_id '
			. 'WHERE S.team_id = ' . $teamId . ' AND S.spiel_id IN (' . $in . ') '
			. 'GROUP BY S.spieler_id HAVING a > 0 ORDER BY a DESC LIMIT 1';
		$r = @$db->connection->query($q2);
		if ($r && ($row = $r->fetch_array())) {
			$assist = array(
				'name' => self::_playerDisplayName($row),
				'assists' => (int) $row['a'],
			);
			$r->free();
		} elseif ($r) {
			$r->free();
		}

		$form = NULL;
		$q3 = 'SELECT P.vorname, P.nachname, P.kunstname AS pseudonym, AVG(S.note) AS avn, COUNT(*) AS cnt FROM spiel_berechnung S '
			. 'INNER JOIN spieler P ON P.id = S.spieler_id '
			. 'WHERE S.team_id = ' . $teamId . ' AND S.spiel_id IN (' . $in . ') AND S.minuten_gespielt > 0 AND S.note > 0 '
			. 'GROUP BY S.spieler_id HAVING cnt >= 2 AND avn >= 6.5 ORDER BY avn DESC LIMIT 1';
		$r = @$db->connection->query($q3);
		if ($r && ($row = $r->fetch_array())) {
			$form = array(
				'name' => self::_playerDisplayName($row),
				'avg_grade' => round((float) $row['avn'], 2),
			);
			$r->free();
		} elseif ($r) {
			$r->free();
		}

		$featured = NULL;
		$q4 = 'SELECT P.id, P.vorname, P.nachname, P.kunstname AS pseudonym, P.picture, P.position_main, P.w_staerke, '
			. 'COUNT(*) AS games, COALESCE(SUM(S.tore),0) AS goals, COALESCE(SUM(S.assists),0) AS assists, AVG(NULLIF(S.note,0)) AS avn '
			. 'FROM spiel_berechnung S INNER JOIN spieler P ON P.id = S.spieler_id '
			. 'WHERE S.team_id = ' . $teamId . ' AND S.spiel_id IN (' . $in . ') AND S.minuten_gespielt > 0 '
			. 'GROUP BY S.spieler_id ORDER BY (COALESCE(SUM(S.tore),0) * 5 + COALESCE(SUM(S.assists),0) * 3 + COALESCE(AVG(NULLIF(S.note,0)),0)) DESC LIMIT 1';
		$r = @$db->connection->query($q4);
		if ($r && ($row = $r->fetch_array())) {
			$featured = array(
				'id' => (int) $row['id'],
				'name' => self::_playerDisplayName($row),
				'picture' => (string) ($row['picture'] ?? ''),
				'position' => (string) ($row['position_main'] ?? ''),
				'strength' => (int) ($row['w_staerke'] ?? 0),
				'games' => (int) ($row['games'] ?? 0),
				'goals' => (int) ($row['goals'] ?? 0),
				'assists' => (int) ($row['assists'] ?? 0),
				'avg_grade' => round((float) ($row['avn'] ?? 0), 2),
			);
			$r->free();
		} elseif ($r) {
			$r->free();
		}

		return array('scorer' => $scorer, 'assist' => $assist, 'form' => $form, 'featured' => $featured);
	}

	/**
	 * Kompakte, nachvollziehbare Formwerte für die sichtbare Vorschau.
	 */
	public static function buildFormMetrics(DbConnection $db, array $matchesNewestFirst, $teamId, $limit = 5) {
		$teamId = (int) $teamId;
		$slice = array_slice($matchesNewestFirst, 0, (int) $limit);
		$points = $goalsFor = $goalsAgainst = 0;
		$matchIds = array();
		foreach ($slice as $m) {
			$result = self::resultForTeam($m, $teamId);
			$points += ($result === 'W') ? 3 : (($result === 'D') ? 1 : 0);
			$goalsFor += self::goalsFor($m, $teamId);
			$goalsAgainst += self::goalsAgainst($m, $teamId);
			if (!empty($m['id'])) {
				$matchIds[] = (int) $m['id'];
			}
		}
		$avgGrade = 0.0;
		if (count($matchIds)) {
			$sql = 'SELECT AVG(note) AS avn FROM spiel_berechnung WHERE team_id = ' . $teamId
				. ' AND spiel_id IN (' . implode(',', $matchIds) . ') AND minuten_gespielt > 0 AND note > 0';
			$res = @$db->connection->query($sql);
			if ($res && ($row = $res->fetch_array())) {
				$avgGrade = round((float) ($row['avn'] ?? 0), 2);
				$res->free();
			} elseif ($res) {
				$res->free();
			}
		}
		return array(
			'played' => count($slice),
			'points' => $points,
			'goals_for' => $goalsFor,
			'goals_against' => $goalsAgainst,
			'avg_grade' => $avgGrade,
			'sequence' => self::getFormSequence($matchesNewestFirst, $teamId, $limit),
		);
	}

	/**
	 * Öffentliche Ausfälle samt grober Gewichtung an der stärksten verfügbaren Elf.
	 */
	public static function getPreviewAbsences(DbConnection $db, $teamId, $isCup = FALSE) {
		$teamId = (int) $teamId;
		$where = "verein_id = %d AND status = '1' AND (team_type = 'first' OR team_type IS NULL OR team_type = '') AND (verletzt > 0 OR gesperrt > 0";
		if ($isCup) {
			$where .= ' OR gesperrt_cups > 0';
		}
		$where .= ') ORDER BY w_staerke DESC, nachname ASC';
		$res = $db->querySelect('id,vorname,nachname,kunstname,picture,position_main,w_staerke,verletzt,gesperrt,gesperrt_cups', 'spieler', $where, $teamId, 40);
		$players = array();
		$missingStrengths = array();
		while ($row = $res->fetch_array()) {
			$reason = ((int) ($row['verletzt'] ?? 0) > 0) ? 'verletzt' : 'gesperrt';
			if ($isCup && (int) ($row['gesperrt_cups'] ?? 0) > 0 && (int) ($row['verletzt'] ?? 0) < 1) {
				$reason = 'für den Pokal gesperrt';
			}
			$strength = (int) ($row['w_staerke'] ?? 0);
			$missingStrengths[] = $strength;
			$players[] = array(
				'id' => (int) $row['id'],
				'name' => self::_playerDisplayName($row),
				'picture' => (string) ($row['picture'] ?? ''),
				'position' => (string) ($row['position_main'] ?? ''),
				'strength' => $strength,
				'reason' => $reason,
			);
		}
		$res->free();

		$base = 0;
		$q = "SELECT SUM(x.w_staerke) AS total_strength FROM (SELECT w_staerke FROM spieler WHERE verein_id = " . $teamId
			. " AND status = '1' AND (team_type = 'first' OR team_type IS NULL OR team_type = '') ORDER BY w_staerke DESC LIMIT 11) x";
		$r = @$db->connection->query($q);
		if ($r && ($row = $r->fetch_array())) {
			$base = (int) ($row['total_strength'] ?? 0);
			$r->free();
		} elseif ($r) {
			$r->free();
		}
		rsort($missingStrengths, SORT_NUMERIC);
		$missingStrength = array_sum(array_slice($missingStrengths, 0, 11));
		return array(
			'players' => $players,
			'weight_pct' => ($base > 0) ? min(100, (int) round(($missingStrength / $base) * 100)) : 0,
		);
	}

	private static function _bestPreviewPlayer(DbConnection $db, $teamId, array $positions) {
		$quoted = array();
		foreach ($positions as $position) {
			$quoted[] = "'" . $db->connection->real_escape_string((string) $position) . "'";
		}
		$sql = "SELECT id,vorname,nachname,kunstname,picture,position_main,w_staerke,w_frische,note_schnitt FROM spieler "
			. "WHERE verein_id = " . (int) $teamId . " AND status = '1' AND (team_type = 'first' OR team_type IS NULL OR team_type = '') "
			. "AND verletzt = 0 AND position_main IN (" . implode(',', $quoted) . ") ORDER BY w_staerke DESC,w_frische DESC LIMIT 1";
		$r = @$db->connection->query($sql);
		if (!$r || !($row = $r->fetch_array())) {
			if ($r) $r->free();
			return NULL;
		}
		$r->free();
		return array(
			'id' => (int) $row['id'],
			'name' => self::_playerDisplayName($row),
			'picture' => (string) ($row['picture'] ?? ''),
			'position' => (string) ($row['position_main'] ?? ''),
			'strength' => (int) ($row['w_staerke'] ?? 0),
			'form' => (int) ($row['w_frische'] ?? 0),
			'avg_grade' => round((float) ($row['note_schnitt'] ?? 0), 2),
		);
	}

	public static function buildKeyDuels(DbConnection $db, array $match) {
		$homeId = (int) ($match['match_home_id'] ?? 0);
		$guestId = (int) ($match['match_guest_id'] ?? 0);
		$pairs = array(
			array('label' => 'Zentrale Kreativität gegen Absicherung', 'home' => array('OM','ZM','DM'), 'guest' => array('DM','ZM','IV')),
			array('label' => 'Flügeltempo gegen Außenverteidigung', 'home' => array('RM','RS','LM','LS','RV','LV'), 'guest' => array('LV','RV','LM','RM','IV')),
		);
		$out = array();
		foreach ($pairs as $pair) {
			$home = self::_bestPreviewPlayer($db, $homeId, $pair['home']);
			$guest = self::_bestPreviewPlayer($db, $guestId, $pair['guest']);
			if ($home && $guest) {
				$out[] = array('label' => $pair['label'], 'home' => $home, 'guest' => $guest);
			}
		}
		return $out;
	}

	public static function getAnalystTacticalHint(I18n $i18n, WebSoccer $websoccer, DbConnection $db, array $match) {
		if (!class_exists('StaffsDataService')) {
			return NULL;
		}
		if (!StaffsDataService::getConfigOrDefaultInt('staff_enabled', 1)) {
			return NULL;
		}
		$clubId = (int) $websoccer->getUser()->getClubId($websoccer, $db);
		$homeId = (int) $match['match_home_id'];
		$guestId = (int) $match['match_guest_id'];
		$myTeam = 0;
		$oppId = 0;
		if ($clubId === $homeId) {
			$myTeam = $homeId;
			$oppId = $guestId;
		} elseif ($clubId === $guestId) {
			$myTeam = $guestId;
			$oppId = $homeId;
		} else {
			return NULL;
		}
		$analyst = StaffsDataService::getActiveStaffByPosition($db, $myTeam, StaffsDataService::POS_ANALYST);
		if (!$analyst) {
			return NULL;
		}
		$oppHist = self::getMatchesForTeam($websoccer, $db, $match, $oppId, self::FORM_MATCHES, TRUE);
		$leaked = 0;
		foreach (array_slice($oppHist, 0, self::FORM_MATCHES) as $m) {
			if (self::goalsAgainst($m, $oppId) >= 2) {
				$leaked++;
			}
		}
		if ($leaked >= 2) {
			return $i18n->getMessage('matchpreview_analyst_opponent_defense');
		}
		if (count($oppHist) >= 3) {
			$gf = 0;
			foreach (array_slice($oppHist, 0, self::FORM_MATCHES) as $m) {
				$gf += self::goalsFor($m, $oppId);
			}
			if ($gf <= 2) {
				return $i18n->getMessage('matchpreview_analyst_opponent_attack');
			}
		}
		return $i18n->getMessage('matchpreview_analyst_generic');
	}

	private static function formatPreviewDateTime($timestamp) {
		$t = (int) $timestamp;
		if ($t < 1) {
			return array('date' => '-', 'time' => '--:--');
		}
		return array('date' => date('d.m.Y', $t), 'time' => date('H:i', $t));
	}

	private static function formatAudienceForPreview($audience) {
		$n = (int) $audience;
		if ($n < 1) {
			return '-';
		}
		return number_format($n, 0, ',', '.');
	}

	private static function estimateAudienceForPreview(DbConnection $db, array $match) {
		$id = (int) ($match['match_id'] ?? 0);
		if ($id < 1) return 0;
		$r = $db->querySelect('M.home_verein,M.gast_verein,M.spieltyp,M.pokalname,M.pokalrunde,M.stadion_id,M.datum,M.neutral_venue,M.saison_id,T.nationalteam',
			'spiel M INNER JOIN verein T ON T.id=M.home_verein','M.id=%d',[$id],1);
		$row = $r->fetch_assoc();
		$r->free();
		if (!$row) return 0;
		$club = (int) $row['home_verein'];
		$input = SimulationAudienceCalculator::ticketInput(WebSoccer::getInstance(),$db,$club,(int) $row['gast_verein'],
			$row['spieltyp'],(string) $row['pokalname'],(int) $row['stadion_id'],(string) $row['pokalrunde'],(int)$row['datum'],(bool)$row['neutral_venue']);
		$prices = $input['prices'];
		if (empty($row['nationalteam'])) {
			$row['id']=$id;
			$input['season_pass']=SeasonTicketMatchService::context($db,$club,$row,$input);
			[$prices,$origin] = TicketingService::priceForMatch($db,$input,$id,$club);
			$input['ignore_block_prices'] = $origin === 'individual';
		}
		return SimulationAudienceCalculator::ticketEstimate($input,$prices)['audience'];
	}

	private static function findPreviousLeg(DbConnection $db, array $match, array $ctx) {
		if (!$db || !$db->connection) {
			return NULL;
		}
		$homeId = (int) $match['match_home_id'];
		$guestId = (int) $match['match_guest_id'];
		$dateTs = (int) $match['match_date'];
		if ($homeId < 1 || $guestId < 1 || $dateTs < 1) {
			return NULL;
		}

		$where = "M.berechnet = 1 AND M.datum < " . $dateTs
			. " AND ((M.home_verein = " . $homeId . " AND M.gast_verein = " . $guestId . ")"
			. " OR (M.home_verein = " . $guestId . " AND M.gast_verein = " . $homeId . "))";

		if (isset($ctx['competition_type']) && $ctx['competition_type'] === CompetitionContextService::TYPE_LEAGUE
			&& isset($match['match_season_id']) && (int) $match['match_season_id'] > 0) {
			$where .= " AND M.saison_id = " . (int) $match['match_season_id'];
		} elseif (isset($match['match_cup_name']) && strlen((string) $match['match_cup_name'])) {
			$cup = mysqli_real_escape_string($db->connection, (string) $match['match_cup_name']);
			$where .= " AND M.pokalname = '" . $cup . "'";
		}

		$sql = "SELECT M.id, M.datum, M.home_verein, M.gast_verein, M.home_tore, M.gast_tore, H.name AS home_name, G.name AS guest_name "
			. "FROM spiel AS M INNER JOIN verein AS H ON H.id = M.home_verein INNER JOIN verein AS G ON G.id = M.gast_verein "
			. "WHERE " . $where . " ORDER BY M.datum DESC LIMIT 1";
		$r = @$db->connection->query($sql);
		if (!$r || $r->num_rows < 1) {
			if ($r) {
				$r->free();
			}
			return NULL;
		}
		$row = $r->fetch_array();
		$r->free();
		return $row ? $row : NULL;
	}

	private static function firstLegOutcomeText(I18n $i18n, array $prevLeg, $homeNowId, $guestNowId) {
		$hGoals = (int) $prevLeg['home_tore'];
		$gGoals = (int) $prevLeg['gast_tore'];
		$homePrevId = (int) $prevLeg['home_verein'];
		$winner = '';
		if ($hGoals > $gGoals) {
			$winner = (string) $prevLeg['home_name'];
		} elseif ($gGoals > $hGoals) {
			$winner = (string) $prevLeg['guest_name'];
		}
		if (!strlen($winner)) {
			return $i18n->getMessage('matchpreview_intro_firstleg_draw', array($hGoals . ':' . $gGoals));
		}
		if ((int) $homeNowId === $homePrevId) {
			return $i18n->getMessage('matchpreview_intro_firstleg_winner_home', array($hGoals . ':' . $gGoals, $winner));
		}
		return $i18n->getMessage('matchpreview_intro_firstleg_winner_away', array($hGoals . ':' . $gGoals, $winner));
	}

	public static function buildOpeningIntroParagraph(I18n $i18n, DbConnection $db, array $match, array $ctx) {
		$dt = self::formatPreviewDateTime(isset($match['match_date']) ? $match['match_date'] : 0);
		$ma1 = isset($match['match_home_name']) ? $match['match_home_name'] : '';
		$ma2 = isset($match['match_guest_name']) ? $match['match_guest_name'] : '';
		$spieltag = (int) (isset($match['match_matchday']) ? $match['match_matchday'] : 0);
		$stadion = isset($match['match_stadium_name']) && strlen((string) $match['match_stadium_name']) ? $match['match_stadium_name'] : $i18n->getMessage('matchpreview_intro_stadium_fallback');
		$aud = isset($match['match_audience']) ? (int) $match['match_audience'] : 0;
		if (!isset($match['match_audience'])) {
			$aud = self::estimateAudienceForPreview($db, $match);
		}
		$zuschauer = self::formatAudienceForPreview($aud);
		$competition = '';
		if (isset($match['match_type']) && $match['match_type'] === 'league') {
			$competition = isset($match['match_season_name']) && strlen((string) $match['match_season_name']) ? $match['match_season_name'] : $i18n->getMessage('matchpreview_ct_league');
		} else {
			$competition = isset($match['match_cup_name']) && strlen((string) $match['match_cup_name']) ? $match['match_cup_name'] : $i18n->getMessage('matchpreview_ct_' . $ctx['competition_type']);
		}

		$prevLeg = self::findPreviousLeg($db, $match, $ctx);
		$firstLegSuffix = '';
		if ($prevLeg) {
			$firstLegDate = self::formatPreviewDateTime($prevLeg['datum']);
			$firstLegOutcome = self::firstLegOutcomeText($i18n, $prevLeg, (int) $match['match_home_id'], (int) $match['match_guest_id']);
			$firstLegSuffix = ' ' . $i18n->getMessage('matchpreview_intro_firstleg_suffix', array($firstLegDate['date'], $firstLegOutcome));
		}

		$isFinal = (isset($ctx['phase']) && $ctx['phase'] === CompetitionContextService::PHASE_FINAL);
		$isCupLike = in_array($ctx['competition_type'], array(
			CompetitionContextService::TYPE_CUP,
			CompetitionContextService::TYPE_CL,
			CompetitionContextService::TYPE_EL,
			CompetitionContextService::TYPE_WM,
			CompetitionContextService::TYPE_EM,
		), TRUE);

		if ($isFinal && $isCupLike) {
			return $i18n->getMessage('matchpreview_intro_final', array($competition, $dt['date'], $dt['time'], $ma1, $ma2, $stadion, $zuschauer));
		}
		if (isset($ctx['competition_type']) && $ctx['competition_type'] === CompetitionContextService::TYPE_FRIENDLY) {
			return $i18n->getMessage('matchpreview_intro_friendly', array($dt['date'], $dt['time'], $ma1, $ma2, $stadion, $zuschauer));
		}
		if ($isCupLike && isset($ctx['phase']) && $ctx['phase'] !== CompetitionContextService::PHASE_GROUP) {
			return $i18n->getMessage('matchpreview_intro_cup_ko', array($competition, $dt['date'], $dt['time'], $ma1, $ma2, $stadion, $zuschauer)) . $firstLegSuffix;
		}
		if (isset($ctx['competition_type']) && ($ctx['competition_type'] === CompetitionContextService::TYPE_CL || $ctx['competition_type'] === CompetitionContextService::TYPE_EL)) {
			return $i18n->getMessage('matchpreview_intro_international_group', array($spieltag, $competition, $dt['date'], $dt['time'], $ma1, $ma2, $stadion, $zuschauer)) . $firstLegSuffix;
		}
		if (isset($ctx['competition_type']) && $ctx['competition_type'] === CompetitionContextService::TYPE_LEAGUE) {
			if ($prevLeg) {
				return $i18n->getMessage('matchpreview_intro_league_return', array($spieltag, $competition, $dt['date'], $dt['time'], $ma1, $ma2, $stadion, $zuschauer)) . $firstLegSuffix;
			}
			return $i18n->getMessage('matchpreview_intro_league_first', array($spieltag, $competition, $dt['date'], $dt['time'], $ma1, $ma2, $stadion, $zuschauer));
		}
		return $i18n->getMessage('matchpreview_intro_generic', array($competition, $dt['date'], $dt['time'], $ma1, $ma2, $stadion, $zuschauer)) . $firstLegSuffix;
	}
}
