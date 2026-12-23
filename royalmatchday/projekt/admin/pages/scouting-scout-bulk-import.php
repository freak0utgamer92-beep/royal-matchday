<?php

require_once(__DIR__ . '/../../classes/services/ScoutingScoutDataService.class.php');

$mainTitle = getMessage('scouting-scout-bulk-import_navlabel');

$page = array();
if (isset($adminpage) && isset($adminpage[$site])) {
	$page = json_decode($adminpage[$site], true);
}
if (!is_array($page)) $page = array();
$permRole = isset($page['permissionrole']) ? $page['permissionrole'] : 'r_daten';
if (!$admin['r_admin'] && !$admin['r_demo'] && (!strlen($permRole) || empty($admin[$permRole]))) {
	throw new Exception(getMessage('error_access_denied'));
}

function scoutingScoutBulkNormalize($value) {
	$v = strtolower(trim((string) $value));
	$v = strtr($v, array('ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss'));
	return preg_replace('/[^a-z0-9]+/', '', $v);
}

function scoutingScoutBulkInt($raw, $default = 0, $min = 0, $max = 100) {
	$v = trim((string) $raw);
	if ($v === '') return (int) $default;
	$v = str_replace(array('.', ',', '€', '%', 'EUR', 'eur'), '', $v);
	$v = preg_replace('/[^0-9\-]/', '', $v);
	$n = is_numeric($v) ? (int) $v : (int) $default;
	if ($n < $min) $n = $min;
	if ($n > $max) $n = $max;
	return $n;
}

function scoutingScoutBulkParse($text) {
	$lines = preg_split('/\r\n|\n|\r/', (string) $text);
	$rows = array();
	$current = null;
	foreach ($lines as $lineRaw) {
		$line = trim((string) $lineRaw);
		if ($line === '') continue;
		if (preg_match('/^\d+\.\s*(.+)$/', $line, $m)) {
			if (is_array($current) && trim((string) $current['name']) !== '') $rows[] = $current;
			$current = array('name' => trim((string) $m[1]), 'fields' => array());
			continue;
		}
		if ($current === null) $current = array('name' => '', 'fields' => array());
		$pos = strpos($line, ':');
		if ($pos !== false) {
			$key = scoutingScoutBulkNormalize(substr($line, 0, $pos));
			$current['fields'][$key] = trim(substr($line, $pos + 1));
		} elseif (!strlen((string) $current['name'])) {
			$current['name'] = $line;
		}
	}
	if (is_array($current) && trim((string) $current['name']) !== '') $rows[] = $current;
	return $rows;
}

ScoutingScoutDataService::ensureSchema($db);
ScoutingScoutDataService::seedDefaults($db);

$flash = '';
$result = array('created' => 0, 'updated' => 0, 'skipped' => 0);
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['scouting_scout_bulk_action'] ?? '') === 'import') {
	if (!empty($admin['r_demo'])) {
		$flash = '<p class="alert alert-danger">' . escapeOutput(getMessage('validationerror_no_changes_as_demo')) . '</p>';
	} else {
		try {
			$payload = (string) ($_POST['payload'] ?? '');
			$updateExisting = !empty($_POST['update_existing']);
			foreach (scoutingScoutBulkParse($payload) as $block) {
				$name = trim((string) ($block['name'] ?? ''));
				$f = (array) ($block['fields'] ?? array());
				if ($name === '') {
					$result['skipped']++;
					continue;
				}
				$nationality = trim((string) ($f['nationalitaet'] ?? ($f['nationalität'] ?? ($f['land'] ?? ''))));
				$cols = array(
					'name' => $name,
					'nationality' => $nationality,
					'age' => scoutingScoutBulkInt($f['alter'] ?? '', 40, 18, 80),
					'specialization' => trim((string) ($f['spezialisierung'] ?? ($f['spezialitaet'] ?? ($f['spezialität'] ?? '')))),
					'talent_rating' => scoutingScoutBulkInt($f['talentbewertung'] ?? ($f['talent'] ?? ''), 70, 1, 99),
					'player_analysis' => scoutingScoutBulkInt($f['spieleranalyse'] ?? ($f['analyse'] ?? ''), 70, 1, 99),
					'youth_rating' => scoutingScoutBulkInt($f['jugendscouting'] ?? ($f['jugend'] ?? ''), 70, 1, 99),
					'accuracy' => scoutingScoutBulkInt($f['genauigkeit'] ?? '', 70, 1, 99),
					'network' => scoutingScoutBulkInt($f['netzwerk'] ?? '', 70, 1, 99),
					'experience' => scoutingScoutBulkInt($f['erfahrung'] ?? '', 70, 1, 99),
					'salary' => scoutingScoutBulkInt($f['gehalt'] ?? '', 50000, 0, 999999999),
					'contract_seasons' => scoutingScoutBulkInt($f['vertrag'] ?? ($f['vertragsdauer'] ?? ''), 2, 1, 10),
					'picture' => trim((string) ($f['bild'] ?? ($f['picture'] ?? ''))),
					'regions' => trim((string) ($f['regionen'] ?? ($f['regions'] ?? ''))),
					'market_status' => 'available',
					'updated_at' => getNowAsTimestamp()
				);
				$existsRes = $db->querySelect('id', ScoutingScoutDataService::SCOUT_TABLE, "name = '%s' AND nationality = '%s'", array($name, $nationality), 1);
				$exists = $existsRes->fetch_array();
				$existsRes->free();
				if ($exists) {
					if ($updateExisting) {
						$db->queryUpdate($cols, ScoutingScoutDataService::SCOUT_TABLE, 'id = %d', (int) $exists['id']);
						$result['updated']++;
					} else {
						$result['skipped']++;
					}
				} else {
					$cols['created_at'] = getNowAsTimestamp();
					$db->queryInsert($cols, ScoutingScoutDataService::SCOUT_TABLE);
					$result['created']++;
				}
			}
			$flash = '<p class="alert alert-success">' . escapeOutput(sprintf(getMessage('scouting_scout_bulk_result'), $result['created'], $result['updated'], $result['skipped'])) . '</p>';
		} catch (Exception $e) {
			$flash = '<p class="alert alert-danger">' . escapeOutput(sprintf(getMessage('scouting_scout_bulk_error'), $e->getMessage())) . '</p>';
		}
	}
}

$payload = (string) ($_POST['payload'] ?? '');
$template = "1. Carlos Mendes\n"
	. "Nationalität: Portugal\n"
	. "Alter: 45\n"
	. "Spezialisierung: Offensivtalente\n"
	. "Talentbewertung: 91\n"
	. "Spieleranalyse: 83\n"
	. "Jugendscouting: 88\n"
	. "Genauigkeit: 86\n"
	. "Netzwerk: 78\n"
	. "Erfahrung: 76\n"
	. "Gehalt: 85000\n"
	. "Vertrag: 2\n"
	. "Regionen: Portugal=95;Spanien=82;Brasilien=61;Südamerika=58\n\n"
	. "2. Paulo Santos\n"
	. "Nationalität: Brasilien\n"
	. "Alter: 44\n"
	. "Spezialisierung: Südamerika Spezialist\n"
	. "Talentbewertung: 89\n"
	. "Spieleranalyse: 81\n"
	. "Jugendscouting: 92\n"
	. "Genauigkeit: 74\n"
	. "Netzwerk: 88\n"
	. "Erfahrung: 76\n"
	. "Gehalt: 95000\n"
	. "Vertrag: 2\n"
	. "Regionen: Brasilien=96;Argentinien=67;Uruguay=55;Kolumbien=50\n";

echo '<h1>' . escapeOutput($mainTitle) . '</h1>';
echo '<p>' . escapeOutput(getMessage('scouting_scout_bulk_intro')) . '</p>';
echo $flash;
echo '<p><a class="btn" href="?site=scouting-scouts">Zur Scout-Verwaltung</a></p>';
echo '<form method="post" class="form-horizontal">';
echo '<input type="hidden" name="scouting_scout_bulk_action" value="import">';
echo '<label><input type="checkbox" name="update_existing" value="1"' . (!empty($_POST['update_existing']) ? ' checked' : '') . '> Bestehende Scouts aktualisieren</label>';
echo '<h3>Importdaten</h3>';
echo '<textarea class="form-control" name="payload" rows="18">' . escapeOutput($payload) . '</textarea>';
echo '<div class="form-actions"><button class="btn btn-primary" type="submit">Scouts importieren</button></div>';
echo '<h3>Vorlage</h3>';
echo '<textarea class="form-control" rows="16" readonly>' . escapeOutput($template) . '</textarea>';
echo '</form>';

?>
