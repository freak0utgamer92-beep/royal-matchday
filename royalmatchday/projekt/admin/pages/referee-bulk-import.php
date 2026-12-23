<?php
/******************************************************
 * Schiedsrichter Bulk-Import per Copy & Paste.
 ******************************************************/

$mainTitle = getMessage('referee-bulk-import_navlabel');

$page = array();
if (isset($adminpage) && isset($adminpage[$site])) {
	$page = json_decode($adminpage[$site], true);
}
if (!is_array($page)) {
	$page = array();
}
$permRole = isset($page['permissionrole']) ? $page['permissionrole'] : 'r_daten';
if (!$admin['r_admin'] && !$admin['r_demo'] && (!strlen($permRole) || empty($admin[$permRole]))) {
	throw new Exception(getMessage('error_access_denied'));
}

if (class_exists('RefereeDataService')) {
	RefereeDataService::ensureSchema($db);
}
if (!class_exists('RefereeSeedService', false)) {
	$seedServiceFile = BASE_FOLDER . '/classes/services/RefereeSeedService.class.php';
	if (is_file($seedServiceFile)) require_once $seedServiceFile;
}

function refereeBulkNormalize($value) {
	$v = trim((string) $value);
	$v = strtolower($v);
	$v = strtr($v, array(
		'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss',
		'é' => 'e', 'è' => 'e', 'ê' => 'e',
		'à' => 'a', 'á' => 'a', 'â' => 'a',
		'ò' => 'o', 'ó' => 'o', 'ô' => 'o',
		'ù' => 'u', 'ú' => 'u', 'û' => 'u'
	));
	$v = preg_replace('/[^a-z0-9]+/', '', $v);
	return (string) $v;
}

function refereeBulkClamp($v, $min = 0, $max = 100) {
	$n = (int) $v;
	if ($n < $min) $n = $min;
	if ($n > $max) $n = $max;
	return $n;
}

function refereeBulkCareerLevelFromPrestige($prestige) {
	$p = (int) $prestige;
	if ($p >= 90) return 'A';
	if ($p >= 80) return 'B';
	if ($p >= 65) return 'C';
	return 'D';
}

function refereeBulkParseBlocks($text) {
	$lines = preg_split('/\r\n|\n|\r/', (string) $text);
	$rows = array();
	$current = null;
	foreach ($lines as $lineRaw) {
		$line = trim((string) $lineRaw);
		if ($line === '') {
			continue;
		}
		if (preg_match('/^\d+\.\s*(.+)$/', $line, $m)) {
			if (is_array($current) && !empty($current['name'])) {
				$rows[] = $current;
			}
			$current = array('name' => trim((string) $m[1]), 'fields' => array());
			continue;
		}
		if ($current === null) {
			$current = array('name' => '', 'fields' => array());
		}
		$pos = strpos($line, ':');
		if ($pos !== false) {
			$key = trim(substr($line, 0, $pos));
			$val = trim(substr($line, $pos + 1));
			$current['fields'][refereeBulkNormalize($key)] = $val;
		} elseif (!strlen((string) $current['name'])) {
			$current['name'] = $line;
		}
	}
	if (is_array($current) && !empty($current['name'])) {
		$rows[] = $current;
	}
	return $rows;
}

function refereeBulkApplyCommunicationStyle($styleRaw, &$columns) {
	$style = refereeBulkNormalize($styleRaw);
	$columns['comm_style'] = 'normal';
	if ($style === '' || $style === 'normal') {
		return;
	}
	if (strpos($style, 'laesstvorteillaufen') !== false || strpos($style, 'vorteil') !== false) {
		$columns['tend_advantage'] = 1;
		$columns['comm_style'] = 'wenig';
		return;
	}
	if (strpos($style, 'gibtschnellgelb') !== false || strpos($style, 'schnellgelb') !== false) {
		$columns['tend_quick_yellow'] = 1;
		$columns['comm_style'] = 'viel';
		return;
	}
	if (strpos($style, 'pfeiftwenigfouls') !== false || strpos($style, 'wenigfouls') !== false) {
		$columns['tend_few_fouls'] = 1;
		$columns['comm_style'] = 'wenig';
		return;
	}
	if (strpos($style, 'magkoerperlichesspiel') !== false || strpos($style, 'koerperlich') !== false) {
		$columns['tend_physical'] = 1;
		$columns['comm_style'] = 'wenig';
		return;
	}
	if (strpos($style, 'pfeiftkoerperkontaktschnellab') !== false || strpos($style, 'koerperkontaktschnell') !== false) {
		$columns['tend_body_contact_fast'] = 1;
		$columns['comm_style'] = 'viel';
		return;
	}
	if (strpos($style, 'unterbrichtoft') !== false) {
		$columns['tend_stops_often'] = 1;
		$columns['comm_style'] = 'viel';
		return;
	}
	if (strpos($style, 'rustikalerstil') !== false || strpos($style, 'rustikal') !== false) {
		$columns['tend_rustic'] = 1;
		$columns['comm_style'] = 'normal';
		return;
	}
	if (strpos($style, 'nervoesbeigrossenspielen') !== false || strpos($style, 'nervoes') !== false) {
		$columns['tend_nervous_big_games'] = 1;
		$columns['comm_style'] = 'viel';
		return;
	}
}

echo '<h1>' . escapeOutput($mainTitle) . '</h1>';
echo '<p>' . escapeOutput(getMessage('referee_bulk_intro')) . '</p>';

$flash = '';
$result = array('created' => 0, 'updated' => 0, 'skipped' => 0);

$bulkAction = isset($_POST['ref_bulk_action']) ? (string) $_POST['ref_bulk_action'] : '';
if ($_SERVER['REQUEST_METHOD']==='POST' && in_array($bulkAction,array('seed-pack','import'),true) && !AdminCenterWorkspace::actionConfirmed($acCsrf)) {
 http_response_code(403);
 echo createErrorMessage('Import nicht bestätigt','Öffne das Importformular erneut.',true);
 return;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $bulkAction === 'seed-pack') {
	if (!empty($admin['r_demo'])) {
		$flash = '<p class="alert alert-danger">' . escapeOutput(getMessage('referee_career_err_demo')) . '</p>';
	} else {
		try {
			if (!class_exists('RefereeSeedService', false)) throw new Exception('RefereeSeedService konnte nicht geladen werden.');
			$seedResult = RefereeSeedService::synchronize($db);
			$flash = '<p class="alert alert-success">' . escapeOutput(sprintf(
				getMessage('referee_seed_result'),
				(int) ($seedResult['created'] ?? 0),
				(int) ($seedResult['updated'] ?? 0),
				(int) ($seedResult['unchanged'] ?? 0),
				(int) ($seedResult['skipped'] ?? 0)
			)) . '</p>';
			if (!empty($seedResult['missing_leagues'])) {
				$missing = array();
				foreach ($seedResult['missing_leagues'] as $league => $count) $missing[] = $league . ' (' . (int) $count . ')';
				$flash .= '<p class="alert alert-warning">' . escapeOutput(sprintf(getMessage('referee_seed_missing'), implode(', ', $missing))) . '</p>';
			}
		} catch (Exception $e) {
			$flash = '<p class="alert alert-danger">' . escapeOutput(sprintf(getMessage('referee_bulk_error'), $e->getMessage())) . '</p>';
		}
	}
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && $bulkAction === 'import') {
	if (!empty($admin['r_demo'])) {
		$flash = '<p class="alert alert-danger">' . escapeOutput(getMessage('referee_career_err_demo')) . '</p>';
	} else {
		try {
			$leagueId = (int) ($_POST['league_id'] ?? 0);
			$defaultNation = trim((string) ($_POST['nation_default'] ?? 'Deutschland'));
			$payload = (string) ($_POST['payload'] ?? '');
			$updateExisting = !empty($_POST['update_existing']);
			if ($leagueId < 1) {
				throw new Exception('Bitte eine Liga auswählen.');
			}
			$leagueRes = $db->querySelect('id', 'liga', 'id = %d', $leagueId, 1);
			$leagueRow = $leagueRes->fetch_array();
			$leagueRes->free();
			if (!$leagueRow) {
				throw new Exception('Liga nicht gefunden.');
			}
			$blocks = refereeBulkParseBlocks($payload);
			$sortOrder = 0;
			foreach ($blocks as $b) {
				$name = trim((string) ($b['name'] ?? ''));
				$f = (array) ($b['fields'] ?? array());
				if ($name === '') {
					$result['skipped']++;
					continue;
				}

				$prestige = refereeBulkClamp($f['internationalesprestige'] ?? 0, 0, 100);
				$nation = trim((string) ($f['nationalitaet'] ?? $defaultNation));
				$internationalCategory = $prestige >= 85 ? 'elite' : ($prestige >= 70 ? 'first' : ($prestige > 0 ? 'international' : 'none'));
				$columns = array(
					'name' => $name,
					'age' => refereeBulkClamp($f['alter'] ?? 35, 18, 70),
					'nation' => $nation,
					'liga_id' => (string) $leagueId,
					'home_region' => trim((string) ($f['heimatverband'] ?? '')),
					'national_status' => 'active',
					'attr_erfahrung_spiele' => '0',
					'attr_strenge' => refereeBulkClamp($f['strenge'] ?? 50),
					'attr_kulanz' => refereeBulkClamp($f['kulanz'] ?? 50),
					'attr_laufstaerke' => refereeBulkClamp($f['laufstaerke'] ?? 50),
					'attr_autoritaet' => refereeBulkClamp($f['autoritaet'] ?? 50),
					'attr_stressresistenz' => refereeBulkClamp($f['stressresistenz'] ?? 50),
					'attr_var_kompetenz' => refereeBulkClamp($f['varkompetenz'] ?? 50),
					'attr_fairness' => refereeBulkClamp($f['fairness'] ?? 50),
					'attr_entscheidungsqualitaet' => refereeBulkClamp($f['entscheidungsqualitaet'] ?? 50),
					'comm_style' => 'normal',
					'tend_quick_yellow' => '0',
					'tend_few_fouls' => '0',
					'tend_home_friendly' => '0',
					'tend_stops_often' => '0',
					'tend_advantage' => '0',
					'tend_physical' => '0',
					'tend_body_contact_fast' => '0',
					'tend_rustic' => '0',
					'tend_nervous_big_games' => '0',
					'career_level' => refereeBulkCareerLevelFromPrestige($prestige),
					'international_prestige' => $prestige,
					'international_allowed' => ($internationalCategory !== 'none' ? '1' : '0'),
					'international_category' => $internationalCategory,
					'international_since' => refereeBulkClamp($f['internationalseit'] ?? 0, 0, 9999),
					'international_experience' => refereeBulkClamp($f['internationaleerfahrung'] ?? 0, 0, 9999),
					'min_rest_days' => refereeBulkClamp($f['mindestpause'] ?? 2, 0, 14),
					'max_season_matches' => refereeBulkClamp($f['maximalesaisonspiele'] ?? 40, 0, 100),
					'available_national' => '1',
					'available_international' => '1',
					'available_cup' => '1',
					'active' => '1'
				);
				refereeBulkApplyCommunicationStyle((string) ($f['kommunikationsstil'] ?? ''), $columns);

				$existsRes = $db->querySelect('id', 'referee', "name = '%s'", $name, 1);
				$exists = $existsRes->fetch_array();
				$existsRes->free();
				$refId = 0;
				if ($exists) {
					$refId = (int) ($exists['id'] ?? 0);
					if ($updateExisting) {
						$db->queryUpdate($columns, 'referee', 'id = %d', $refId);
						$result['updated']++;
					} else {
						$result['skipped']++;
					}
				} else {
					$db->queryInsert($columns, 'referee');
					$refId = (int) $db->getLastInsertedId();
					if ($refId > 0) {
						$result['created']++;
					}
				}

				if ($refId > 0) {
					$sortOrder++;
					RefereeDataService::syncDomesticLeaguePool($db, $refId, $leagueId);
				}
			}
			$flash = '<p class="alert alert-success">' . escapeOutput(sprintf(getMessage('referee_bulk_result'), (int) $result['created'], (int) $result['updated'], (int) $result['skipped'])) . '</p>';
		} catch (Exception $e) {
			$flash = '<p class="alert alert-danger">' . escapeOutput(sprintf(getMessage('referee_bulk_error'), $e->getMessage())) . '</p>';
		}
	}
}

echo $flash;

echo '<div class="well mb-3">';
echo '<h2>' . escapeOutput(getMessage('referee_seed_title')) . '</h2>';
echo '<p>' . escapeOutput(getMessage('referee_seed_intro')) . '</p>';
echo '<form method="post">';
echo acActionField($acCsrf);
echo '<input type="hidden" name="ref_bulk_action" value="seed-pack" />';
echo '<button type="submit" class="btn btn-primary"><i class="icon-refresh"></i> ' . escapeOutput(getMessage('referee_seed_submit')) . '</button>';
echo '</form>';
echo '</div>';

$leagueValue = (int) ($_POST['league_id'] ?? 0);
$nationValue = isset($_POST['nation_default']) ? (string) $_POST['nation_default'] : 'Deutschland';
$payloadValue = isset($_POST['payload']) ? (string) $_POST['payload'] : '';
$updateExistingValue = !empty($_POST['update_existing']);

echo '<form method="post" class="form-horizontal">';
echo acActionField($acCsrf);
echo '<input type="hidden" name="ref_bulk_action" value="import" />';

echo '<div class="mb-2">';
echo '<label class="control-label" for="league_id"><strong>' . escapeOutput(getMessage('referee_bulk_label_league')) . '</strong></label>';
echo '<div class="controls">';
echo '<select class="form-select" id="league_id" name="league_id" required>';
echo '<option value="">-</option>';
$lres = $db->querySelect('id, land, name', 'liga', '1=1 ORDER BY land ASC, name ASC');
while ($l = $lres->fetch_array()) {
	$lid = (int) ($l['id'] ?? 0);
	$sel = ($leagueValue === $lid) ? ' selected' : '';
	echo '<option value="' . $lid . '"' . $sel . '>' . escapeOutput(((string) ($l['land'] ?? '')) . ' - ' . ((string) ($l['name'] ?? ''))) . '</option>';
}
$lres->free();
echo '</select>';
echo '</div>';
echo '</div>';

echo '<div class="mb-2">';
echo '<label class="control-label" for="nation_default"><strong>' . escapeOutput(getMessage('referee_bulk_label_nation_default')) . '</strong></label>';
echo '<div class="controls">';
echo '<input type="text" class="form-control" id="nation_default" name="nation_default" value="' . escapeOutput($nationValue) . '" />';
echo '</div>';
echo '</div>';

echo '<div class="mb-2">';
echo '<div class="form-check">';
echo '<input class="form-check-input" type="checkbox" id="update_existing" name="update_existing" value="1"' . ($updateExistingValue ? ' checked' : '') . '>';
echo '<label class="form-check-label" for="update_existing">' . escapeOutput(getMessage('referee_bulk_label_update_existing')) . '</label>';
echo '</div>';
echo '</div>';

echo '<div class="mb-2">';
echo '<label class="control-label" for="payload"><strong>' . escapeOutput(getMessage('referee_bulk_label_payload')) . '</strong></label>';
echo '<div class="controls">';
echo '<textarea class="form-control" id="payload" name="payload" rows="20" placeholder="1. Markus Feldkamp&#10;Alter: 47&#10;Strenge: 75&#10;...">' . escapeOutput($payloadValue) . '</textarea>';
echo '</div>';
echo '</div>';

echo '<div class="form-actions">';
echo '<button type="submit" class="btn btn-primary">' . escapeOutput(getMessage('referee_bulk_submit')) . '</button>';
echo '</div>';
echo '</form>';

?>
