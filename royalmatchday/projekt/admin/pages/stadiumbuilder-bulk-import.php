<?php
/******************************************************
 * Stadionbautraeger Bulk-Import per Copy & Paste
 ******************************************************/

$mainTitle = getMessage('stadiumbuilder-bulk-import_navlabel');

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

function stadiumBuilderBulkNormalize($value) {
	$v = trim((string) $value);
	$v = strtolower($v);
	$v = strtr($v, array('ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss'));
	$v = preg_replace('/[^a-z0-9]+/', '', $v);
	return (string) $v;
}

function stadiumBuilderBulkToInt($value, $default = 0) {
	$v = trim((string) $value);
	if ($v === '') return (int) $default;
	$v = str_replace(array('.', ' '), '', $v);
	$v = str_replace(',', '.', $v);
	return (int) round((float) $v);
}

function stadiumBuilderBulkToBool($value, $default = 1) {
	$v = stadiumBuilderBulkNormalize($value);
	if ($v === '') return (int) $default;
	return in_array($v, array('1', 'ja', 'yes', 'true', 'aktiv'), true) ? 1 : 0;
}

function stadiumBuilderBulkParseBlocks($text) {
	$lines = preg_split('/\r\n|\n|\r/', (string) $text);
	$rows = array();
	$current = null;
	foreach ($lines as $lineRaw) {
		$line = trim((string) $lineRaw);
		if ($line === '') continue;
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
			$current['fields'][stadiumBuilderBulkNormalize($key)] = $val;
		} elseif (!strlen((string) $current['name'])) {
			$current['name'] = $line;
		}
	}
	if (is_array($current) && !empty($current['name'])) {
		$rows[] = $current;
	}
	return $rows;
}

echo '<h1>' . escapeOutput($mainTitle) . '</h1>';
echo '<p>' . escapeOutput(getMessage('stadium_builder_bulk_intro')) . '</p>';

$flash = '';
$result = array('created' => 0, 'updated' => 0, 'skipped' => 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['stadium_builder_bulk_action'] ?? '') === 'import') {
	if (!empty($admin['r_demo'])) {
		$flash = '<p class="alert alert-danger">' . escapeOutput(getMessage('validationerror_no_changes_as_demo')) . '</p>';
	} else {
		try {
			$updateExisting = !empty($_POST['update_existing']) ? 1 : 0;
			$payload = (string) ($_POST['payload'] ?? '');
			$blocks = stadiumBuilderBulkParseBlocks($payload);

			foreach ($blocks as $b) {
				$name = trim((string) ($b['name'] ?? ''));
				$f = (array) ($b['fields'] ?? array());
				if ($name === '') {
					$result['skipped']++;
					continue;
				}

				$scheduleReliability = max(0, min(100, stadiumBuilderBulkToInt(($f['termintreue'] ?? ($f['zuverlaessigkeit'] ?? 100)), 100)));
				$columns = array(
					'name' => $name,
					'active' => (string) stadiumBuilderBulkToBool($f['aktiv'] ?? 'ja'),
					'fixedcosts' => (string) stadiumBuilderBulkToInt($f['fixkosten'] ?? 0),
					'cost_per_seat' => (string) stadiumBuilderBulkToInt(($f['kostenproplatz'] ?? ($f['kostenprositz'] ?? 0))),
					'cost_variance_pct' => (string) max(0, min(100, stadiumBuilderBulkToInt($f['angebotsschwankungkosten'] ?? 0))),
					'construction_time_days' => (string) max(0, stadiumBuilderBulkToInt(($f['bauzeitpro5000plaetze'] ?? ($f['bauzeitpro5000sitze'] ?? 5)), 5)),
					'construction_time_days_min' => (string) max(0, stadiumBuilderBulkToInt($f['mindestbauzeit'] ?? 14, 14)),
					'time_variance_pct' => (string) max(0, min(100, stadiumBuilderBulkToInt($f['angebotsschwankungbauzeit'] ?? 0))),
					'min_stadium_size' => (string) max(0, stadiumBuilderBulkToInt($f['mindeststadiongroesse'] ?? 0)),
					'max_stadium_size' => (string) max(0, stadiumBuilderBulkToInt($f['hoechststadiongroesse'] ?? 0)),
					'max_project_size' => (string) max(0, stadiumBuilderBulkToInt($f['maximaleprojektgroesse'] ?? 0)),
					'reliability' => (string) $scheduleReliability,
					'schedule_reliability' => (string) $scheduleReliability,
					'cost_reliability' => (string) max(0, min(100, stadiumBuilderBulkToInt($f['kostentreue'] ?? 100, 100))),
					'build_quality' => (string) max(0, min(100, stadiumBuilderBulkToInt($f['bauqualitaet'] ?? 100, 100))),
					'specialization' => trim((string) ($f['spezialisierung'] ?? 'none')),
					'specialization_bonus_pct' => (string) max(0, min(100, stadiumBuilderBulkToInt($f['spezialisierungsbonus'] ?? 0))),
					'premiumfee' => (string) stadiumBuilderBulkToInt($f['premiumfee'] ?? 0)
				);

				$existsRes = $db->querySelect('id', 'stadium_builder', "name = '%s'", array($name), 1);
				$exists = $existsRes->fetch_array();
				$existsRes->free();

				if ($exists) {
					if ($updateExisting) {
						$db->queryUpdate($columns, 'stadium_builder', 'id = %d', (int) ($exists['id'] ?? 0));
						$result['updated']++;
					} else {
						$result['skipped']++;
					}
				} else {
					$db->queryInsert($columns, 'stadium_builder');
					$result['created']++;
				}
			}

			$flash = '<p class="alert alert-success">' . escapeOutput(sprintf(getMessage('stadium_builder_bulk_result'), (int) $result['created'], (int) $result['updated'], (int) $result['skipped'])) . '</p>';
		} catch (Exception $e) {
			$flash = '<p class="alert alert-danger">' . escapeOutput(sprintf(getMessage('stadium_builder_bulk_error'), $e->getMessage())) . '</p>';
		}
	}
}

echo $flash;

$updateExisting = !empty($_POST['update_existing']);
$payload = (string) ($_POST['payload'] ?? '');

echo '<form method="post" class="form-horizontal">';
echo '<input type="hidden" name="stadium_builder_bulk_action" value="import" />';

echo '<div class="mb-2"><div class="form-check">';
echo '<input class="form-check-input" type="checkbox" id="update_existing" name="update_existing" value="1"' . ($updateExisting ? ' checked' : '') . '>';
echo '<label class="form-check-label" for="update_existing">' . escapeOutput(getMessage('stadium_builder_bulk_label_update_existing')) . '</label>';
echo '</div></div>';

echo '<div class="mb-2"><label class="control-label"><strong>' . escapeOutput(getMessage('stadium_builder_bulk_label_payload')) . '</strong></label><div class="controls">';
echo '<textarea class="form-control" name="payload" rows="20" placeholder="1. Builder Name&#10;Aktiv: Ja&#10;Fixkosten: 0&#10;Kosten pro Platz: 0&#10;Angebotsschwankung Kosten: 8&#10;Bauzeit pro 5000 Plätze: 5&#10;Mindestbauzeit: 14&#10;Angebotsschwankung Bauzeit: 10&#10;Termintreue: 94&#10;Kostentreue: 91&#10;Bauqualität: 88&#10;Spezialisierung: tribune&#10;Spezialisierungsbonus: 5">' . escapeOutput($payload) . '</textarea>';
echo '</div></div>';

$template = "1. Arena Bau AG\n"
	. "Aktiv: Ja\n"
	. "Fixkosten: 0\n"
	. "Kosten pro Platz: 0\n"
	. "Angebotsschwankung Kosten: 8\n"
	. "Bauzeit pro 5000 Plätze: 5\n"
	. "Mindestbauzeit: 14\n"
	. "Angebotsschwankung Bauzeit: 10\n"
	. "Mindeststadiongrösse: 0\n"
	. "Höchststadiongrösse: 0\n"
	. "Maximale Projektgrösse: 10000\n"
	. "Termintreue: 94\n"
	. "Kostentreue: 91\n"
	. "Bauqualität: 88\n"
	. "Spezialisierung: tribune\n"
	. "Spezialisierungsbonus: 5\n"
	. "Premiumfee: 0\n\n"
	. "2. SpeedBuild GmbH\n"
	. "Fixkosten: 250000\n"
	. "Kosten pro Platz: 35\n"
	. "Bauzeit pro 5000 Plätze: 4\n"
	. "Mindestbauzeit: 10\n"
	. "Mindeststadiongrösse: 12000\n"
	. "Höchststadiongrösse: 70000\n"
	. "Termintreue: 88\n"
	. "Kostentreue: 72\n"
	. "Bauqualität: 81\n"
	. "Spezialisierung: fast\n"
	. "Spezialisierungsbonus: 6\n"
	. "Premiumfee: 0\n\n"
	. "3. Prestige Konstruktion\n"
	. "Fixkosten: 600000\n"
	. "Kosten pro Platz: 70\n"
	. "Bauzeit pro 5000 Plätze: 3\n"
	. "Mindestbauzeit: 8\n"
	. "Mindeststadiongrösse: 30000\n"
	. "Höchststadiongrösse: 0\n"
	. "Termintreue: 98\n"
	. "Kostentreue: 95\n"
	. "Bauqualität: 97\n"
	. "Spezialisierung: large_stadium\n"
	. "Spezialisierungsbonus: 6\n"
	. "Premiumfee: 150000\n";

echo '<div class="mb-2"><label class="control-label"><strong>' . escapeOutput(getMessage('stadium_builder_bulk_label_template')) . '</strong></label><div class="controls">';
echo '<textarea class="form-control" rows="16" readonly>' . escapeOutput($template) . '</textarea>';
echo '</div></div>';

echo '<div class="form-actions"><button class="btn btn-primary" type="submit">' . escapeOutput(getMessage('stadium_builder_bulk_submit')) . '</button></div>';
echo '</form>';

?>
