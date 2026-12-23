<?php
/******************************************************
 * Versioned referee master data for new and running installations.
 ******************************************************/

class RefereeSeedService {

	const PACK = 'ftg_referees_2026_27';
	const DATA_FILE = 'install/data/referees_2026_27.json';
	const FALLBACK_FILE = 'RefereeSeedData202627.php';

	/**
	 * Idempotently imports the bundled referee pools for all leagues that exist.
	 * Runtime counters and career-driven league changes of already seeded rows stay intact.
	 *
	 * @return array<string,mixed>
	 */
	public static function synchronize(DbConnection $db) {
		if (!$db || !$db->connection) {
			throw new InvalidArgumentException('Keine Datenbankverbindung für das Schiedsrichter-Datenpaket.');
		}
		if (!class_exists('RefereeDataService', false)) {
			$file = __DIR__ . '/RefereeDataService.class.php';
			if (is_file($file)) require_once $file;
		}
		if (!class_exists('RefereeDataService', false)) {
			throw new RuntimeException('RefereeDataService konnte nicht geladen werden.');
		}
		RefereeDataService::ensureSchema($db);

		$payload = self::loadPack();
		$leagueIndex = self::leagueIndex($db);
		$existingIndex = self::existingIndex($db);
		$result = array(
			'pack' => self::PACK,
			'total' => count($payload['referees']),
			'created' => 0,
			'updated' => 0,
			'unchanged' => 0,
			'skipped' => 0,
			'missing_leagues' => array(),
		);

		foreach ($payload['referees'] as $source) {
			$country = trim((string) ($source['country'] ?? ''));
			$leagueName = trim((string) ($source['league'] ?? ''));
			$leagueId = self::resolveLeagueId($leagueIndex, $country, $leagueName);
			if ($leagueId < 1) {
				$key = $country . ' - ' . $leagueName;
				$result['missing_leagues'][$key] = (int) ($result['missing_leagues'][$key] ?? 0) + 1;
				$result['skipped']++;
				continue;
			}

			$columns = self::columnsFromSource($source, $leagueId);
			$seedKey = (string) $columns['seed_key'];
			$existing = self::findExisting($existingIndex, $seedKey, (string) $columns['name'], (string) $columns['nation'], $leagueId);
			if (!$existing) {
				$db->queryInsert($columns, 'referee');
				$refereeId = (int) $db->getLastInsertedId();
				if ($refereeId < 1) throw new RuntimeException('Schiedsrichter konnte nicht angelegt werden: ' . $columns['name']);
				RefereeDataService::syncDomesticLeaguePool($db, $refereeId, $leagueId);
				self::addExistingRow($existingIndex, $columns + array('id' => $refereeId));
				$result['created']++;
				continue;
			}

			$refereeId = (int) $existing['id'];
			$alreadySeeded = trim((string) ($existing['seed_key'] ?? '')) !== '';
			if ($alreadySeeded) {
				$db->queryUpdate(array(
					'source_pack' => self::PACK,
					'is_real' => (int) $columns['is_real'],
					'base_rating' => $columns['base_rating'],
					'top_match_suitability' => $columns['top_match_suitability'],
					'derby_suitability' => $columns['derby_suitability'],
					'style_short_profile' => $columns['style_short_profile'],
				), 'referee', 'id = %d', $refereeId);
				$result['unchanged']++;
				continue;
			}

			$db->queryUpdate($columns, 'referee', 'id = %d', $refereeId);
			RefereeDataService::syncDomesticLeaguePool($db, $refereeId, $leagueId);
			$result['updated']++;
		}

		ksort($result['missing_leagues'], SORT_NATURAL | SORT_FLAG_CASE);
		return $result;
	}

	private static function loadPack() {
		$root = dirname(dirname(__DIR__));
		$file = $root . '/' . self::DATA_FILE;
		return self::loadPackFiles($file, __DIR__ . '/' . self::FALLBACK_FILE);
	}

	private static function loadPackFiles($file, $fallback) {
		$json = is_file($file) ? file_get_contents($file) : false;
		if (!is_string($json) || $json === '') {
			$encoded = is_file($fallback) ? include $fallback : null;
			$json = is_string($encoded) ? base64_decode($encoded, true) : false;
		}
		if (!is_string($json) || $json === '') {
			throw new RuntimeException(
				'Schiedsrichter-Datenpaket fehlt: ' . self::DATA_FILE
				. ' (Fallback ' . self::FALLBACK_FILE . ' ebenfalls nicht verfügbar).'
			);
		}
		$payload = json_decode($json, true);
		if (!is_array($payload) || ($payload['pack'] ?? '') !== self::PACK || !isset($payload['referees']) || !is_array($payload['referees'])) {
			throw new RuntimeException('Schiedsrichter-Datenpaket ist ungültig.');
		}
		$expected = (int) ($payload['count'] ?? 0);
		if ($expected !== 266 || count($payload['referees']) !== $expected) {
			throw new RuntimeException('Schiedsrichter-Datenpaket ist unvollständig.');
		}
		return $payload;
	}

	private static function leagueIndex(DbConnection $db) {
		$index = array();
		$result = $db->querySelect('id,name,land', 'liga', '1=1 ORDER BY id ASC');
		while ($row = $result->fetch_array()) {
			$key = self::normalize($row['land'] ?? '') . '|' . self::normalize($row['name'] ?? '');
			if ($key !== '|' && !isset($index[$key])) $index[$key] = (int) $row['id'];
		}
		$result->free();
		return $index;
	}

	private static function resolveLeagueId(array $index, $country, $leagueName) {
		$countryKey = self::normalize($country);
		foreach (self::leagueAliases($leagueName) as $candidate) {
			$key = $countryKey . '|' . self::normalize($candidate);
			if (isset($index[$key])) return (int) $index[$key];
		}
		return 0;
	}

	private static function leagueAliases($leagueName) {
		$leagueName = trim((string) $leagueName);
		$aliases = array(
			'1. Bundesliga' => array('1. Bundesliga', 'Bundesliga'),
			'Championship' => array('Championship', 'EFL Championship'),
			'Segunda División' => array('Segunda División', 'Segunda Division', 'LaLiga 2'),
			'Süper Lig' => array('Süper Lig', 'Super Lig'),
			'Liga Portugal' => array('Liga Portugal', 'Liga Portugal Betclic', 'Primeira Liga'),
		);
		return $aliases[$leagueName] ?? array($leagueName);
	}

	private static function existingIndex(DbConnection $db) {
		$index = array('seed' => array(), 'identity' => array());
		$result = $db->querySelect('*', 'referee', '1=1 ORDER BY id ASC');
		while ($row = $result->fetch_array()) self::addExistingRow($index, $row);
		$result->free();
		return $index;
	}

	private static function addExistingRow(array &$index, array $row) {
		$seedKey = trim((string) ($row['seed_key'] ?? ''));
		if ($seedKey !== '') $index['seed'][$seedKey] = $row;
		$key = self::normalize($row['name'] ?? '') . '|' . self::normalize($row['nation'] ?? '');
		if ($key !== '|') $index['identity'][$key][] = $row;
	}

	private static function findExisting(array $index, $seedKey, $name, $nation, $leagueId) {
		if (isset($index['seed'][$seedKey])) return $index['seed'][$seedKey];
		$key = self::normalize($name) . '|' . self::normalize($nation);
		$candidates = $index['identity'][$key] ?? array();
		foreach ($candidates as $row) {
			if ((int) ($row['liga_id'] ?? 0) === (int) $leagueId) return $row;
		}
		return count($candidates) ? $candidates[0] : null;
	}

	private static function columnsFromSource(array $source, $leagueId) {
		$category = strtolower((string) ($source['international_category'] ?? 'none'));
		if (!in_array($category, array('none', 'international', 'first', 'elite'), true)) $category = 'none';
		$international = !empty($source['international_allowed']) && $category !== 'none';
		$baseRating = max(1.0, min(10.0, (float) ($source['base_rating'] ?? 6.0)));
		$varExperience = self::normalizeSuitability($source['var_experience'] ?? 'mittel');
		$varValues = array('low' => 40, 'medium' => 62, 'high' => 84);
		$strictness = self::clamp($source['strictness'] ?? 50);
		$leniency = self::clamp($source['leniency'] ?? 50);
		$fairness = self::clamp(68 - (int) round(abs($strictness - $leniency) / 5) - (!empty($source['home_friendly']) ? 8 : 0));

		return array(
			'seed_key' => trim((string) ($source['seed_key'] ?? '')),
			'source_pack' => self::PACK,
			'name' => trim((string) ($source['name'] ?? '')),
			'age' => 35,
			'nation' => trim((string) ($source['country'] ?? '')),
			'liga_id' => (int) $leagueId,
			'national_status' => 'active',
			'is_real' => !empty($source['is_real']) ? 1 : 0,
			'base_rating' => number_format($baseRating, 1, '.', ''),
			'attr_strenge' => $strictness,
			'attr_kulanz' => $leniency,
			'attr_laufstaerke' => self::clamp($source['fitness'] ?? 50),
			'attr_autoritaet' => self::clamp($source['authority'] ?? 50),
			// Experience is earned only through matches simulated by this installation.
			'attr_erfahrung_spiele' => 0,
			'attr_stressresistenz' => self::clamp($source['stress_resistance'] ?? 50),
			'attr_var_kompetenz' => $varValues[$varExperience],
			'attr_fairness' => $fairness,
			'attr_entscheidungsqualitaet' => self::clamp((int) round($baseRating * 10)),
			'comm_style' => self::communicationStyle($source['communication_style'] ?? 'normal'),
			'tend_quick_yellow' => !empty($source['quick_yellow']) ? 1 : 0,
			'tend_few_fouls' => !empty($source['few_fouls']) ? 1 : 0,
			'tend_home_friendly' => !empty($source['home_friendly']) ? 1 : 0,
			'tend_stops_often' => !empty($source['stops_often']) ? 1 : 0,
			'tend_advantage' => !empty($source['plays_advantage']) ? 1 : 0,
			'tend_physical' => !empty($source['physical_game']) ? 1 : 0,
			'tend_body_contact_fast' => !empty($source['quick_contact_whistle']) ? 1 : 0,
			'tend_rustic' => !empty($source['rustic_style']) ? 1 : 0,
			'tend_nervous_big_games' => !empty($source['nervous_big_games']) ? 1 : 0,
			'career_level' => self::careerLevel($source['career_level'] ?? 'C'),
			'international_prestige' => self::clamp($source['international_prestige'] ?? 0),
			'international_allowed' => $international ? 1 : 0,
			'international_category' => $international ? $category : 'none',
			'international_since' => 0,
			'international_experience' => 0,
			'min_rest_days' => max(0, min(14, (int) ($source['min_rest_days'] ?? 2))),
			'max_season_matches' => max(0, min(100, (int) ($source['max_season_matches'] ?? 40))),
			'available_national' => 1,
			'available_international' => $international ? 1 : 0,
			'available_cup' => 1,
			'top_match_suitability' => self::normalizeSuitability($source['top_match_suitability'] ?? 'mittel'),
			'derby_suitability' => self::normalizeSuitability($source['derby_suitability'] ?? 'mittel'),
			'style_short_profile' => self::truncate(trim((string) ($source['style_short_profile'] ?? '')), 255),
			'active' => 1,
		);
	}

	private static function communicationStyle($value) {
		$value = self::normalize($value);
		if ($value === 'wenig') return 'wenig';
		if ($value === 'viel') return 'viel';
		return 'normal';
	}

	private static function normalizeSuitability($value) {
		$value = self::normalize($value);
		if (in_array($value, array('sehrhoch', 'veryhigh'), true)) return 'very_high';
		if (in_array($value, array('hoch', 'high'), true)) return 'high';
		if (in_array($value, array('niedrig', 'low', 'keine', 'none'), true)) return 'low';
		return 'medium';
	}

	private static function careerLevel($value) {
		$value = strtoupper(trim((string) $value));
		return in_array($value, array('A', 'B', 'C', 'D'), true) ? $value : 'C';
	}

	private static function clamp($value) {
		return max(0, min(100, (int) $value));
	}

	private static function truncate($value, $length) {
		return function_exists('mb_substr') ? mb_substr((string) $value, 0, (int) $length, 'UTF-8') : substr((string) $value, 0, (int) $length);
	}

	private static function normalize($value) {
		$value = trim((string) $value);
		$value = function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
		$value = strtr($value, array(
			'ä'=>'ae','ö'=>'oe','ü'=>'ue','ß'=>'ss','é'=>'e','è'=>'e','ê'=>'e','á'=>'a','à'=>'a','â'=>'a',
			'í'=>'i','ì'=>'i','î'=>'i','ó'=>'o','ò'=>'o','ô'=>'o','ú'=>'u','ù'=>'u','û'=>'u','ç'=>'c',
		));
		return preg_replace('/[^a-z0-9]+/', '', $value);
	}
}
