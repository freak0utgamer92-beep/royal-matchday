<?php
/**
 * National cup auto-generator per country per season.
 *
	 * Uses one stable cup per country and creates the season's knock-out rounds
	 * (with optional qualification round),
 * seeds first matches, and seeds BYE teams into pending list for the main round.
 *
 * Notes:
 * - Uses existing cup engine (cup_round + SimulationCupMatchHelper) to advance rounds.
	 * - Cup matches store their season_id; the cup name therefore remains stable.
 * - Optional config: <code>national_cup_qualification_round_name</code> (default „Qualifikation“) = Name der
 *   Vor-Runde in <code>cup_round</code>/<code>pokalrunde</code>, wenn die Teilnehmerzahl keine Zweierpotenz ist.
 *   <code>national_cup_qualification_round_aliases</code> = kommagetrennte Zusatznamen für Abgleich mit Alt-Daten.
 */
class NationalCupService {

	/**
	 * Namen der optionalen Vor-Runde (schwächere Vereine gegeneinander, bis die Feldgröße 2^n passt).
	 * Primär aus Config, plus Alias-Liste (z. B. „Qualifikation,Vorrunde“).
	 *
	 * @return list<string>
	 */
	public static function qualificationRoundNamesForMatching() {
		$primary = trim((string) getConfig('national_cup_qualification_round_name', 'Qualifikation'));
		$aliasesCsv = trim((string) getConfig('national_cup_qualification_round_aliases', 'Qualifikation'));
		$out = array();
		if ($primary !== '') {
			$out[] = $primary;
		}
		foreach (explode(',', $aliasesCsv) as $part) {
			$t = trim((string) $part);
			if ($t !== '' && !in_array($t, $out, true)) {
				$out[] = $t;
			}
		}
		if (!count($out)) {
			$out[] = 'Qualifikation';
		}
		return $out;
	}

	/**
	 * Index der <code>cup_round</code>-Zeile, die als Vor-Runde gilt (Alias-Abgleich), oder -1.
	 *
	 * @param array<int,array<string,mixed>> $roundRows Zeilen mit Schlüssel <code>name</code>
	 */
	public static function findQualificationRoundIndex(array $roundRows) {
		$aliases = self::qualificationRoundNamesForMatching();
		foreach ($roundRows as $i => $row) {
			$nm = trim((string) ($row['name'] ?? ''));
			foreach ($aliases as $lbl) {
				if (strcasecmp($nm, $lbl) === 0) {
					return (int) $i;
				}
			}
		}
		return -1;
	}

	/**
	 * Repairs an already generated national-cup round chain without rebuilding it.
	 * Existing results and manually entered valid dates remain untouched. Only a
	 * date that is not later than its logical predecessor is moved forward.
	 */
	public static function repairRoundChronology(DbConnection $db) {
		$configs = array();
		$res = $db->querySelect(
			'display_name,round_gap_days',
			'competition_config',
			"competition_type = 'national_cup' AND active = 1 AND TRIM(display_name) <> ''"
		);
		while ($row = $res->fetch_array()) {
			$name = trim((string) ($row['display_name'] ?? ''));
			if ($name !== '') $configs[$name] = max(1, (int) ($row['round_gap_days'] ?? 14));
		}
		$res->free();

		$changed = 0;
		foreach ($configs as $cupName => $gapDays) {
			$cups = $db->querySelect('id', 'cup', "archived != '1' AND TRIM(name) = '%s'", $cupName);
			while ($cup = $cups->fetch_array()) {
				$cupId = (int) ($cup['id'] ?? 0);
				if ($cupId < 1) continue;
				$rounds = array();
				$r = $db->querySelect('id,name,firstround_date', 'cup_round', 'cup_id = %d', $cupId);
				while ($round = $r->fetch_array()) $rounds[] = $round;
				$r->free();
				usort($rounds, function ($a, $b) {
					$wa = NationalCupService::_roundSortWeight((string) ($a['name'] ?? ''));
					$wb = NationalCupService::_roundSortWeight((string) ($b['name'] ?? ''));
					if ($wa === $wb) return (int) ($a['id'] ?? 0) <=> (int) ($b['id'] ?? 0);
					return $wa <=> $wb;
				});
				$previousDate = 0;
				$previousId = 0;
				foreach ($rounds as $index => $round) {
					$roundId = (int) ($round['id'] ?? 0);
					$oldDate = (int) ($round['firstround_date'] ?? 0);
					$newDate = $oldDate;
					if ($previousDate > 0 && $newDate <= $previousDate) {
						$newDate = $previousDate + ($gapDays * 86400);
					}
					$data = array(
						'finalround' => ($index === count($rounds) - 1) ? '1' : '0',
						'from_winners_round_id' => $previousId > 0 ? (string) $previousId : '',
					);
					if ($newDate !== $oldDate) {
						$data['firstround_date'] = (string) $newDate;
						$db->queryUpdate(
							array('datum' => (string) $newDate),
							'spiel',
							"spieltyp = 'Pokalspiel' AND pokalname = '%s' AND pokalrunde = '%s' AND datum = %d AND (berechnet IS NULL OR berechnet <> '1')",
							array($cupName, (string) ($round['name'] ?? ''), $oldDate)
						);
						$changed++;
					}
					$db->queryUpdate($data, 'cup_round', 'id = %d', $roundId);
					$previousDate = $newDate;
					$previousId = $roundId;
				}
			}
			$cups->free();
		}
		return $changed;
	}

	private static function _roundSortWeight($roundName) {
		$key = self::_normalizeRoundKey($roundName);
		if (in_array($key, array('qualifikation', 'vorrunde'), true)) return 10;
		if (preg_match('/^runde\s+(\d+)$/u', $key, $m)) return 20 + (int) $m[1];
		if ($key === 'sechzehntelfinale') return 30;
		if ($key === 'achtelfinale') return 40;
		if ($key === 'viertelfinale') return 50;
		if ($key === 'halbfinale') return 60;
		if ($key === 'finale') return 70;
		return 35;
	}
	private static function _countryNameToCodeMap(DbConnection $db) {
		static $cache = null;
		if (is_array($cache)) return $cache;
		$cache = array();
		if (!self::_leagueHasColumn($db, 'country_code')) return $cache;
		$r = $db->querySelect('DISTINCT country_code, land', 'liga', "country_code IS NOT NULL AND country_code <> ''");
		while ($row = $r->fetch_array()) {
			$cc = strtoupper(trim((string) ($row['country_code'] ?? '')));
			$land = self::_lowerUtf8(trim((string) ($row['land'] ?? '')));
			if ($cc !== '' && $land !== '' && !isset($cache[$land])) {
				$cache[$land] = $cc;
			}
		}
		$r->free();
		return $cache;
	}

	private static function _normalizeCountryToken(DbConnection $db, $token) {
		$token = trim((string) $token);
		if ($token === '') return '';
		$up = strtoupper($token);
		if (preg_match('/^[A-Z]{2,3}$/', $up)) return $up;
		$map = self::_countryNameToCodeMap($db);
		$key = self::_lowerUtf8($token);
		if (isset($map[$key])) return $map[$key];
		return $up;
	}

	private static function _lowerUtf8($value) {
		$value = (string) $value;
		if (function_exists('mb_strtolower')) {
			return mb_strtolower($value, 'UTF-8');
		}
		return strtolower($value);
	}
	private static function _leagueHasColumn(DbConnection $db, $col) {
		return self::_tableHasColumn($db,'liga',$col);
	}

	private static function _tableHasColumn(DbConnection $db, $table, $col) {
		$table = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $table);
		$col = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $col);
		if ($table === '' || $col === '') return false;
		$r = @$db->connection->query("SHOW COLUMNS FROM `" . $table . "` LIKE '" . $db->connection->real_escape_string($col) . "'");
		$ok = $r && (int) $r->num_rows > 0;
		if ($r) $r->free();
		return $ok;
	}

	private static function _countryInfoByLeague(DbConnection $db, $leagueId) {
		$leagueId = (int) $leagueId;
		$cols = array('id', 'land', 'name', 'is_reserve');
		if (self::_leagueHasColumn($db, 'country_code')) {
			$cols[] = 'country_code';
		}
		$r = $db->querySelect(implode(',', $cols), 'liga', 'id = %d', $leagueId, 1);
		$row = $r->fetch_array();
		$r->free();
		$land = trim((string) ($row['land'] ?? ''));
		$cc = '';
		if (isset($row['country_code'])) {
			$cc = strtoupper(trim((string) $row['country_code']));
		}
		$key = $cc !== '' ? $cc : $land;
		return array(
			'country_key' => $key,
			'country_code' => $cc,
			'country_name' => $land !== '' ? $land : $key,
		);
	}

	private static function _parseCountryNameOverrides(DbConnection $db) {
		// Format: "Deutschland:DFB-Pokal;England:FA Cup;Argentinien:Copa Argentina" (codes also supported)
		$raw = trim((string) getConfig('national_cup_country_names', ''));
		$out = array();
		if ($raw === '') return $out;
		$parts = preg_split('/\s*;\s*/', $raw);
		foreach ($parts as $p) {
			$p = trim((string) $p);
			if ($p === '' || strpos($p, ':') === false) continue;
			list($cc, $name) = explode(':', $p, 2);
			$cc = self::_normalizeCountryToken($db, $cc);
			$name = trim((string) $name);
			if ($cc !== '' && $name !== '') $out[$cc] = $name;
		}
		return $out;
	}

	private static function _parseCompetitionGroups(DbConnection $db) {
		// Format: "Copa Libertadores|Brasilien,Argentinien;DACH-Cup|Deutschland,Österreich,Schweiz" (codes also supported)
		$raw = trim((string) getConfig('national_cup_competitions', 'Copa Libertadores|BR,AR'));
		$out = array();
		if ($raw === '') return $out;
		$parts = preg_split('/\s*;\s*/', $raw);
		foreach ($parts as $p) {
			$p = trim((string) $p);
			if ($p === '' || strpos($p, '|') === false) continue;
			list($name, $countriesRaw) = explode('|', $p, 2);
			$name = trim((string) $name);
			if ($name === '') continue;
			$tokens = preg_split('/\s*,\s*/', (string) $countriesRaw);
			$countries = array();
			foreach ($tokens as $t) {
				$norm = self::_normalizeCountryToken($db, $t);
				if ($norm !== '') $countries[] = $norm;
			}
			$countries = array_values(array_unique($countries));
			if (!count($countries)) continue;
			$out[] = array('name' => $name, 'countries' => $countries);
		}
		return $out;
	}

	private static function _resolveCupDefinition(DbConnection $db, $countryName, $countryCode, $seasonName) {
		$countryName = trim((string) $countryName);
		$seasonName = trim((string) $seasonName);
		$cc = strtoupper(trim((string) $countryCode));
		$countryToken = self::_normalizeCountryToken($db, $countryName);

        if (RmdCompetitionRewards::ready($db)) {
            $key=RmdCompetitionTimes::country($countryName?:$cc);
            $alias=$key==='GB-SCT'?'SCO':$key;
            $config=RmdSpotlightService::query($db,"SELECT display_name FROM competition_config
                WHERE competition_type='national_cup' AND (country_key IN (?,?) OR country_name=?) AND active=1
                ORDER BY competitioncore_rules IS NOT NULL DESC,id LIMIT 1",[$key,$alias,$countryName])[0]??null;
            if ($config) return ['base_name'=>$config['display_name'],'countries'=>array_values(array_unique(array_filter([$cc,$key,$alias])))];
        }
		$groups = self::_parseCompetitionGroups($db);
		foreach ($groups as $g) {
			$countries = (array) ($g['countries'] ?? array());
			$countryToken2 = '';
			if ($countryToken !== '') {
				$countryToken2 = substr($countryToken, 0, 2);
			}
			if (
				($cc !== '' && in_array($cc, $countries, true))
				|| ($countryToken !== '' && in_array($countryToken, $countries, true))
				|| ($countryToken2 !== '' && in_array($countryToken2, $countries, true))
			) {
				$base = trim((string) ($g['name'] ?? ''));
				return array(
					'base_name' => $base !== '' ? $base : 'Nationaler Pokal',
					'countries' => $countries
				);
			}
		}

		$overrides = self::_parseCountryNameOverrides($db);
		if ($cc !== '' && isset($overrides[$cc])) {
			return array(
				'base_name' => (string) $overrides[$cc],
				'countries' => array($cc)
			);
		}
		if ($countryToken !== '' && isset($overrides[$countryToken])) {
			return array(
				'base_name' => (string) $overrides[$countryToken],
				'countries' => array($countryToken)
			);
		}

		$base = 'Nationaler Pokal ' . ($countryName !== '' ? $countryName : $cc);
		return array(
			'base_name' => trim((string) $base),
			'countries' => array_filter(array($cc))
		);
	}

	private static function _cupName(DbConnection $db, $countryName, $countryCode, $seasonName) {
		$def = self::_resolveCupDefinition($db, $countryName, $countryCode, $seasonName);
		$baseName = trim((string) ($def['base_name'] ?? 'Nationaler Pokal'));
		// Der Wettbewerbsname ist dauerhaft stabil. Die Saison wird separat
		// geführt und darf keine neuen Pokal-Identitäten erzeugen.
		return self::_truncateCupName($baseName);
	}

	public static function getCupNameForLeagueSeason(DbConnection $db, $leagueId, $seasonName) {
		$ci = self::_countryInfoByLeague($db, (int) $leagueId);
		$cupName = self::_cupName($db, (string) ($ci['country_name'] ?? ''), (string) ($ci['country_code'] ?? ''), (string) $seasonName);
		if (class_exists('CompetitionConfigurationService')) {
			$config = CompetitionConfigurationService::getNationalConfig(
				$db,
				(string) ($ci['country_name'] ?? ''),
				(string) ($ci['country_code'] ?? '')
			);
			$configuredName = trim((string) ($config['display_name'] ?? ''));
			if ($configuredName !== '') {
				$cupName = self::_stableCupName($configuredName);
			}
		}
		return self::_truncateCupName(self::_stableCupName($cupName));
	}

	public static function getCompetitionPreview(DbConnection $db) {
		$out = array();
		$leagueEligibility = self::_cupLeagueEligibilitySql($db, 'L');
        if (RmdCompetitionRewards::ready($db)) {
            $key=RmdCompetitionTimes::country($countryName?:$cc);
            $alias=$key==='GB-SCT'?'SCO':$key;
            $config=RmdSpotlightService::query($db,"SELECT display_name FROM competition_config
                WHERE competition_type='national_cup' AND (country_key IN (?,?) OR country_name=?) AND active=1
                ORDER BY competitioncore_rules IS NOT NULL DESC,id LIMIT 1",[$key,$alias,$countryName])[0]??null;
            if ($config) return ['base_name'=>$config['display_name'],'countries'=>array_values(array_unique(array_filter([$cc,$key,$alias])))];
        }
		$groups = self::_parseCompetitionGroups($db);
		$seenCountry = array();
		foreach ($groups as $g) {
			$countries = (array) ($g['countries'] ?? array());
			$countries = array_values(array_unique(array_filter(array_map('strtoupper', $countries))));
			if (!count($countries)) continue;
			$esc = array();
			foreach ($countries as $cc) {
				$seenCountry[$cc] = true;
				$esc[] = "'" . $db->connection->real_escape_string($cc) . "'";
			}
			$where = "T.status = '1' AND (T.nationalteam IS NULL OR T.nationalteam = '0') AND (T.is_reserve IS NULL OR T.is_reserve = 0)"
				. " AND (L.is_reserve IS NULL OR L.is_reserve = 0)" . $leagueEligibility . " AND L.country_code IN (" . implode(',', $esc) . ")";
			$rt = $db->querySelect('COUNT(*) AS hits', 'verein AS T INNER JOIN liga AS L ON L.id = T.liga_id', $where, array(), 1);
			$tr = $rt->fetch_array(); $rt->free();
			$rl = $db->querySelect('COUNT(*) AS hits', 'liga AS L', 'L.country_code IN (' . implode(',', $esc) . ') AND (L.is_reserve IS NULL OR L.is_reserve = 0)' . $leagueEligibility, array(), 1);
			$lr = $rl->fetch_array(); $rl->free();
			$teamHits = (int) ($tr['hits'] ?? 0);
			$leagueHits = (int) ($lr['hits'] ?? 0);
			if ($teamHits === 0 && $leagueHits === 0) {
				$escUpper = array();
			foreach ($countries as $ct) {
				$up = function_exists('mb_strtoupper') ? mb_strtoupper((string) $ct, 'UTF-8') : strtoupper((string) $ct);
				$escUpper[] = "'" . $db->connection->real_escape_string($up) . "'";
				}
				$whereFallbackTeams = "T.status = '1' AND (T.nationalteam IS NULL OR T.nationalteam = '0') AND (T.is_reserve IS NULL OR T.is_reserve = 0)"
					. " AND (L.is_reserve IS NULL OR L.is_reserve = 0)" . $leagueEligibility . " AND UPPER(L.land) IN (" . implode(',', $escUpper) . ")";
				$rt2 = $db->querySelect('COUNT(*) AS hits', 'verein AS T INNER JOIN liga AS L ON L.id = T.liga_id', $whereFallbackTeams, array(), 1);
				$tr2 = $rt2->fetch_array(); $rt2->free();
				$rl2 = $db->querySelect('COUNT(*) AS hits', 'liga AS L', '(L.is_reserve IS NULL OR L.is_reserve = 0)' . $leagueEligibility . ' AND UPPER(L.land) IN (' . implode(',', $escUpper) . ')', array(), 1);
				$lr2 = $rl2->fetch_array(); $rl2->free();
				$teamHits = (int) ($tr2['hits'] ?? 0);
				$leagueHits = (int) ($lr2['hits'] ?? 0);
			}
			$out[] = array(
				'name' => (string) ($g['name'] ?? ''),
				'countries' => $countries,
				'team_count' => $teamHits,
				'league_count' => $leagueHits,
				'type' => 'group'
			);
		}
		$overrides = self::_parseCountryNameOverrides($db);
		foreach ($overrides as $cc => $name) {
			if (isset($seenCountry[$cc])) continue;
			$rt = $db->querySelect('COUNT(*) AS hits', 'verein AS T INNER JOIN liga AS L ON L.id = T.liga_id',
				"T.status = '1' AND (T.nationalteam IS NULL OR T.nationalteam = '0') AND (T.is_reserve IS NULL OR T.is_reserve = 0) AND (L.is_reserve IS NULL OR L.is_reserve = 0)" . $leagueEligibility . " AND L.country_code = '%s'",
				array((string) $cc), 1);
			$tr = $rt->fetch_array(); $rt->free();
			$teamHits = (int) ($tr['hits'] ?? 0);
			if ($teamHits === 0) {
				$rt2 = $db->querySelect('COUNT(*) AS hits', 'verein AS T INNER JOIN liga AS L ON L.id = T.liga_id',
					"T.status = '1' AND (T.nationalteam IS NULL OR T.nationalteam = '0') AND (T.is_reserve IS NULL OR T.is_reserve = 0) AND (L.is_reserve IS NULL OR L.is_reserve = 0)" . $leagueEligibility . " AND UPPER(L.land) = '%s'",
					array(function_exists('mb_strtoupper') ? mb_strtoupper((string) $cc, 'UTF-8') : strtoupper((string) $cc)), 1);
				$tr2 = $rt2->fetch_array(); $rt2->free();
				$teamHits = (int) ($tr2['hits'] ?? 0);
			}
			$out[] = array(
				'name' => (string) $name,
				'countries' => array($cc),
				'team_count' => $teamHits,
				'league_count' => 0,
				'type' => 'country'
			);
		}
		return $out;
	}

	private static function _cupLeagueEligibilitySql(DbConnection $db, $alias) {
		$alias = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $alias);
		$sql = '';
		if (self::_leagueHasColumn($db, 'visibility_mode')) {
			$sql .= " AND COALESCE(" . $alias . ".visibility_mode,'active') <> 'disabled'";
		}
		if (self::_leagueHasColumn($db, 'national_cup_eligible')) {
			$sql .= " AND COALESCE(" . $alias . ".national_cup_eligible,1) = 1";
		}
		return $sql;
	}

	public static function ensureCompetitionRecord(DbConnection $db, string $name): int {
		return self::_ensureCup($db,$name);
	}

	private static function _ensureCup(DbConnection $db, $cupName) {
		$cupName = self::_normalizeCupEntityName((string) $cupName);
		if ($cupName === '') {
			return 0;
		}
		$chk = $db->querySelect('id,winner_award,second_award,perround_award', 'cup', "TRIM(name) = '%s'", $cupName, 1);
		$row = $chk->fetch_array();
		$chk->free();
		if ($row && (int) ($row['id'] ?? 0) > 0) {
			$cupId = (int) $row['id'];
			$w = (int) ($row['winner_award'] ?? 0);
			$s = (int) ($row['second_award'] ?? 0);
			$p = (int) ($row['perround_award'] ?? 0);
			if ($w + $s + $p < 1) {
				$db->queryUpdate(array(
					'winner_award' => '2500000',
					'second_award' => '1000000',
					'perround_award' => '150000',
				), 'cup', 'id = %d', $cupId);
			}
			return $cupId;
		}

		// Default prizes per concept (can be edited in admin afterwards).
		$db->queryInsert(array(
			'name' => $cupName,
			'winner_id' => '',
			'logo' => '',
			'winner_award' => (string) 2500000,
			'second_award' => (string) 1000000,
			'perround_award' => (string) 150000,
			'archived' => '0'
		), 'cup');
		return (int) $db->getLastInsertedId();
	}

	/**
	 * Setzt Standard-Prämien für alle <code>cup</code>-Zeilen ohne Betrag (z. B. manuell angelegte internationale Pokale).
	 *
	 * @return int Anzahl aktualisierter Zeilen
	 */
	public static function backfillCupAwardsWhereZero(DbConnection $db) {
		if (!$db->connection) {
			return 0;
		}
		$sql = 'UPDATE cup SET winner_award = 2500000, second_award = 1000000, perround_award = 150000'
			. ' WHERE (archived IS NULL OR archived = \'\' OR archived = \'0\' OR archived = 0)'
			. ' AND (COALESCE(winner_award,0) + COALESCE(second_award,0) + COALESCE(perround_award,0)) = 0';
		@$db->connection->query($sql);
		return (int) $db->connection->affected_rows;
	}

	/** Gleiche Logik wie Pokal-Strings in <code>spiel</code> (NBSP/BOM …). */
	private static function _normalizeCupEntityName($name) {
		$name = trim((string) $name);
		if ($name === '' || !function_exists('preg_replace')) {
			return $name;
		}
		return trim(preg_replace('/[\x{00A0}\x{FEFF}\x{202F}\x{2007}\x{200B}-\x{200D}]+/u', '', $name));
	}

	private static function _truncateCupName($name) {
		$name = self::_normalizeCupEntityName((string) $name);
		if (function_exists('mb_substr')) {
			return trim((string) mb_substr($name, 0, 30, 'UTF-8'));
		}
		return trim((string) substr($name, 0, 30));
	}

	/** Entfernt versehentlich in den Wettbewerbsnamen geschriebene Saisonbezeichner. */
	private static function _stableCupName($name) {
		$name = self::_normalizeCupEntityName((string) $name);
		$name = preg_replace('/\s+(?:(?:19|20)\d{2}|Saison\s+\d+)\s*$/iu', '', $name);
		return self::_truncateCupName($name);
	}

	/**
	 * Nationale Pokale umfassen alle Profiligen eines Landes. Deshalb wird eine
	 * stabile Saison-ID als technischer Anker verwendet, auch wenn jede Liga eine
	 * eigene Zeile in `saison` besitzt.
	 */
	private static function _canonicalSeasonIdForCountry(DbConnection $db, $fallbackSeasonId, $seasonName, $cupName, array $countryInfo) {
		$fallbackSeasonId = (int) $fallbackSeasonId;
		$seasonName = trim((string) $seasonName);
		$cupName = trim((string) $cupName);

		$cycleId = 0;
		if (class_exists('SeasonCycleService') && method_exists('SeasonCycleService', 'cycleIdForSeason')) {
			$cycleId = (int) SeasonCycleService::cycleIdForSeason($db, $fallbackSeasonId);
		} elseif (self::_tableHasColumn($db, 'saison', 'season_cycle_id')) {
			$cycleRes = $db->querySelect('season_cycle_id', 'saison', 'id = %d', $fallbackSeasonId, 1);
			$cycleRow = $cycleRes ? $cycleRes->fetch_array() : null;
			if ($cycleRes) $cycleRes->free();
			$cycleId = (int) ($cycleRow['season_cycle_id'] ?? 0);
		}

		if ($cupName !== '' && class_exists('MatchesDataService')) {
			$dominantSeasonId = (int) MatchesDataService::resolveDominantPokalSeasonIdForCup($db, $cupName);
			if ($dominantSeasonId > 0) {
				$cycleCondition = $cycleId > 0 && self::_tableHasColumn($db, 'saison', 'season_cycle_id')
					? 'season_cycle_id = ' . (int) $cycleId
					: "name = '" . $db->connection->real_escape_string($seasonName) . "'";
				$check = $db->querySelect('id', 'saison', 'id = %d AND ' . $cycleCondition, $dominantSeasonId, 1);
				$row = $check ? $check->fetch_array() : null;
				if ($check) {
					$check->free();
				}
				if ($row) {
					return $dominantSeasonId;
				}
			}
		}

		$where = array("(L.is_reserve IS NULL OR L.is_reserve = 0)");
		$params = array();
		if ($cycleId > 0 && self::_tableHasColumn($db, 'saison', 'season_cycle_id')) {
			$where[] = 'S.season_cycle_id = %d';
			$params[] = $cycleId;
		} else {
			$where[] = "S.name = '%s'";
			$params[] = $seasonName;
		}
		$countryCode = strtoupper(trim((string) ($countryInfo['country_code'] ?? '')));
		$countryName = trim((string) ($countryInfo['country_name'] ?? ''));
		if ($countryCode !== '' && self::_leagueHasColumn($db, 'country_code')) {
			$where[] = "UPPER(TRIM(L.country_code)) = '%s'";
			$params[] = $countryCode;
		} elseif ($countryName !== '') {
			$where[] = "TRIM(L.land) = '%s'";
			$params[] = $countryName;
		}
		$res = $db->querySelect(
			'S.id',
			'saison AS S INNER JOIN liga AS L ON L.id = S.liga_id',
			implode(' AND ', $where) . ' ORDER BY L.id ASC, S.id ASC',
			$params,
			1
		);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		return $row ? (int) ($row['id'] ?? $fallbackSeasonId) : $fallbackSeasonId;
	}

	private static function _roundLabelsForMainSize($mainSize) {
		$mainSize = max(2, (int) $mainSize);
		$labels = array();
		$n = $mainSize;
		$earlyRound = 1;
		while ($n > 2) {
			if ($n === 16) $labels[] = 'Achtelfinale';
			elseif ($n === 8) $labels[] = 'Viertelfinale';
			elseif ($n === 4) $labels[] = 'Halbfinale';
			else {
				$labels[] = 'Runde ' . $earlyRound;
				$earlyRound++;
			}
			$n = (int) ($n / 2);
		}
		$labels[] = 'Finale';
		return $labels;
	}

	private static function _ensureRounds(DbConnection $db, $cupId, $firstDateTs, $gapDays, $hasQuali, $mainSize, $roundKickoffTimes = '', ?array $standards=null) {
		$cupId = (int) $cupId;
		$firstDateTs = (int) $firstDateTs;
		$gapDays = max(1, (int) $gapDays);
		$mainSize = (int) $mainSize;
		$labels = self::_roundLabelsForMainSize($mainSize);
		$cupName = '';
		$cupRes = $db->querySelect('name', 'cup', 'id = %d', $cupId, 1);
		$cupRow = $cupRes ? $cupRes->fetch_array() : null;
		if ($cupRes) $cupRes->free();
		if ($cupRow) $cupName = trim((string) ($cupRow['name'] ?? ''));
		if ($hasQuali) {
			$qualiLabel = trim((string) getConfig('national_cup_qualification_round_name', 'Qualifikation'));
			if ($qualiLabel === '') {
				$qualiLabel = 'Qualifikation';
			}
			array_unshift($labels, $qualiLabel);
		}

		$existingByName = array();
		$resExisting = $db->querySelect(
			'id,name,firstround_date,secondround_date,groupmatches,finalround,from_winners_round_id,from_loosers_round_id',
			'cup_round',
			'cup_id = %d ORDER BY id ASC',
			$cupId
		);
		while ($row = $resExisting->fetch_array()) {
			$key = self::_normalizeRoundKey((string) ($row['name'] ?? ''));
			if ($key !== '' && !isset($existingByName[$key])) {
				$existingByName[$key] = $row;
			}
		}
		$resExisting->free();

		// Reconcile every expected round. A cup containing only "Qualifikation"
		// must not be treated as a completely configured competition.
		$prevRoundId = 0;
		$ts = $firstDateTs;
		$rounds = array();
		foreach ($labels as $idx => $label) {
			$isFinal = ($idx === count($labels) - 1);
			$base=$standards?RmdCompetitionTimes::shift($ts,0,$standards[$isFinal?1:0]):$ts;
			$roundTs = self::_applyConfiguredRoundTime($base, $cupName, $label, $roundKickoffTimes,!$standards);
			$key = self::_normalizeRoundKey($label);
			$roundId = isset($existingByName[$key]) ? (int) ($existingByName[$key]['id'] ?? 0) : 0;
			$data = array(
				'cup_id' => (string) $cupId,
				'name' => (string) $label,
				'firstround_date' => (string) $roundTs,
				'secondround_date' => '',
				'groupmatches' => '0',
				'finalround' => (string) ($isFinal ? 1 : 0),
				'from_winners_round_id' => ($idx === 0) ? '' : (string) $prevRoundId,
				'from_loosers_round_id' => ''
			);
			if ($roundId > 0) {
				$db->queryUpdate($data, 'cup_round', 'id = %d', $roundId);
			} else {
				$db->queryInsert($data, 'cup_round');
				$roundId = (int) $db->getLastInsertedId();
			}
			$rounds[] = array(
				'id' => $roundId,
				'name' => (string) $label,
				'firstround_date' => (int) $roundTs,
				'finalround' => $isFinal ? 1 : 0,
				'from_winners_round_id' => $idx === 0 ? 0 : $prevRoundId,
			);
			$prevRoundId = $roundId;
			$ts = RmdCompetitionTimes::shift($firstDateTs,($idx+1)*$gapDays);
		}
		return $rounds;
	}

	private static function _applyConfiguredRoundTime($timestamp, $cupName, $roundName, $rawRules = '', bool $useLegacy=true) {
		$rawRules = trim((string) $rawRules);
		if ($rawRules === '' && $useLegacy) $rawRules = trim((string) getConfig('national_cup_round_kickoff_times', ''));
		$selected = '';
		foreach (preg_split('/[;\r\n]+/', $rawRules) as $rule) {
			if (!preg_match('/^\s*(.*?)\s*\|\s*(.*?)\s*=\s*([0-2]?\d:[0-5]\d)\s*$/u', $rule, $m)) continue;
			$cupMatches = ($m[1] === '*' || self::_normalizeRoundKey($m[1]) === self::_normalizeRoundKey($cupName));
			$roundMatches = ($m[2] === '*' || self::_normalizeRoundKey($m[2]) === self::_normalizeRoundKey($roundName));
			if ($cupMatches && $roundMatches) $selected = $m[3];
		}
		if (!preg_match('/^([0-2]?\d):([0-5]\d)$/', $selected, $m)) return (int) $timestamp;
		$hour = min(23, (int) $m[1]);
		return RmdCompetitionTimes::shift(max(1,(int)$timestamp),0,sprintf('%02d:%02d',$hour,(int)$m[2]));
	}

	private static function _synchronizeOpenRoundMatchDates(DbConnection $db, $seasonId, $cupName, array $rounds) {
		foreach ($rounds as $round) {
			$roundName = trim((string) ($round['name'] ?? ''));
			$roundDate = (int) ($round['firstround_date'] ?? 0);
			if ($roundName === '' || $roundDate < 1) {
				continue;
			}
			$db->queryUpdate(
				array('datum' => (string) $roundDate),
				'spiel',
				"saison_id = %d AND spieltyp = 'Pokalspiel' AND pokalname = '%s' AND pokalrunde = '%s' AND (berechnet IS NULL OR berechnet <> '1')",
				array((int) $seasonId, (string) $cupName, $roundName)
			);
		}
	}

	/** Keeps every national-cup round off league days; only the final is placed after league end. */
	private static function _placeRoundsAroundLeague(DbConnection $db, $seasonId, $cupName, array $rounds, $gapDays, $finalGapDays,array $blockedLeagueDays=[]) {
		$seasonId = (int) $seasonId;
		if ($seasonId < 1 || !count($rounds)) return $rounds;
		$res = $db->querySelect('name', 'saison', 'id = %d', $seasonId, 1);
		$row = $res ? $res->fetch_array() : null;
		if ($res) $res->free();
		$seasonName = trim((string) ($row['name'] ?? ''));
		$seasonIds = array($seasonId);
		if ($seasonName !== '') {
			$res = $db->querySelect('id', 'saison', "name = '%s'", $seasonName, 1000);
			while ($row = $res->fetch_array()) $seasonIds[] = (int) ($row['id'] ?? 0);
			$res->free();
		}
		$idList = implode(',', array_values(array_unique(array_filter($seasonIds))));
		$res = $db->querySelect('datum', 'spiel', "saison_id IN (" . $idList . ") AND spieltyp = 'Ligaspiel' ORDER BY datum ASC", array(), 10000);
		$leagueDays=$blockedLeagueDays;
		$leagueEnd = 0;
		while ($row = $res->fetch_array()) {
			$ts = (int) ($row['datum'] ?? 0);
			if ($ts > 0) { $leagueDays[RmdCompetitionTimes::day($ts)->format('Y-m-d')] = true; $leagueEnd = max($leagueEnd, $ts); }
		}
		$res->free();
		$dates=self::placeRoundDates($db,$cupName,$rounds,$leagueDays,$leagueEnd,(int)$gapDays,(int)$finalGapDays);
		foreach ($dates as $round) {
			$db->queryUpdate(['firstround_date'=>(string)$round['firstround_date']], 'cup_round', 'id = %d', (int)$round['id']);
		}
		return $dates;
	}

	private static function placeRoundDates(DbConnection $db,string $cupName,array $rounds,array $leagueDays,
		int $leagueEnd,int $gapDays,int $finalGapDays,array $previewSlots=[]): array {
		$previous = 0;
		foreach ($rounds as $idx => $round) {
			$isFinal = (int) ($round['finalround'] ?? 0) === 1 || strcasecmp((string) ($round['name'] ?? ''), 'Finale') === 0;
			$ts = (int) ($round['firstround_date'] ?? 0);
			if ($isFinal && $leagueEnd > 0) {
				$time=RmdCompetitionTimes::day($ts)->format('H:i');
				$afterLeague=RmdCompetitionTimes::shift($leagueEnd,max(1,(int)$finalGapDays),$time);
				$afterPrevious=$previous>0?RmdCompetitionTimes::shift($previous,max(1,(int)$gapDays),$time):0;
				$ts = max($ts, $afterLeague, $afterPrevious);
			} else {
				$time=RmdCompetitionTimes::day($ts)->format('H:i');
				if ($previous>0) $ts=max($ts,RmdCompetitionTimes::shift($previous,max(1,(int)$gapDays),$time));
				$guard=0;
				while (isset($leagueDays[RmdCompetitionTimes::day($ts)->format('Y-m-d')]) && $guard++<90) {
					$ts=RmdCompetitionTimes::shift($ts,1,$time);
				}
			}
			if (RmdCompetitionTimes::ready($db)) {
				$time=RmdCompetitionTimes::day($ts)->format('H:i');
				for ($attempt=0;$attempt<366;$attempt++) {
					$day=RmdCompetitionTimes::day($ts)->format('Y-m-d');
					$occupied=RmdSpotlightService::query($db,"SELECT 1 FROM cup_round R JOIN cup C ON C.id=R.cup_id
						WHERE C.name<>? AND C.archived='0' AND R.firstround_date>? AND R.firstround_date<? LIMIT 1",
						[$cupName,$ts-2700,$ts+2700]);
					$forecastCollision=false;
					foreach ($previewSlots[$day]??[] as $slot) if (abs($slot-$ts)<2700) {$forecastCollision=true;break;}
					if (!$occupied && !$forecastCollision && ($isFinal || !isset($leagueDays[$day]))) break;
					$ts=RmdCompetitionTimes::shift($ts,1,$time);
				}
				if ($attempt===366) throw new DomainException('Kein freier Termin für '.$cupName.' · '.$round['name'].'.');
			}
			$rounds[$idx]['firstround_date'] = $ts;
			$previous = $ts;
		}
		return $rounds;
	}

	private static function mainSize(int $teams,int $configured): int {
		if ($configured>=2 && $teams>=$configured && ($configured & ($configured-1))===0 && $teams<=$configured*2) {
			return $configured;
		}
		return max(2,self::_highestPowerOfTwoLE($teams));
	}

	public static function calendarPreview(DbConnection $db,int $leagueId,array $leagueScope,array $cadence,
		array $leagueDays,int $leagueEnd,array $previewSlots): array {
		$ci=self::_countryInfoByLeague($db,$leagueId);
		$nation=(string)($ci['country_name']??'');
		$country=(string)($ci['country_code']??'');
		$canonical=RmdCompetitionTimes::country($nation?:$country);
		$config=RmdSpotlightService::query($db,"SELECT * FROM competition_config WHERE competition_type='national_cup'
			AND (country_key IN (?,?) OR country_name=?) ORDER BY competitioncore_rules IS NOT NULL DESC,id LIMIT 1",
			[$canonical,$country,$nation])[0]??[];
		if ($config && (int)$config['active']!==1) return [];
        $entrants=self::_getTeamsByCupDefinition($db,$country,$nation,$leagueScope);
		$teams=count($entrants);
		if ($teams<2) return [];
		$name=self::_stableCupName((string)($config['display_name']??self::_cupName($db,$nation,$country,'')));
		$main=self::mainSize($teams,(int)($config['main_field_size']??0));
		$qualifies=$teams>$main;
		$labels=self::_roundLabelsForMainSize($main);
		if ($qualifies) array_unshift($labels,trim((string)getConfig('national_cup_qualification_round_name','Qualifikation'))?:'Qualifikation');
		$gap=(int)$cadence['cup_round_gap_days'];
		$standards=RmdCompetitionTimes::roundTimes($db,$nation);
		$rounds=[];
		foreach ($labels as $index=>$label) {
			$final=$index===count($labels)-1;
			$qualification=$qualifies && $index===0;
			$at=RmdCompetitionTimes::shift((int)$cadence['cup_start_ts'],$gap*$index,$standards[$final?1:0]??null);
			$rounds[]=['name'=>$label,'firstround_date'=>$at,'finalround'=>(int)$final,
				'matches'=>$qualification?$teams-$main:intdiv($main,2**($index+($qualifies?0:1)))];
		}
		return ['competition'=>$name,'nation'=>$nation,'entrants'=>array_column($entrants,'team_id'),'rounds'=>$leagueEnd
			?self::placeRoundDates($db,$name,$rounds,$leagueDays,$leagueEnd,$gap,(int)getConfig('season_scheduler_final_gap_days',3),$previewSlots)
			:$rounds];
	}

	private static function _normalizeRoundKey($name) {
		$name = self::_normalizeCupEntityName($name);
		if (function_exists('mb_strtolower')) {
			return mb_strtolower($name, 'UTF-8');
		}
		return strtolower($name);
	}

	private static function _countRoundMatches(DbConnection $db, $seasonId, $cupName, $roundName) {
		$res = $db->querySelect(
			'COUNT(*) AS hits',
			'spiel',
			"saison_id = %d AND spieltyp = 'Pokalspiel' AND pokalname = '%s' AND pokalrunde = '%s'",
			array((int) $seasonId, (string) $cupName, (string) $roundName),
			1
		);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		return max((int)($row['hits']??0),FmtvService::nativeCount($db,FmtvService::round($db,(int)$seasonId,(string)$cupName,(string)$roundName)));
	}

	private static function _highestPowerOfTwoLE($n) {
		$n = (int) $n;
		if ($n < 1) return 0;
		$p = 1;
		while (($p * 2) <= $n) $p *= 2;
		return $p;
	}

	private static function _getTeamsByCupDefinition(DbConnection $db, $countryCode, $countryName,?array $leagueScope=null) {
		$countryCode = strtoupper(trim((string) $countryCode));
		$countryName = trim((string) $countryName);
		$def = self::_resolveCupDefinition($db, $countryName, $countryCode, '');
		$countries = array_values(array_unique(array_filter(array_map(function($cc) {
			return strtoupper(trim((string) $cc));
		}, (array) ($def['countries'] ?? array())))));

		if (array_intersect($countries,['GB-SCT','SCO']) || in_array($countryCode,['GB-SCT','SCO'],true)) {
			$countries = ['GB-SCT','SCO'];
		}
		if (array_intersect($countries,['GB-ENG','EN']) && count($countries)===1) {
			$countries = ['EN','GB-ENG'];
		}

		$where = "T.status = '1' AND (T.nationalteam IS NULL OR T.nationalteam = '0') AND (T.is_reserve IS NULL OR T.is_reserve = 0)";
		$where .= " AND (L.is_reserve IS NULL OR L.is_reserve = 0)";
		$where .= " AND COALESCE(L.visibility_mode,'active') <> 'disabled'";
		if (self::_leagueHasColumn($db, 'national_cup_eligible')) {
			$where .= " AND COALESCE(L.national_cup_eligible,1) = 1";
		}
		if (count($countries) && self::_leagueHasColumn($db, 'country_code')) {
			$esc = array();
			foreach ($countries as $cc) {
				$esc[] = "'" . $db->connection->real_escape_string((string) $cc) . "'";
			}
			$where .= " AND L.country_code IN (" . implode(',', $esc) . ")";
			$params = array();
		} else {
			$where .= " AND L.land = '%s'";
			$params = array($countryName);
		}

		$leagueScopeSql=$leagueScope===null?'':' AND L.id IN ('.implode(',',array_merge([0],array_map('intval',$leagueScope))).')';
		$where.=$leagueScopeSql;
		// Grab all eligible teams; we'll slice later.
		$r = $db->querySelect(
			"T.id AS team_id, T.strength AS strength, T.liga_id AS league_id",
			"verein AS T INNER JOIN liga AS L ON L.id = T.liga_id",
			$where,
			$params
		);
		$out = array();
		while ($row = $r->fetch_array()) {
			$out[] = array(
				'team_id' => (int) ($row['team_id'] ?? 0),
				'strength' => (int) ($row['strength'] ?? 0),
				'league_id' => (int) ($row['league_id'] ?? 0),
			);
		}
		$r->free();
		$out = array_values(array_filter($out, function ($t) { return (int) $t['team_id'] > 0; }));

		// Fallback for installations where country_code exists but is not maintained in liga rows.
		if (!count($out) && count($countries)) {
			$nameTokens = array();
			foreach ($countries as $cToken) {
				$nameTokens[] = function_exists('mb_strtoupper') ? mb_strtoupper(trim((string) $cToken), 'UTF-8') : strtoupper(trim((string) $cToken));
			}
			if ($countryName !== '') {
				$nameTokens[] = function_exists('mb_strtoupper') ? mb_strtoupper($countryName, 'UTF-8') : strtoupper($countryName);
			}
			$nameTokens = array_values(array_unique(array_filter($nameTokens)));
			if (count($nameTokens)) {
				$escNames = array();
				foreach ($nameTokens as $token) {
					$escNames[] = "'" . $db->connection->real_escape_string((string) $token) . "'";
				}
				$whereFallback = "T.status = '1' AND (T.nationalteam IS NULL OR T.nationalteam = '0') AND (T.is_reserve IS NULL OR T.is_reserve = 0)"
					. " AND (L.is_reserve IS NULL OR L.is_reserve = 0)"
					. " AND COALESCE(L.visibility_mode,'active') <> 'disabled'"
					. (self::_leagueHasColumn($db, 'national_cup_eligible') ? " AND COALESCE(L.national_cup_eligible,1) = 1" : '')
					. " AND UPPER(L.land) IN (" . implode(',', $escNames) . ")" . $leagueScopeSql;
				$r2 = $db->querySelect(
					"T.id AS team_id, T.strength AS strength, T.liga_id AS league_id",
					"verein AS T INNER JOIN liga AS L ON L.id = T.liga_id",
					$whereFallback,
					array()
				);
				while ($row = $r2->fetch_array()) {
					$out[] = array(
						'team_id' => (int) ($row['team_id'] ?? 0),
						'strength' => (int) ($row['strength'] ?? 0),
						'league_id' => (int) ($row['league_id'] ?? 0),
					);
				}
				$r2->free();
				$out = array_values(array_filter($out, function ($t) { return (int) $t['team_id'] > 0; }));
			}
		}
		return $out;
	}

	private static function _seedQualiMatches(DbConnection $db, $seasonId, $cupName, $roundName, $dateTs, array $teams, $underdogHomeBiasPct = 65, $configuredFinalStadiumId = 0) {
		$show=FmtvService::reserve($db,(int)$seasonId,(string)$cupName,(string)$roundName,(int)$dateTs,intdiv(count($teams),2));
		$build=static function () use ($db,$show,$seasonId,$cupName,$roundName,$dateTs,$teams,$underdogHomeBiasPct,$configuredFinalStadiumId) {
			if ($show && FmtvService::nativeCount($db,$show)) return;
			$plan=self::qualificationFixturePlan($db,$seasonId,$cupName,$roundName,$dateTs,$teams,$underdogHomeBiasPct,$configuredFinalStadiumId);
			if ($show) FmtvService::stage($db,$show,$plan);
			else RmdForumDraw::saveNativeFixtures($db,(int)$seasonId,(string)$cupName,(string)$roundName,$plan);
		};
		if ($show) FmtvService::locked($db,$show,$build);
		else $build();
	}

	public static function qualificationFixturePlan(DbConnection $db, $seasonId, $cupName, $roundName, $dateTs, array $teams, $underdogHomeBiasPct = 65, $configuredFinalStadiumId = 0): array {
		$plan=[];
		// Derby chance: with X% probability prefer same league pairings (still random inside that constraint).
		$derbyChance = (int) getConfig('national_cup_derby_chance_pct', 12);
		$derbyChance = max(0, min(40, $derbyChance));

		$pool = array();
		foreach ($teams as $t) {
			$tid = (int) ($t['team_id'] ?? 0);
			if ($tid < 1) continue;
			$pool[] = array('team_id' => $tid, 'league_id' => (int) ($t['league_id'] ?? 0));
		}
		shuffle($pool);

		while (count($pool) > 1) {
			$aRow = array_pop($pool);
			$a = (int) ($aRow['team_id'] ?? 0);
			if ($a < 1) continue;

			// pick opponent
			$b = 0;
			if ($derbyChance > 0 && (int) ($aRow['league_id'] ?? 0) > 0
					&& SimulationHelper::selectItemFromProbabilities(array(1 => $derbyChance, 0 => (100 - $derbyChance)))) {
				// find same-league opponent
				for ($i = count($pool) - 1; $i >= 0; $i--) {
					if ((int) ($pool[$i]['league_id'] ?? 0) === (int) $aRow['league_id']) {
						$b = (int) ($pool[$i]['team_id'] ?? 0);
						array_splice($pool, $i, 1);
						break;
					}
				}
			}
			if ($b < 1) {
				$bRow = array_pop($pool);
				$b = (int) ($bRow['team_id'] ?? 0);
			}
			if ($b < 1) continue;

			// Underdog home bias (approx using club strength).
			$ha = $a; $ga = $b;
			if ($underdogHomeBiasPct > 50) {
				$ar = $db->querySelect('strength', 'verein', 'id = %d', $a, 1);
				$as = $ar->fetch_array(); $ar->free();
				$br = $db->querySelect('strength', 'verein', 'id = %d', $b, 1);
				$bs = $br->fetch_array(); $br->free();
				$sa = (int) ($as['strength'] ?? 0);
				$sb = (int) ($bs['strength'] ?? 0);
				$underdog = ($sa <= $sb) ? $a : $b;
				$fav = ($underdog === $a) ? $b : $a;
				if (SimulationHelper::selectItemFromProbabilities(array(1 => $underdogHomeBiasPct, 0 => (100 - $underdogHomeBiasPct)))) {
					$ha = $underdog;
					$ga = $fav;
				} else {
					$ha = $fav;
					$ga = $underdog;
				}
			} else {
				if (SimulationHelper::selectItemFromProbabilities(array(1 => 50, 0 => 50))) { $ha = $a; $ga = $b; }
				else { $ha = $b; $ga = $a; }
			}

			$isFinalRound = preg_match('/^(?:finale?|endspiel)$/iD', trim((string) $roundName));
			$insertData = array(
				'spieltyp' => 'Pokalspiel',
				'pokalname' => (string) $cupName,
				'pokalrunde' => (string) $roundName,
				'saison_id' => (string) (int) $seasonId,
				'home_verein' => (string) (int) $ha,
				'gast_verein' => (string) (int) $ga,
				'datum' => (string) (int) $dateTs
			);
			if ($isFinalRound) {
				$neutralStadiumId = max(0, (int) $configuredFinalStadiumId);
				if ($neutralStadiumId < 1) {
					$neutralStadiumId = StadiumFinalHostingService::domesticVenue($db, (int) $seasonId, (int) $ha, (int) $ga);
				}
				if ($neutralStadiumId < 1) {
					$neutralStadiumId = self::_pickNeutralFinalStadiumId($db, (int) $ha, (int) $ga);
				}
				if ($neutralStadiumId > 0) {
					$insertData['stadion_id'] = (string) (int) $neutralStadiumId;
					$insertData['neutral_venue'] = '1';
				}
			}
			$plan[]=$insertData;
		}
		return $plan;
	}

	private static function _pickNeutralFinalStadiumId(DbConnection $db, $homeTeamId, $guestTeamId) {
		$homeTeamId = (int) $homeTeamId;
		$guestTeamId = (int) $guestTeamId;
		if ($homeTeamId < 1 || $guestTeamId < 1) return 0;

		$country = '';
		$cr = $db->querySelect(
			'L.land',
			'verein AS V INNER JOIN liga AS L ON L.id = V.liga_id',
			'V.id = %d',
			$homeTeamId,
			1
		);
		$crow = $cr ? $cr->fetch_array() : null;
		if ($cr) $cr->free();
		$country = trim((string) ($crow['land'] ?? ''));

		$whereBase = "V.status = '1' AND V.nationalteam != '1' AND V.stadion_id > 0 AND V.id != %d AND V.id != %d";
		$paramsBase = array($homeTeamId, $guestTeamId);

		if ($country !== '') {
			$r1 = $db->querySelect(
				'V.stadion_id AS sid',
				'verein AS V INNER JOIN liga AS L ON L.id = V.liga_id',
				$whereBase . " AND L.land = '%s' ORDER BY RAND()",
				array_merge($paramsBase, array($country)),
				1
			);
			$row1 = $r1 ? $r1->fetch_array() : null;
			if ($r1) $r1->free();
			$sid = (int) ($row1['sid'] ?? 0);
			if ($sid > 0) return $sid;
		}

		$r2 = $db->querySelect(
			'V.stadion_id AS sid',
			'verein AS V',
			$whereBase . ' ORDER BY RAND()',
			$paramsBase,
			1
		);
		$row2 = $r2 ? $r2->fetch_array() : null;
		if ($r2) $r2->free();
		return (int) ($row2['sid'] ?? 0);
	}

	private static function _seedPendingTeams(DbConnection $db, $roundId, array $teams) {
		$roundId = (int) $roundId;
		if ($roundId < 1) {
			return 0;
		}
		$pendingTable = 'cup_round_pending';
		$inserted = 0;
		$teamIds = array();
		foreach ($teams as $t) {
			$teamIds[] = (int) $t['team_id'];
		}
		$teamIds = array_values(array_unique(array_filter($teamIds, function ($id) {
			return (int) $id > 0;
		})));
		shuffle($teamIds);
		foreach ($teamIds as $tid) {
			if ($tid < 1) {
				continue;
			}
			// Idempotent insert: skip existing team/round pairs.
			$chk = $db->querySelect('team_id', $pendingTable, 'team_id = %d AND cup_round_id = %d', array((int) $tid, (int) $roundId), 1);
			$exists = $chk ? $chk->fetch_array() : null;
			if ($chk) {
				$chk->free();
			}
			if ($exists) {
				continue;
			}
			$db->queryInsert(array(
				'team_id' => (string) $tid,
				'cup_round_id' => (string) $roundId
			), $pendingTable);
			$inserted++;
		}
		return $inserted;
	}

	/**
	 * Freilos-Vereine erneut in die Warteschlange der ersten K.-o.-Hauptrunde eintragen (nur fehlende Zeilen).
	 * Gleiche Stärke-/Quali-Logik wie beim Saisonstart; ändert keine <code>spiel</code>-Ergebnisse.
	 * Nutzt explizit <code>cup_id</code> (kein Abgleich mit <code>_cupName</code> aus der Liga) — für Admin-Reparatur,
	 * wenn <code>getCupNameForLeagueSeason</code> und gewählter Pokalname minimal abweichen.
	 *
	 * @return int Anzahl neu eingefügter <code>cup_round_pending</code>-Zeilen
	 */
	public static function resyncByeTeamsIntoMainRoundPendingForCupAndSeason(DbConnection $db, $seasonId, $cupId) {
		$seasonId = (int) $seasonId;
		$cupId = (int) $cupId;
		if ($seasonId < 1 || $cupId < 1) {
			return 0;
		}
		$sr = $db->querySelect('liga_id,name', 'saison', 'id = %d', $seasonId, 1);
		$srow = $sr ? $sr->fetch_array() : null;
		if ($sr) {
			$sr->free();
		}
		if (!$srow) {
			return 0;
		}
		$leagueId = (int) ($srow['liga_id'] ?? 0);
		if ($leagueId < 1) {
			return 0;
		}
		$ci = self::_countryInfoByLeague($db, $leagueId);
		$teams = self::_getTeamsByCupDefinition($db, (string) ($ci['country_code'] ?? ''), (string) ($ci['country_name'] ?? ''));
		if (count($teams) < 2) {
			return 0;
		}
		$totalTeams = count($teams);
		$mainSize = self::_highestPowerOfTwoLE($totalTeams);
		if ($mainSize < 2) {
			$mainSize = 2;
		}
		$needsQuali = ($totalTeams > $mainSize);
		if (!$needsQuali) {
			return 0;
		}
		$needToEliminate = $totalTeams - $mainSize;
		$qualiTeamsCount = min($totalTeams, $needToEliminate * 2);
		usort($teams, function ($a, $b) {
			return ((int) ($a['strength'] ?? 0)) <=> ((int) ($b['strength'] ?? 0));
		});
		$byeTeams = array_slice($teams, $qualiTeamsCount);

		$r = $db->querySelect('id,name', 'cup_round', 'cup_id = %d ORDER BY id ASC', $cupId);
		$rounds = array();
		while ($row = $r->fetch_array()) {
			$rounds[] = $row;
		}
		$r->free();
		if (count($rounds) < 2) {
			return 0;
		}
		$qualiIdx = self::findQualificationRoundIndex($rounds);
		if ($qualiIdx < 0 || !isset($rounds[$qualiIdx + 1])) {
			return 0;
		}
		$mainRound = $rounds[$qualiIdx + 1];
		$mainRoundId = (int) ($mainRound['id'] ?? 0);
		if ($mainRoundId < 1) {
			return 0;
		}
		return self::_seedPendingTeams($db, $mainRoundId, $byeTeams);
	}

	/**
	 * Wie {@see resyncByeTeamsIntoMainRoundPendingForCupAndSeason}, löst <code>cup_id</code> über erwarteten Pokalnamen der Liga auf.
	 *
	 * @return int Anzahl neu eingefügter <code>cup_round_pending</code>-Zeilen
	 */
	public static function resyncByeTeamsIntoMainRoundPendingForSeasonId(DbConnection $db, $seasonId) {
		$seasonId = (int) $seasonId;
		if ($seasonId < 1) {
			return 0;
		}
		$sr = $db->querySelect('liga_id,name', 'saison', 'id = %d', $seasonId, 1);
		$srow = $sr ? $sr->fetch_array() : null;
		if ($sr) {
			$sr->free();
		}
		if (!$srow) {
			return 0;
		}
		$leagueId = (int) ($srow['liga_id'] ?? 0);
		$seasonName = trim((string) ($srow['name'] ?? ''));
		if ($leagueId < 1 || $seasonName === '') {
			return 0;
		}
		$ci = self::_countryInfoByLeague($db, $leagueId);
		$cupName = self::_cupName($db, (string) ($ci['country_name'] ?? ''), (string) ($ci['country_code'] ?? ''), $seasonName);
		$cupName = trim((string) $cupName);
		if ($cupName === '') {
			return 0;
		}
		$cupRow = $db->querySelect('id', 'cup', "name = '%s'", $cupName, 1);
		$cupId = 0;
		if ($cupRow) {
			$cr = $cupRow->fetch_array();
			$cupRow->free();
			$cupId = (int) ($cr['id'] ?? 0);
		}
		if ($cupId < 1) {
			$cupRow2 = $db->querySelect('id', 'cup', "TRIM(name) = '%s'", $cupName, 1);
			if ($cupRow2) {
				$cr2 = $cupRow2->fetch_array();
				$cupRow2->free();
				$cupId = (int) ($cr2['id'] ?? 0);
			}
		}
		if ($cupId < 1) {
			return 0;
		}
		return self::resyncByeTeamsIntoMainRoundPendingForCupAndSeason($db, $seasonId, $cupId);
	}

	/**
	 * Called at season creation per league. Must be idempotent on country + season.
	 *
	 * @param WebSoccer $websoccer
	 * @param DbConnection $db
	 * @param int $seasonId
	 * @param string $seasonName
	 * @param int $leagueId
	 * @param int $firstLeagueMatchTs
	 */
	public static function applySeasonStartByLeague(WebSoccer $websoccer, DbConnection $db, $seasonId, $seasonName, $leagueId, $firstLeagueMatchTs = 0, array $options = array()) {
		$result = array(
			'status' => 'skipped',
			'cup_id' => 0,
			'cup_name' => '',
			'total_teams' => 0,
			'main_size' => 0,
			'qualification_teams' => 0,
			'bye_teams' => 0,
			'round_count' => 0,
			'matches_created' => 0,
			'pending_created' => 0,
		);
		$seasonId = (int) $seasonId;
		$leagueId = (int) $leagueId;
		$seasonName = trim((string) $seasonName);
		if ($seasonId < 1 || $leagueId < 1 || $seasonName === '') return $result;

		$ci = self::_countryInfoByLeague($db, $leagueId);
		$competitionConfig = array();
		if (class_exists('CompetitionConfigurationService')) {
			$competitionConfig = CompetitionConfigurationService::getNationalConfig(
				$db,
				(string) ($ci['country_name'] ?? ''),
				(string) ($ci['country_code'] ?? '')
			);
			if (isset($competitionConfig['active']) && (int) $competitionConfig['active'] !== 1) {
				$result['status'] = 'disabled';
				return $result;
			}
		}
		$cupName = self::_cupName($db, $ci['country_name'], $ci['country_code'], $seasonName);
		$configuredCupName = trim((string) ($competitionConfig['display_name'] ?? ''));
		if ($configuredCupName !== '') {
			$cupName = self::_stableCupName($configuredCupName);
		}
		$cupName = self::_stableCupName($cupName);
        if (!empty($competitionConfig['id']) && RmdCompetitionRewards::ready($db)) {
            $stored=RmdSpotlightService::query($db,"SELECT C.cup_name FROM competition_season C JOIN saison S ON S.id=C.season_id
                WHERE C.config_id=? AND S.name=? AND C.cup_name<>'' ORDER BY C.id DESC LIMIT 1",[(int)$competitionConfig['id'],$seasonName])[0]??null;
            if ($stored) $cupName=$stored['cup_name'];
        }
		$seasonId = self::_canonicalSeasonIdForCountry($db, $seasonId, $seasonName, $cupName, $ci);
		$result['season_id'] = $seasonId;
		$cupId = self::_ensureCup($db, $cupName);
		$result['cup_id'] = $cupId;
		$result['cup_name'] = $cupName;
		if ($cupId < 1) return $result;
        if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::isMigrationApplied($db,'202612100006')) {
            require_once __DIR__.'/RmdSpotlightService.class.php';
            if (RmdSpotlightService::query($db,"SELECT id FROM competition_season WHERE season_id=? AND cup_id=?
                AND core_prize_rules IS NOT NULL AND status='completed' LIMIT 1",[$seasonId,$cupId])) {
                $result['status']='complete';
                return $result;
            }
        }

		$leagueScope=$options['league_scope']??null;
		if ($leagueScope===null && RmdCompetitionTimes::ready($db)) {
			$cycle=(int)(RmdSpotlightService::query($db,'SELECT season_cycle_id FROM saison WHERE id=?',[$seasonId])[0]['season_cycle_id']??0);
			if ($cycle) $leagueScope=array_column(RmdSpotlightService::query($db,'SELECT liga_id FROM saison WHERE season_cycle_id=?',[$cycle]),'liga_id');
		}
		$teams = self::_getTeamsByCupDefinition($db, $ci['country_code'], $ci['country_name'],$leagueScope);
		$result['total_teams'] = count($teams);
		if ($result['total_teams'] < 2) {
			$result['status'] = 'insufficient_teams';
			return $result;
		}

		// Determine main size and qualification requirement.
		$totalTeams = count($teams);
		$mainSize = self::mainSize($totalTeams,(int)($competitionConfig['main_field_size']??0));
		$needsQuali = ($totalTeams > $mainSize);
		$needToEliminate = $needsQuali ? ($totalTeams - $mainSize) : 0;
		$qualiTeamsCount = $needsQuali ? min($totalTeams, $needToEliminate * 2) : 0;
		$byeCount = $needsQuali ? ($totalTeams - $qualiTeamsCount) : $totalTeams;
		$result['total_teams'] = $totalTeams;
		$result['main_size'] = $mainSize;
		$result['qualification_teams'] = $qualiTeamsCount;
		$result['bye_teams'] = $byeCount;

		// Pick quali teams as weakest by strength, so small clubs get their chance (and realism).
		usort($teams, function ($a, $b) {
			return ((int) ($a['strength'] ?? 0)) <=> ((int) ($b['strength'] ?? 0));
		});
		$qualiTeams = $needsQuali ? array_slice($teams, 0, $qualiTeamsCount) : array();
		$byeTeams = $needsQuali ? array_slice($teams, $qualiTeamsCount) : $teams;

		// Determine first cup date from first league match day; default: 10 days after start.
		$firstLeagueMatchTs = (int) $firstLeagueMatchTs;
		if ($firstLeagueMatchTs < 1) {
			$firstLeagueMatchTs = getNowAsTimestamp();
		}
		$firstCupTs = isset($options['first_cup_ts']) ? (int) $options['first_cup_ts'] : ($firstLeagueMatchTs + (10 * 24 * 3600));
		if ($firstCupTs < 1) $firstCupTs = $firstLeagueMatchTs + (10 * 24 * 3600);

		$gapDays = isset($options['round_gap_days'])
			? max(1, (int) $options['round_gap_days'])
			: max(4, (int) ($competitionConfig['round_gap_days'] ?? getConfig('national_cup_round_gap_days', 14)));
		if (class_exists('CompetitionConfigurationService') && (int) ($competitionConfig['id'] ?? 0) > 0) {
			CompetitionConfigurationService::synchronizeRoundPreset(
				$db,
				(int) $competitionConfig['id'],
				$mainSize,
				$needsQuali,
				$gapDays
			);
		}
		$standards=null;
		if (RmdCompetitionTimes::ready($db)) {
			$land=RmdSpotlightService::query($db,'SELECT land FROM liga WHERE id=?',[$leagueId])[0]['land']??'';
			$standards=RmdCompetitionTimes::roundTimes($db,$land);
		}
		$rounds = self::_ensureRounds($db, $cupId, $firstCupTs, $gapDays, $needsQuali, $mainSize,
			(string) ($options['round_kickoff_times'] ?? ''),$standards);
		$slots=RmdSeasonCalendar::forSeason($db,(int)$seasonId)['cups'][$cupName]??[];
		if ($slots) {
			foreach ($rounds as &$round) {
				$kickoff=(int)($slots[$round['name']]??0);
				if (!$kickoff) throw new DomainException($cupName.' · Termin für '.$round['name'].' fehlt im Saisonkalender.');
				$round['firstround_date']=$kickoff;
				$db->queryUpdate(['firstround_date'=>(string)$kickoff],'cup_round','id = %d',(int)$round['id']);
			}
			unset($round);
		} else {
			$rounds = self::_placeRoundsAroundLeague($db, $seasonId, $cupName, $rounds, $gapDays,(int)($options['final_gap_days']??getConfig('season_scheduler_final_gap_days',3)),(array)($options['league_days']??[]));
		}
		$result['round_count'] = count($rounds);
		if (!count($rounds)) return $result;
		self::_synchronizeOpenRoundMatchDates($db, $seasonId, $cupName, $rounds);

		$qualiRound = $needsQuali ? $rounds[0] : null;
		$mainRound = $needsQuali ? $rounds[1] : $rounds[0];
		$mainRoundId = (int) ($mainRound['id'] ?? 0);
		$mainRoundName = (string) ($mainRound['name'] ?? '');
		foreach (array_slice($rounds,$needsQuali?1:0) as $index=>$round) {
			$games=intdiv($mainSize,2**($index+1));
			FmtvService::reserve($db,(int)$seasonId,$cupName,(string)$round['name'],(int)$round['firstround_date'],$games);
		}

		// Seed BYE teams into pending list of the main round.
		$result['pending_created'] += self::_seedPendingTeams($db, $mainRoundId, $byeTeams);

		// Seed qualification matches.
		$underdogBias = (int) getConfig('national_cup_underdog_home_bias_pct', 65);
		$underdogMode = (string) ($competitionConfig['underdog_home_mode'] ?? 'early_rounds');
		if ($underdogMode === 'always') {
			$underdogBias = 100;
		} elseif ($underdogMode === 'disabled' || $underdogMode === 'random') {
			$underdogBias = 50;
		}
		if ($needsQuali && $qualiRound && self::_countRoundMatches($db, $seasonId, $cupName, (string) ($qualiRound['name'] ?? 'Qualifikation')) < 1) {
			$before = self::_countRoundMatches($db, $seasonId, $cupName, (string) ($qualiRound['name'] ?? 'Qualifikation'));
			self::_seedQualiMatches(
				$db,
				$seasonId,
				$cupName,
				(string) ($qualiRound['name'] ?? 'Qualifikation'),
				(int) ($qualiRound['firstround_date'] ?? $firstCupTs),
				$qualiTeams,
				$underdogBias,
				(int) ($competitionConfig['final_stadium_id'] ?? 0)
			);
			$result['matches_created'] += max(0, self::_countRoundMatches($db, $seasonId, $cupName, (string) ($qualiRound['name'] ?? 'Qualifikation')) - $before);
		}

		// If there is no qualification round and we already have a power-of-two main size,
		// directly generate the first round matches like the admin generator.
		if (!$needsQuali && self::_countRoundMatches($db, $seasonId, $cupName, $mainRoundName) < 1) {
			$before = self::_countRoundMatches($db, $seasonId, $cupName, $mainRoundName);
			self::_seedQualiMatches(
				$db,
				$seasonId,
				$cupName,
				$mainRoundName,
				(int) ($mainRound['firstround_date'] ?? $firstCupTs),
				$teams,
				$underdogBias,
				(int) ($competitionConfig['final_stadium_id'] ?? 0)
			);
			$result['matches_created'] += max(0, self::_countRoundMatches($db, $seasonId, $cupName, $mainRoundName) - $before);
		}
		$result['status'] = ($result['matches_created'] > 0 || $result['pending_created'] > 0) ? 'created' : 'complete';
		if (class_exists('CompetitionConfigurationService') && (int) ($competitionConfig['id'] ?? 0) > 0) {
			CompetitionConfigurationService::recordSeason(
				$db,
				(int) $competitionConfig['id'],
				$seasonId,
				$seasonName,
				$cupId,
				$cupName,
				$totalTeams,
				$mainSize,
				$qualiTeamsCount,
				$needsQuali ? 'qualification' : 'active'
			);
            if (!empty($competitionConfig['competitioncore_rules']) && DatabaseMigrationService::isMigrationApplied($db,'202612100006')) {
                require_once __DIR__.'/NationalCupSeasonAwards.class.php';
                NationalCupSeasonAwards::freeze($db,(int)$competitionConfig['id'],$seasonId,$cupName,$competitionConfig['competitioncore_rules']);
            }
		}
		return $result;
	}

	/**
	 * Prüft alle laufenden Profiliga-Saisons und ergänzt fehlende Pokalrunden,
	 * Freilose oder erste Paarungen. Mehrfaches Ausführen ist ausdrücklich sicher.
	 *
	 * @return array{checked:int,created_matches:int,created_pending:int,completed:int,details:array<int,string>}
	 */
	public static function reconcileCurrentNationalCups(WebSoccer $websoccer, DbConnection $db) {
		$out = array(
			'checked' => 0,
			'created_matches' => 0,
			'created_pending' => 0,
			'completed' => 0,
			'details' => array(),
		);
		$leagueColumns = self::_leagueHasColumn($db, 'country_code')
			? 'L.id,L.name,L.land,L.country_code'
			: "L.id,L.name,L.land,'' AS country_code";
		$res = $db->querySelect(
			$leagueColumns . ',S.id AS season_id,S.name AS season_name',
			'liga AS L INNER JOIN saison AS S ON S.liga_id = L.id',
			"(L.is_reserve IS NULL OR L.is_reserve = 0) AND S.beendet = '0' ORDER BY L.land ASC, L.id ASC, S.id ASC",
			array(),
			5000
		);
		$seen = array();
		while ($row = $res->fetch_array()) {
			$leagueId = (int) ($row['id'] ?? 0);
			$seasonId = (int) ($row['season_id'] ?? 0);
			$seasonName = trim((string) ($row['season_name'] ?? ''));
			if ($leagueId < 1 || $seasonId < 1 || $seasonName === '') {
				continue;
			}
			$cupName = self::getCupNameForLeagueSeason($db, $leagueId, $seasonName);
			$key = self::_lowerUtf8($cupName . '|' . $seasonName);
			if (isset($seen[$key])) {
				continue;
			}
			$seen[$key] = true;

			$firstLeagueMatchTs = 0;
			$matchRes = $db->querySelect(
				'MIN(datum) AS first_match',
				'spiel',
				"saison_id = %d AND liga_id = %d AND spieltyp = 'Ligaspiel' AND datum > 0",
				array($seasonId, $leagueId),
				1
			);
			$matchRow = $matchRes ? $matchRes->fetch_array() : null;
			if ($matchRes) {
				$matchRes->free();
			}
			$firstLeagueMatchTs = (int) ($matchRow['first_match'] ?? 0);
			$result = self::applySeasonStartByLeague(
				$websoccer,
				$db,
				$seasonId,
				$seasonName,
				$leagueId,
				$firstLeagueMatchTs
			);
			$out['checked']++;
			$out['created_matches'] += (int) ($result['matches_created'] ?? 0);
			$out['created_pending'] += (int) ($result['pending_created'] ?? 0);
			if ((string) ($result['status'] ?? '') === 'complete') {
				$out['completed']++;
			}
			$out['details'][] = (string) ($row['land'] ?? '') . ': ' . (string) ($result['cup_name'] ?? $cupName)
				. ' (' . (int) ($result['round_count'] ?? 0) . ' Runden, '
				. (int) ($result['matches_created'] ?? 0) . ' neue Spiele)';
		}
		$res->free();
		return $out;
	}

	/**
	 * Sync current-season national cup names to current configuration.
	 * Updates both `cup.name` and `spiel.pokalname` for the detected national cup names.
	 *
	 * @return array{checked:int, renamed:int, skipped:int, details:array<int,string>}
	 */
	public static function syncConfiguredCupNamesForCurrentSeasons(DbConnection $db) {
		$out = array('checked' => 0, 'renamed' => 0, 'skipped' => 0, 'details' => array());
		$resLeagues = $db->querySelect('id,name,land,country_code', 'liga', 'is_reserve = 0 ORDER BY id ASC');
		while ($league = $resLeagues->fetch_array()) {
			$leagueId = (int) ($league['id'] ?? 0);
			if ($leagueId < 1) {
				continue;
			}
			$out['checked']++;
			$resSeason = $db->querySelect('id,name', 'saison', 'liga_id = %d AND beendet = 0 ORDER BY id DESC', $leagueId, 1);
			$season = $resSeason ? $resSeason->fetch_array() : null;
			if ($resSeason) { $resSeason->free(); }
			if (!$season) {
				$out['skipped']++;
				continue;
			}
			$seasonId = (int) ($season['id'] ?? 0);
			$seasonName = (string) ($season['name'] ?? '');
			if ($seasonId < 1 || $seasonName === '') {
				$out['skipped']++;
				continue;
			}

			$ci = self::_countryInfoByLeague($db, $leagueId);
			$countryName = trim((string) ($ci['country_name'] ?? ($league['land'] ?? '')));
			$countryCode = strtoupper(trim((string) ($ci['country_code'] ?? ($league['country_code'] ?? ''))));
			$newCupName = self::_cupName($db, $countryName, $countryCode, $seasonName);
			if ($newCupName === '') {
				$out['skipped']++;
				continue;
			}

			$whereParts = array("saison_id = " . $seasonId, "spieltyp = 'Pokalspiel'");
			$nameLike = array();
			if ($countryName !== '') {
				$nameLike[] = "pokalname LIKE '%" . $db->connection->real_escape_string($countryName) . "%'";
			}
			if ($countryCode !== '') {
				$nameLike[] = "pokalname LIKE '%" . $db->connection->real_escape_string($countryCode) . "%'";
			}
			$nameLike[] = "pokalname LIKE 'Nationaler Pokal%'";
			$whereParts[] = '(' . implode(' OR ', $nameLike) . ')';
			$sqlOldNames = "SELECT DISTINCT pokalname
				FROM spiel
				WHERE " . implode(' AND ', $whereParts) . "
				ORDER BY pokalname ASC";
			$resOldNames = @$db->connection->query($sqlOldNames);
			$oldNames = array();
			if ($resOldNames) {
				while ($row = $resOldNames->fetch_assoc()) {
					$n = trim((string) ($row['pokalname'] ?? ''));
					if ($n !== '' && $n !== $newCupName) {
						$oldNames[] = $n;
					}
				}
				$resOldNames->free();
			}
			$oldNames = array_values(array_unique($oldNames));
			if (!count($oldNames)) {
				$out['skipped']++;
				continue;
			}

			foreach ($oldNames as $oldName) {
				$resOldCup = $db->querySelect('id', 'cup', "name = '%s'", $oldName, 1);
				$oldCup = $resOldCup ? $resOldCup->fetch_array() : null;
				if ($resOldCup) { $resOldCup->free(); }
				$oldCupId = (int) ($oldCup['id'] ?? 0);

				$resNewCup = $db->querySelect('id', 'cup', "name = '%s'", $newCupName, 1);
				$newCup = $resNewCup ? $resNewCup->fetch_array() : null;
				if ($resNewCup) { $resNewCup->free(); }
				$newCupId = (int) ($newCup['id'] ?? 0);

				if ($oldCupId > 0 && $newCupId < 1) {
					$db->queryUpdate(array('name' => $newCupName), 'cup', 'id = %d', $oldCupId);
					$newCupId = $oldCupId;
				} elseif ($oldCupId > 0 && $newCupId > 0 && $oldCupId !== $newCupId) {
					$resRoundCount = $db->querySelect('COUNT(*) AS c', 'cup_round', 'cup_id = %d', $newCupId, 1);
					$roundCountRow = $resRoundCount ? $resRoundCount->fetch_array() : null;
					if ($resRoundCount) { $resRoundCount->free(); }
					$hasRoundsOnNew = ((int) ($roundCountRow['c'] ?? 0) > 0);
					if (!$hasRoundsOnNew) {
						$db->queryUpdate(array('cup_id' => (string) $newCupId), 'cup_round', 'cup_id = %d', $oldCupId);
					}
					$db->queryUpdate(array('archived' => '1'), 'cup', 'id = %d', $oldCupId);
				}

				$db->queryUpdate(
					array('pokalname' => $newCupName),
					'spiel',
					"saison_id = %d AND spieltyp = 'Pokalspiel' AND pokalname = '%s'",
					array($seasonId, $oldName)
				);
				$out['renamed']++;
				$out['details'][] = (string) ($league['land'] ?? '') . ' - ' . (string) ($league['name'] ?? '') . ': ' . $oldName . ' -> ' . $newCupName;
			}
		}
		$resLeagues->free();
		return $out;
	}
}
