<?php
require_once dirname(__FILE__) . '/FMInsideImportService.class.php';
require_once dirname(__FILE__) . '/ImportGovernanceService.class.php';
require_once dirname(__FILE__) . '/PlayerAttributeDefinitionService.class.php';
require_once dirname(__FILE__) . '/PlayerGlobalAttributeService.class.php';
require_once dirname(__FILE__) . '/YouthPlayersDataService.class.php';

/**
 * Imports CA/PA and attributes from FM Editor exports.
 *
 * Native .fmf files are binary editor-data containers and are not parsed here.
 * Export CSV/TSV from the FM editor and import that file/text instead.
 */
class FMEditorImportService {

	public static function importText(DbConnection $db, $text, array $options = array()) {
		$text = (string) $text;
		if (self::looksLikeFmf($text)) {
			throw new Exception('FMF-Dateien sind binaere Editor-Dateien. Bitte im FM26-Editor als CSV/TSV exportieren und diese Datei hier importieren.');
		}
		$rows = self::parseDelimitedText($text);
		if (!count($rows)) {
			throw new Exception('Keine lesbaren FM-Editor-Zeilen gefunden.');
		}

		FMInsideImportService::ensureSchema($db);
		// Der FM-Export enthält auch U19-Spieler. Diese werden im Websoccer
		// nicht in `spieler`, sondern in der separaten Tabelle `youthplayer`
		// geführt. Die benötigten Attributspalten müssen daher vor dem Abgleich
		// auch dort vorhanden sein.
		YouthPlayersDataService::ensureSchema($db);
		$players = self::loadWebsoccerPlayers($db);
		$dryRun = !empty($options['dry_run']);
		$stats = array('rows' => count($rows), 'matched' => 0, 'updated' => 0, 'would_update' => 0, 'skipped' => 0, 'details' => array());
		$usableRows = 0;
		foreach ($rows as $probeRow) {
			$probe = self::parseEditorRow($probeRow);
			if ((int) $probe['ca'] > 0 || (int) $probe['pa'] > 0 || count($probe['attributes']) || count($probe['direct_columns'])) {
				$usableRows++;
			}
		}
		if ($usableRows < 1) {
			$headers = count($rows) ? implode(', ', array_keys($rows[0])) : '';
			throw new Exception('Keine verwertbaren Zahlenwerte für Stärke/Potenzial/Attribute erkannt. Es wurden keine Spieler aktualisiert. Wenn im Export bei Fähigkeit/Potenzial "Unbekannt" oder Sternewerte wie 5/4,5 stehen, kann daraus keine echte Stärke übernommen werden. Erkannte Spalten: ' . $headers . '. Unterstützt werden u. a. w_staerke/Stärke, Current Ability, Potential Ability, pa_1-pa_8, ga_antritt oder deutsche/englische Attributnamen wie Antritt, Passing, Passgenauigkeit, Reflexes.');
		}

		foreach ($rows as $row) {
			$parsed = self::parseEditorRow($row);
			if ($parsed['name'] === '') {
				$stats['skipped']++;
				continue;
			}
			if ((int) $parsed['ca'] <= 0 && (int) $parsed['pa'] <= 0 && !count($parsed['attributes']) && !count($parsed['direct_columns'])) {
				$stats['details'][] = array('name' => $parsed['name'], 'status' => 'Übersprungen: keine CA/PA/Attribute erkannt');
				$stats['skipped']++;
				continue;
			}
			$match = self::matchPlayer($players, $parsed['name'], $parsed['birthday']);
			if (!$match) {
				$stats['details'][] = array('name' => $parsed['name'], 'status' => 'Kein eindeutig exakt passender Spieler im Websoccer gefunden');
				$stats['skipped']++;
				continue;
			}

			$stats['matched']++;
			$positionMain = isset($match['position_main']) ? (string) $match['position_main'] : '';
			if ($positionMain === '' && class_exists('PlayerAttributeDefinitionService')) {
				$positionMain = PlayerAttributeDefinitionService::defaultMainPositionFromGroup((string) ($match['position'] ?? 'Mittelfeld'));
			}
			$currentPa = array();
			for ($i = 1; $i <= 8; $i++) {
				$currentPa['pa_' . $i] = isset($match['pa_' . $i]) ? (int) $match['pa_' . $i] : 50;
			}
			$currentPa['w_staerke'] = isset($match['w_staerke']) ? (int) $match['w_staerke'] : 50;

			// FM's player-list exporter uses the native 1-20 scale. Normalize it
			// before handing it to the shared FMInside mapper; otherwise its slot
			// mapper treats values such as 13 as FTG 13 instead of FTG 65.
			$normalizedAttributes = array();
			foreach ($parsed['attributes'] as $label => $value) {
				$normalizedAttributes[$label] = self::normalizeAttributeValue100($value);
			}
			$fmPlayer = array(
				'id' => '',
				'url' => '',
				'rating' => (int) $parsed['ca'],
				'potential' => (int) $parsed['pa'],
				'attributes' => $normalizedAttributes,
			);
			$tmPlayer = array('age' => self::ageFromBirthdayOrRow($parsed['birthday'], $match));
			$allCols = FMInsideImportService::buildColumnsForPlayer($fmPlayer, $tmPlayer, $positionMain, (string) ($match['team_type'] ?? 'first'), $currentPa);
			$strengthSource = '';
			$importStrength = 0;
			if ((int) $parsed['ca'] > 0) {
				// Eine numerische CA bleibt die direkteste Stärkenquelle. Der
				// gemeinsame FMInside-Mapper normiert CA 1-200 bereits auf 1-100.
				$importStrength = (int) ($allCols['w_staerke'] ?? 0);
				$strengthSource = 'CA';
			} elseif (count($parsed['attributes']) >= 6) {
				// Vollständige Editor-CSV-Dateien liefern Detailattribute, aber oft
				// keine exportierbare CA. Bisher wurden dann nur die Attribute
				// geschrieben, während w_staerke beim alten Datenbankwert blieb.
				// Die acht positionsrelevanten Slots sind nach dem Mapping vorhanden
				// und ergeben die FTG-Stärke über die gemeinsame Positionsgewichtung.
				$strengthRow = array('position_main' => $positionMain);
				for ($slot = 1; $slot <= 8; $slot++) {
					$strengthRow['pa_' . $slot] = (int) ($allCols['pa_' . $slot] ?? 0);
				}
				$importStrength = PlayerAttributeDefinitionService::computeOverallStrength($strengthRow);
				$allCols['w_staerke'] = (string) $importStrength;
				$allCols['fminside_rating'] = (string) $importStrength;
				$strengthSource = 'positionsgewichtete Attribute';
			}
			$cols = array();
			if ($importStrength > 0) {
				foreach (array('w_staerke', 'fminside_rating') as $key) {
					if (isset($allCols[$key])) {
						$cols[$key] = $allCols[$key];
					}
				}
			}
			if ((int) $parsed['pa'] > 0) {
				foreach (array('potenzial', 'fminside_potential', 'talent', 'talent_factor', 'development_rate', 'pro_readiness') as $key) {
					if (isset($allCols[$key])) {
						$cols[$key] = $allCols[$key];
					}
				}
			}
			if (count($parsed['attributes'])) {
				foreach ($allCols as $key => $value) {
					$key = (string) $key;
					if (strpos($key, 'pa_') === 0 || strpos($key, 'ga_') === 0 || strpos($key, 'standard_') === 0 || in_array($key, array('w_technik', 'w_kondition', 'fminside_attributes_json'), true)) {
						$cols[$key] = $value;
					}
				}
			}
			// Native FM exports provide attributes on the 1–20 scale. The calculated
			// global and positional values above are authoritative in that case. Mapping
			// the same headers a second time would overwrite formula results with raw FM
			// values (for example 13 instead of the calculated FTG value).
			if (!count($parsed['attributes'])) {
				foreach ($parsed['direct_columns'] as $key => $value) {
					$cols[$key] = (string) self::normalizeColumnValue($key, $value);
				}
				foreach (self::extractPositionSlotColumns($row, $positionMain, (string) ($match['position'] ?? '')) as $key => $value) {
					$cols[$key] = (string) self::normalizeColumnValue($key, $value);
				}
			}
			$fieldGovernance = ImportGovernanceService::filterWritableColumns($db, 'fmeditor', 'player', $cols);
			$blockedColumns = $fieldGovernance['blocked'];
			$cols = $fieldGovernance['accepted'];
			$isYouth = !empty($match['_is_youth']);
			if ($isYouth) {
				$cols = self::mapColumnsForYouthplayer($db, $cols);
			}
			if (!count($cols)) {
				$stats['skipped']++;
				$stats['details'][] = array(
					'name' => $parsed['name'],
					'status' => count($blockedColumns)
						? 'Übersprungen: nur geschützte oder ungeklärte Importfelder erkannt'
						: 'Keine CA/PA/Attribute in der Zeile',
					'blocked_columns' => implode(', ', array_keys($blockedColumns))
				);
				continue;
			}
			if ($dryRun) {
				$stats['would_update']++;
				$stats['details'][] = array(
					'name' => $parsed['name'],
					'player_id' => (int) $match['id'],
					'player_scope' => $isYouth ? 'U19' : 'Profi/Reserve',
					'websoccer_name' => self::displayName($match),
					'strength_before' => (int) ($match['w_staerke'] ?? 0),
					'strength_after' => (int) ($cols[$isYouth ? 'strength' : 'w_staerke'] ?? ($match['w_staerke'] ?? 0)),
					'strength_source' => $strengthSource,
					'ca' => (int) $parsed['ca'],
					'pa' => (int) $parsed['pa'],
					'attributes' => self::countAttributeColumns($cols),
					'columns' => implode(', ', array_keys($cols)),
					'blocked_columns' => implode(', ', array_keys($blockedColumns)),
					'status' => 'Prüfung OK - würde aktualisieren'
				);
				continue;
			}
			$db->queryUpdate($cols, $isYouth ? 'youthplayer' : 'spieler', 'id = %d', (int) $match['id']);
			$stats['updated']++;
			$stats['details'][] = array(
				'name' => $parsed['name'],
				'player_id' => (int) $match['id'],
				'player_scope' => $isYouth ? 'U19' : 'Profi/Reserve',
				'websoccer_name' => self::displayName($match),
				'strength_before' => (int) ($match['w_staerke'] ?? 0),
				'strength_after' => (int) ($cols[$isYouth ? 'strength' : 'w_staerke'] ?? ($match['w_staerke'] ?? 0)),
				'strength_source' => $strengthSource,
				'ca' => (int) $parsed['ca'],
				'pa' => (int) $parsed['pa'],
				'attributes' => self::countAttributeColumns($cols),
				'columns' => implode(', ', array_keys($cols)),
				'blocked_columns' => implode(', ', array_keys($blockedColumns)),
				'status' => 'Aktualisiert'
			);
		}
		return $stats;
	}

	private static function countAttributeColumns(array $cols) {
		$count = 0;
		foreach ($cols as $key => $value) {
			$key = (string) $key;
			if (strpos($key, 'ga_') === 0 || strpos($key, 'pa_') === 0 || strpos($key, 'standard_') === 0 || in_array($key, array('w_technik', 'w_kondition', 'fminside_attributes_json'), true)) {
				$count++;
			}
		}
		return $count;
	}

	private static function looksLikeFmf($text) {
		return substr((string) $text, 2, 4) === 'afe.';
	}

	private static function parseDelimitedText($text) {
		$text = str_replace("\r\n", "\n", str_replace("\r", "\n", trim((string) $text)));
		if ($text === '') return array();
		$lines = preg_split('/\n/', $text);
		$lines = array_values(array_filter($lines, function($line) { return trim((string) $line) !== ''; }));
		if (count($lines) < 2) return array();
		$delimiter = self::detectDelimiter($lines[0]);
		$headers = str_getcsv($lines[0], $delimiter);
		$keys = array();
		foreach ($headers as $h) {
			$keys[] = self::normalizeHeader($h);
		}
		$rows = array();
		for ($i = 1; $i < count($lines); $i++) {
			$vals = str_getcsv($lines[$i], $delimiter);
			$row = array();
			foreach ($keys as $idx => $key) {
				if ($key === '') continue;
				$row[$key] = isset($vals[$idx]) ? trim((string) $vals[$idx]) : '';
			}
			$rows[] = $row;
		}
		return $rows;
	}

	private static function detectDelimiter($line) {
		$candidates = array("\t", ';', ',');
		$best = ';';
		$bestCount = -1;
		foreach ($candidates as $d) {
			$count = substr_count((string) $line, $d);
			if ($count > $bestCount) {
				$best = $d;
				$bestCount = $count;
			}
		}
		return $best;
	}

	private static function normalizeHeader($header) {
		$header = html_entity_decode((string) $header, ENT_QUOTES, 'UTF-8');
		$ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $header);
		if ($ascii !== false && strlen($ascii)) $header = $ascii;
		$header = strtolower(trim($header));
		$header = preg_replace('/[^a-z0-9]+/', '_', $header);
		return trim($header, '_');
	}

	private static function parseEditorRow(array $row) {
		$name = self::firstValue($row, array('name', 'player', 'spieler', 'person', 'full_name', 'common_name'));
		$first = self::firstValue($row, array('first_name', 'forename', 'vorname'));
		$last = self::firstValue($row, array('last_name', 'surname', 'nachname'));
		if ($name === '') {
			$name = trim($first . ' ' . $last);
		}
		$birthday = self::normalizeBirthday(self::firstValue($row, array('date_of_birth', 'dob', 'birth_date', 'birthday', 'geburtstag', 'geburtsdatum')));
		$ca = self::firstNumericValue($row, array(
			'ca', 'fm_ca', 'ca_1_200', 'current_ability', 'current_ability_ca',
			'current_ability_1_200', 'current', 'curr_ability', 'curr_ca', 'cur_ca',
			'cur_ability', 'cur_ab', 'ability_current', 'ability', 'overall', 'ovr',
			'current_rating', 'rating_current', 'wert_aktuell',
			'w_staerke', 'staerke', 'starke', 'rating', 'gesamtstaerke', 'gesamtstarke',
			'aktuelle_starke', 'aktuelle_staerke', 'aktuelle_fahigkeit', 'aktuelle_faehigkeit',
			'aktuelle_fahigkeit_ca', 'aktuelle_faehigkeit_ca', 'fahigkeit', 'faehigkeit',
			'staerke_1_100', 'starke_1_100'
		));
		$pa = self::firstNumericValue($row, array(
			'pa', 'fm_pa', 'pa_1_200', 'potential_ability', 'potential_ability_pa',
			'potential_ability_1_200', 'potential', 'pot', 'pot_ability', 'pot_ab',
			'ability_potential', 'potential_range', 'potenzial_range', 'potential_rating',
			'potenzial', 'potentielle_starke', 'potentielle_staerke', 'potentielle_fahigkeit',
			'potentielle_faehigkeit', 'potential_fahigkeit', 'potential_faehigkeit',
			'potentielle_fahigkeit_pa', 'potentielle_faehigkeit_pa'
		));
		return array('name' => $name, 'birthday' => $birthday, 'ca' => $ca, 'pa' => $pa, 'attributes' => self::extractAttributes($row), 'direct_columns' => self::extractDirectColumns($row));
	}

	private static function extractAttributes(array $row) {
		$attrs = array();
		foreach (self::attributeHeaderMap() as $header => $label) {
			if (isset($row[$header]) && self::hasNumericValue($row[$header])) {
				$attrs[$label] = self::intValue($row[$header]);
			}
		}
		return $attrs;
	}

	private static function extractDirectColumns(array $row) {
		$cols = array();
		$directMap = self::directHeaderMap();
		foreach ($row as $header => $value) {
			$value = trim((string) $value);
			if ($value === '') continue;
			if (!self::hasNumericValue($value)) continue;
			$key = self::normalizeHeader($header);
			if (self::isScoutingStarColumn($key, $value)) continue;
			if (preg_match('/^pa_([1-8])$/', $key, $m)) {
				$cols['pa_' . (int) $m[1]] = self::intValue($value);
				continue;
			}
			if (preg_match('/^ga_(.+)$/', $key, $m)) {
				$attrKey = (string) $m[1];
				if (class_exists('PlayerGlobalAttributeService') && in_array($attrKey, PlayerGlobalAttributeService::getAllAttributeKeys(), true)) {
					$cols[PlayerGlobalAttributeService::getDbColumnForKey($attrKey)] = self::intValue($value);
				}
				continue;
			}
			if (isset($directMap[$key])) {
				$cols[$directMap[$key]] = self::intValue($value);
			}
		}
		return $cols;
	}

	private static function extractPositionSlotColumns(array $row, $positionMain, $positionGroup) {
		$cols = array();
		if (!class_exists('PlayerAttributeDefinitionService')) {
			return $cols;
		}
		$main = PlayerAttributeDefinitionService::normalizeMainPosition($positionMain);
		if ($main === '') {
			$main = PlayerAttributeDefinitionService::defaultMainPositionFromGroup($positionGroup);
		}
		$defs = PlayerAttributeDefinitionService::getSlotDefinitions($main);
		$labels = PlayerAttributeDefinitionService::getAdminFormLabelsForMain($main, $positionGroup);
		$slotMap = array();
		for ($i = 0; $i < 8; $i++) {
			$slotMap[self::normalizeHeader($defs[$i]['key'])] = 'pa_' . ($i + 1);
			$slotMap[self::normalizeHeader($labels[$i])] = 'pa_' . ($i + 1);
			$slotMap[self::normalizeHeader(PlayerAttributeDefinitionService::getAttributeLabelDe($defs[$i]['key']))] = 'pa_' . ($i + 1);
		}
		foreach ($row as $header => $value) {
			$value = trim((string) $value);
			if ($value === '') continue;
			if (!self::hasNumericValue($value)) continue;
			$key = self::normalizeHeader($header);
			if (isset($slotMap[$key])) {
				$cols[$slotMap[$key]] = self::intValue($value);
			}
		}
		return $cols;
	}

	private static function attributeHeaderMap() {
		return array(
			'aerial_reach' => 'aerial reach', 'flugballe' => 'aerial reach',
			'command_of_area' => 'command of area', 'strafraumbeherrschung' => 'command of area',
			'eccentricity' => 'eccentricity', 'exzentrik' => 'eccentricity',
			'communication' => 'communication', 'kommunikation' => 'communication',
			'handling' => 'handling', 'fangtechnik' => 'handling',
			'kicking' => 'kicking', 'abschlage' => 'kicking', 'abschlaege' => 'kicking',
			'one_on_ones' => 'one on ones', 'eins_gegen_eins' => 'one on ones',
			'reflexes' => 'reflexes', 'reflexe' => 'reflexes',
			'punching' => 'punching', 'punching_tendency' => 'punching', 'fausten' => 'punching',
			'rushing_out' => 'rushing out', 'rushing_out_tendency' => 'rushing out', 'herauslaufen' => 'rushing out',
			'throwing' => 'throwing',
			'crossing' => 'crossing', 'flanken' => 'crossing',
			'dribbling' => 'dribbling',
			'finishing' => 'finishing', 'abschluss' => 'finishing',
			'first_touch' => 'first touch', 'ballannahme' => 'first touch',
			'heading' => 'heading', 'kopfball' => 'heading',
			'long_shots' => 'long shots', 'distanzschusse' => 'long shots',
			'marking' => 'marking', 'deckung' => 'marking',
			'passing' => 'passing', 'passen' => 'passing',
			'tackling' => 'tackling', 'zweikampf' => 'tackling',
			'technique' => 'technique', 'technik' => 'technique',
			'aggression' => 'aggression', 'aggressivitat' => 'aggression',
			'anticipation' => 'anticipation', 'antizipation' => 'anticipation',
			'bravery' => 'bravery', 'mut' => 'bravery',
			'composure' => 'composure', 'nervenstarke' => 'composure',
			'concentration' => 'concentration', 'konzentration' => 'concentration',
			'decisions' => 'decisions', 'entscheidungen' => 'decisions',
			'determination' => 'determination', 'zielstrebigkeit' => 'determination',
			'flair' => 'flair',
			'leadership' => 'leadership', 'fuhrungsqualitat' => 'leadership',
			'off_the_ball' => 'off the ball',
			'positioning' => 'positioning', 'stellungsspiel' => 'positioning',
			'teamwork' => 'teamwork', 'teamwork_' => 'teamwork',
			'vision' => 'vision', 'ubersicht' => 'vision', 'uebersicht' => 'vision',
			'work_rate' => 'work rate', 'einsatzfreude' => 'work rate',
			'acceleration' => 'acceleration', 'antritt' => 'acceleration',
			'agility' => 'agility', 'beweglichkeit' => 'agility',
			'balance' => 'balance', 'balance_' => 'balance',
			'jumping_reach' => 'jumping reach', 'sprungkraft' => 'jumping reach',
			'natural_fitness' => 'natural fitness', 'naturliche_fitness' => 'natural fitness',
			'pace' => 'pace', 'schnelligkeit' => 'pace',
			'stamina' => 'stamina', 'ausdauer' => 'stamina',
			'strength' => 'strength', 'kraft' => 'strength',
			'corners' => 'corners', 'ecken' => 'corners',
			'free_kick_taking' => 'free kick taking', 'freistosse' => 'free kick taking', 'freistoesse' => 'free kick taking',
			'long_throws' => 'long throws', 'weite_einwurfe' => 'long throws',
			'penalty_taking' => 'penalty taking', 'elfmeter' => 'penalty taking',
		);
	}

	private static function directHeaderMap() {
		$map = array(
			'w_staerke' => 'w_staerke',
			'staerke' => 'w_staerke',
			'starke' => 'w_staerke',
			'gesamtstaerke' => 'w_staerke',
			'gesamtstarke' => 'w_staerke',
			'potenzial' => 'potenzial',
			'potential_range' => 'potenzial',
			'potenzial_range' => 'potenzial',
			'talent' => 'talent',
			'development_rate' => 'development_rate',
			'entwicklungstempo' => 'development_rate',
			'pro_readiness' => 'pro_readiness',
			'profi_reife' => 'pro_readiness',
			'standard_corner' => 'standard_corner',
			'standard_freekick' => 'standard_freekick',
			'standard_penalty' => 'standard_penalty',
			'ecken' => 'standard_corner',
			'freistoesse' => 'standard_freekick',
			'freistosse' => 'standard_freekick',
			'elfmeter_standard' => 'standard_penalty',
		);
		if (class_exists('PlayerGlobalAttributeService')) {
			foreach (PlayerGlobalAttributeService::getAllAttributeKeys() as $attrKey) {
				$dbCol = PlayerGlobalAttributeService::getDbColumnForKey($attrKey);
				$map[self::normalizeHeader($attrKey)] = $dbCol;
				$map[self::normalizeHeader(PlayerGlobalAttributeService::getAttributeLabelDe($attrKey))] = $dbCol;
			}
		}
		if (class_exists('PlayerAttributeDefinitionService') && class_exists('PlayerGlobalAttributeService')) {
			$globalKeys = PlayerGlobalAttributeService::getAllAttributeKeys();
			foreach (array('T', 'IV', 'LV', 'RV', 'DM', 'ZM', 'OM', 'LM', 'RM', 'LS', 'RS', 'MS') as $pos) {
				foreach (PlayerAttributeDefinitionService::getSlotDefinitions($pos) as $def) {
					$key = (string) $def['key'];
					if (in_array($key, $globalKeys, true)) {
						$map[self::normalizeHeader($key)] = PlayerGlobalAttributeService::getDbColumnForKey($key);
						$map[self::normalizeHeader(PlayerAttributeDefinitionService::getAttributeLabelDe($key))] = PlayerGlobalAttributeService::getDbColumnForKey($key);
					}
				}
			}
		}
		return $map;
	}

	private static function normalizeValue100($value) {
		$value = self::intValue($value);
		if ($value > 100) {
			return max(1, min(100, (int) round($value / 2)));
		}
		return max(1, min(100, $value));
	}

	private static function normalizeAttributeValue100($value) {
		$value = self::intValue($value);
		if ($value <= 20) {
			return max(1, min(100, (int) round($value * 5)));
		}
		return max(1, min(100, $value));
	}

	private static function normalizeColumnValue($column, $value) {
		$column = (string) $column;
		if ($column === 'development_rate') {
			return max(1, min(200, self::intValue($value)));
		}
		if (strpos($column, 'ga_') === 0 || strpos($column, 'pa_') === 0 || strpos($column, 'standard_') === 0) {
			return self::normalizeAttributeValue100($value);
		}
		return self::normalizeValue100($value);
	}

	private static function firstValue(array $row, array $keys) {
		foreach ($keys as $key) {
			if (isset($row[$key]) && trim((string) $row[$key]) !== '') {
				return trim((string) $row[$key]);
			}
		}
		return '';
	}

	private static function firstNumericValue(array $row, array $keys) {
		foreach ($keys as $key) {
			if (!isset($row[$key])) {
				continue;
			}
			$value = trim((string) $row[$key]);
			if ($value === '' || !self::hasNumericValue($value)) {
				continue;
			}
			$normalizedKey = self::normalizeHeader($key);
			if (self::isScoutingStarColumn($normalizedKey, $value)) {
				continue;
			}
			return self::intValue($value);
		}
		return 0;
	}

	private static function intValue($value) {
		if (preg_match('/-?\d+/', (string) $value, $m)) {
			return (int) $m[0];
		}
		return 0;
	}

	private static function hasNumericValue($value) {
		return preg_match('/-?\d+/', (string) $value) === 1;
	}

	private static function isScoutingStarColumn($key, $value) {
		$key = self::normalizeHeader($key);
		if (!in_array($key, array('fahigkeit', 'faehigkeit', 'potenzial'), true)) {
			return false;
		}
		$value = trim((string) $value);
		if (stripos($value, 'unbekannt') !== false) {
			return true;
		}
		$number = (float) str_replace(',', '.', preg_replace('/[^0-9,\.\-]/', '', $value));
		return ($number > 0 && $number <= 5.0);
	}

	private static function normalizeBirthday($value) {
		$value = trim((string) $value);
		if ($value === '') return '';
		if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $value, $m)) {
			return sprintf('%04d-%02d-%02d', (int) $m[1], (int) $m[2], (int) $m[3]);
		}
		if (preg_match('/^(\d{1,2})[.\/-](\d{1,2})[.\/-](\d{4})$/', $value, $m)) {
			return sprintf('%04d-%02d-%02d', (int) $m[3], (int) $m[2], (int) $m[1]);
		}
		return '';
	}

	private static function loadWebsoccerPlayers(DbConnection $db) {
		$res = $db->querySelect('id,vorname,nachname,kunstname,geburtstag,age,position,position_main,team_type,w_staerke,pa_1,pa_2,pa_3,pa_4,pa_5,pa_6,pa_7,pa_8', 'spieler', '1=1', array(), 200000);
		$players = array();
		while ($row = $res->fetch_array()) {
			$row['_is_youth'] = false;
			$players[] = $row;
		}
		$res->free();

		// Reserve- und Profispieler liegen bereits gemeinsam in `spieler`.
		// U19-Spieler werden zusätzlich geladen und auf dieselben Schlüssel
		// abgebildet, damit die strikte Namenslogik für beide Kader gilt.
		$youthRes = $db->querySelect('*', 'youthplayer', '1=1', array(), 200000);
		while ($row = $youthRes->fetch_array()) {
			$row['vorname'] = (string) ($row['firstname'] ?? '');
			$row['nachname'] = (string) ($row['lastname'] ?? '');
			$row['kunstname'] = '';
			$row['team_type'] = 'u19';
			$row['w_staerke'] = (int) ($row['strength'] ?? 0);
			$row['_is_youth'] = true;
			$players[] = $row;
		}
		$youthRes->free();
		return $players;
	}

	/**
	 * The two player tables deliberately use different strength column names.
	 * Keep the governance check on the canonical professional columns and then
	 * write only fields that actually exist in the youth table.
	 */
	private static function mapColumnsForYouthplayer(DbConnection $db, array $cols) {
		$mapped = array();
		foreach ($cols as $key => $value) {
			$key = (string) $key;
			if ($key === 'w_staerke') {
				$key = 'strength';
			}
			if ($key === 'fminside_rating' || $key === 'fminside_potential' || $key === 'fminside_attributes_json'
				|| $key === 'w_technik' || $key === 'w_kondition' || strpos($key, 'standard_') === 0) {
				continue;
			}
			$mapped[$key] = $value;
		}
		$available = self::getTableColumns($db, 'youthplayer');
		return array_filter($mapped, function($value, $key) use ($available) {
			return isset($available[$key]);
		}, ARRAY_FILTER_USE_BOTH);
	}

	private static function getTableColumns(DbConnection $db, $table) {
		static $cache = array();
		$table = str_replace('`', '', (string) $table);
		if (isset($cache[$table])) return $cache[$table];
		$columns = array();
		$result = $db->connection->query('SHOW COLUMNS FROM `' . $table . '`');
		if (!$result) return $cache[$table] = $columns;
		while ($row = $result->fetch_assoc()) {
			if (!empty($row['Field'])) $columns[(string) $row['Field']] = true;
		}
		$result->free();
		return $cache[$table] = $columns;
	}

	private static function matchPlayer(array $players, $name, $birthday) {
		$key = FMInsideImportService::normalizeName($name);
		$birthday = (string) $birthday;
		if ($key === '') return null;
		$exactMatches = array();
		$extendedNameMatches = array();
		foreach ($players as $p) {
			$candidates = array(self::displayName($p), isset($p['kunstname']) ? (string) $p['kunstname'] : '');
			foreach ($candidates as $candidate) {
				$ckey = FMInsideImportService::normalizeName($candidate);
				if ($ckey === '') continue;
				if ($ckey === $key) {
					$exactMatches[self::playerIdentity($p)] = $p;
					break;
				}
				if (self::isSafeExtendedNameVariant($key, $ckey)) {
					$extendedNameMatches[self::playerIdentity($p)] = $p;
				}
			}
		}
		// Prefer exact names. A safe extended variant is used only if no exact
		// player exists, for example "Yann Aurel Bisseck" / "Yann Bisseck" or
		// "Francesco Pio Esposito" / "Pio Esposito".
		$matches = count($exactMatches) ? $exactMatches : $extendedNameMatches;
		// Never use edit distance here. An FM editor import writes many fields at
		// once, so a close spelling such as "Pedro" / "Pedri" must be skipped,
		// never silently applied to the wrong player. The birthday only resolves
		// duplicate otherwise safe name records.
		if (count($matches) === 1) return reset($matches);
		if ($birthday !== '') {
			$birthdayMatches = array();
			foreach ($matches as $player) {
				if (substr((string) ($player['geburtstag'] ?? ''), 0, 10) === $birthday) {
					$birthdayMatches[] = $player;
				}
			}
			if (count($birthdayMatches) === 1) return $birthdayMatches[0];
		}
		return null;
	}

	/**
	 * Allows only unambiguous additions or omissions of complete name tokens.
	 * It deliberately does not permit spellings that merely look similar.
	 */
	private static function isSafeExtendedNameVariant($sourceKey, $candidateKey) {
		$sourceParts = explode(' ', trim((string) $sourceKey));
		$candidateParts = explode(' ', trim((string) $candidateKey));
		if (count($sourceParts) < 2 || count($candidateParts) < 2) return false;
		// A complete two-or-more-token name may be extended with another given
		// name, such as "Pio Esposito" / "Francesco Pio Esposito".
		if (strpos(' ' . $sourceKey . ' ', ' ' . $candidateKey . ' ') !== false
			|| strpos(' ' . $candidateKey . ' ', ' ' . $sourceKey . ' ') !== false) return true;
		// Some sources use family-name-first order ("Kim Min-Jae"), while WS
		// stores the same full name in given-name-first order ("Min-jae Kim").
		// Accept this only when every complete normalized token is identical.
		$sourceTokens = $sourceParts;
		$candidateTokens = $candidateParts;
		sort($sourceTokens);
		sort($candidateTokens);
		if ($sourceTokens === $candidateTokens) return true;
		$sourceFirst = $sourceParts[0];
		$sourceLast = $sourceParts[count($sourceParts) - 1];
		$candidateFirst = $candidateParts[0];
		$candidateLast = $candidateParts[count($candidateParts) - 1];
		if ($sourceFirst === '' || $sourceLast === '' || $sourceFirst !== $candidateFirst || $sourceLast !== $candidateLast) return false;
		// Same first and last name with an added/omitted middle name is safe.
		if (count($sourceParts) !== count($candidateParts)) return true;
		return false;
	}

	private static function displayName(array $p) {
		$name = trim((string) ($p['vorname'] ?? '') . ' ' . (string) ($p['nachname'] ?? ''));
		if ($name === '' && isset($p['kunstname'])) $name = (string) $p['kunstname'];
		return trim($name);
	}

	private static function playerIdentity(array $player) {
		return (!empty($player['_is_youth']) ? 'youth:' : 'player:') . (int) ($player['id'] ?? 0);
	}

	private static function ageFromBirthdayOrRow($birthday, array $row) {
		if ($birthday !== '' && preg_match('/^(\d{4})-/', $birthday, $m)) {
			return max(15, min(45, (int) date('Y') - (int) $m[1]));
		}
		return isset($row['age']) ? (int) $row['age'] : 22;
	}
}
