<?php
/******************************************************
 * Öffentliche Schiedsrichter-Übersicht (Land → Liga, beste zuerst).
 ******************************************************/

class RefereesDirectoryModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;
	
	private function _leagueTier($name) {
		$n = strtolower(trim((string) $name));
		if ($n === '') return 999;
		if (preg_match('/(^|[^0-9])([1-9])\.\s*(liga|bundesliga)/i', $name, $m)) {
			return (int) $m[2];
		}
		if (preg_match('/(^|[^0-9])([1-9])\.\s*lig\b/i', $name, $m)) {
			return (int) $m[2];
		}
		if (preg_match('/(^|[^0-9])([1-9])\s*(st|nd|rd|th)\s*(league|division)/i', $name, $m)) {
			return (int) $m[2];
		}
		if (strpos($n, 'premier league') !== false || strpos($n, 'bundesliga') !== false || strpos($n, 'sueper lig') !== false || strpos($n, 'süper lig') !== false || strpos($n, 'la liga') !== false || strpos($n, 'serie a') !== false || strpos($n, 'ligue 1') !== false) {
			return 1;
		}
		if (preg_match('/\b2\.\s*bundesliga\b/i', $name) || strpos($n, 'liga 2') !== false || strpos($n, 'ligue 2') !== false || strpos($n, 'serie b') !== false) {
			return 2;
		}
		return 999;
	}

	private function _sortLeagues(array &$leagues) {
		usort($leagues, function($a, $b) {
			$ta = $this->_leagueTier($a);
			$tb = $this->_leagueTier($b);
			if ($ta !== $tb) return ($ta < $tb) ? -1 : 1;
			return strnatcasecmp((string) $a, (string) $b);
		});
	}

	private function _contextFromFilter($leagueFilter, $leagueIdFilter) {
		$f = trim((string) $leagueFilter);
		if ($f === '') return array('mode' => 'all');
		if ($f === '__wm') return array('mode' => 'wm');
		if ($f === '__em') return array('mode' => 'em');
		if ($f === '__cl') return array('mode' => 'cl');
		if ($f === '__el') return array('mode' => 'el');
		if ($f === '__ecl') return array('mode' => 'ecl');
		if ($f === '__supercup') return array('mode' => 'supercup');
		if ((int) $leagueIdFilter > 0) return array('mode' => 'league', 'league_id' => (int) $leagueIdFilter);
		return array('mode' => 'all');
	}

	private function _competitionHasMatches($mode) {
		if (!$this->_db || !$this->_db->connection) return false;
		$mode = strtolower(trim((string) $mode));
		$where = "M.berechnet = '1'";
		if ($mode === 'wm') {
			$where .= " AND M.spieltyp = 'Pokalspiel' AND (LOWER(COALESCE(M.pokalname,'')) LIKE '%weltmeister%' OR LOWER(COALESCE(M.pokalname,'')) LIKE '%world cup%' OR LOWER(COALESCE(M.pokalname,'')) LIKE '% wm%')";
		} elseif ($mode === 'em') {
			$where .= " AND M.spieltyp = 'Pokalspiel' AND (LOWER(COALESCE(M.pokalname,'')) LIKE '%europameister%' OR LOWER(COALESCE(M.pokalname,'')) LIKE '%euro%')";
		} elseif ($mode === 'cl') {
			$name = mysqli_real_escape_string($this->_db->connection, (string) getConfig('intcomp_cl_name', 'Champions League'));
			$where .= " AND M.spieltyp = 'Pokalspiel' AND LOWER(TRIM(COALESCE(M.pokalname,''))) = LOWER('" . $name . "')";
		} elseif ($mode === 'el') {
			$name = mysqli_real_escape_string($this->_db->connection, (string) getConfig('intcomp_el_name', 'Europa League'));
			$where .= " AND M.spieltyp = 'Pokalspiel' AND LOWER(TRIM(COALESCE(M.pokalname,''))) = LOWER('" . $name . "')";
		} elseif ($mode === 'ecl') {
			$name = mysqli_real_escape_string($this->_db->connection, (string) getConfig('intcomp_ecl_name', 'Conference League'));
			$where .= " AND M.spieltyp = 'Pokalspiel' AND LOWER(TRIM(COALESCE(M.pokalname,''))) = LOWER('" . $name . "')";
		} elseif ($mode === 'supercup') {
			$name = mysqli_real_escape_string($this->_db->connection, (string) getConfig('intcomp_supercup_name', 'Super Cup'));
			$where .= " AND M.spieltyp = 'Pokalspiel' AND LOWER(TRIM(COALESCE(M.pokalname,''))) = LOWER('" . $name . "')";
		} else {
			return false;
		}
		$sql = 'SELECT COUNT(*) AS n FROM spiel M WHERE ' . $where;
		$r = @$this->_db->connection->query($sql);
		if (!$r) return false;
		$row = $r->fetch_array();
		$r->free();
		return ((int) ($row['n'] ?? 0) > 0);
	}

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return TRUE;
	}

	private function _experienceGames(array $row) {
		return max((int) ($row['matches_total'] ?? 0), (int) ($row['attr_erfahrung_spiele'] ?? 0));
	}

	private function _strictnessLabel($value) {
		$value = (int) $value;
		if ($value >= 65) return 'Streng';
		if ($value <= 40) return 'Locker';
		return 'Normal';
	}

	private function _buildPagination($page, $pages) {
		$page = max(1, (int) $page);
		$pages = max(1, (int) $pages);
		if ($pages <= 7) return range(1, $pages);
		$visible = array(1, $pages);
		for ($i = max(2, $page - 1); $i <= min($pages - 1, $page + 1); $i++) $visible[] = $i;
		$visible = array_values(array_unique($visible));
		sort($visible);
		$out = array();
		$previous = 0;
		foreach ($visible as $value) {
			if ($previous > 0 && $value - $previous > 1) $out[] = 0;
			$out[] = $value;
			$previous = $value;
		}
		return $out;
	}

	private function _loadProfile($refereeId) {
		$refereeId = (int) $refereeId;
		if ($refereeId < 1 || !$this->_db || !$this->_db->connection) return null;
		if (class_exists('RefereeDataService')) RefereeDataService::ensureSchema($this->_db);

		$sql = 'SELECT R.* FROM referee R INNER JOIN liga L ON L.id=R.liga_id'
			. ' WHERE R.id=' . $refereeId
			. " AND R.active=1 AND R.national_status='active'"
			. " AND COALESCE(L.visibility_mode,'active')='active' LIMIT 1";
		$result = @$this->_db->connection->query($sql);
		$profile = $result ? $result->fetch_array() : null;
		if ($result) $result->free();
		if (!$profile) return null;

		$leagueRows = array();
		$leagueResult = $this->_db->querySelect(
			'L.id,L.name,L.land,L.logo',
			'referee_liga AS RL INNER JOIN liga AS L ON L.id = RL.liga_id',
			'RL.referee_id = %d ORDER BY L.land ASC,L.name ASC',
			$refereeId,
			100
		);
		while ($leagueResult && ($leagueRow = $leagueResult->fetch_array())) $leagueRows[] = $leagueRow;
		if ($leagueResult) $leagueResult->free();

		$stats = class_exists('RefereePreviewStatsService')
			? RefereePreviewStatsService::getCareerStats($this->_db, $refereeId)
			: array();
		$stats = is_array($stats) ? $stats : array();
		$matches = max(1, (int) ($stats['matches'] ?? 0));
		$profile['stats'] = $stats;
		$profile['leagues'] = $leagueRows;
		$profile['country'] = (string) ($profile['nation'] ?? ($leagueRows[0]['land'] ?? ''));
		$profile['country_flag_file'] = class_exists('PlayersDataService') ? PlayersDataService::getFlagFilename($profile['country']) : '';
		$profile['experience_games'] = $this->_experienceGames($profile);
		$profile['strictness_label'] = $this->_strictnessLabel((int) ($profile['attr_strenge'] ?? 50));
		$profile['yellow_per_match'] = round((int) ($stats['yellows'] ?? 0) / $matches, 2);
		$profile['red_per_match'] = round((int) ($stats['reds'] ?? 0) / $matches, 2);
		$profile['penalty_per_match'] = round((int) ($stats['penalties'] ?? 0) / $matches, 2);
		$profile['var_per_match'] = round((int) ($stats['var_checks'] ?? 0) / $matches, 2);
		$profile['top_match_suitability_label'] = $this->_suitabilityLabel($profile['top_match_suitability'] ?? 'medium');
		$profile['derby_suitability_label'] = $this->_suitabilityLabel($profile['derby_suitability'] ?? 'medium');

		$tendencies = array();
		if (trim((string) ($profile['style_short_profile'] ?? '')) !== '') $tendencies[] = 'Stilprofil: ' . trim((string) $profile['style_short_profile']);
		if ((int) ($profile['tend_physical'] ?? 0) === 1) $tendencies[] = 'Lässt körperbetontes Spiel häufiger laufen.';
		if ((int) ($profile['tend_quick_yellow'] ?? 0) === 1) $tendencies[] = 'Greift bei verwarnungswürdigen Fouls früh zur Karte.';
		if ((int) ($profile['tend_advantage'] ?? 0) === 1) $tendencies[] = 'Nutzt die Vorteilsregel überdurchschnittlich häufig.';
		if ((int) ($profile['tend_stops_often'] ?? 0) === 1) $tendencies[] = 'Unterbricht unübersichtliche Situationen konsequent.';
		if ((int) ($profile['tend_home_friendly'] ?? 0) === 1) $tendencies[] = 'Die Engine führt eine leichte Heimtendenz als Persönlichkeitsmerkmal.';
		if ((int) ($profile['attr_stressresistenz'] ?? 50) >= 70) $tendencies[] = 'Hohe Stressresistenz in Topspielen und engen Schlussphasen.';
		if ((int) ($profile['attr_autoritaet'] ?? 50) >= 70) $tendencies[] = 'Hohe Autorität im Umgang mit Spielern und Trainerbänken.';
		$profile['tendencies'] = $tendencies;

		$historyCompetition = isset($_REQUEST['history_comp']) ? trim((string) $_REQUEST['history_comp']) : '';
		$historySeason = isset($_REQUEST['history_season']) ? max(0, (int) $_REQUEST['history_season']) : 0;
		$historyPage = isset($_REQUEST['history_page']) ? max(1, (int) $_REQUEST['history_page']) : 1;
		$historyPerPage = 10;
		$historyWhere = 'M.referee_id=' . $refereeId . " AND M.berechnet='1'";
		if ($historySeason > 0) $historyWhere .= ' AND M.saison_id=' . $historySeason;
		if (strpos($historyCompetition, 'league:') === 0) {
			$historyWhere .= " AND M.spieltyp='Ligaspiel' AND M.liga_id=" . max(0, (int) substr($historyCompetition, 7));
		} elseif (strpos($historyCompetition, 'cup:') === 0) {
			$cup = mysqli_real_escape_string($this->_db->connection, substr($historyCompetition, 4));
			$historyWhere .= " AND M.spieltyp='Pokalspiel' AND COALESCE(M.pokalname,'')='" . $cup . "'";
		} elseif ($historyCompetition === 'friendly') {
			$historyWhere .= " AND M.spieltyp='Freundschaft'";
		}

		$competitionOptions = array();
		$optionsSql = 'SELECT DISTINCT M.spieltyp,M.pokalname,M.liga_id,L.name AS league_name'
			. ' FROM spiel M LEFT JOIN liga L ON L.id=M.liga_id'
			. ' WHERE M.referee_id=' . $refereeId . " AND M.berechnet='1' ORDER BY M.spieltyp,L.name,M.pokalname";
		$optionsResult = @$this->_db->connection->query($optionsSql);
		if ($optionsResult) {
			while ($option = $optionsResult->fetch_assoc()) {
				if ((string) ($option['spieltyp'] ?? '') === 'Ligaspiel' && (int) ($option['liga_id'] ?? 0) > 0) {
					$competitionOptions['league:' . (int) $option['liga_id']] = (string) ($option['league_name'] ?? 'Liga');
				} elseif ((string) ($option['spieltyp'] ?? '') === 'Pokalspiel' && trim((string) ($option['pokalname'] ?? '')) !== '') {
					$name = trim((string) $option['pokalname']);
					$competitionOptions['cup:' . $name] = $name;
				} elseif ((string) ($option['spieltyp'] ?? '') === 'Freundschaft') {
					$competitionOptions['friendly'] = 'Freundschaftsspiele';
				}
			}
			$optionsResult->free();
		}

		$seasonOptions = array();
		$seasonSql = 'SELECT DISTINCT S.id,S.name FROM spiel M INNER JOIN saison S ON S.id=M.saison_id'
			. ' WHERE M.referee_id=' . $refereeId . " AND M.berechnet='1' ORDER BY S.id DESC";
		$seasonResult = @$this->_db->connection->query($seasonSql);
		if ($seasonResult) {
			while ($season = $seasonResult->fetch_assoc()) $seasonOptions[(int) $season['id']] = (string) $season['name'];
			$seasonResult->free();
		}

		$countResult = @$this->_db->connection->query('SELECT COUNT(*) AS n FROM spiel M WHERE ' . $historyWhere);
		$historyTotal = 0;
		if ($countResult && ($countRow = $countResult->fetch_assoc())) $historyTotal = (int) ($countRow['n'] ?? 0);
		if ($countResult) $countResult->free();
		$historyPages = max(1, (int) ceil($historyTotal / $historyPerPage));
		$historyPage = min($historyPage, $historyPages);
		$historyOffset = ($historyPage - 1) * $historyPerPage;

		$historySql = 'SELECT M.id,M.saison_id,S.name AS season_name,M.datum,M.spieltyp,M.pokalname,M.pokalrunde,M.home_tore,M.gast_tore,'
			. ' H.name AS home_name,H.bild AS home_logo,G.name AS guest_name,G.bild AS guest_logo,L.name AS league_name,'
			. ' RMR.rating,RMR.yellows_total,RMR.reds_total,RMR.penalty_incidents,'
			. ' COALESCE(DL.var_checks,0) AS var_checks,COALESCE(DL.wrong_decisions,0) AS wrong_decisions'
			. ' FROM spiel M INNER JOIN verein H ON H.id=M.home_verein INNER JOIN verein G ON G.id=M.gast_verein'
			. ' LEFT JOIN liga L ON L.id=M.liga_id LEFT JOIN saison S ON S.id=M.saison_id LEFT JOIN referee_match_rating RMR ON RMR.spiel_id=M.id'
			. " LEFT JOIN (SELECT spiel_id,SUM(category='var') AS var_checks,SUM(outcome='wrong') AS wrong_decisions"
			. ' FROM referee_decision_log WHERE referee_id=' . $refereeId . ' GROUP BY spiel_id) DL ON DL.spiel_id=M.id'
			. ' WHERE ' . $historyWhere . ' ORDER BY M.datum DESC,M.id DESC LIMIT ' . $historyOffset . ',' . $historyPerPage;
		$historyResult = @$this->_db->connection->query($historySql);
		$history = array();
		if ($historyResult) {
			while ($match = $historyResult->fetch_assoc()) {
				$match['competition'] = trim((string) ($match['pokalname'] ?? ''));
				if ($match['competition'] === '') $match['competition'] = (string) ($match['league_name'] ?? $match['spieltyp']);
				$history[] = $match;
			}
			$historyResult->free();
		}
		$profile['history'] = $history;
		$profile['history_competitions'] = $competitionOptions;
		$profile['history_seasons'] = $seasonOptions;
		$profile['history_filter'] = array('competition' => $historyCompetition, 'season' => $historySeason);
		$profile['history_pagination'] = array(
			'page' => $historyPage,
			'pages' => $historyPages,
			'total' => $historyTotal,
			'first' => $historyTotal ? $historyOffset + 1 : 0,
			'last' => min($historyTotal, $historyOffset + $historyPerPage),
			'items' => $this->_buildPagination($historyPage, $historyPages),
		);
		return $profile;
	}

	private function _suitabilityLabel($value) {
		$value = strtolower(trim((string) $value));
		if ($value === 'very_high') return 'Sehr hoch';
		if ($value === 'high') return 'Hoch';
		if ($value === 'low') return 'Niedrig';
		return 'Mittel';
	}

	public function getTemplateParameters() {
		$data = array('enabled' => FALSE, 'blocks' => array());
		if (class_exists('RefereeDirectoryService')) {
			$data = RefereeDirectoryService::getGroupedForWebsite($this->_db, $this->_i18n);
		}

		$sort = isset($_REQUEST['sort']) ? trim((string) $_REQUEST['sort']) : 'rating';
		$country = isset($_REQUEST['country']) ? trim((string) $_REQUEST['country']) : '';
		$league = isset($_REQUEST['league']) ? trim((string) $_REQUEST['league']) : '';
		$page = max(1, isset($_REQUEST['p']) ? (int) $_REQUEST['p'] : 1);
		$perPage = isset($_REQUEST['per_page']) ? (int) $_REQUEST['per_page'] : 10;
		if (!in_array($perPage, array(10, 25, 50), true)) $perPage = 10;
		$profileId = isset($_REQUEST['referee']) ? (int) $_REQUEST['referee'] : 0;
		$allowedSorts = array('rating', 'experience', 'matches', 'strictness', 'cards', 'home_bias', 'goals');
		if (!in_array($sort, $allowedSorts, true)) {
			$sort = 'rating';
		}

		$rows = array();
		$countries = array();
		$leagues = array();
		$leagueIdsByName = array();
		$leaguesByCountry = array();
		foreach ($data['blocks'] as $block) {
			$land = (string) ($block['league_land'] ?? '');
			$liga = (string) ($block['league'] ?? '');
			$ligaLogo = (string) ($block['league_logo'] ?? '');
			$ligaId = 0;
			if (isset($block['rows'][0]['league_id'])) {
				$ligaId = (int) $block['rows'][0]['league_id'];
			}
			if ($land !== '' && !in_array($land, $countries, true)) {
				$countries[] = $land;
			}
			if ($liga !== '' && !in_array($liga, $leagues, true)) {
				$leagues[] = $liga;
			}
			if ($liga !== '' && $ligaId > 0 && !isset($leagueIdsByName[$liga])) {
				$leagueIdsByName[$liga] = $ligaId;
			}
			if ($land !== '' && $liga !== '') {
				if (!isset($leaguesByCountry[$land])) {
					$leaguesByCountry[$land] = array();
				}
				if (!in_array($liga, $leaguesByCountry[$land], true)) {
					$leaguesByCountry[$land][] = $liga;
				}
			}
			foreach ((array) ($block['rows'] ?? array()) as $row) {
				$rid = (int) ($row['referee_id'] ?? 0);
				$rows[] = array(
					'referee_id' => $rid,
					'referee_name' => (string) ($row['referee_name'] ?? ''),
					'career_level' => (string) ($row['career_level'] ?? ''),
					'matches_total' => (int) ($row['matches_total'] ?? 0),
					'avg_rating' => isset($row['avg_rating']) ? (float) $row['avg_rating'] : 0.0,
					'rated_matches' => (int) ($row['rated_matches'] ?? 0),
					'country' => $land,
					'country_flag_file' => class_exists('PlayersDataService') ? PlayersDataService::getFlagFilename($land) : '',
					'league' => $liga,
					'league_id' => (int) ($row['league_id'] ?? $ligaId),
					'league_logo' => (string) ($row['league_logo'] ?? $ligaLogo),
					'picture' => (string) ($row['picture'] ?? ''),
					'age' => (int) ($row['age'] ?? 0),
					'attr_strenge' => (int) ($row['attr_strenge'] ?? 50),
					'attr_kulanz' => (int) ($row['attr_kulanz'] ?? 50),
					'attr_laufstaerke' => (int) ($row['attr_laufstaerke'] ?? 50),
					'attr_autoritaet' => (int) ($row['attr_autoritaet'] ?? 50),
					'attr_erfahrung_spiele' => (int) ($row['attr_erfahrung_spiele'] ?? 0),
					'attr_stressresistenz' => (int) ($row['attr_stressresistenz'] ?? 50),
					'attr_var_kompetenz' => (int) ($row['attr_var_kompetenz'] ?? 50),
					'attr_fairness' => (int) ($row['attr_fairness'] ?? 50),
					'attr_entscheidungsqualitaet' => (int) ($row['attr_entscheidungsqualitaet'] ?? 50),
					'international_allowed' => (int) ($row['international_allowed'] ?? 0),
					'international_prestige' => (int) ($row['international_prestige'] ?? 0),
					'international_category' => (string) ($row['international_category'] ?? 'none'),
					'international_since' => (int) ($row['international_since'] ?? 0),
					'international_experience' => (int) ($row['international_experience'] ?? 0),
					'home_region' => (string) ($row['home_region'] ?? ''),
					'national_status' => (string) ($row['national_status'] ?? 'active'),
					'min_rest_days' => (int) ($row['min_rest_days'] ?? 2),
					'max_season_matches' => (int) ($row['max_season_matches'] ?? 40),
					'available_national' => (int) ($row['available_national'] ?? 1),
					'available_international' => (int) ($row['available_international'] ?? 1),
					'available_cup' => (int) ($row['available_cup'] ?? 1),
				);
			}
		}

		$this->_sortLeagues($leagues);
		sort($countries);
		if ($country !== '' && isset($leaguesByCountry[$country]) && is_array($leaguesByCountry[$country])) {
			$leagues = $leaguesByCountry[$country];
			$this->_sortLeagues($leagues);
		}

		$specialCompetitions = array(
			'__wm' => 'WM',
			'__em' => 'EM',
			'__cl' => 'Champions League',
			'__el' => 'Europa League',
			'__ecl' => 'Conference League',
			'__supercup' => 'Super Cup',
		);
		if ($country === '') {
			foreach ($specialCompetitions as $key => $label) {
				if (!in_array($key, $leagues, true)) {
					$leagues[] = $key;
				}
			}
		}

		$leagueIdFilter = 0;
		if ($league !== '' && isset($leagueIdsByName[$league])) {
			$leagueIdFilter = (int) $leagueIdsByName[$league];
		}
		$statsContext = $this->_contextFromFilter($league, $leagueIdFilter);
		$statsByRef = array();
		if ($data['enabled'] && class_exists('RefereePreviewStatsService')) {
			$ids = array();
			foreach ($rows as $r0) {
				$ids[] = (int) $r0['referee_id'];
			}
			$statsByRef = RefereePreviewStatsService::getCareerStatsBulk($this->_db, $ids, $statsContext, false);
		}

		$rows = array_values(array_filter($rows, function($r) use ($country, $league) {
			if ($country !== '' && (string) ($r['country'] ?? '') !== $country) return false;
			if ($league !== '' && strpos((string) $league, '__') !== 0 && (string) ($r['league'] ?? '') !== $league) return false;
			return true;
		}));

		$rowsCalculated = array();
		foreach ($rows as $row) {
			$rid = (int) ($row['referee_id'] ?? 0);
			$st = isset($statsByRef[$rid]) && is_array($statsByRef[$rid]) ? $statsByRef[$rid] : array();
			if (($st['avg_referee_rating'] ?? null) !== null) $row['avg_rating'] = (float) $st['avg_referee_rating'];
			if (isset($st['rated_matches'])) $row['rated_matches'] = (int) $st['rated_matches'];
			$matches = max(1, (int) ($st['matches'] ?? 0));
			$cardsPerMatch = ((int) ($st['yellows'] ?? 0) + (int) ($st['yellow_reds'] ?? 0) + ((int) ($st['reds'] ?? 0) * 1.25)) / $matches;
			$redPerMatch = ((int) ($st['reds'] ?? 0)) / $matches;
			$homePct = (int) round(((int) ($st['home_wins'] ?? 0) / $matches) * 100);
			$awayPct = (int) round(((int) ($st['away_wins'] ?? 0) / $matches) * 100);
			$drawPct = (int) round(((int) ($st['draws'] ?? 0) / $matches) * 100);
			$biasDelta = $homePct - $awayPct;
			$biasLabel = 'Neutral';
			if ($biasDelta >= 10) $biasLabel = 'Heimlastig';
			if ($biasDelta <= -10) $biasLabel = 'Auswärtsfreundlich';
			$strictnessLabel = $this->_strictnessLabel((int) ($row['attr_strenge'] ?? 50));
			$experienceLabel = 'Niedrig';
			$mt = $this->_experienceGames($row);
			if ($mt >= 200) $experienceLabel = 'Sehr hoch';
			elseif ($mt >= 140) $experienceLabel = 'Hoch';
			elseif ($mt >= 80) $experienceLabel = 'Mittel';

			$row['stats'] = $st;
			$row['cards_per_match'] = round($cardsPerMatch, 1);
			$row['red_per_match'] = round($redPerMatch, 2);
			$row['goals_per_match'] = isset($st['avg_goals_per_match']) ? (float) $st['avg_goals_per_match'] : 0.0;
			$row['home_pct'] = $homePct;
			$row['away_pct'] = $awayPct;
			$row['draw_pct'] = $drawPct;
			$row['bias_delta'] = $biasDelta;
			$row['bias_label'] = $biasLabel;
			$row['strictness_label'] = $strictnessLabel;
			$row['experience_label'] = $experienceLabel;
			$row['experience_games'] = $mt;
			$row['experience_pct'] = min(100, (int) round(($mt / 250) * 100));
			$rowsCalculated[] = $row;
		}
		$rows = $rowsCalculated;

		if ($league !== '' && strpos($league, '__') === 0) {
			$rows = array_values(array_filter($rows, function($r) {
				return (int) (($r['stats']['matches'] ?? 0)) > 0;
			}));
			foreach ($rows as $idx => $row) {
				if (isset($row['league']) && $row['league'] !== '') {
					$rows[$idx]['league'] = (string) $row['league'];
				}
			}
		}
		if ($country !== '' && $league !== '' && strpos($league, '__') !== 0 && !in_array($league, $leagues, true)) {
			$league = '';
		}

		$rowsByReferee = array();
		foreach ($rows as $row) {
			$rid = (int) ($row['referee_id'] ?? 0);
			if ($rid < 1) continue;
			$leagueName = trim((string) ($row['league'] ?? ''));
			if (!isset($rowsByReferee[$rid])) {
				$row['_league_names'] = $leagueName !== '' ? array($leagueName) : array();
				$rowsByReferee[$rid] = $row;
				continue;
			}
			if ($leagueName !== '' && !in_array($leagueName, $rowsByReferee[$rid]['_league_names'], true)) {
				$rowsByReferee[$rid]['_league_names'][] = $leagueName;
			}
		}
		$rows = array_values($rowsByReferee);
		foreach ($rows as $idx => $row) {
			$leagueNames = $row['_league_names'];
			$this->_sortLeagues($leagueNames);
			$rows[$idx]['league'] = implode(', ', $leagueNames);
			unset($rows[$idx]['_league_names']);
		}

		usort($rows, function($a, $b) use ($sort) {
			$cmpNum = function($x, $y) {
				if ($x == $y) return 0;
				return ($x > $y) ? -1 : 1;
			};
			switch ($sort) {
				case 'experience':
				case 'matches': $c = $cmpNum((int) $a['experience_games'], (int) $b['experience_games']); break;
				case 'strictness': $c = $cmpNum((int) $a['attr_strenge'], (int) $b['attr_strenge']); break;
				case 'cards': $c = $cmpNum((float) $a['cards_per_match'], (float) $b['cards_per_match']); break;
				case 'home_bias': $c = $cmpNum(abs((int) $a['bias_delta']), abs((int) $b['bias_delta'])); break;
				case 'goals': $c = $cmpNum((float) $a['goals_per_match'], (float) $b['goals_per_match']); break;
				default: $c = $cmpNum((float) $a['avg_rating'], (float) $b['avg_rating']); break;
			}
			if ($c !== 0) return $c;
			return strcmp((string) $a['referee_name'], (string) $b['referee_name']);
		});

		$uniqueRows = array();
		foreach ($rows as $row) {
			$rid = (int) ($row['referee_id'] ?? 0);
			if ($rid > 0 && !isset($uniqueRows[$rid])) $uniqueRows[$rid] = $row;
		}
		$summary = array(
			'total' => count($uniqueRows), 'avg_rating' => null, 'rated_matches' => 0, 'avg_yellows' => 0.0, 'avg_reds' => 0.0,
			'strictest' => null, 'most_experienced' => null
		);
		$ratingWeighted = 0.0;
		$ratingMatches = 0;
		$totalMatches = 0;
		$totalYellows = 0;
		$totalReds = 0;
		foreach ($uniqueRows as $row) {
			$rated = (int) ($row['rated_matches'] ?? 0);
			if ($rated > 0) {
				$ratingWeighted += (float) ($row['avg_rating'] ?? 0) * $rated;
				$ratingMatches += $rated;
			}
			$totalMatches += (int) ($row['stats']['matches'] ?? 0);
			$totalYellows += (int) ($row['stats']['yellows'] ?? 0);
			$totalReds += (int) ($row['stats']['reds'] ?? 0);
			if (!$summary['strictest'] || (int) $row['attr_strenge'] > (int) $summary['strictest']['attr_strenge']) $summary['strictest'] = $row;
			if (!$summary['most_experienced'] || (int) $row['experience_games'] > (int) $summary['most_experienced']['experience_games']) $summary['most_experienced'] = $row;
		}
		$summary['avg_rating'] = $ratingMatches > 0 ? round($ratingWeighted / $ratingMatches, 2) : null;
		$summary['rated_matches'] = $ratingMatches;
		$summary['avg_yellows'] = $totalMatches > 0 ? round($totalYellows / $totalMatches, 2) : 0.0;
		$summary['avg_reds'] = $totalMatches > 0 ? round($totalReds / $totalMatches, 2) : 0.0;

		$topRef = null;
		$topScore = -1;
		$priorRating = $summary['avg_rating'] > 0 ? $summary['avg_rating'] : 6.0;
		foreach ($uniqueRows as $row) {
			$rated = (int) ($row['rated_matches'] ?? 0);
			if ($rated < 3) continue;
			$weight = min(1.0, $rated / 10.0);
			$score = ((float) $row['avg_rating'] * $weight) + ($priorRating * (1.0 - $weight));
			if ($score > $topScore) { $topScore = $score; $topRef = $row; }
		}
		$totalRows = count($rows);
		$totalPages = max(1, (int) ceil($totalRows / $perPage));
		$page = min($page, $totalPages);
		$firstRow = $totalRows > 0 ? (($page - 1) * $perPage) + 1 : 0;
		$lastRow = min($totalRows, $page * $perPage);
		$rows = array_slice($rows, ($page - 1) * $perPage, $perPage);
		$profile = $this->_loadProfile($profileId);

		return array(
			'refereeDirectoryEnabled' => $data['enabled'],
			'refereeDirectoryBlocks' => $data['blocks'],
			'refereeDirectoryStats' => $statsByRef,
			'refereeDirectoryRows' => $rows,
			'refereeDirectorySummary' => $summary,
			'refereeDirectoryPagination' => array(
				'page' => $page, 'per_page' => $perPage, 'pages' => $totalPages, 'total' => $totalRows,
				'first' => $firstRow, 'last' => $lastRow, 'items' => $this->_buildPagination($page, $totalPages)
			),
			'refereeDirectoryCountries' => $countries,
			'refereeDirectoryLeagues' => $leagues,
			'refereeDirectoryFilter' => array(
				'country' => $country,
				'league' => $league,
				'sort' => $sort,
				'per_page' => $perPage,
			),
			'refereeDirectorySpecialCompetitions' => $specialCompetitions,
			'refereeDirectoryTopRef' => $topRef,
			'refereeDirectoryProfile' => $profile,
		);
	}
}
