<?php
/**
 * Frontend page: national cup overview (current season, user's country).
 */
class NationalCupModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return TRUE;
	}

	private function leagueHasCountryCode() {
		try {
			$c = $this->_db->executeQuery("SHOW COLUMNS FROM `liga` LIKE 'country_code'");
			$ok = $c && method_exists($c, 'num_rows') ? ((int) $c->num_rows > 0) : false;
			if ($c && method_exists($c, 'free')) $c->free();
			return $ok;
		} catch (\Throwable $e) {
			return false;
		}
	}

	private function resolveUserCountryInfo() {
		$teamId = $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		if ($teamId < 1) return array('country_name' => '', 'country_code' => '', 'league_id' => 0);
		$r = $this->_db->querySelect('liga_id', 'verein', 'id = %d', (int) $teamId, 1);
		$v = $r->fetch_array();
		$r->free();
		$leagueId = (int) ($v['liga_id'] ?? 0);
		if ($leagueId < 1) return array('country_name' => '', 'country_code' => '', 'league_id' => 0);

		$cols = array('land');
		if ($this->leagueHasCountryCode()) $cols[] = 'country_code';
		$lr = $this->_db->querySelect(implode(',', $cols), 'liga', 'id = %d', (int) $leagueId, 1);
		$l = $lr->fetch_array();
		$lr->free();
		$countryName = trim((string) ($l['land'] ?? ''));
		$countryCode = isset($l['country_code']) ? strtoupper(trim((string) $l['country_code'])) : '';
		return array('country_name' => $countryName, 'country_code' => $countryCode, 'league_id' => $leagueId);
	}

	private function resolveCurrentSeasonName($leagueId) {
		$leagueId = (int) $leagueId;
		if ($leagueId < 1) return '';
		$r = $this->_db->querySelect('name', 'saison', 'liga_id = %d AND beendet = 0 ORDER BY id DESC', array($leagueId), 1);
		$row = $r->fetch_array();
		$r->free();
		return trim((string) ($row['name'] ?? ''));
	}

	private function resolveCurrentSeasonByCountry($countryName, $countryCode) {
		$countryName = trim((string) $countryName);
		$countryCode = strtoupper(trim((string) $countryCode));
		$where = 'S.beendet = 0';
		$params = array();
		if ($countryCode !== '' && $this->leagueHasCountryCode()) {
			$where .= " AND UPPER(COALESCE(L.country_code, '')) = '%s'";
			$params[] = $countryCode;
		} elseif ($countryName !== '') {
			$where .= " AND UPPER(COALESCE(L.land, '')) = '%s'";
			$params[] = strtoupper($countryName);
		}
		$r = $this->_db->querySelect(
			'S.id, S.name',
			'saison AS S INNER JOIN liga AS L ON L.id = S.liga_id',
			$where . ' ORDER BY S.id DESC',
			$params,
			1
		);
		$row = $r ? $r->fetch_array() : null;
		if ($r) $r->free();
		return array(
			'id' => (int) ($row['id'] ?? 0),
			'name' => trim((string) ($row['name'] ?? ''))
		);
	}

	/**
	 * Merge configured cup_round structure into an existing round list.
	 *
	 * @param string $cupName
	 * @param array<int,string> $rounds
	 * @return array<int,string>
	 */
	private function mergeCupRoundStructure($cupName, array $rounds) {
		$cupName = trim((string) $cupName);
		if ($cupName === '') {
			return $rounds;
		}
		$r = $this->_db->querySelect(
			'R.name AS round',
			'cup_round AS R INNER JOIN cup AS C ON C.id = R.cup_id',
			"C.archived != '1' AND C.name = '%s' ORDER BY R.firstround_date ASC, R.id ASC",
			array($cupName)
		);
		$cfg = array();
		while ($row = $r->fetch_array()) {
			$rn = trim((string) ($row['round'] ?? ''));
			if ($rn !== '') $cfg[] = $rn;
		}
		$r->free();
		if (!count($cfg)) {
			return $rounds;
		}
		$merged = $cfg;
		foreach ($rounds as $rn) {
			$rn = trim((string) $rn);
			if ($rn !== '' && !in_array($rn, $merged, true)) {
				$merged[] = $rn;
			}
		}
		usort($merged, function ($a, $b) {
			$wa = $this->nationalCupRoundSortWeight($a);
			$wb = $this->nationalCupRoundSortWeight($b);
			if ($wa === $wb) return strcmp((string) $a, (string) $b);
			return $wa <=> $wb;
		});
		return $merged;
	}

	private function nationalCupRoundSortWeight($roundName) {
		$key = function_exists('mb_strtolower')
			? mb_strtolower(trim((string) $roundName), 'UTF-8')
			: strtolower(trim((string) $roundName));
		if (in_array($key, array('qualifikation', 'vorrunde'), true)) return 10;
		if (preg_match('/^runde\s+(\d+)$/u', $key, $m)) return 20 + (int) $m[1];
		if ($key === 'sechzehntelfinale') return 30;
		if ($key === 'achtelfinale') return 40;
		if ($key === 'viertelfinale') return 50;
		if ($key === 'halbfinale') return 60;
		if ($key === 'finale') return 70;
		return 35;
	}

	/**
	 * Load configured first dates for cup rounds.
	 *
	 * @param string $cupName
	 * @return array<string,int>
	 */
	private function _nationalCupRoundPlanDates($cupName) {
		$cupName = trim((string) $cupName);
		if ($cupName === '') {
			return array();
		}
		try {
			$r = $this->_db->querySelect(
				'R.name AS round_name, R.firstround_date',
				'cup_round AS R INNER JOIN cup AS C ON C.id = R.cup_id',
				"C.archived != '1' AND C.name = '%s' ORDER BY R.firstround_date ASC, R.id ASC",
				array($cupName)
			);
			$dates = array();
			while ($row = $r->fetch_array()) {
				$roundName = trim((string) ($row['round_name'] ?? ''));
				if ($roundName === '') {
					continue;
				}
				$rawDate = $row['firstround_date'] ?? 0;
				$timestamp = 0;
				if (is_numeric($rawDate)) {
					$timestamp = (int) $rawDate;
				} else {
					$parsed = strtotime((string) $rawDate);
					if ($parsed !== false) {
						$timestamp = (int) $parsed;
					}
				}
				if ($timestamp > 0) {
					$dates[$roundName] = $timestamp;
				}
			}
			$r->free();
			return $dates;
		} catch (\Throwable $e) {
			return array();
		}
	}

	public function getTemplateParameters() {
		$diag = $this->_nationalCupDiagEnabled();
		try {
			return $this->_nationalCupGetTemplateParametersCore($diag);
		} catch (Throwable $e) {
			$this->_nationalCupWriteErrorLog($e);
			if ($diag) {
				return $this->_nationalCupDegradedErrorView($e);
			}
			throw $e;
		}
	}

	/**
	 * Debug/Diagnose: Einstellung national_cup_show_debug oder URL &nc_debug=1 (nur eingeloggter Admin).
	 */
	private function _nationalCupDiagEnabled() {
		try {
			if ((int) trim((string) getConfig('national_cup_show_debug', '0')) === 1) {
				return true;
			}
		} catch (Throwable $e) {
		}
		$p = '';
		try {
			$p = strtolower(trim((string) $this->_websoccer->getRequestParameter('nc_debug')));
		} catch (Throwable $e) {
		}
		if ($p === '1' || $p === 'true') {
			try {
				$u = $this->_websoccer->getUser();
				if ($u && $u->id && $u->isAdmin()) {
					return true;
				}
			} catch (Throwable $e) {
			}
		}
		return false;
	}

	private function _nationalCupTraceSnippet(Throwable $e) {
		$t = $e->getTraceAsString();
		if (strlen($t) > 8000) {
			return substr($t, 0, 8000) . "\n…";
		}
		return $t;
	}

	private function _nationalCupWriteErrorLog(Throwable $e) {
		$dir = defined('BASE_FOLDER') ? BASE_FOLDER . DIRECTORY_SEPARATOR . 'generated' : dirname(__FILE__) . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'generated';
		$sql = '';
		try {
			if (isset($this->_db->lastQueryForDebug)) {
				$sql = (string) $this->_db->lastQueryForDebug;
			}
		} catch (Throwable $x) {
		}
		$body = date('c') . ' ' . get_class($e) . ' (code ' . (int) $e->getCode() . ")\n"
			. $e->getMessage() . "\n\n"
			. $e->getFile() . ':' . $e->getLine() . "\n\n"
			. $this->_nationalCupTraceSnippet($e);
		if ($sql !== '') {
			$body .= "\n\n-- last SQL (DbConnection::lastQueryForDebug) --\n" . (strlen($sql) > 12000 ? substr($sql, 0, 12000) . "\n...[truncated]" : $sql);
		}
		$body .= "\n";
		@file_put_contents($dir . DIRECTORY_SEPARATOR . 'nationalcup_last_error.log', $body, LOCK_EX);
	}

	/**
	 * @return array<string,mixed>
	 */
	private function _nationalCupDegradedErrorView(Throwable $e) {
		$sql = '';
		try {
			if (isset($this->_db->lastQueryForDebug)) {
				$sql = (string) $this->_db->lastQueryForDebug;
			}
		} catch (Throwable $x) {
		}
		$emptyOverlay = array(
			'nc_primary_cup' => '',
			'nc_round_order' => array(),
			'nc_rounds_ui' => array(),
			'nc_active_round' => '',
			'nc_spotlight' => null,
			'nc_round_matches' => array(),
			'nc_real_match_count' => 0,
			'nc_pending_teams' => array(),
			'nc_pending_round' => '',
			'nc_form_home' => array(),
			'nc_form_guest' => array(),
			'nc_participants' => 0,
			'nc_total_cup_matches' => 0,
			'nc_recent_winners' => array(),
			'nc_prize_rows' => array(),
			'nc_comp_logo' => '',
			'nc_comp_logo_subdir' => 'competitionlogo',
			'nc_trophy_logo' => '',
			'nc_trophy_logo_subdir' => 'cup',
			'nc_tab' => '',
			'nc_stats_scorers' => array(),
			'nc_stats_assists' => array(),
			'nc_stats_cs' => array(),
			'nc_all_cups' => array(),
			'nc_cup_options' => array(),
			'nc_cup_hero_country' => '',
			'nc_seasons' => array(),
			'nc_round_groups' => array(),
			'nc_completed_matches' => 0,
			'nc_open_matches' => 0,
			'nc_remaining_teams' => 0,
			'nc_next_match' => null,
			'nc_next_draw_date' => 0,
			'nc_teams' => array(),
			'nc_summary_stats' => array(),
			'nc_attendance_stats' => array(
				'total' => '0',
				'avg' => '0',
				'best' => '0',
				'utilization' => '0 %',
			),
			'nc_final_stadium' => 'Noch nicht festgelegt',
		);
		return array_merge(array(
			'cups' => array(),
			'nationalCupName' => '',
			'countryName' => '',
			'seasonName' => '',
			'nationalCupDebug' => array(
				'fatal' => true,
				'exception_class' => get_class($e),
				'exception_message' => $e->getMessage(),
			),
			'nc_fatal_error' => array(
				'class' => get_class($e),
				'message' => $e->getMessage(),
				'code' => (int) $e->getCode(),
				'file' => $e->getFile(),
				'line' => $e->getLine(),
				'trace' => $this->_nationalCupTraceSnippet($e),
			),
			'nc_fatal_last_sql' => $sql,
		), $emptyOverlay);
	}

	private function _nationalCupGetTemplateParametersCore($diag) {
		$reqCup = trim((string) $this->_websoccer->getRequestParameter('cup'));
		// International competitions use the same match type internally, but belong
		// exclusively to their own frontend pages.
		if ($this->_isInternationalCupName($reqCup)) {
			$reqCup = '';
		}
		$reqRound = trim((string) $this->_websoccer->getRequestParameter('round'));
		$reqSeason = trim((string) $this->_websoccer->getRequestParameter('season'));
		$ncTab = strtolower(trim((string) $this->_websoccer->getRequestParameter('tab')));
		$validTabs = array('overview', 'schedule', 'bracket', 'teams', 'stats', 'history', 'rules');
		if (!in_array($ncTab, $validTabs, true)) {
			$ncTab = 'overview';
		}
		$ci = $this->resolveUserCountryInfo();
		$seasonName = $this->resolveCurrentSeasonName((int) ($ci['league_id'] ?? 0));
		$seasonId = 0;
		if ((int) ($ci['league_id'] ?? 0) > 0 && $seasonName !== '') {
			$sr = $this->_db->querySelect('id', 'saison', "liga_id = %d AND beendet = 0 AND name = '%s' ORDER BY id DESC", array((int) $ci['league_id'], $seasonName), 1);
			$srow = $sr ? $sr->fetch_array() : null;
			if ($sr) $sr->free();
			$seasonId = (int) ($srow['id'] ?? 0);
		}
		if ($seasonName === '' || $seasonId < 1) {
			$countrySeason = $this->resolveCurrentSeasonByCountry((string) ($ci['country_name'] ?? ''), (string) ($ci['country_code'] ?? ''));
			if ($seasonName === '') $seasonName = (string) ($countrySeason['name'] ?? '');
			if ($seasonId < 1) $seasonId = (int) ($countrySeason['id'] ?? 0);
		}
		// Global fallback: if user league has no open season, use latest season containing cup matches.
		if ($seasonName === '' || $seasonId < 1) {
			$sqlSeason = "SELECT SA.id, SA.name
				FROM spiel AS S
				INNER JOIN saison AS SA ON SA.id = S.saison_id
				WHERE S.spieltyp = 'Pokalspiel'
				ORDER BY SA.id DESC
				LIMIT 1";
			$srx = @$this->_db->connection->query($sqlSeason);
			$sx = $srx ? $srx->fetch_assoc() : null;
			if ($srx) $srx->free();
			if ($sx) {
				if ($seasonId < 1) $seasonId = (int) ($sx['id'] ?? 0);
				if ($seasonName === '') $seasonName = trim((string) ($sx['name'] ?? ''));
			}
		}
		// The competition selector can switch to an archived or foreign season without
		// losing the user's current club context. A representative cup season id is enough;
		// MatchesDataService resolves the season union for the selected cup afterwards.
		if ($reqSeason !== '') {
			$seasonEsc = $this->_db->connection->real_escape_string($reqSeason);
			$cupFilter = '';
			if ($reqCup !== '') {
				$cupFilter = " AND TRIM(COALESCE(S.pokalname,'')) = '"
					. $this->_db->connection->real_escape_string($reqCup) . "'";
			}
			$sqlRequestedSeason = "SELECT SA.id, SA.name
				FROM spiel AS S
				INNER JOIN saison AS SA ON SA.id = S.saison_id
				WHERE S.spieltyp = 'Pokalspiel'
					AND SA.name = '" . $seasonEsc . "'" . $cupFilter . "
				ORDER BY SA.id DESC
				LIMIT 1";
			$rsRequestedSeason = @$this->_db->connection->query($sqlRequestedSeason);
			$rowRequestedSeason = $rsRequestedSeason ? $rsRequestedSeason->fetch_assoc() : null;
			if ($rsRequestedSeason) $rsRequestedSeason->free();
			if ($rowRequestedSeason) {
				$seasonId = (int) ($rowRequestedSeason['id'] ?? 0);
				$seasonName = trim((string) ($rowRequestedSeason['name'] ?? $reqSeason));
			}
		}
		$cupName = '';
		if (class_exists('NationalCupService') && (int) ($ci['league_id'] ?? 0) > 0) {
			$cupName = (string) NationalCupService::getCupNameForLeagueSeason($this->_db, (int) $ci['league_id'], $seasonName);
		}
		if ($this->_isInternationalCupName($cupName)) {
			$cupName = '';
		}

		$cups = array();
		if ($cupName !== '') {
			$rounds = array();
			// Prefer real match rounds from spiel for configured cup name first.
			if ($seasonId > 0) {
				$seasonWhere = '';
				if (class_exists('MatchesDataService')) {
					$seasonWhere = MatchesDataService::pokalSeasonUnionWhereSql($this->_db, (string) $cupName, (int) $seasonId, 0, 'saison_id');
				}
				if ($seasonWhere !== '') {
					$sr = $this->_db->querySelect(
						'pokalrunde, MIN(datum) AS first_date',
						'spiel',
						$seasonWhere . " AND spieltyp = 'Pokalspiel' AND TRIM(COALESCE(pokalname,'')) = '%s' AND pokalrunde != '' GROUP BY pokalrunde ORDER BY first_date ASC",
						array((string) $cupName)
					);
				} else {
					$sr = $this->_db->querySelect(
						'pokalrunde, MIN(datum) AS first_date',
						'spiel',
						"saison_id = %d AND spieltyp = 'Pokalspiel' AND TRIM(COALESCE(pokalname,'')) = '%s' AND pokalrunde != '' GROUP BY pokalrunde ORDER BY first_date ASC",
						array((int) $seasonId, (string) $cupName)
					);
				}
				$matchRounds = array();
				while ($srow = $sr->fetch_array()) {
					$rn = trim((string) ($srow['pokalrunde'] ?? ''));
					if ($rn !== '') $matchRounds[] = $rn;
				}
				$sr->free();
				if (count($matchRounds)) {
					$cups[$cupName] = array_values(array_unique($matchRounds));
				}
			}

			// Always merge with configured cup_round structure so sidebar shows future rounds too.
			if (isset($cups[$cupName])) {
				$cups[$cupName] = $this->mergeCupRoundStructure($cupName, (array) $cups[$cupName]);
			} else {
				$cups[$cupName] = $this->mergeCupRoundStructure($cupName, array());
			}

			// fetch rounds of this cup
			if (!isset($cups[$cupName])) {
				$r = $this->_db->querySelect(
					'R.name AS round',
					'cup_round AS R INNER JOIN cup AS C ON C.id = R.cup_id',
					"C.archived != '1' AND C.name = '%s' ORDER BY R.firstround_date ASC",
					array($cupName)
				);
				$rounds = array();
				while ($row = $r->fetch_array()) {
					$rn = (string) ($row['round'] ?? '');
					if ($rn !== '') $rounds[] = $rn;
				}
				$r->free();
				if (count($rounds)) {
					$cups[$cupName] = $rounds;
				}
			}
			// Fallback: if config changed after generation, try to locate a season/country matching cup.
			if (!count($rounds)) {
				$fWhere = "C.archived != '1' AND C.name LIKE '%s'";
				$fParams = array('%' . (string) $seasonName . '%');
				$countryName = trim((string) ($ci['country_name'] ?? ''));
				// If cup names are overridden (e.g. "DFB-Pokal"), they often don't contain the country name.
				// Only add the country-name filter when the expected cup name itself contains it.
				if ($countryName !== '' && $cupName !== '' && stripos((string) $cupName, (string) $countryName) !== false) {
					$fWhere .= " AND C.name LIKE '%s'";
					$fParams[] = '%' . $countryName . '%';
				}
				$fr = $this->_db->querySelect(
					'C.name AS cup_name, R.name AS round',
					'cup_round AS R INNER JOIN cup AS C ON C.id = R.cup_id',
					$fWhere . ' ORDER BY C.id DESC, R.firstround_date ASC',
					$fParams
				);
				$fallbackCupName = '';
				$fallbackRounds = array();
				while ($row = $fr->fetch_array()) {
					$n = (string) ($row['cup_name'] ?? '');
					$rn = (string) ($row['round'] ?? '');
					if ($n === '' || $rn === '') {
						continue;
					}
					if ($fallbackCupName === '') {
						$fallbackCupName = $n;
					}
					if ($n !== $fallbackCupName) {
						break;
					}
					$fallbackRounds[] = $rn;
				}
				$fr->free();
				if ($fallbackCupName !== '' && count($fallbackRounds)) {
					$cupName = $fallbackCupName;
					$cups[$cupName] = $fallbackRounds;
				}
			}
			if (!count($cups) && $seasonId > 0) {
				$fWhere = "S.saison_id = %d AND S.spieltyp = 'Pokalspiel'";
				$fParams = array((int) $seasonId);
				if ($this->leagueHasCountryCode() && trim((string) ($ci['country_code'] ?? '')) !== '') {
					$fWhere .= " AND UPPER(COALESCE(L.country_code, '')) = '%s'";
					$fParams[] = strtoupper(trim((string) ($ci['country_code'] ?? '')));
				} elseif (trim((string) ($ci['country_name'] ?? '')) !== '') {
					$fWhere .= " AND UPPER(COALESCE(L.land, '')) = '%s'";
					$fParams[] = strtoupper(trim((string) ($ci['country_name'] ?? '')));
				}
				$fr = $this->_db->querySelect(
					'C.name AS cup_name, R.name AS round',
					'spiel AS S INNER JOIN verein AS V ON V.id = S.home_verein INNER JOIN liga AS L ON L.id = V.liga_id INNER JOIN cup AS C ON C.name = S.pokalname INNER JOIN cup_round AS R ON R.cup_id = C.id',
					$fWhere . " AND C.archived != '1' ORDER BY C.id DESC, R.firstround_date ASC",
					$fParams
				);
				$fallbackCupName = '';
				$fallbackRounds = array();
				while ($row = $fr->fetch_array()) {
					$n = (string) ($row['cup_name'] ?? '');
					$rn = (string) ($row['round'] ?? '');
					if ($n === '' || $rn === '') continue;
					if ($fallbackCupName === '') $fallbackCupName = $n;
					if ($n !== $fallbackCupName) break;
					$fallbackRounds[] = $rn;
				}
				$fr->free();
				if ($fallbackCupName !== '' && count($fallbackRounds)) {
					$cupName = $fallbackCupName;
					$cups[$cupName] = $fallbackRounds;
				}
			}
		}
		if ($seasonId > 0) {
			$allCupNames = array();
			$countryCupNames = array();
			$ar = $this->_db->querySelect(
				'DISTINCT S.pokalname, L.land, L.country_code',
				'spiel AS S INNER JOIN verein AS V ON V.id = S.home_verein INNER JOIN liga AS L ON L.id = V.liga_id',
				"saison_id = %d AND spieltyp = 'Pokalspiel' AND pokalname != '' ORDER BY pokalname ASC",
				array((int) $seasonId)
			);
			while ($a = $ar->fetch_array()) {
				$n = trim((string) ($a['pokalname'] ?? ''));
				if ($n === '' || $this->_isInternationalCupName($n)) continue;
				$allCupNames[$n] = true;
				$land = strtoupper(trim((string) ($a['land'] ?? '')));
				$cc = strtoupper(trim((string) ($a['country_code'] ?? '')));
				$targetLand = strtoupper(trim((string) ($ci['country_name'] ?? '')));
				$targetCc = strtoupper(trim((string) ($ci['country_code'] ?? '')));
				if (($targetCc !== '' && $cc !== '' && $targetCc === $cc) || ($targetLand !== '' && $land !== '' && $targetLand === $land)) {
					$countryCupNames[$n] = true;
				}
			}
			$ar->free();
			$orderedCupNames = array_keys($countryCupNames);
			foreach (array_keys($allCupNames) as $cn) {
				if (!isset($countryCupNames[$cn])) $orderedCupNames[] = $cn;
			}
			foreach ($orderedCupNames as $n) {
				if ($n === '' || isset($cups[$n])) continue;
				$seasonWhereN = '';
				if (class_exists('MatchesDataService')) {
					$seasonWhereN = MatchesDataService::pokalSeasonUnionWhereSql($this->_db, $n, (int) $seasonId, 0, 'saison_id');
				}
				if ($seasonWhereN !== '') {
					$rr = $this->_db->querySelect(
						'pokalrunde, MIN(datum) AS first_date',
						'spiel',
						$seasonWhereN . " AND spieltyp = 'Pokalspiel' AND TRIM(COALESCE(pokalname,'')) = '%s' AND pokalrunde != '' GROUP BY pokalrunde ORDER BY first_date ASC",
						array($n)
					);
				} else {
					$rr = $this->_db->querySelect(
						'pokalrunde, MIN(datum) AS first_date',
						'spiel',
						"saison_id = %d AND spieltyp = 'Pokalspiel' AND TRIM(COALESCE(pokalname,'')) = '%s' AND pokalrunde != '' GROUP BY pokalrunde ORDER BY first_date ASC",
						array((int) $seasonId, $n)
					);
				}
				$rounds = array();
				while ($rw = $rr->fetch_array()) {
					$rn = trim((string) ($rw['pokalrunde'] ?? ''));
					if ($rn !== '') $rounds[] = $rn;
				}
				$rr->free();
				if (count($rounds)) {
					$cups[$n] = array_values(array_unique($rounds));
				}
			}
			if ($cupName === '' && count($cups)) {
				reset($cups);
				$cupName = (string) key($cups);
			}
		}
		// Global fallback: show all national cup competitions for the same season label across all leagues.
		$globalCupMatchCount = 0;
		$seasonFilter = '';
		if ($seasonId > 0) {
			$seasonFilter = ' AND S.saison_id = ' . (int) $seasonId;
		} elseif ($seasonName !== '') {
			$seasonEsc = $this->_db->connection->real_escape_string($seasonName);
			$seasonFilter = " AND SA.name = '" . $seasonEsc . "'";
		}
		$sqlCups = "SELECT DISTINCT S.pokalname AS cup_name
			FROM spiel AS S
			INNER JOIN saison AS SA ON SA.id = S.saison_id
			WHERE S.spieltyp = 'Pokalspiel'
				AND COALESCE(S.pokalname, '') <> ''" . $seasonFilter . "
			ORDER BY S.pokalname ASC";
			$resCups = @$this->_db->connection->query($sqlCups);
			if ($resCups) {
				while ($crow = $resCups->fetch_assoc()) {
					$cupN = trim((string) ($crow['cup_name'] ?? ''));
					if ($cupN === '' || $this->_isInternationalCupName($cupN)) continue;
					if (!isset($cups[$cupN])) {
						$cups[$cupN] = array();
					}
					$cupEsc = $this->_db->connection->real_escape_string($cupN);
					$sqlRounds = "SELECT DISTINCT S.pokalrunde AS round_name
						FROM spiel AS S
						INNER JOIN saison AS SA ON SA.id = S.saison_id
						WHERE S.spieltyp = 'Pokalspiel'
							AND TRIM(COALESCE(S.pokalname,'')) = '" . $cupEsc . "'
							AND COALESCE(S.pokalrunde, '') <> ''" . $seasonFilter . "
						GROUP BY S.pokalrunde
						ORDER BY MIN(S.datum) ASC";
					$resRounds = @$this->_db->connection->query($sqlRounds);
					$rounds = array();
					if ($resRounds) {
						while ($rrow = $resRounds->fetch_assoc()) {
							$rn = trim((string) ($rrow['round_name'] ?? ''));
							if ($rn !== '') $rounds[] = $rn;
						}
						$resRounds->free();
					}
					if (count($rounds)) {
						$cups[$cupN] = array_values(array_unique($rounds));
					}
				}
				$resCups->free();
			}
			$sqlCount = "SELECT COUNT(*) AS hits
				FROM spiel AS S
				INNER JOIN saison AS SA ON SA.id = S.saison_id
				WHERE S.spieltyp = 'Pokalspiel'" . $seasonFilter;
			$resCount = @$this->_db->connection->query($sqlCount);
			$countRow = $resCount ? $resCount->fetch_assoc() : null;
			if ($resCount) $resCount->free();
			$globalCupMatchCount = (int) ($countRow['hits'] ?? 0);
		foreach (array_keys($cups) as $discoveredCupName) {
			if ($this->_isInternationalCupName($discoveredCupName)) {
				unset($cups[$discoveredCupName]);
			}
		}
		if (count($cups)) {
			reset($cups);
			$cupName = (string) key($cups);
		}

		$ncPrimaryCup = (string) $cupName;
		if ($ncPrimaryCup === '' && count($cups)) {
			reset($cups);
			$ncPrimaryCup = (string) key($cups);
		}
		if ($reqCup !== '') {
			$ncPrimaryCup = $reqCup;
			// Ensure selected cup exists in $cups with full configured round structure,
			// even if it is a "foreign" cup not discovered in the country-scoped queries above.
			if (!isset($cups[$ncPrimaryCup])) {
				$cups[$ncPrimaryCup] = $this->mergeCupRoundStructure($ncPrimaryCup, array());
			} else {
				$cups[$ncPrimaryCup] = $this->mergeCupRoundStructure($ncPrimaryCup, (array) $cups[$ncPrimaryCup]);
			}
		}
		$ncRoundOrder = ($ncPrimaryCup !== '' && isset($cups[$ncPrimaryCup])) ? $cups[$ncPrimaryCup] : array();
		// Ensure every cup in list gets full round structure (important for selected foreign cups with only Quali matches yet).
		foreach ($cups as $cn => $rlist) {
			$cups[$cn] = $this->mergeCupRoundStructure((string) $cn, (array) $rlist);
		}

		$ncOverlay = $this->buildNationalCupPageOverlay($this->_websoccer, (int) $seasonId, $ncPrimaryCup, $ncRoundOrder, $reqRound, $ncTab, $diag);
		// Provide a global cup selector: all cups that actually have matches (current season if possible).
		$allCups = array();
		if (class_exists('MatchesDataService')) {
			$raw = MatchesDataService::getCupRoundsByCupname($this->_websoccer, $this->_db);
			$allCups = array_keys((array) $raw);
		}
		// Prefer cups from the current season, if available, so the dropdown doesn't include stale cups.
		// Important: season_id differs per league/country, so we primarily scope by season NAME.
		if ($seasonId > 0) {
			$q = $this->_db->querySelect(
				"DISTINCT pokalname",
				"spiel",
				"saison_id = %d AND spieltyp = 'Pokalspiel' AND COALESCE(pokalname,'') <> '' ORDER BY pokalname ASC",
				array((int) $seasonId)
			);
			$seasonCups = array();
			while ($row = $q->fetch_array()) {
				$n = trim((string) ($row['pokalname'] ?? ''));
				if ($n !== '') $seasonCups[] = $n;
			}
			$q->free();
			if (count($seasonCups) > 1) {
				$allCups = $seasonCups;
			} else {
				// Fallback: cups for same season NAME across all leagues (e.g. "Saison 1").
				$q2 = $this->_db->querySelect(
					"DISTINCT S.pokalname AS pokalname",
					"spiel AS S INNER JOIN saison AS SA ON SA.id = S.saison_id",
					"SA.name = '%s' AND S.spieltyp = 'Pokalspiel' AND COALESCE(S.pokalname,'') <> '' ORDER BY S.pokalname ASC",
					array((string) $seasonName)
				);
				$seasonNameCups = array();
				while ($row = $q2->fetch_array()) {
					$n = trim((string) ($row['pokalname'] ?? ''));
					if ($n !== '') $seasonNameCups[] = $n;
				}
				$q2->free();
				if (count($seasonNameCups) > 1) {
					$allCups = $seasonNameCups;
				} elseif (count($seasonCups) === 1) {
					// keep the single known cup, but still allow fallback to global list if it exists
					$allCups = array_values(array_unique(array_merge($seasonCups, $allCups)));
				}
			}
		}
		$ncOverlay['nc_all_cups'] = $this->_filterNationalCupNames($allCups);
		$ncOverlay['nc_cup_options'] = array();
		foreach ($ncOverlay['nc_all_cups'] as $cupOptionName) {
			$ncOverlay['nc_cup_options'][] = array(
				'name' => (string) $cupOptionName,
				'country' => $this->_dominantCountryFromCupMatches((string) $cupOptionName, (int) $seasonId),
			);
		}
		$ncOverlay['nc_seasons'] = $this->_nationalCupSeasonOptions($ncPrimaryCup);
		$seasonDisplayName = (string) $seasonName;
		foreach ($ncOverlay['nc_seasons'] as $seasonOption) {
			if ((string) ($seasonOption['name'] ?? '') === (string) $seasonName) {
				$seasonDisplayName = (string) ($seasonOption['label'] ?? $seasonName);
				break;
			}
		}

		$cupHeroCountry = $this->_dominantCountryFromCupMatches($ncPrimaryCup, (int) $seasonId);

		$nationalCupDebug = array(
				'season_name' => (string) $seasonName,
				'season_id' => (int) $seasonId,
			'cup_count' => (int) count($cups),
				'match_count' => (int) $globalCupMatchCount
			);
		if ($diag) {
			$nationalCupDebug['nc_participants'] = (int) ($ncOverlay['nc_participants'] ?? 0);
			$nationalCupDebug['nc_total_cup_matches'] = (int) ($ncOverlay['nc_total_cup_matches'] ?? 0);
			$nationalCupDebug['nc_round_matches_shown'] = count((array) ($ncOverlay['nc_round_matches'] ?? array()));
			$nationalCupDebug['nc_active_round'] = (string) ($ncOverlay['nc_active_round'] ?? '');
			$nationalCupDebug['nc_primary_cup'] = (string) ($ncOverlay['nc_primary_cup'] ?? '');
		}

		$out = array_merge(array(
			'cups' => $cups,
			'nationalCupName' => $cupName,
			'countryName' => (string) ($ci['country_name'] ?? ''),
			'nc_cup_hero_country' => $cupHeroCountry,
			'seasonName' => (string) $seasonName,
			'seasonDisplayName' => (string) $seasonDisplayName,
			'nationalCupDebug' => $nationalCupDebug
		), $ncOverlay);
		$ncDebugUrl = '';
		try {
			$ncDebugUrl = strtolower(trim((string) $this->_websoccer->getRequestParameter('nc_debug')));
		} catch (Throwable $e) {
		}
		$out['nc_debug_url_requested'] = ($ncDebugUrl === '1' || $ncDebugUrl === 'true');
		$out['nc_debug_denied_not_admin'] = (bool) ($out['nc_debug_url_requested'] && !$diag);

		if ($diag) {
			$out['nc_debug_mode'] = true;
			$out['nc_debug_last_sql'] = (string) ($this->_db->lastQueryForDebug ?? '');
			$out['nc_debug_log_note'] = 'Server: generated/nationalcup_last_error.log (letzter Fehler). generated/nationalcup_pipeline_last.json (letzte Pipeline-Diagnose). DB: generated/sql_error_last.log (u. a. Unknown column).';
			if (!empty($out['nc_pipeline_debug_json'])) {
				$genDir = defined('BASE_FOLDER') ? BASE_FOLDER . DIRECTORY_SEPARATOR . 'generated' : dirname(__FILE__) . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'generated';
				$jsonPath = $genDir . DIRECTORY_SEPARATOR . 'nationalcup_pipeline_last.json';
				$written = @file_put_contents($jsonPath, (string) $out['nc_pipeline_debug_json'], LOCK_EX);
				if ($written === false) {
					$out['nc_pipeline_file_error'] = 'Schreiben fehlgeschlagen: ' . $jsonPath . ' (Ordner generated beschreibbar?)';
				}
			}
		}
		return $out;
	}

	/**
	 * Daten für das neue National-Pokal-Layout (Spotlight, Runden, Form, Sieger).
	 *
	 * @param array<int,string> $roundOrder
	 * @return array<string,mixed>
	 */
	private function buildNationalCupPageOverlay(WebSoccer $websoccer, $seasonId, $primaryCup, array $roundOrder, $forcedRound = '', $tab = '', $diag = false) {
		$seasonId = (int) $seasonId;
		$primaryCup = trim((string) $primaryCup);
		$forcedRound = trim((string) $forcedRound);
		$tab = (string) $tab;
		$out = array(
			'nc_primary_cup' => $primaryCup,
			'fmtv_draws' => array_column(FmtvService::competition($this->_db,$seasonId,$primaryCup),null,'round_name'),
			'nc_round_order' => $roundOrder,
			'nc_rounds_ui' => array(),
			'nc_active_round' => '',
			'nc_spotlight' => null,
			'nc_round_matches' => array(),
			'nc_form_home' => array(),
			'nc_form_guest' => array(),
			'nc_participants' => 0,
			'nc_total_cup_matches' => 0,
			'nc_recent_winners' => array(),
			'nc_prize_rows' => array(),
			'nc_comp_logo' => '',
			'nc_comp_logo_subdir' => 'competitionlogo',
			'nc_trophy_logo' => '',
			'nc_trophy_logo_subdir' => 'cup',
			'nc_tab' => $tab,
			'nc_stats_scorers' => array(),
			'nc_stats_assists' => array(),
			'nc_stats_cs' => array(),
			'nc_round_groups' => array(),
			'nc_completed_matches' => 0,
			'nc_open_matches' => 0,
			'nc_remaining_teams' => 0,
			'nc_next_match' => null,
			'nc_next_draw_date' => 0,
			'nc_teams' => array(),
			'nc_summary_stats' => array(),
			'nc_attendance_stats' => array(
				'total' => '0',
				'avg' => '0',
				'best' => '0',
				'utilization' => '0 %',
			),
			'nc_final_stadium' => 'Noch nicht festgelegt',
			'nc_pending_teams' => array(),
			'nc_pending_round' => '',
			'nc_real_match_count' => 0,
		);
		if ($seasonId < 1 || $primaryCup === '') {
			return $out;
		}

		if (!count($roundOrder)) {
			$roundOrder = $this->_roundNamesFromSeasonCup($seasonId, $primaryCup);
			$roundOrder = $this->mergeCupRoundStructure($primaryCup, $roundOrder);
			$out['nc_round_order'] = $roundOrder;
		}

		$agg = $this->_aggregateCupRoundsFromDb($seasonId, $primaryCup);
		$out['nc_participants'] = max(
			(int) ($agg['participants'] ?? 0),
			$this->_nationalCupConfiguredParticipantCount($seasonId, $primaryCup)
		);
		$plannedMatchCount = $this->_nationalCupConfiguredMatchCount($seasonId, $primaryCup);
		if ($plannedMatchCount < 1 && $out['nc_participants'] > 1) {
			$plannedMatchCount = $out['nc_participants'] - 1;
		}
		$out['nc_total_cup_matches'] = max(
			(int) ($agg['total_matches'] ?? 0),
			$plannedMatchCount
		);
		$out['nc_completed_matches'] = (int) ($agg['completed_matches'] ?? 0);
		if ($out['nc_completed_matches'] < 1 && isset($agg['by_round']) && is_array($agg['by_round'])) {
			foreach ($agg['by_round'] as $roundAggregate) {
				$out['nc_completed_matches'] += (int) ($roundAggregate['done'] ?? 0);
			}
		}
		$out['nc_open_matches'] = max(0, $out['nc_total_cup_matches'] - $out['nc_completed_matches']);

		$roundStats = isset($agg['by_round']) && is_array($agg['by_round']) ? $agg['by_round'] : array();
		$activeRound = '';
		$roundsUi = array();
		foreach ($roundOrder as $rn) {
			$rn = trim((string) $rn);
			if ($rn === '') {
				continue;
			}
			$tot = isset($roundStats[$rn]['total']) ? (int) $roundStats[$rn]['total'] : 0;
			$done = isset($roundStats[$rn]['done']) ? (int) $roundStats[$rn]['done'] : 0;
			$status = 'upcoming';
			if ($tot > 0 && $done >= $tot) {
				$status = 'done';
			} elseif ($tot > 0 && $done < $tot) {
				$status = 'current';
			}
			$roundsUi[] = array('name' => $rn, 'status' => $status);
		}
		foreach ($roundsUi as $row) {
			if ($row['status'] === 'current') {
				$activeRound = (string) $row['name'];
				break;
			}
		}
		if ($activeRound === '' && count($roundsUi)) {
			$allDone = true;
			foreach ($roundsUi as $row) {
				if ($row['status'] !== 'done') {
					$allDone = false;
					break;
				}
			}
			if ($allDone) {
				$activeRound = (string) $roundsUi[count($roundsUi) - 1]['name'];
			} else {
				foreach ($roundsUi as $row) {
					if ($row['status'] === 'upcoming') {
						$activeRound = (string) $row['name'];
						break;
					}
				}
			}
		}
		if ($activeRound === '' && count($roundsUi)) {
			$activeRound = (string) $roundsUi[0]['name'];
		}
		if ($forcedRound !== '') {
			$okRound = false;
			foreach ($roundOrder as $rTest) {
				if (trim((string) $rTest) === $forcedRound) {
					$okRound = true;
					break;
				}
			}
			// URL z. B. &round=1 — 0-basierter Index in die konfigurierte Rundenliste (Sidebar nutzt Rundennamen).
			if (!$okRound && $forcedRound !== '' && ctype_digit($forcedRound)) {
				$idx = (int) $forcedRound;
				if ($idx >= 0 && $idx < count($roundOrder)) {
					$forcedRound = trim((string) $roundOrder[$idx]);
					$okRound = $forcedRound !== '';
				}
			}
			if ($okRound) {
				$activeRound = $forcedRound;
			}
		}
		$out['nc_active_round'] = $activeRound;
		$out['nc_rounds_ui'] = $roundsUi;

		$spotRound = $activeRound !== '' ? $activeRound : (count($roundOrder) ? trim((string) $roundOrder[count($roundOrder) - 1]) : '');
		if ($spotRound !== '') {
			if (class_exists('MatchesDataService')) {
				$roundRows = (array) MatchesDataService::getMatchesByCupRound($websoccer, $this->_db, $primaryCup, $spotRound, $seasonId);
			} else {
				$roundRows = array();
			}
			$pendingTeams = array();
			foreach ($roundRows as $roundRow) {
				if ((string) ($roundRow['cup_pending_slot'] ?? '') === '1') {
					$teamId = (int) ($roundRow['home_id'] ?? 0);
					if ($teamId > 0) {
						$pendingTeams[$teamId] = array(
							'id' => $teamId,
							'name' => (string) ($roundRow['home_team'] ?? ''),
							'picture' => (string) ($roundRow['home_team_picture'] ?? ''),
						);
					}
					continue;
				}
				$out['nc_round_matches'][] = $roundRow;
			}
			$out['nc_real_match_count'] = count($out['nc_round_matches']);
			if (count($pendingTeams)) {
				$out['nc_pending_teams'] = array_values($pendingTeams);
				$out['nc_pending_round'] = $spotRound;
			}

			$currentIndex = array_search($spotRound, $roundOrder, true);
			if ($currentIndex !== false && isset($roundOrder[$currentIndex + 1]) && class_exists('MatchesDataService')) {
				$waitingRound = trim((string) $roundOrder[$currentIndex + 1]);
				$waitingRows = (array) MatchesDataService::getMatchesByCupRound($websoccer, $this->_db, $primaryCup, $waitingRound, $seasonId);
				$waitingTeams = array();
				foreach ($waitingRows as $waitingRow) {
					if ((string) ($waitingRow['cup_pending_slot'] ?? '') !== '1') {
						continue;
					}
					$teamId = (int) ($waitingRow['home_id'] ?? 0);
					if ($teamId > 0) {
						$waitingTeams[$teamId] = array(
							'id' => $teamId,
							'name' => (string) ($waitingRow['home_team'] ?? ''),
							'picture' => (string) ($waitingRow['home_team_picture'] ?? ''),
						);
					}
				}
				if (count($waitingTeams)) {
					$out['nc_pending_teams'] = array_values($waitingTeams);
					$out['nc_pending_round'] = $waitingRound;
				}
			}
			// Spotlight ausschließlich aus derselben Liste wie „RUNDE X“ (kein zweiter Query → keine Phantom-Topspiele).
			$out['nc_spotlight'] = $this->_spotlightTopFromRoundMatchRows($websoccer, $spotRound, $out['nc_round_matches']);
			if (is_array($out['nc_spotlight']) && isset($out['nc_spotlight']['id']) && is_array($out['nc_round_matches'])) {
				$pid = (int) $out['nc_spotlight']['id'];
				if ($pid > 0) {
					$first = array();
					$rest = array();
					foreach ($out['nc_round_matches'] as $m) {
						if ((int) ($m['id'] ?? 0) === $pid) {
							$first[] = $m;
						} else {
							$rest[] = $m;
						}
					}
					if (count($first)) {
						$out['nc_round_matches'] = array_merge($first, $rest);
					}
				}
			}
		}

		// Load every round once for the schedule, bracket and team directory. Pending
		// slots are kept separate so future rounds explicitly show who is waiting for
		// the draw instead of looking like incomplete fixtures.
		$allTeamIds = array();
		$roundGroups = array();
		$nextMatch = null;
		$roundPlanDates = $this->_nationalCupRoundPlanDates($primaryCup);
		$remainingTeamIds = array();
		foreach ($roundOrder as $roundIndex => $roundName) {
			$roundName = trim((string) $roundName);
			if ($roundName === '') continue;
			$groupRows = class_exists('MatchesDataService')
				? (array) MatchesDataService::getMatchesByCupRound($websoccer, $this->_db, $primaryCup, $roundName, $seasonId)
				: array();
			$groupMatches = array();
			$groupPending = array();
			foreach ($groupRows as $groupRow) {
				$homeId = (int) ($groupRow['home_id'] ?? 0);
				$guestId = (int) ($groupRow['guest_id'] ?? 0);
				if ($homeId > 0) $allTeamIds[$homeId] = true;
				if ($guestId > 0) $allTeamIds[$guestId] = true;
				if ((string) ($groupRow['cup_pending_slot'] ?? '') === '1') {
					if ($homeId > 0) {
						$groupPending[$homeId] = array(
							'id' => $homeId,
							'name' => (string) ($groupRow['home_team'] ?? ''),
							'picture' => (string) ($groupRow['home_team_picture'] ?? ''),
						);
					}
					continue;
				}
				$groupMatches[] = $groupRow;
				if ((string) ($groupRow['simulated'] ?? '') !== '1') {
					$matchDate = (int) ($groupRow['date'] ?? 0);
					if ($nextMatch === null || ($matchDate > 0 && $matchDate < (int) ($nextMatch['date'] ?? PHP_INT_MAX))) {
						$nextMatch = $groupRow;
					}
				}
			}
			$groupStatus = 'upcoming';
			foreach ($roundsUi as $roundUi) {
				if ((string) ($roundUi['name'] ?? '') === $roundName) {
					$groupStatus = (string) ($roundUi['status'] ?? 'upcoming');
					break;
				}
			}
			// Freilose sind echte, weiterhin im Wettbewerb befindliche Teams. Sie
			// haben bis zur Auslosung noch keine spiel-Zeile und müssen deshalb
			// unabhängig von der aktiven Runde mitgezählt werden.
			foreach ($groupPending as $pendingId => $unusedPending) {
				$remainingTeamIds[(int) $pendingId] = true;
			}
			if ($roundName === $activeRound) {
				foreach ($groupMatches as $remainingMatch) {
					$h = (int) ($remainingMatch['home_id'] ?? 0);
					$g = (int) ($remainingMatch['guest_id'] ?? 0);
					if ($h > 0) $remainingTeamIds[$h] = true;
					if ($g > 0) $remainingTeamIds[$g] = true;
				}
				foreach ($groupPending as $pendingId => $unusedPending) {
					$remainingTeamIds[(int) $pendingId] = true;
				}
			}
			$roundGroups[] = array(
				'index' => (int) $roundIndex,
				'name' => $roundName,
				'status' => $groupStatus,
				'matches' => $groupMatches,
				'pending_teams' => array_values($groupPending),
				'planned_date' => (int) ($roundPlanDates[$roundName] ?? 0),
				'total' => count($groupMatches),
				'done' => (int) ($roundStats[$roundName]['done'] ?? 0),
			);
		}
		$nextPlannedDate = 0;
		foreach ($roundGroups as $candidateGroup) {
			if ((string) ($candidateGroup['status'] ?? '') === 'done') {
				continue;
			}
			$candidateDate = 0;
			$candidateMatches = (array) ($candidateGroup['matches'] ?? array());
			if (count($candidateMatches)) {
				$candidateDate = (int) ($candidateMatches[0]['date'] ?? 0);
			}
			if ($candidateDate < 1) {
				$candidateDate = (int) ($candidateGroup['planned_date'] ?? 0);
			}
			if ($candidateDate > 0 && ($nextPlannedDate < 1 || $candidateDate < $nextPlannedDate)) {
				$nextPlannedDate = $candidateDate;
			}
		}
		$roundGroups = $this->_nationalCupEnrichRoundGroupsWithMatchFacts($roundGroups);
		$out['nc_round_groups'] = $roundGroups;
		$out['nc_next_match'] = $nextMatch;
		$out['nc_remaining_teams'] = count($remainingTeamIds);
		if ($out['nc_remaining_teams'] < 1 && count((array) $out['nc_pending_teams'])) {
			$out['nc_remaining_teams'] = count((array) $out['nc_pending_teams']);
		}
		$out['nc_next_draw_date'] = $nextPlannedDate;
		$out['nc_teams'] = $this->_nationalCupTeamsByIds(array_keys($allTeamIds));
		$out['nc_summary_stats'] = $this->_nationalCupSummaryStats($roundGroups);
		$out['nc_attendance_stats'] = $this->_nationalCupAttendanceStats($roundGroups);
		$out['nc_final_stadium'] = $this->_nationalCupFinalStadium($roundGroups);

		$sp = $out['nc_spotlight'];
		if (is_array($sp)) {
			$hid = (int) ($sp['home_id'] ?? 0);
			$gid = (int) ($sp['guest_id'] ?? 0);
			if ($hid > 0) {
				$out['nc_form_home'] = $this->_teamFormStripLast5($websoccer, $hid);
			}
			if ($gid > 0) {
				$out['nc_form_guest'] = $this->_teamFormStripLast5($websoccer, $gid);
			}
		}

		$out['nc_recent_winners'] = $this->_fetchRecentNationalCupWinners($primaryCup, 12);
		$out['nc_prize_rows'] = $this->_buildNationalCupPrizeRows();
		// Two distinct logos:
		// - Competition logo (Admin: Wettbewerb-Logos) shown next to page title.
		// - Trophy/logo (Admin: Cup entity) shown in the prize/trophy area.
		$compLogo = self::resolveCompetitionLogo($this->_db, $primaryCup);
		$out['nc_comp_logo'] = (string) ($compLogo['file'] ?? '');
		$out['nc_comp_logo_subdir'] = (string) ($compLogo['bucket'] ?? 'competitionlogo');
		$trophyLogo = $this->_nationalCupTrophyLogoResolve($primaryCup);
		$out['nc_trophy_logo'] = (string) ($trophyLogo['file'] ?? '');
		$out['nc_trophy_logo_subdir'] = (string) ($trophyLogo['bucket'] ?? 'cup');
		$out['nc_stats_scorers'] = $this->_nationalCupStatScorers($seasonId, $primaryCup);
		$out['nc_stats_assists'] = $this->_nationalCupStatAssists($seasonId, $primaryCup);
		$out['nc_stats_cs'] = $this->_nationalCupStatCleanSheets($seasonId, $primaryCup);

		if ($diag && $spotRound !== '' && class_exists('MatchesDataService')) {
			$pipe = MatchesDataService::nationalCupRoundPipelineDiagnostics($websoccer, $this->_db, $primaryCup, $spotRound, $seasonId);
			$enc = @json_encode($pipe, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
			$out['nc_pipeline_debug_json'] = is_string($enc) && $enc !== '' ? $enc : '{}';
		}

		return $out;
	}

	/**
	 * Spotlight-Topspiel aus derselben Liste wie „RUNDE X“ (kein zweiter Query).
	 *
	 * @param WebSoccer $websoccer
	 * @param string $roundLabel
	 * @param array<int,array<string,mixed>> $rows
	 * @return array<string,mixed>|null
	 */
	private function _spotlightTopFromRoundMatchRows(WebSoccer $websoccer, $roundLabel, array $rows) {
		$roundLabel = trim((string) $roundLabel);
		$candidates = array();
		foreach ($rows as $m) {
			if (!is_array($m)) {
				continue;
			}
			$h = (int) ($m['home_id'] ?? 0);
			$g = (int) ($m['guest_id'] ?? 0);
			if ($h < 1 || $g < 1) {
				continue;
			}
			$candidates[] = $m;
		}
		if (!count($candidates)) {
			return null;
		}
		$pool = array();
		foreach ($candidates as $row) {
			if ((string) ($row['simulated'] ?? '') !== '1') {
				$pool[] = $row;
			}
		}
		if (!count($pool)) {
			$pool = $candidates;
		}
		$pick = $pool[0];
		$bestScore = -1;
		$bestGap = PHP_INT_MAX;
		foreach ($pool as $row) {
			$hs = (int) ($row['home_strength'] ?? 0);
			$gs = (int) ($row['guest_strength'] ?? 0);
			$score = $hs + $gs;
			$gap = abs($hs - $gs);
			if ($score > $bestScore || ($score === $bestScore && $gap < $bestGap)) {
				$bestScore = $score;
				$bestGap = $gap;
				$pick = $row;
			}
		}
		$pick['round_label'] = $roundLabel !== '' ? $roundLabel : trim((string) ($pick['cup_round'] ?? ''));
		return $pick;
	}

	/**
	 * Drei Zeilen Preisgeld (Spieleinstellungen / module.xml Defaults).
	 *
	 * @return array<int,array{label:string,value:string}>
	 */
	private function _buildNationalCupPrizeRows() {
		$w = trim((string) getConfig('national_cup_prize_winner', ''));
		$r = trim((string) getConfig('national_cup_prize_runnerup', ''));
		$p = trim((string) getConfig('national_cup_prize_per_round', ''));
		$legacy = trim((string) getConfig('national_cup_winner_prize_display', ''));
		if ($w === '' && $legacy !== '') {
			$w = $legacy;
		}
		if ($w === '') {
			$w = '2.500.000 €';
		}
		if ($r === '') {
			$r = '1.000.000 €';
		}
		if ($p === '') {
			$p = '150.000 €';
		}
		return array(
			array('label' => (string) getMessage('nationalcup_prize_row_winner'), 'value' => $w),
			array('label' => (string) getMessage('nationalcup_prize_row_runnerup'), 'value' => $r),
			array('label' => (string) getMessage('nationalcup_prize_row_per_round'), 'value' => $p),
		);
	}

	/**
	 * Trophy / cup logo (Admin: entity `cup`, column `logo`) used for the bottom trophy/prize card.
	 *
	 * @return array{file:string,bucket:string} bucket = cup
	 */
	private function _nationalCupTrophyLogoResolve($cupName) {
		$empty = array('file' => '', 'bucket' => 'cup');
		$cupName = trim((string) $cupName);
		if ($cupName === '') {
			return $empty;
		}
		$r = $this->_db->querySelect('logo', 'cup', "archived != '1' AND name = '%s'", $cupName, 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) {
			$r->free();
		}
		$logo = $row ? trim((string) ($row['logo'] ?? '')) : '';
		if ($logo !== '') {
			return array('file' => basename(str_replace('\\', '/', $logo)), 'bucket' => 'cup');
		}
		$base = preg_replace('/\s+\d{4}\s*$/u', '', $cupName);
		$base = trim((string) $base);
		if ($base !== '' && $base !== $cupName) {
			$r = $this->_db->querySelect('logo', 'cup', "archived != '1' AND name = '%s'", $base, 1);
			$row = $r ? $r->fetch_array() : null;
			if ($r) {
				$r->free();
			}
			$logo = $row ? trim((string) ($row['logo'] ?? '')) : '';
			if ($logo !== '') {
				return array('file' => basename(str_replace('\\', '/', $logo)), 'bucket' => 'cup');
			}
		}
		$likeName = $base !== '' ? $base : $cupName;
		$esc = $this->_db->connection->real_escape_string($likeName);
		$q = @$this->_db->connection->query(
			"SELECT logo FROM cup WHERE archived != '1' AND name LIKE '" . $esc . "%' ORDER BY CHAR_LENGTH(name) ASC LIMIT 1"
		);
		if ($q) {
			$row = $q->fetch_assoc();
			$q->free();
			$logo = $row ? trim((string) ($row['logo'] ?? '')) : '';
			if ($logo !== '') {
				return array('file' => basename(str_replace('\\', '/', $logo)), 'bucket' => 'cup');
			}
		}
		return $empty;
	}

	/**
	 * Competition logo (Admin: entity `competitionlogo`) shown next to page title.
	 *
	 * @return array{file:string,bucket:string}
	 */
	public static function resolveCompetitionLogo(DbConnection $db, $cupName) {
		$baseName = preg_replace('/\s+\d{4}\s*$/u', '', (string) $cupName);
		$baseName = trim((string) $baseName);
		$empty = array('file' => '', 'bucket' => 'competitionlogo');
		$cupName = trim((string) $cupName);
		if ($cupName === '') {
			return $empty;
		}
		// Das Pokalobjekt ist die verlässlichste Quelle und enthält auch Namen
		// mit Saisonjahr (z. B. "DFB-Pokal 2026").
		try {
			$lookup = $db->connection->real_escape_string($baseName !== '' ? $baseName : $cupName);
			$cupRes = $db->connection->query("SELECT `logo` FROM `cup` WHERE LOWER(TRIM(`name`))=LOWER('" . $lookup . "') OR LOWER(TRIM(`name`)) LIKE CONCAT(LOWER('" . $lookup . "'), ' %') ORDER BY `id` DESC LIMIT 1");
			$cupRow = $cupRes ? $cupRes->fetch_assoc() : null;
			if ($cupRes) $cupRes->free();
			if ($cupRow && trim((string) $cupRow['logo']) !== '') {
				return array('file' => basename(str_replace('\\', '/', trim((string) $cupRow['logo']))), 'bucket' => 'cup');
			}
		} catch (Throwable $e) {
			// Fallback auf die allgemeine Wettbewerb-Logo-Tabelle.
		}
		try {
			$res = $db->querySelect('logo,name,match_type', 'competition_logo', "LOWER(TRIM(match_type)) = 'national'", array(), 80);
		} catch (Throwable $e) {
			return $empty;
		}
		if (!$res) {
			return $empty;
		}
		$bestFile = '';
		$bestScore = -1;
		$firstAny = '';
		while ($row = $res->fetch_array()) {
			$fn = isset($row['logo']) ? trim((string) $row['logo']) : '';
			if ($fn === '') {
				continue;
			}
			if ($firstAny === '') {
				$firstAny = $fn;
			}
			$nm = isset($row['name']) ? trim((string) $row['name']) : '';
			$sc = 0;
			if ($nm === '') {
				$sc = 1;
			} else {
				$ln = function_exists('mb_strtolower') ? mb_strtolower($nm, 'UTF-8') : strtolower($nm);
				$lc = function_exists('mb_strtolower') ? mb_strtolower($cupName, 'UTF-8') : strtolower($cupName);
				$lb = $baseName !== '' ? (function_exists('mb_strtolower') ? mb_strtolower($baseName, 'UTF-8') : strtolower($baseName)) : '';
				if ($ln !== '' && $lc !== '' && strpos($lc, $ln) !== false) {
					$sc = 20 + strlen($ln);
				} elseif ($ln !== '' && $lb !== '' && strpos($lb, $ln) !== false) {
					$sc = 15 + strlen($ln);
				} elseif ($ln !== '' && $lc !== '' && strpos($ln, $lc) !== false) {
					$sc = 12;
				} elseif ($ln !== '' && $lb !== '' && strpos($ln, $lb) !== false) {
					$sc = 10;
				}
			}
			if ($sc > $bestScore) {
				$bestScore = $sc;
				$bestFile = $fn;
			}
		}
		$res->free();
		if ($bestFile === '') {
			$bestFile = $firstAny;
		}
		if ($bestFile === '') {
			return $empty;
		}
		return array('file' => basename(str_replace('\\', '/', $bestFile)), 'bucket' => 'competitionlogo');
	}

	private function _ncPlayerDisplayName(array $row) {
		$p = trim((string) ($row['kunstname'] ?? ''));
		if ($p !== '') {
			return $p;
		}
		return trim(trim((string) ($row['vorname'] ?? '')) . ' ' . trim((string) ($row['nachname'] ?? '')));
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private function _nationalCupStatScorers($seasonId, $cupName) {
		$seasonId = (int) $seasonId;
		$cupName = trim((string) $cupName);
		if ($seasonId < 1 || $cupName === '') {
			return array();
		}
		$esc = $this->_db->connection->real_escape_string($cupName);
		$sql = 'SELECT P.id AS pid, P.vorname, P.nachname, P.kunstname, SUM(B.tore) AS g'
			. ' FROM spiel_berechnung AS B'
			. ' INNER JOIN spieler AS P ON P.id = B.spieler_id'
			. ' INNER JOIN spiel AS M ON M.id = B.spiel_id'
			. " WHERE M.saison_id = " . $seasonId . " AND M.spieltyp = 'Pokalspiel' AND TRIM(COALESCE(M.pokalname,'')) = '" . $esc . "' AND M.berechnet = '1'"
			. ' GROUP BY B.spieler_id, P.id, P.vorname, P.nachname, P.kunstname HAVING g > 0 ORDER BY g DESC LIMIT 20';
		$out = array();
		$q = @$this->_db->connection->query($sql);
		if ($q) {
			while ($row = $q->fetch_assoc()) {
				$out[] = array(
					'player_id' => (int) ($row['pid'] ?? 0),
					'name' => $this->_ncPlayerDisplayName($row),
					'value' => (int) ($row['g'] ?? 0),
				);
			}
			$q->free();
		}
		return $out;
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private function _nationalCupStatAssists($seasonId, $cupName) {
		$seasonId = (int) $seasonId;
		$cupName = trim((string) $cupName);
		if ($seasonId < 1 || $cupName === '') {
			return array();
		}
		$c = @$this->_db->connection->query("SHOW COLUMNS FROM `spiel_berechnung` LIKE 'assists'");
		$has = $c && method_exists($c, 'num_rows') ? ($c->num_rows > 0) : false;
		if ($c && method_exists($c, 'free')) {
			$c->free();
		}
		if (!$has) {
			return array();
		}
		$esc = $this->_db->connection->real_escape_string($cupName);
		$sql = 'SELECT P.id AS pid, P.vorname, P.nachname, P.kunstname, SUM(B.assists) AS a'
			. ' FROM spiel_berechnung AS B'
			. ' INNER JOIN spieler AS P ON P.id = B.spieler_id'
			. ' INNER JOIN spiel AS M ON M.id = B.spiel_id'
			. " WHERE M.saison_id = " . $seasonId . " AND M.spieltyp = 'Pokalspiel' AND TRIM(COALESCE(M.pokalname,'')) = '" . $esc . "' AND M.berechnet = '1'"
			. ' GROUP BY B.spieler_id, P.id, P.vorname, P.nachname, P.kunstname HAVING a > 0 ORDER BY a DESC LIMIT 20';
		$out = array();
		$q = @$this->_db->connection->query($sql);
		if ($q) {
			while ($row = $q->fetch_assoc()) {
				$out[] = array(
					'player_id' => (int) ($row['pid'] ?? 0),
					'name' => $this->_ncPlayerDisplayName($row),
					'value' => (int) ($row['a'] ?? 0),
				);
			}
			$q->free();
		}
		return $out;
	}

	/**
	 * Torhüter mit den meisten Zu-Null-Spielen (Pokal).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function _nationalCupStatCleanSheets($seasonId, $cupName) {
		$seasonId = (int) $seasonId;
		$cupName = trim((string) $cupName);
		if ($seasonId < 1 || $cupName === '') {
			return array();
		}
		$esc = $this->_db->connection->real_escape_string($cupName);
		$sql = 'SELECT P.id AS pid, P.vorname, P.nachname, P.kunstname, COUNT(*) AS cs'
			. ' FROM spiel_berechnung AS B'
			. ' INNER JOIN spieler AS P ON P.id = B.spieler_id'
			. ' INNER JOIN spiel AS M ON M.id = B.spiel_id'
			. " WHERE M.saison_id = " . $seasonId . " AND M.spieltyp = 'Pokalspiel' AND TRIM(COALESCE(M.pokalname,'')) = '" . $esc . "' AND M.berechnet = '1'"
			. ' AND B.minuten_gespielt >= 60'
			. " AND (P.position = 'Torwart' OR P.position = 'T' OR B.position_main = 'T' OR B.position_main = 'Torwart'"
			. " OR B.position = 'T' OR B.position = 'Torwart')"
			. ' AND ('
			. '  (B.team_id = M.home_verein AND M.gast_tore = 0) OR'
			. '  (B.team_id = M.gast_verein AND M.home_tore = 0)'
			. ')'
			. ' GROUP BY B.spieler_id, P.id, P.vorname, P.nachname, P.kunstname HAVING cs > 0 ORDER BY cs DESC LIMIT 20';
		$out = array();
		$q = @$this->_db->connection->query($sql);
		if ($q) {
			while ($row = $q->fetch_assoc()) {
				$out[] = array(
					'player_id' => (int) ($row['pid'] ?? 0),
					'name' => $this->_ncPlayerDisplayName($row),
					'value' => (int) ($row['cs'] ?? 0),
				);
			}
			$q->free();
		}
		return $out;
	}

	/**
	 * @return array{total_matches:int,participants:int,by_round:array<string,array{total:int,done:int}>}
	 */
	/**
	 * @return array<int,string>
	 */
	private function _roundNamesFromSeasonCup($seasonId, $cupName) {
		$seasonId = (int) $seasonId;
		$cupName = (string) $cupName;
		$out = array();
		if ($seasonId < 1 || $cupName === '') {
			return $out;
		}
		$r = $this->_db->querySelect(
			'pokalrunde, MIN(datum) AS first_date',
			'spiel',
			"saison_id = %d AND spieltyp = 'Pokalspiel' AND TRIM(COALESCE(pokalname,'')) = '%s' AND pokalrunde != '' GROUP BY pokalrunde ORDER BY first_date ASC",
			array($seasonId, $cupName)
		);
		while ($row = $r->fetch_array()) {
			$rn = trim((string) ($row['pokalrunde'] ?? ''));
			if ($rn !== '') {
				$out[] = $rn;
			}
		}
		$r->free();
		// Fallback for legacy/generated cup matches without saison_id.
		if (!count($out)) {
			$r2 = $this->_db->querySelect(
				'pokalrunde, MIN(datum) AS first_date',
				'spiel',
				"spieltyp = 'Pokalspiel' AND TRIM(COALESCE(pokalname,'')) = '%s' AND pokalrunde != '' GROUP BY pokalrunde ORDER BY first_date ASC",
				array($cupName)
			);
			while ($row = $r2->fetch_array()) {
				$rn = trim((string) ($row['pokalrunde'] ?? ''));
				if ($rn !== '') {
					$out[] = $rn;
				}
			}
			$r2->free();
		}
		return $out;
	}

	private function _aggregateCupRoundsFromDb($seasonId, $cupName) {
		$seasonId = (int) $seasonId;
		$cupName = (string) $cupName;
		$byRound = array();
		$teams = array();
		$total = 0;
		$seasonWhere = '';
		if (class_exists('MatchesDataService')) {
			$seasonWhere = MatchesDataService::pokalSeasonUnionWhereSql($this->_db, $cupName, $seasonId, 0, 'saison_id');
		}
		if ($seasonWhere !== '') {
			$r = $this->_db->querySelect(
				'pokalrunde, berechnet, home_verein, gast_verein',
				'spiel',
				$seasonWhere . " AND spieltyp = 'Pokalspiel' AND TRIM(COALESCE(pokalname,'')) = '%s'",
				array($cupName)
			);
		} else {
			$r = $this->_db->querySelect(
				'pokalrunde, berechnet, home_verein, gast_verein',
				'spiel',
				"spieltyp = 'Pokalspiel' AND TRIM(COALESCE(pokalname,'')) = '%s'",
				array($cupName)
			);
		}
		$foundSeasonScopedRows = false;
		while ($row = $r->fetch_array()) {
			$foundSeasonScopedRows = true;
			$total++;
			$rn = trim((string) ($row['pokalrunde'] ?? ''));
			if ($rn !== '') {
				if (!isset($byRound[$rn])) {
					$byRound[$rn] = array('total' => 0, 'done' => 0);
				}
				$byRound[$rn]['total']++;
				if ((string) ($row['berechnet'] ?? '') === '1') {
					$byRound[$rn]['done']++;
				}
			}
			$hi = (int) ($row['home_verein'] ?? 0);
			$gi = (int) ($row['gast_verein'] ?? 0);
			if ($hi > 0) {
				$teams[$hi] = true;
			}
			if ($gi > 0) {
				$teams[$gi] = true;
			}
		}
		$r->free();
		// Fallback for legacy/generated cup matches without saison_id.
		if (!$foundSeasonScopedRows) {
			$r2 = $this->_db->querySelect(
				'pokalrunde, berechnet, home_verein, gast_verein',
				'spiel',
				"spieltyp = 'Pokalspiel' AND TRIM(COALESCE(pokalname,'')) = '%s'",
				array($cupName)
			);
			while ($row = $r2->fetch_array()) {
				$total++;
				$rn = trim((string) ($row['pokalrunde'] ?? ''));
				if ($rn !== '') {
					if (!isset($byRound[$rn])) {
						$byRound[$rn] = array('total' => 0, 'done' => 0);
					}
					$byRound[$rn]['total']++;
					if ((string) ($row['berechnet'] ?? '') === '1') {
						$byRound[$rn]['done']++;
					}
				}
				$hi = (int) ($row['home_verein'] ?? 0);
				$gi = (int) ($row['gast_verein'] ?? 0);
				if ($hi > 0) {
					$teams[$hi] = true;
				}
				if ($gi > 0) {
					$teams[$gi] = true;
				}
			}
			$r2->free();
		}
		return array(
			'total_matches' => $total,
			'participants' => count($teams),
			'by_round' => $byRound
		);
	}

	/** Returns the generator's authoritative field size, including bye teams. */
	private function _nationalCupConfiguredParticipantCount($seasonId, $cupName) {
		$seasonId = (int) $seasonId;
		$cupName = trim((string) $cupName);
		if ($seasonId < 1 || $cupName === '') return 0;
		try {
			$r = $this->_db->querySelect(
				'participant_count',
				'competition_season',
				"season_id = %d AND TRIM(cup_name) = '%s'",
				array($seasonId, $cupName),
				1
			);
			$row = $r ? $r->fetch_array() : null;
			if ($r) $r->free();
			return max(0, (int) ($row['participant_count'] ?? 0));
		} catch (Throwable $e) {
			// Legacy installations without competition_season keep the match-based fallback.
			return 0;
		}
	}

	/** Returns all planned matches, including rounds that have not been drawn yet. */
	private function _nationalCupConfiguredMatchCount($seasonId, $cupName) {
		$seasonId = (int) $seasonId;
		$cupName = trim((string) $cupName);
		if ($seasonId < 1 || $cupName === '') return 0;
		try {
			$r = $this->_db->querySelect(
				'main_field_size,qualification_count',
				'competition_season',
				"season_id = %d AND TRIM(cup_name) = '%s'",
				array($seasonId, $cupName),
				1
			);
			$row = $r ? $r->fetch_array() : null;
			if ($r) $r->free();
			$mainSize = max(0, (int) ($row['main_field_size'] ?? 0));
			$qualificationTeams = max(0, (int) ($row['qualification_count'] ?? 0));
			if ($mainSize < 2) return 0;
			return max(0, $mainSize - 1) + (int) floor($qualificationTeams / 2);
		} catch (Throwable $e) {
			return 0;
		}
	}

	/**
	 * Spotlight: „Topspiel“ der Runde (höchste kombinierte Teamstärke, bei Unentschieden engeres Kräfteverhältnis),
	 * nur aus Partien, die auch in der Rundeliste erscheinen (<code>$restrictToMatchIds</code>), damit keine Phantom-Paarungen oben stehen.
	 *
	 * @param list<int>|null $restrictToMatchIds
	 * @return array<string,mixed>|null
	 */
	private function _fetchNationalCupSpotlightMatch($seasonId, $cupName, $roundName, $restrictToMatchIds = null) {
		$seasonId = (int) $seasonId;
		$cupName = (string) $cupName;
		$roundName = (string) $roundName;
		if ($seasonId < 1 || $cupName === '' || $roundName === '') {
			return null;
		}
		$effectiveSeason = $seasonId;
		$roundSeasonHint = 0;
		if (class_exists('MatchesDataService')) {
			$rs = MatchesDataService::resolvePokalSeasonIdForCupRound($this->_db, $cupName, $roundName, $seasonId);
			if ($rs > 0) {
				$effectiveSeason = $rs;
				$roundSeasonHint = $rs;
			}
		}
		$from = 'spiel AS M'
			. ' INNER JOIN verein AS HOME ON M.home_verein = HOME.id'
			. ' INNER JOIN verein AS GUEST ON M.gast_verein = GUEST.id'
			. ' LEFT JOIN stadion AS ST ON ST.id = IF(M.stadion_id IS NOT NULL AND M.stadion_id > 0, M.stadion_id, HOME.stadion_id)';
		$cols = array(
			'M.id' => 'id',
			'M.datum' => 'date',
			'M.berechnet' => 'simulated',
			'M.home_tore' => 'home_goals',
			'M.gast_tore' => 'guest_goals',
			'HOME.id' => 'home_id',
			'HOME.name' => 'home_team',
			'HOME.bild' => 'home_team_picture',
			'HOME.strength' => 'home_strength',
			'GUEST.id' => 'guest_id',
			'GUEST.name' => 'guest_team',
			'GUEST.bild' => 'guest_team_picture',
			'GUEST.strength' => 'guest_strength',
			'ST.name' => 'stadium_name',
		);
		$optionalCols = array(
			'M.decision_type' => 'decision_type',
			'M.home_penalty_goals' => 'home_penalty_goals',
			'M.gast_penalty_goals' => 'guest_penalty_goals',
		);
		if (class_exists('MatchesDataService')) {
			$optionalCols = MatchesDataService::filterSpielSelectColumns($this->_db, $optionalCols);
		} else {
			$optionalCols = array();
		}
		foreach ($optionalCols as $sourceColumn => $alias) {
			$cols[$sourceColumn] = $alias;
		}
		$seasonSeg = '';
		if (class_exists('MatchesDataService')) {
			$seasonSeg = MatchesDataService::pokalSeasonUnionWhereSql($this->_db, $cupName, $seasonId, (int) $roundSeasonHint, 'M.saison_id');
		}
		if ($seasonSeg !== '') {
			$where = $seasonSeg . " AND M.spieltyp = 'Pokalspiel' AND TRIM(COALESCE(M.pokalname,'')) = '%s' AND TRIM(COALESCE(M.pokalrunde,'')) = '%s' ORDER BY M.datum ASC, M.id ASC";
			$params = array($cupName, $roundName);
		} else {
			$where = "M.saison_id = %d AND M.spieltyp = 'Pokalspiel' AND TRIM(COALESCE(M.pokalname,'')) = '%s' AND TRIM(COALESCE(M.pokalrunde,'')) = '%s' ORDER BY M.datum ASC, M.id ASC";
			$params = array($effectiveSeason, $cupName, $roundName);
		}
		$res = $this->_db->querySelect($cols, $from, $where, $params, 400);
		$candidates = array();
		while ($row = $res->fetch_array()) {
			$candidates[] = $row;
		}
		$res->free();
		$hadSeasonScopedRows = count($candidates) > 0;
		if (!count($candidates)) {
			// Fallback for legacy/generated cup matches without saison_id.
			$where2 = "M.spieltyp = 'Pokalspiel' AND TRIM(COALESCE(M.pokalname,'')) = '%s' AND TRIM(COALESCE(M.pokalrunde,'')) = '%s' ORDER BY M.datum ASC, M.id ASC";
			$res2 = $this->_db->querySelect($cols, $from, $where2, array($cupName, $roundName), 400);
			while ($row = $res2->fetch_array()) {
				$candidates[] = $row;
			}
			$res2->free();
		}
		if (!count($candidates)) {
			return null;
		}
		$sanitizeSeason = $effectiveSeason;
		if (!$hadSeasonScopedRows && class_exists('MatchesDataService')) {
			$dom = MatchesDataService::resolveDominantPokalSeasonIdForCup($this->_db, $cupName);
			if ($dom > 0) {
				$sanitizeSeason = $dom;
			}
		}
		if (class_exists('MatchesDataService')) {
			$candidates = (array) MatchesDataService::sanitizePokalRoundMatchesForDisplay($this->_db, $cupName, $sanitizeSeason, $roundName, $candidates);
		}
		if (!count($candidates)) {
			return null;
		}
		if (is_array($restrictToMatchIds) && count($restrictToMatchIds)) {
			$allow = array();
			foreach ($restrictToMatchIds as $rid) {
				$rid = (int) $rid;
				if ($rid > 0) {
					$allow[$rid] = true;
				}
			}
			if (count($allow)) {
				$filtered = array();
				foreach ($candidates as $row) {
					if (isset($allow[(int) ($row['id'] ?? 0)])) {
						$filtered[] = $row;
					}
				}
				if (count($filtered)) {
					$candidates = $filtered;
				}
			}
		}
		// Topspiel: bevorzugt noch offene Partien, dann höchste Summe Heim+Gast-Stärke, dann engeres Kräfteverhältnis.
		$pool = array();
		foreach ($candidates as $row) {
			if ((string) ($row['simulated'] ?? '') !== '1') {
				$pool[] = $row;
			}
		}
		if (!count($pool)) {
			$pool = $candidates;
		}
		$pick = $pool[0];
		$bestScore = -1;
		$bestGap = PHP_INT_MAX;
		foreach ($pool as $row) {
			$hs = (int) ($row['home_strength'] ?? 0);
			$gs = (int) ($row['guest_strength'] ?? 0);
			$score = $hs + $gs;
			$gap = abs($hs - $gs);
			if ($score > $bestScore || ($score === $bestScore && $gap < $bestGap)) {
				$bestScore = $score;
				$bestGap = $gap;
				$pick = $row;
			}
		}
		$pick['round_label'] = $roundName;
		return $pick;
	}

	/**
	 * @return array<int,array{letter:string,class:string}>
	 */
	private function _teamFormStripLast5(WebSoccer $websoccer, $teamId) {
		$teamId = (int) $teamId;
		if ($teamId < 1 || !class_exists('MatchesDataService')) {
			return array();
		}
		$rows = MatchesDataService::getLatestMatchesByTeamExtended($websoccer, $this->_db, $teamId, 24);
		$strip = array();
		foreach ($rows as $m) {
			if ((string) ($m['simulated'] ?? '') !== '1') {
				continue;
			}
			$t = (string) ($m['type'] ?? '');
			if ($t !== 'Ligaspiel' && $t !== 'Pokalspiel') {
				continue;
			}
			$hid = (int) ($m['home_id'] ?? 0);
			$gid = (int) ($m['guest_id'] ?? 0);
			$hg = (int) ($m['home_goals'] ?? 0);
			$gg = (int) ($m['guest_goals'] ?? 0);
			if ($hid === $teamId) {
				if ($hg > $gg) {
					$strip[] = array('letter' => 'S', 'class' => 'win');
				} elseif ($hg === $gg) {
					$strip[] = array('letter' => 'U', 'class' => 'draw');
				} else {
					$strip[] = array('letter' => 'N', 'class' => 'loss');
				}
			} elseif ($gid === $teamId) {
				if ($gg > $hg) {
					$strip[] = array('letter' => 'S', 'class' => 'win');
				} elseif ($gg === $hg) {
					$strip[] = array('letter' => 'U', 'class' => 'draw');
				} else {
					$strip[] = array('letter' => 'N', 'class' => 'loss');
				}
			}
			if (count($strip) >= 5) {
				break;
			}
		}
		return array_reverse($strip);
	}

	/**
	 * Mehrheitliches Herkunftsland der Heimvereine in diesem Pokal (Liga.land), für die Hero-Zeile —
	 * vermeidet z. B. „Spanien“ neben DFB-Pokal, wenn der User im Ausland spielt, aber einen deutschen Pokal wählt.
	 */
	private function _dominantCountryFromCupMatches($cupName, $seasonId) {
		$cupName = trim((string) $cupName);
		$seasonId = (int) $seasonId;
		if ($cupName === '') {
			return '';
		}
		$esc = $this->_db->connection->real_escape_string($cupName);
		$where = "S.spieltyp = 'Pokalspiel' AND TRIM(COALESCE(S.pokalname,'')) = '" . $esc . "'";
		if ($seasonId > 0 && class_exists('MatchesDataService')) {
			$seg = MatchesDataService::pokalSeasonUnionWhereSql($this->_db, $cupName, $seasonId, 0, 'S.saison_id');
			if ($seg !== '') {
				$where .= ' AND (' . $seg . ')';
			}
		}
		$sql = 'SELECT L.land AS land, COUNT(*) AS c FROM spiel AS S'
			. ' INNER JOIN verein AS V ON V.id = S.home_verein'
			. ' INNER JOIN liga AS L ON L.id = V.liga_id'
			. ' WHERE ' . $where
			. ' GROUP BY L.land ORDER BY c DESC LIMIT 1';
		$q = @$this->_db->connection->query($sql);
		$land = '';
		if ($q) {
			$row = $q->fetch_assoc();
			if ($row) {
				$land = trim((string) ($row['land'] ?? ''));
			}
			$q->free();
		}
		return $land;
	}

	/**
	 * Seasons in which the selected competition actually has matches.
	 *
	 * @return array<int,array{name:string}>
	 */
	private function _nationalCupSeasonOptions($cupName) {
		$cupName = trim((string) $cupName);
		if ($cupName === '') return array();
		$esc = $this->_db->connection->real_escape_string($cupName);
		$sql = "SELECT SA.name, MAX(SA.id) AS sort_id
			FROM spiel AS M
			INNER JOIN saison AS SA ON SA.id = M.saison_id
			WHERE M.spieltyp = 'Pokalspiel'
				AND TRIM(COALESCE(M.pokalname,'')) = '" . $esc . "'
			GROUP BY SA.name
			ORDER BY sort_id ASC";
		$out = array();
		$q = @$this->_db->connection->query($sql);
		if ($q) {
			while ($row = $q->fetch_assoc()) {
				$name = trim((string) ($row['name'] ?? ''));
				if ($name !== '') $out[] = array('name' => $name, 'label' => 'Saison ' . (count($out) + 1));
			}
			$q->free();
		}
		return array_reverse($out);
	}

	/**
	 * Participant directory used by the Teams tab.
	 *
	 * @param array<int,int|string> $teamIds
	 * @return array<int,array<string,mixed>>
	 */
	private function _nationalCupTeamsByIds(array $teamIds) {
		$ids = array();
		foreach ($teamIds as $teamId) {
			$teamId = (int) $teamId;
			if ($teamId > 0) $ids[$teamId] = $teamId;
		}
		if (!count($ids)) return array();
		$sql = "SELECT V.id, V.name, V.bild,
				COALESCE(L.name,'') AS league_name,
				COALESCE(U.nick,'') AS manager_name,
				(SELECT COALESCE(SUM(P.marktwert),0)
					FROM spieler AS P
					WHERE P.verein_id = V.id AND P.status = '1') AS market_value,
				(SELECT COALESCE(ROUND(AVG(P2.w_staerke)),0)
					FROM spieler AS P2
					WHERE P2.verein_id = V.id AND P2.status = '1') AS strength
			FROM verein AS V
			LEFT JOIN liga AS L ON L.id = V.liga_id
			LEFT JOIN user AS U ON U.id = V.user_id
			WHERE V.id IN (" . implode(',', $ids) . ")
			ORDER BY V.name ASC";
		$out = array();
		$q = @$this->_db->connection->query($sql);
		if ($q) {
			while ($row = $q->fetch_assoc()) {
				$out[] = array(
					'id' => (int) ($row['id'] ?? 0),
					'name' => trim((string) ($row['name'] ?? '')),
					'picture' => trim((string) ($row['bild'] ?? '')),
					'strength' => (int) ($row['strength'] ?? 0),
					'league' => trim((string) ($row['league_name'] ?? '')),
					'manager' => trim((string) ($row['manager_name'] ?? '')),
					'market_value' => (float) ($row['market_value'] ?? 0),
				);
			}
			$q->free();
		}
		return $out;
	}

	/**
	 * Compact competition statistics that can be calculated without adding schema
	 * dependencies to the cup page.
	 *
	 * @param array<int,array<string,mixed>> $roundGroups
	 * @return array<string,mixed>
	 */
	private function _nationalCupSummaryStats(array $roundGroups) {
		$played = 0;
		$goals = 0;
		$penaltyGoals = 0;
		$ownGoals = 0;
		$highestTotal = -1;
		$highestWin = '';
		foreach ($roundGroups as $group) {
			foreach ((array) ($group['matches'] ?? array()) as $match) {
				if ((string) ($match['simulated'] ?? '') !== '1') continue;
				$played++;
				$homeGoals = (int) ($match['home_goals'] ?? 0);
				$guestGoals = (int) ($match['guest_goals'] ?? 0);
				$goals += $homeGoals + $guestGoals;
				$penaltyGoals += (int) ($match['home_penalty_goals'] ?? $match['match_penalty_goals_home'] ?? 0);
				$penaltyGoals += (int) ($match['guest_penalty_goals'] ?? $match['match_penalty_goals_guest'] ?? 0);
				$ownGoals += (int) ($match['own_goals'] ?? 0);
				if (($homeGoals + $guestGoals) > $highestTotal) {
					$highestTotal = $homeGoals + $guestGoals;
					$highestWin = trim((string) ($match['home_team'] ?? ''))
						. ' ' . $homeGoals . ':' . $guestGoals . ' '
						. trim((string) ($match['guest_team'] ?? ''));
				}
			}
		}
		return array(
			'played' => $played,
			'goals' => $goals,
			'avg_goals' => $played > 0 ? number_format($goals / $played, 2, ',', '.') : '0,00',
			'penalty_goals' => $penaltyGoals,
			'own_goals' => $ownGoals,
			'highest_win' => $highestWin,
		);
	}

	/**
	 * Ergänzt Rundenmatches um Saisonwerte, die die normale Matchliste nicht überall mitliefert.
	 *
	 * @param array<int,array<string,mixed>> $roundGroups
	 * @return array<int,array<string,mixed>>
	 */
	private function _nationalCupEnrichRoundGroupsWithMatchFacts(array $roundGroups) {
		$ids = array();
		foreach ($roundGroups as $group) {
			foreach ((array) ($group['matches'] ?? array()) as $match) {
				$id = (int) ($match['id'] ?? 0);
				if ($id > 0) {
					$ids[$id] = $id;
				}
			}
		}
		if (!count($ids) || !$this->_db->connection) {
			return $roundGroups;
		}
		$hasAudience = class_exists('MatchesDataService') ? MatchesDataService::spielTableHasColumn($this->_db, 'zuschauer') : true;
		$hasPenalties = class_exists('MatchesDataService') ? MatchesDataService::spielTableHasColumn($this->_db, 'home_penalty_goals') : true;
		$select = array(
			'M.id AS id',
			"COALESCE(ST.name, '') AS stadium_name",
		);
		if ($hasAudience) {
			$select[] = 'COALESCE(M.zuschauer,0) AS match_audience';
		}
		if ($hasPenalties) {
			$select[] = 'COALESCE(M.home_penalty_goals,0) AS home_penalty_goals';
			$select[] = 'COALESCE(M.gast_penalty_goals,0) AS guest_penalty_goals';
		}
		$sql = 'SELECT ' . implode(', ', $select)
			. ' FROM spiel AS M'
			. ' INNER JOIN verein AS HOME ON HOME.id = M.home_verein'
			. ' LEFT JOIN stadion AS ST ON ST.id = IF(M.stadion_id IS NOT NULL AND M.stadion_id > 0, M.stadion_id, HOME.stadion_id)'
			. ' WHERE M.id IN (' . implode(',', $ids) . ')';
		$meta = array();
		$q = @$this->_db->connection->query($sql);
		if ($q) {
			while ($row = $q->fetch_assoc()) {
				$meta[(int) ($row['id'] ?? 0)] = $row;
			}
			$q->free();
		}
		if (!count($meta)) {
			return $roundGroups;
		}
		foreach ($roundGroups as $groupIndex => $group) {
			$matches = (array) ($group['matches'] ?? array());
			foreach ($matches as $matchIndex => $match) {
				$id = (int) ($match['id'] ?? 0);
				if ($id < 1 || !isset($meta[$id])) {
					continue;
				}
				$row = $meta[$id];
				$matches[$matchIndex]['stadium_name'] = trim((string) ($row['stadium_name'] ?? ''));
				$matches[$matchIndex]['match_audience'] = (int) ($row['match_audience'] ?? 0);
				$matches[$matchIndex]['home_penalty_goals'] = (int) ($row['home_penalty_goals'] ?? ($match['home_penalty_goals'] ?? 0));
				$matches[$matchIndex]['guest_penalty_goals'] = (int) ($row['guest_penalty_goals'] ?? ($match['guest_penalty_goals'] ?? 0));
			}
			$roundGroups[$groupIndex]['matches'] = $matches;
		}
		return $roundGroups;
	}

	/**
	 * Zuschauerwerte der laufenden Pokal-Saison.
	 *
	 * @param array<int,array<string,mixed>> $roundGroups
	 * @return array<string,string>
	 */
	private function _nationalCupAttendanceStats(array $roundGroups) {
		$total = 0;
		$matchesWithAudience = 0;
		$best = 0;
		foreach ($roundGroups as $group) {
			foreach ((array) ($group['matches'] ?? array()) as $match) {
				if ((string) ($match['simulated'] ?? '') !== '1') continue;
				$audience = (int) ($match['match_audience'] ?? $match['attendance'] ?? 0);
				if ($audience > 0) {
					$total += $audience;
					$matchesWithAudience++;
					if ($audience > $best) {
						$best = $audience;
					}
				}
			}
		}
		$avg = $matchesWithAudience > 0 ? (int) round($total / $matchesWithAudience) : 0;
		return array(
			'total' => number_format($total, 0, ',', '.'),
			'avg' => number_format($avg, 0, ',', '.'),
			'best' => number_format($best, 0, ',', '.'),
			'utilization' => '0 %',
		);
	}

	/**
	 * Finalstadion der laufenden Pokal-Saison.
	 *
	 * @param array<int,array<string,mixed>> $roundGroups
	 * @return string
	 */
	private function _nationalCupFinalStadium(array $roundGroups) {
		$fallback = '';
		foreach ($roundGroups as $group) {
			$roundName = mb_strtolower(trim((string) ($group['name'] ?? '')), 'UTF-8');
			$isFinal = ($roundName === 'finale' || $roundName === 'final') && strpos($roundName, 'halb') === false && strpos($roundName, 'semi') === false;
			foreach ((array) ($group['matches'] ?? array()) as $match) {
				$stadium = trim((string) ($match['stadium_name'] ?? ''));
				if ($stadium === '') {
					continue;
				}
				if ($isFinal) {
					return $stadium;
				}
				if ($fallback === '') {
					$fallback = $stadium;
				}
			}
		}
		return $fallback !== '' ? $fallback : 'Noch nicht festgelegt';
	}

	/**
	 * @return array<int,array<string,string>>
	 */
	private function _fetchRecentNationalCupWinners($cupName, $limit = 5) {
		$cupName = trim((string) $cupName);
		$limit = max(1, min(12, (int) $limit));
		if ($cupName === '') {
			return array();
		}
		$esc = $this->_db->connection->real_escape_string($cupName);
		$sql = "SELECT M.id AS match_id, M.datum, M.home_tore, M.gast_tore, SA.name AS season_name,"
			. " IF(COALESCE(NULLIF(M.winner_team_id, 0), IF(M.home_tore > M.gast_tore, H.id, G.id)) = H.id, H.id, G.id) AS winner_id,"
			. " IF(COALESCE(NULLIF(M.winner_team_id, 0), IF(M.home_tore > M.gast_tore, H.id, G.id)) = H.id, H.name, G.name) AS winner_name,"
			. " IF(COALESCE(NULLIF(M.winner_team_id, 0), IF(M.home_tore > M.gast_tore, H.id, G.id)) = H.id, H.bild, G.bild) AS winner_logo,"
			. " IF(COALESCE(NULLIF(M.winner_team_id, 0), IF(M.home_tore > M.gast_tore, H.id, G.id)) = H.id, G.id, H.id) AS finalist_id,"
			. " IF(COALESCE(NULLIF(M.winner_team_id, 0), IF(M.home_tore > M.gast_tore, H.id, G.id)) = H.id, G.name, H.name) AS finalist_name"
			. " FROM spiel AS M"
			. " INNER JOIN saison AS SA ON SA.id = M.saison_id"
			. " INNER JOIN verein AS H ON H.id = M.home_verein"
			. " INNER JOIN verein AS G ON G.id = M.gast_verein"
			. " WHERE M.spieltyp = 'Pokalspiel' AND TRIM(COALESCE(M.pokalname,'')) = '" . $esc . "' AND M.berechnet = '1'"
			. " AND (M.pokalrunde = 'Finale' OR M.pokalrunde LIKE '%Finale%' OR LOWER(M.pokalrunde) LIKE '%final%')"
			. " ORDER BY M.datum DESC LIMIT " . $limit;
		$out = array();
		$q = @$this->_db->connection->query($sql);
		if ($q) {
			while ($row = $q->fetch_assoc()) {
				$out[] = array(
					'season' => trim((string) ($row['season_name'] ?? '')),
					'name' => trim((string) ($row['winner_name'] ?? '')),
					'logo' => trim((string) ($row['winner_logo'] ?? '')),
					'winner_id' => (int) ($row['winner_id'] ?? 0),
					'finalist_id' => (int) ($row['finalist_id'] ?? 0),
					'finalist' => trim((string) ($row['finalist_name'] ?? '')),
					'match_id' => (int) ($row['match_id'] ?? 0),
					'date' => (int) ($row['datum'] ?? 0),
					'home_goals' => (int) ($row['home_tore'] ?? 0),
					'guest_goals' => (int) ($row['gast_tore'] ?? 0),
				);
			}
			$q->free();
		}
		return $out;
	}

	/**
	 * International competitions are stored as Pokalspiel too. Keep them out of
	 * the national-cup selector so users cannot accidentally open them through
	 * ?page=nationalcup.
	 */
	private function _isInternationalCupName($cupName) {
		$name = mb_strtolower(trim((string) $cupName), 'UTF-8');
		if ($name === '') {
			return false;
		}
		$names = array(
			(string) getConfig('intcomp_cl_name', 'Champions League'),
			(string) getConfig('intcomp_el_name', 'Europa League'),
			(string) getConfig('intcomp_ecl_name', 'Conference League'),
			(string) getConfig('intcomp_supercup_name', 'Super Cup'),
			'Champions League', 'UEFA Champions League',
			'Europa League', 'UEFA Europa League',
			'Conference League', 'UEFA Conference League', 'UEFA Europa Conference League',
			'Super Cup', 'UEFA Super Cup'
		);
		foreach ($names as $internationalName) {
			if ($name === mb_strtolower(trim((string) $internationalName), 'UTF-8')) {
				return true;
			}
		}
		return false;
	}

	private function _filterNationalCupNames(array $names) {
		$out = array();
		foreach ($names as $name) {
			$name = trim((string) $name);
			if ($name !== '' && !$this->_isInternationalCupName($name)) {
				$out[$name] = true;
			}
		}
		return array_keys($out);
	}
}

?>
