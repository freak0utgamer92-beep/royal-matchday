<?php
/******************************************************
 * Jugend-Scouts Bulk-Import per Copy & Paste
 ******************************************************/

$mainTitle = getMessage('youth-scout-bulk-import_navlabel');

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

function youthScoutBulkNormalize($value) {
	$v = trim((string) $value);
	$v = strtolower($v);
	$v = strtr($v, array('ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss'));
	$v = preg_replace('/[^a-z0-9]+/', '', $v);
	return (string) $v;
}

function youthScoutBulkClamp($v, $min = 0, $max = 100) {
	$n = (int) $v;
	if ($n < $min) $n = $min;
	if ($n > $max) $n = $max;
	return $n;
}

function youthScoutBulkToInt($raw, $default = 0) {
	$v = trim((string) $raw);
	if ($v === '') return (int) $default;
	$v = str_replace(array('.', ',', '€', '%', 'EUR', 'eur'), '', $v);
	$v = preg_replace('/[^0-9\-]/', '', $v);
	if ($v === '' || $v === '-' || !is_numeric($v)) {
		return (int) $default;
	}
	return (int) $v;
}

function youthScoutBulkParseBlocks($text) {
	$lines = preg_split('/\r\n|\n|\r/', (string) $text);
	$rows = array();
	$current = null;
	foreach ($lines as $lineRaw) {
		$line = trim((string) $lineRaw);
		if ($line === '') continue;
		if (preg_match('/^\d+\.\s*(.+)$/', $line, $m)) {
			if (is_array($current) && !empty($current['name'])) $rows[] = $current;
			$current = array('name' => trim((string) $m[1]), 'fields' => array());
			continue;
		}
		if ($current === null) $current = array('name' => '', 'fields' => array());
		$pos = strpos($line, ':');
		if ($pos !== false) {
			$key = trim(substr($line, 0, $pos));
			$val = trim(substr($line, $pos + 1));
			$current['fields'][youthScoutBulkNormalize($key)] = $val;
		} elseif (!strlen((string) $current['name'])) {
			$current['name'] = $line;
		}
	}
	if (is_array($current) && !empty($current['name'])) $rows[] = $current;
	return $rows;
}

function youthScoutBulkMapSpeciality($raw, $defaultVal = '') {
	$n = youthScoutBulkNormalize($raw);
	if ($n === '') return $defaultVal;
	$map = array(
		'torwart' => 'Torwart',
		'abwehr' => 'Abwehr',
		'mittefeld' => 'Mittelfeld',
		'mittelfeld' => 'Mittelfeld',
		'sturm' => 'Sturm',
		'spezialgebiettorwart' => 'Torwart',
		'spezialgebietabwehr' => 'Abwehr',
		'spezialgebietmittefeld' => 'Mittelfeld',
		'spezialgebietmittelfeld' => 'Mittelfeld',
		'spezialgebietsturm' => 'Sturm'
	);
	return isset($map[$n]) ? $map[$n] : $defaultVal;
}

function youthScoutBulkMapPersonality($raw, $defaultVal) {
	$n = youthScoutBulkNormalize($raw);
	if ($n === '') return $defaultVal;
	$map = array(
		'konservativ' => 'konservativ',
		'balanced' => 'balanced',
		'ausgewogen' => 'balanced',
		'risikofreudig' => 'risikofreudig',
		'risikoreich' => 'risikofreudig',
		'risiko' => 'risikofreudig'
	);
	return isset($map[$n]) ? $map[$n] : $defaultVal;
}

function youthScoutBulkHasColumn(DbConnection $db, $column) {
	$res = @$db->connection->query("SHOW COLUMNS FROM `youthscout` LIKE '" . addslashes((string) $column) . "'");
	if (!$res) return false;
	$ok = ($res->num_rows > 0);
	$res->free();
	return $ok;
}

echo '<h1>' . escapeOutput($mainTitle) . '</h1>';
echo '<p>' . escapeOutput(getMessage('youth_scout_bulk_intro')) . '</p>';

$flash = '';
$result = array('created' => 0, 'updated' => 0, 'skipped' => 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['youth_scout_bulk_action'] ?? '') === 'import' && !AdminCenterWorkspace::actionConfirmed($acCsrf)) {
 http_response_code(403);
 echo createErrorMessage('Import nicht bestätigt','Öffne das Importformular erneut.',true);
 return;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['youth_scout_bulk_action'] ?? '') === 'import') {
	if (!empty($admin['r_demo'])) {
		$flash = '<p class="alert alert-danger">' . escapeOutput(getMessage('validationerror_no_changes_as_demo')) . '</p>';
	} else {
		try {
			$payload = (string) ($_POST['payload'] ?? '');
			$updateExisting = !empty($_POST['update_existing']) ? 1 : 0;

			$blocks = youthScoutBulkParseBlocks($payload);
			$hasNetwork = youthScoutBulkHasColumn($db, 'network');
			$hasExperience = youthScoutBulkHasColumn($db, 'experience');
			$hasRegion = youthScoutBulkHasColumn($db, 'region');
			$hasPersonality = youthScoutBulkHasColumn($db, 'personality');
			$hasLevel = youthScoutBulkHasColumn($db, 'level');
			$hasXp = youthScoutBulkHasColumn($db, 'xp');
			$hasMissions = youthScoutBulkHasColumn($db, 'missions_completed');
			$hasFavoriteRegion = youthScoutBulkHasColumn($db, 'favorite_region');

			foreach ($blocks as $b) {
				$name = trim((string) ($b['name'] ?? ''));
				$f = (array) ($b['fields'] ?? array());
				if ($name === '') {
					$result['skipped']++;
					continue;
				}

				$cols = array(
					'name' => $name,
					'expertise' => (string) youthScoutBulkClamp(
						youthScoutBulkToInt($f['kompetenz'] ?? ($f['expertise'] ?? ''), 60),
						1,
						99
					),
					'fee' => (string) max(0, youthScoutBulkToInt($f['honorar'] ?? ($f['gebuehr'] ?? ($f['fee'] ?? '')), 25000)),
					'speciality' => youthScoutBulkMapSpeciality((string) ($f['spezialgebiet'] ?? ($f['spezialitaet'] ?? ($f['speciality'] ?? ''))), '')
				);

				if ($hasNetwork) {
					$cols['network'] = (string) youthScoutBulkClamp(youthScoutBulkToInt($f['netzwerk'] ?? ($f['network'] ?? ''), 50), 1, 99);
				}
				if ($hasExperience) {
					$cols['experience'] = (string) youthScoutBulkClamp(youthScoutBulkToInt($f['erfahrung'] ?? ($f['experience'] ?? ''), 50), 1, 99);
				}
				if ($hasRegion) {
					$cols['region'] = trim((string) ($f['region'] ?? ''));
				}
				if ($hasPersonality) {
					$cols['personality'] = youthScoutBulkMapPersonality((string) ($f['persoenlichkeit'] ?? ($f['persönlichkeit'] ?? ($f['personality'] ?? ''))), 'balanced');
				}
				if ($hasLevel) {
					$cols['level'] = (string) max(1, youthScoutBulkToInt($f['level'] ?? '', 1));
				}
				if ($hasXp) {
					$cols['xp'] = (string) max(0, youthScoutBulkToInt($f['xp'] ?? '', 0));
				}
				if ($hasMissions) {
					$cols['missions_completed'] = (string) max(0, youthScoutBulkToInt(
						$f['abgeschlosseneauftraege'] ?? ($f['abgeschlosseneaufträge'] ?? ($f['missionen'] ?? ($f['missionscompleted'] ?? ''))),
						0
					));
				}
				if ($hasFavoriteRegion) {
					$cols['favorite_region'] = trim((string) ($f['favoriteregion'] ?? ($f['lieblingsregion'] ?? '')));
				}

				$existsRes = $db->querySelect('id', 'youthscout', "name = '%s'", $name, 1);
				$exists = $existsRes->fetch_array();
				$existsRes->free();
				if ($exists) {
					if ($updateExisting) {
						$db->queryUpdate($cols, 'youthscout', 'id = %d', (int) ($exists['id'] ?? 0));
						$result['updated']++;
					} else {
						$result['skipped']++;
					}
				} else {
					$db->queryInsert($cols, 'youthscout');
					$result['created']++;
				}
			}

			$flash = '<p class="alert alert-success">' . escapeOutput(sprintf(getMessage('youth_scout_bulk_result'), (int) $result['created'], (int) $result['updated'], (int) $result['skipped'])) . '</p>';
		} catch (Exception $e) {
			$flash = '<p class="alert alert-danger">' . escapeOutput(sprintf(getMessage('youth_scout_bulk_error'), $e->getMessage())) . '</p>';
		}
	}
}

echo $flash;

$updateExisting = !empty($_POST['update_existing']);
$payload = (string) ($_POST['payload'] ?? '');

echo '<form method="post" class="form-horizontal">';
echo acActionField($acCsrf);
echo '<input type="hidden" name="youth_scout_bulk_action" value="import" />';

echo '<div class="mb-2"><div class="form-check">';
echo '<input class="form-check-input" type="checkbox" id="update_existing" name="update_existing" value="1"' . ($updateExisting ? ' checked' : '') . '>';
echo '<label class="form-check-label" for="update_existing">' . escapeOutput(getMessage('youth_scout_bulk_label_update_existing')) . '</label>';
echo '</div></div>';

echo '<div class="mb-2"><label class="control-label"><strong>' . escapeOutput(getMessage('youth_scout_bulk_label_payload')) . '</strong></label><div class="controls">';
echo '<textarea class="form-control" name="payload" rows="18" placeholder="1. Luca Neumann&#10;Kompetenz: 78%&#10;Honorar: 45000&#10;Spezialgebiet: Sturm&#10;Netzwerk: 72%&#10;Erfahrung: 69%&#10;Region: Deutschland&#10;Persönlichkeit: balanced&#10;Level: 1&#10;XP: 0&#10;Abgeschlossene Aufträge: 0&#10;Lieblingsregion: Europa">' . escapeOutput($payload) . '</textarea>';
echo '</div></div>';

$template = "1. Luca Neumann\n"
	. "Kompetenz: 78%\n"
	. "Honorar: 45000\n"
	. "Spezialgebiet: Sturm\n"
	. "Netzwerk: 72%\n"
	. "Erfahrung: 69%\n"
	. "Region: Deutschland\n"
	. "Persönlichkeit: balanced\n"
	. "Level: 1\n"
	. "XP: 0\n"
	. "Abgeschlossene Aufträge: 0\n"
	. "Lieblingsregion: Europa\n\n"
	. "2. Mateo Silva\n"
	. "Kompetenz: 65%\n"
	. "Honorar: 26000\n"
	. "Spezialgebiet: Mittelfeld\n"
	. "Region: Brasilien\n"
	. "Persönlichkeit: risikoreich\n"
	. "Netzwerk: 80%\n"
	. "Erfahrung: 55%\n"
	. "Level: 1\n"
	. "XP: 0\n"
	. "Abgeschlossene Aufträge: 0\n"
	. "Lieblingsregion: Brasilien\n";
echo '<div class="mb-2"><label class="control-label"><strong>' . escapeOutput(getMessage('youth_scout_bulk_label_template')) . '</strong></label><div class="controls">';
echo '<textarea class="form-control" rows="14" readonly>' . escapeOutput($template) . '</textarea>';
echo '</div></div>';

echo '<div class="form-actions"><button class="btn btn-primary" type="submit">' . escapeOutput(getMessage('youth_scout_bulk_submit')) . '</button></div>';
echo '</form>';

?>
