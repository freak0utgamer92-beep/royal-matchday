<?php
/******************************************************
 * Stadion-Sponsoring Bulk-Import per Copy & Paste
 ******************************************************/

$mainTitle = getMessage('stadium-sponsoring-bulk-import_navlabel');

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

if (class_exists('StadiumSponsoringDataService')) {
	StadiumSponsoringDataService::ensureSchema($db);
}

function stadiumSponsorBulkNormalize($value) {
	$v = trim((string) $value);
	$v = strtolower($v);
	$v = strtr($v, array('ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss'));
	$v = preg_replace('/[^a-z0-9]+/', '', $v);
	return (string) $v;
}

function stadiumSponsorBulkToInt($value, $default = 0) {
	$v = trim((string) $value);
	if ($v === '') return (int) $default;
	$v = str_replace(array('.', ' '), '', $v);
	$v = str_replace(',', '.', $v);
	return (int) round((float) $v);
}

function stadiumSponsorBulkToBool($value, $default = 1) {
	$v = stadiumSponsorBulkNormalize($value);
	if ($v === '') return (int) $default;
	if (in_array($v, array('1', 'ja', 'yes', 'true', 'aktiv'), true)) return 1;
	if (in_array($v, array('0', 'nein', 'no', 'false', 'inaktiv'), true)) return 0;
	return (int) $default;
}

function stadiumSponsorBulkParseBlocks($text) {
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
			$current['fields'][stadiumSponsorBulkNormalize($key)] = $val;
		} elseif (!strlen((string) $current['name'])) {
			$current['name'] = $line;
		}
	}
	if (is_array($current) && !empty($current['name'])) $rows[] = $current;
	return $rows;
}

function stadiumSponsorBulkMapType($raw, $defaultType) {
	$n = stadiumSponsorBulkNormalize($raw);
	if ($n === '') return $defaultType;
	if (in_array($n, array('naming', 'namingrights', 'namensrechte'), true)) return 'naming';
	if (in_array($n, array('ads', 'bandenwerbung', 'pitchsideads'), true)) return 'ads';
	return $defaultType;
}

echo '<h1>' . escapeOutput($mainTitle) . '</h1>';
echo '<p>' . escapeOutput(getMessage('stadium_sponsor_bulk_intro')) . '</p>';

$flash = '';
$result = array('created' => 0, 'updated' => 0, 'skipped' => 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['stadium_sponsor_bulk_action'] ?? '') === 'import') {
	if (!empty($admin['r_demo'])) {
		$flash = '<p class="alert alert-danger">' . escapeOutput(getMessage('validationerror_no_changes_as_demo')) . '</p>';
	} else {
		try {
			$defaultType = stadiumSponsorBulkMapType((string) ($_POST['default_type'] ?? 'ads'), 'ads');
			$defaultActive = !empty($_POST['default_active']) ? 1 : 0;
			$updateExisting = !empty($_POST['update_existing']) ? 1 : 0;
			$payload = (string) ($_POST['payload'] ?? '');

			$blocks = stadiumSponsorBulkParseBlocks($payload);
			foreach ($blocks as $b) {
				$name = trim((string) ($b['name'] ?? ''));
				$f = (array) ($b['fields'] ?? array());
				if ($name === '') {
					$result['skipped']++;
					continue;
				}

				$type = stadiumSponsorBulkMapType((string) ($f['typ'] ?? ''), $defaultType);
				$active = stadiumSponsorBulkToBool((string) ($f['aktiv'] ?? ''), $defaultActive);
				$minDuration = max(1, stadiumSponsorBulkToInt($f['minlaufzeitsaisons'] ?? ($f['minlaufzeitheimspiele'] ?? ($f['minlaufzeit'] ?? 1)), 1));
				$maxDuration = max($minDuration, stadiumSponsorBulkToInt($f['maxlaufzeitsaisons'] ?? ($f['maxlaufzeitheimspiele'] ?? ($f['maxlaufzeit'] ?? 5)), 5));

				$columns = array(
					'sponsor_type' => $type,
					'name' => $name,
					'logo' => trim((string) ($f['logo'] ?? '')),
					'naming_pattern' => trim((string) ($f['namensschema'] ?? ($f['stadionname'] ?? '{SPONSOR} Arena'))),
					'min_capacity' => (string) max(0, stadiumSponsorBulkToInt($f['minkapazitaet'] ?? 0)),
					'value_min' => (string) max(0, stadiumSponsorBulkToInt($f['einmalzahlungmin'] ?? ($f['wertmin'] ?? 0))),
					'value_max' => (string) max(0, stadiumSponsorBulkToInt($f['einmalzahlungmax'] ?? ($f['wertmax'] ?? 0))),
					'per_home_match_min' => (string) max(0, stadiumSponsorBulkToInt($f['prosaisonmin'] ?? ($f['proheimspielmin'] ?? 0))),
					'per_home_match_max' => (string) max(0, stadiumSponsorBulkToInt($f['prosaisonmax'] ?? ($f['proheimspielmax'] ?? 0))),
					'min_duration_matches' => (string) $minDuration,
					'max_duration_matches' => (string) $maxDuration,
					'active' => (string) $active
				);

				$existsRes = $db->querySelect('id', 'stadium_sponsor', "name = '%s' AND sponsor_type = '%s'", array($name, $type), 1);
				$exists = $existsRes->fetch_array();
				$existsRes->free();
				if ($exists) {
					if ($updateExisting) {
						$db->queryUpdate($columns, 'stadium_sponsor', 'id = %d', (int) ($exists['id'] ?? 0));
						$result['updated']++;
					} else {
						$result['skipped']++;
					}
				} else {
					$db->queryInsert($columns, 'stadium_sponsor');
					$result['created']++;
				}
			}

			$flash = '<p class="alert alert-success">' . escapeOutput(sprintf(getMessage('stadium_sponsor_bulk_result'), (int) $result['created'], (int) $result['updated'], (int) $result['skipped'])) . '</p>';
		} catch (Exception $e) {
			$flash = '<p class="alert alert-danger">' . escapeOutput(sprintf(getMessage('stadium_sponsor_bulk_error'), $e->getMessage())) . '</p>';
		}
	}
}

echo $flash;

$defaultType = stadiumSponsorBulkMapType((string) ($_POST['default_type'] ?? 'ads'), 'ads');
$defaultActive = !empty($_POST['default_active']);
$updateExisting = !empty($_POST['update_existing']);
$payload = (string) ($_POST['payload'] ?? '');

echo '<form method="post" class="form-horizontal">';
echo '<input type="hidden" name="stadium_sponsor_bulk_action" value="import" />';

echo '<div class="mb-2"><label class="control-label"><strong>' . escapeOutput(getMessage('stadium_sponsor_bulk_label_default_type')) . '</strong></label><div class="controls">';
echo '<select name="default_type" class="form-select">';
foreach (array('ads', 'naming') as $opt) {
	$sel = ($defaultType === $opt) ? ' selected' : '';
	echo '<option value="' . $opt . '"' . $sel . '>' . escapeOutput(getMessage('option_' . $opt)) . '</option>';
}
echo '</select></div></div>';

echo '<div class="mb-2"><div class="form-check">';
echo '<input class="form-check-input" type="checkbox" id="default_active" name="default_active" value="1"' . ($defaultActive ? ' checked' : '') . '>';
echo '<label class="form-check-label" for="default_active">' . escapeOutput(getMessage('stadium_sponsor_bulk_label_default_active')) . '</label>';
echo '</div></div>';

echo '<div class="mb-2"><div class="form-check">';
echo '<input class="form-check-input" type="checkbox" id="update_existing" name="update_existing" value="1"' . ($updateExisting ? ' checked' : '') . '>';
echo '<label class="form-check-label" for="update_existing">' . escapeOutput(getMessage('stadium_sponsor_bulk_label_update_existing')) . '</label>';
echo '</div></div>';

echo '<div class="mb-2"><label class="control-label"><strong>' . escapeOutput(getMessage('stadium_sponsor_bulk_label_payload')) . '</strong></label><div class="controls">';
echo '<textarea class="form-control" name="payload" rows="18" placeholder="1. Sponsorname&#10;Typ: Bandenwerbung&#10;Min. Kapazität: 15000&#10;Pro Saison min: 8000&#10;...">' . escapeOutput($payload) . '</textarea>';
echo '</div></div>';

$template = "1. ArenaVision AG\n"
	. "Typ: Bandenwerbung\n"
	. "Logo: arenavision.png\n"
	. "Min. Kapazität: 15000\n"
	. "Pro Saison min: 12000\n"
	. "Pro Saison max: 18000\n"
	. "Min Laufzeit Saisons: 2\n"
	. "Max Laufzeit Saisons: 4\n"
	. "Aktiv: ja\n\n"
	. "2. NordBank Naming\n"
	. "Typ: Namensrechte\n"
	. "Logo: nordbank.png\n"
	. "Namensschema: {SPONSOR} Stadion\n"
	. "Min. Kapazität: 28000\n"
	. "Einmalzahlung min: 1200000\n"
	. "Einmalzahlung max: 2500000\n"
	. "Pro Saison min: 4800000\n"
	. "Pro Saison max: 5500000\n"
	. "Min Laufzeit Saisons: 3\n"
	. "Max Laufzeit Saisons: 6\n"
	. "Aktiv: ja\n\n"
	. "3. UrbanMedia Boards\n"
	. "Typ: Ads\n"
	. "Min. Kapazität: 9000\n"
	. "Pro Saison min: 4500\n"
	. "Pro Saison max: 7200\n"
	. "Min Laufzeit Saisons: 1\n"
	. "Max Laufzeit Saisons: 3\n"
	. "Aktiv: ja\n";
echo '<div class="mb-2"><label class="control-label"><strong>' . escapeOutput(getMessage('stadium_sponsor_bulk_label_template')) . '</strong></label><div class="controls">';
echo '<textarea class="form-control" rows="14" readonly>' . escapeOutput($template) . '</textarea>';
echo '</div></div>';

echo '<div class="form-actions"><button type="submit" class="btn btn-primary">' . escapeOutput(getMessage('stadium_sponsor_bulk_submit')) . '</button></div>';
echo '</form>';

?>
