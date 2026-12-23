<?php
/******************************************************
 * Einheitliche Wettbewerbs- und Phasen-Erkennung für
 * Liveticker (spiel_text), Vorschau und künftige Features.
 ******************************************************/

class CompetitionContextService {

	const TYPE_ALL = 'all';
	const TYPE_FRIENDLY = 'friendly';
	const TYPE_LEAGUE = 'league';
	const TYPE_CUP = 'cup';
	const TYPE_CL = 'cl';
	const TYPE_EL = 'el';
	const TYPE_NATIONAL = 'national';
	const TYPE_WM = 'wm';
	const TYPE_EM = 'em';

	const PHASE_ALL = 'all';
	const PHASE_NONE = 'none';
	const PHASE_GROUP = 'group';
	const PHASE_KO = 'ko';
	const PHASE_QUARTER = 'quarter';
	const PHASE_SEMI = 'semi';
	const PHASE_FINAL = 'final';

	/**
	 * Spalten für spiel_text — Aufruf vor Abfragen / in Observers.
	 */
	public static function ensureSpielTextContextColumns(DbConnection $db) {
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (!$db || !$db->connection) {
			return;
		}
		$cols = array(
			'competition_type' => "ALTER TABLE `spiel_text` ADD COLUMN `competition_type` varchar(16) NOT NULL DEFAULT 'all'",
			'competition_phase' => "ALTER TABLE `spiel_text` ADD COLUMN `competition_phase` varchar(16) NOT NULL DEFAULT 'all'",
		);
		foreach ($cols as $col => $ddl) {
			$esc = mysqli_real_escape_string($db->connection, $col);
			$chk = @$db->connection->query("SHOW COLUMNS FROM `spiel_text` LIKE '" . $esc . "'");
			if ($chk && $chk->num_rows > 0) {
				if ($chk) {
					$chk->free();
				}
				continue;
			}
			if ($chk) {
				$chk->free();
			}
			@$db->connection->query($ddl);
		}
	}

	private static function _norm($s) {
		$s = trim((string) $s);
		if (!strlen($s)) {
			return '';
		}
		if (function_exists('mb_strtolower')) {
			return mb_strtolower($s, 'UTF-8');
		}
		return strtolower($s);
	}

	private static function _truthyNational($v) {
		return ($v === '1' || $v === 1 || $v === TRUE);
	}

	private static function _groupMaxMatchday() {
		$v = (int) getConfig('sim_competition_group_max_matchday', 6);
		return ($v > 0) ? $v : 6;
	}

	/**
	 * Erkennt internationale Wettbewerbe am Pokalnamen (heuristisch, erweiterbar).
	 *
	 * @return string|null cl|el|wm|em
	 */
	public static function detectInternationalTournamentKind($cupName) {
		$n = self::_norm($cupName);
		if (!strlen($n)) {
			return NULL;
		}
		// Reihenfolge: spezifisch vor generisch
		if (strpos($n, 'champions') !== FALSE || strpos($n, 'ucl') !== FALSE || $n === 'cl') {
			return self::TYPE_CL;
		}
		if (strpos($n, 'europa league') !== FALSE || strpos($n, 'europaleague') !== FALSE || strpos($n, 'uel') !== FALSE || $n === 'el') {
			return self::TYPE_EL;
		}
		if (strpos($n, 'weltmeisterschaft') !== FALSE || strpos($n, 'wm ') !== FALSE || strpos($n, ' wm') !== FALSE || strpos($n, 'world cup') !== FALSE || strpos($n, 'fifa') !== FALSE) {
			return self::TYPE_WM;
		}
		if (strpos($n, 'europameisterschaft') !== FALSE || strpos($n, 'euro ') !== FALSE || strpos($n, ' euro') !== FALSE || strpos($n, 'european championship') !== FALSE) {
			return self::TYPE_EM;
		}
		return NULL;
	}

	/**
	 * @param string $spieltyp Ligaspiel|Pokalspiel|Freundschaft|Youth|…
	 * @return array{competition_type:string, phase:string}
	 */
	public static function buildContext($spieltyp, $cupName, $cupRound, $cupGroup, $matchday, $homeNational, $guestNational) {
		$spieltyp = (string) $spieltyp;
		$cupName = (string) $cupName;
		$cupRound = (string) $cupRound;
		$cupGroup = (string) $cupGroup;
		$matchday = (int) $matchday;
		$hn = self::_truthyNational($homeNational);
		$gn = self::_truthyNational($guestNational);

		if ($spieltyp === 'Youth') {
			return array('competition_type' => self::TYPE_LEAGUE, 'phase' => self::PHASE_NONE);
		}

		if ($spieltyp === 'Freundschaft') {
			if ($hn && $gn) {
				return array('competition_type' => self::TYPE_NATIONAL, 'phase' => self::PHASE_NONE);
			}
			return array('competition_type' => self::TYPE_FRIENDLY, 'phase' => self::PHASE_NONE);
		}

		if ($spieltyp === 'Ligaspiel') {
			return array('competition_type' => self::TYPE_LEAGUE, 'phase' => self::PHASE_NONE);
		}

		if ($spieltyp === 'Pokalspiel') {
			$intl = self::detectInternationalTournamentKind($cupName);
			if ($intl) {
				return array(
					'competition_type' => $intl,
					'phase' => self::_phaseInternational($cupRound, $cupGroup, $matchday),
				);
			}
			return array(
				'competition_type' => self::TYPE_CUP,
				'phase' => self::_phaseDomesticCup($cupRound),
			);
		}

		return array('competition_type' => self::TYPE_LEAGUE, 'phase' => self::PHASE_NONE);
	}

	public static function contextFromSimulationMatch(SimulationMatch $match) {
		$md = isset($match->matchday) ? (int) $match->matchday : 0;
		return self::buildContext(
			(string) $match->type,
			(string) $match->cupName,
			(string) $match->cupRoundName,
			(string) $match->cupRoundGroup,
			$md,
			$match->homeTeam->isNationalTeam,
			$match->guestTeam->isNationalTeam
		);
	}

	/**
	 * Für Vorschau / Anzeige (Match-Array aus MatchesDataService::getMatchById).
	 *
	 * @param array $match enthält match_spieltyp_raw, match_cup_* , match_home_nationalteam, …
	 */
	public static function contextFromMatchRecord(array $match) {
		$raw = isset($match['match_spieltyp_raw']) ? (string) $match['match_spieltyp_raw'] : '';
		if (!strlen($raw)) {
			$t = isset($match['match_type']) ? (string) $match['match_type'] : 'league';
			if ($t === 'cup') {
				$raw = 'Pokalspiel';
			} elseif ($t === 'friendly') {
				$raw = 'Freundschaft';
			} else {
				$raw = 'Ligaspiel';
			}
		}
		$cup = isset($match['match_cup_name']) ? (string) $match['match_cup_name'] : '';
		$round = isset($match['match_cup_round']) ? (string) $match['match_cup_round'] : '';
		$grp = isset($match['match_cup_group']) ? (string) $match['match_cup_group'] : '';
		$md = isset($match['match_matchday']) ? (int) $match['match_matchday'] : 0;
		$hn = isset($match['match_home_nationalteam']) ? $match['match_home_nationalteam'] : '0';
		$gn = isset($match['match_guest_nationalteam']) ? $match['match_guest_nationalteam'] : '0';
		return self::buildContext($raw, $cup, $round, $grp, $md, $hn, $gn);
	}

	/**
	 * Lädt Nationalteam-Flags für zwei Vereins-IDs.
	 *
	 * @return array{home:bool,guest:bool}
	 */
	public static function loadNationalFlags(DbConnection $db, $homeId, $guestId) {
		$out = array('home' => FALSE, 'guest' => FALSE);
		$homeId = (int) $homeId;
		$guestId = (int) $guestId;
		if ($homeId > 0) {
			$r = $db->querySelect('nationalteam', 'verein', 'id = %d', $homeId, 1);
			$row = $r->fetch_array();
			$r->free();
			$out['home'] = $row && self::_truthyNational($row['nationalteam']);
		}
		if ($guestId > 0) {
			$r = $db->querySelect('nationalteam', 'verein', 'id = %d', $guestId, 1);
			$row = $r->fetch_array();
			$r->free();
			$out['guest'] = $row && self::_truthyNational($row['nationalteam']);
		}
		return $out;
	}

	private static function _phaseDomesticCup($cupRound) {
		$r = self::_norm($cupRound);
		if (!strlen($r)) {
			return self::PHASE_KO;
		}
		if (strpos($r, 'halbfinale') !== FALSE || strpos($r, 'halbfinal') !== FALSE || strpos($r, 'semi') !== FALSE) {
			return self::PHASE_SEMI;
		}
		if (strpos($r, 'viertelfinale') !== FALSE || strpos($r, 'viertelfinal') !== FALSE || strpos($r, 'quarter') !== FALSE) {
			return self::PHASE_QUARTER;
		}
		if (strpos($r, 'finale') !== FALSE || strpos($r, 'endspiel') !== FALSE) {
			return self::PHASE_FINAL;
		}
		return self::PHASE_KO;
	}

	private static function _phaseInternational($cupRound, $cupGroup, $matchday) {
		$r = self::_norm($cupRound);
		$g = self::_norm($cupGroup);
		$maxG = self::_groupMaxMatchday();

		if (strlen($g)) {
			return self::PHASE_GROUP;
		}
		if (strpos($r, 'grupp') !== FALSE || strpos($r, 'group') !== FALSE || strpos($r, 'vorrunde') !== FALSE) {
			return self::PHASE_GROUP;
		}
		if ($matchday >= 1 && $matchday <= $maxG && (strpos($r, 'achtel') === FALSE && strpos($r, 'viertel') === FALSE && strpos($r, 'halb') === FALSE && strpos($r, 'finale') === FALSE)) {
			return self::PHASE_GROUP;
		}
		if (strpos($r, 'halbfinale') !== FALSE || strpos($r, 'halbfinal') !== FALSE || strpos($r, 'semi') !== FALSE) {
			return self::PHASE_SEMI;
		}
		if (strpos($r, 'viertelfinale') !== FALSE || strpos($r, 'viertelfinal') !== FALSE || strpos($r, 'quarter') !== FALSE) {
			return self::PHASE_QUARTER;
		}
		if (strpos($r, 'finale') !== FALSE || strpos($r, 'endspiel') !== FALSE) {
			return self::PHASE_FINAL;
		}
		return self::PHASE_KO;
	}

	private static function _rowType($row) {
		$t = isset($row['competition_type']) ? trim((string) $row['competition_type']) : '';
		return (strlen($t)) ? $t : self::TYPE_ALL;
	}

	private static function _rowPhase($row) {
		$p = isset($row['competition_phase']) ? trim((string) $row['competition_phase']) : '';
		return (strlen($p)) ? $p : self::PHASE_ALL;
	}

	/**
	 * @param array[] $rows Einträge mit id, competition_type, competition_phase
	 * @return int[] Message-IDs
	 */
	public static function selectMessageIdsWithFallback(array $rows, $competitionType, $phase) {
		$competitionType = (string) $competitionType;
		$phase = (string) $phase;
		$pick = function ($pred) use ($rows) {
			$ids = array();
			foreach ($rows as $row) {
				if ($pred($row)) {
					$ids[] = (int) $row['id'];
				}
			}
			return array_values(array_unique($ids));
		};

		$a = $pick(function ($row) use ($competitionType, $phase) {
			return self::_rowType($row) === $competitionType && self::_rowPhase($row) === $phase;
		});
		if (count($a)) {
			return $a;
		}
		$b = $pick(function ($row) use ($competitionType) {
			return self::_rowType($row) === $competitionType && self::_rowPhase($row) === self::PHASE_ALL;
		});
		if (count($b)) {
			return $b;
		}
		$c = $pick(function ($row) {
			return self::_rowType($row) === self::TYPE_ALL && self::_rowPhase($row) === self::PHASE_ALL;
		});
		if (count($c)) {
			return $c;
		}
		$d = $pick(function ($row) use ($phase) {
			return self::_rowType($row) === self::TYPE_ALL && self::_rowPhase($row) === $phase;
		});
		if (count($d)) {
			return $d;
		}
		$e = array();
		foreach ($rows as $row) {
			$e[] = (int) $row['id'];
		}
		return array_values(array_unique($e));
	}

	/**
	 * @param array[] $rows je Zeile mit id, competition_type, competition_phase
	 * @return array<string,mixed>|null
	 */
	public static function pickRandomRowWithFallback(array $rows, $competitionType, $phase) {
		$ids = self::selectMessageIdsWithFallback($rows, $competitionType, $phase);
		if (!count($ids)) {
			return NULL;
		}
		$pickId = $ids[SimulationHelper::getMagicNumber(0, count($ids) - 1)];
		foreach ($rows as $row) {
			if ((int) $row['id'] === $pickId) {
				return $row;
			}
		}
		return NULL;
	}
}
