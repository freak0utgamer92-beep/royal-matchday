<?php
/******************************************************
 * Sponsor Bulk-Import per Copy & Paste
 ******************************************************/

$mainTitle = 'Sponsoringverwaltung';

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

echo '<h1>' . escapeOutput($mainTitle) . '</h1>';
if (!empty($admin['r_admin']) || !empty($admin['r_daten'])) {
	echo '<section><h3>Sponsorenpool und Vertragskontrolle</h3>';
	echo '<p><a href="?site=sponsor">Vereinssponsoren, Profile und Logos</a> · <a href="?site=stadium-sponsoring-pool">Stadionvermarktung</a></p>';
	if (DatabaseMigrationService::isMigrationApplied($db, '202611260008')) {
		$contracts = $db->querySelect(
			'C.id,C.slot_type,C.base_amount,C.remaining_seasons,C.total_income_paid,C.active,V.name AS club,S.name AS sponsor,COALESCE(L.booked,0) AS booked',
			'club_sponsor_contract C JOIN verein V ON V.id=C.club_id JOIN sponsor S ON S.id=C.sponsor_id
			 LEFT JOIN (SELECT contract_id,SUM(amount) AS booked FROM club_sponsor_income GROUP BY contract_id) L ON L.contract_id=C.id',
			'C.active IN (1,2) ORDER BY C.id DESC', null, 50);
		echo '<p>Bis zu 50 aktuelle oder vorgemerkte Verträge. Der Abgleich vergleicht den Vertragszähler mit dem Sponsoringjournal.</p>';
		echo '<div class="table-responsive"><table class="table table-striped"><thead><tr><th>Verein</th><th>Sponsor</th><th>Status</th><th>Grundbetrag / Saison</th><th>Journal</th><th>Abgleich</th></tr></thead><tbody>';
		while ($contract = $contracts->fetch_array()) {
			$checked = (int) $contract['booked'] === (int) $contract['total_income_paid'];
			echo '<tr><td>' . escapeOutput($contract['club']) . '</td><td>' . escapeOutput($contract['sponsor'])
				. '</td><td>' . ((int) $contract['active'] === 2 ? 'Vorgemerkt' : 'Aktiv')
				. '</td><td>' . number_format((int) $contract['base_amount'], 0, ',', '.') . ' €</td><td>'
				. number_format((int) $contract['booked'], 0, ',', '.') . ' €</td><td>'
				. ($checked ? 'Stimmt überein' : 'Abweichung prüfen') . '</td></tr>';
		}
		$contracts->free();
		echo '</tbody></table></div>';
	} else {
		echo '<p>Die Vertragskontrolle wird nach der Migration 202611260008 angezeigt.</p>';
	}
	echo '</section>';
}

function sponsorBulkNormalize($value) {
	$v = trim((string) $value);
	$v = strtolower($v);
	$v = strtr($v, array('ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss'));
	$v = preg_replace('/[^a-z0-9]+/', '', $v);
	return (string) $v;
}

function sponsorBulkToInt($value, $default = 0) {
	$v = trim((string) $value);
	if ($v === '') return (int) $default;
	$v = str_replace(array('.', ' '), '', $v);
	$v = str_replace(',', '.', $v);
	return (int) round((float) $v);
}

function sponsorBulkBoolFromText($value, $default = 0) {
	$n = sponsorBulkNormalize((string) $value);
	if ($n === '') return (int) $default;
	if (in_array($n, array('1', 'ja', 'yes', 'true'), true)) return 1;
	if (in_array($n, array('0', 'nein', 'no', 'false'), true)) return 0;
	return (int) $default;
}

function sponsorBulkParseBlocks($text) {
	$lines = preg_split('/\r\n|\n|\r/', (string) $text);
	$rows = array();
	$current = null;
	foreach ($lines as $lineRaw) {
		$line = trim((string) $lineRaw);
		if ($line === '' || preg_match('/^#{20,}$/', $line)) continue;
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
			$normalizedKey = sponsorBulkNormalize($key);
			if ($normalizedKey === 'name') {
				if (is_array($current) && !empty($current['name'])) $rows[] = $current;
				$current = array('name' => $val, 'fields' => array());
			} else {
				$current['fields'][$normalizedKey] = $val;
			}
		} elseif (!strlen((string) $current['name'])) {
			$current['name'] = $line;
		}
	}
	if (is_array($current) && !empty($current['name'])) $rows[] = $current;
	return $rows;
}

function sponsorBulkMapType($raw, $defaultType) {
	$n = sponsorBulkNormalize($raw);
	if ($n === '') return $defaultType;
	$map = array(
		'hauptsponsor' => 'main', 'main' => 'main',
		'brustsponsor' => 'chest', 'chest' => 'chest',
		'ausruester' => 'outfitter', 'outfitter' => 'outfitter',
		'premiumsponsor' => 'premium', 'premium' => 'premium',
		'nebensponsor' => 'side', 'side' => 'side'
	);
	return isset($map[$n]) ? $map[$n] : $defaultType;
}

function sponsorBulkMapNegotiationProfile($raw) {
	$n = sponsorBulkNormalize($raw);
	$map = array(
		'konservativ' => 'conservative', 'conservative' => 'conservative',
		'normal' => 'normal',
		'grosszuegig' => 'generous', 'generous' => 'generous'
	);
	return isset($map[$n]) ? $map[$n] : 'normal';
}

echo '<h3>Sponsoren importieren</h3>';
echo '<p>' . escapeOutput(getMessage('sponsor_bulk_intro')) . '</p>';

$flash = '';
$result = array('created' => 0, 'updated' => 0, 'skipped' => 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['sponsor_bulk_action'] ?? '') === 'import' && !AdminCenterWorkspace::actionConfirmed($acCsrf)) {
 http_response_code(403);
 echo createErrorMessage('Import nicht bestätigt','Öffne das Importformular erneut.',true);
 return;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['sponsor_bulk_action'] ?? '') === 'import') {
	if (!empty($admin['r_demo'])) {
		$flash = '<p class="alert alert-danger">' . escapeOutput(getMessage('validationerror_no_changes_as_demo')) . '</p>';
	} else {
		try {
			$defaultType = trim((string) ($_POST['default_type'] ?? 'main'));
			$defaultLeagueId = (int) ($_POST['default_league_id'] ?? 0);
			$allLeagues = !empty($_POST['all_leagues']) ? 1 : 0;
			$defaultCountry = trim((string) ($_POST['default_country_code'] ?? 'DE'));
			$defaultGlobal = !empty($_POST['default_global']) ? 1 : 0;
			$updateExisting = !empty($_POST['update_existing']) ? 1 : 0;
			$payload = (string) ($_POST['payload'] ?? '');

			if (!$allLeagues && $defaultLeagueId > 0) {
				$lres = $db->querySelect('id', 'liga', 'id = %d', $defaultLeagueId, 1);
				$lrow = $lres->fetch_array();
				$lres->free();
				if (!$lrow) {
					throw new Exception('Liga nicht gefunden.');
				}
			}

			$blocks = sponsorBulkParseBlocks($payload);
			foreach ($blocks as $b) {
				$name = trim((string) ($b['name'] ?? ''));
				$f = (array) ($b['fields'] ?? array());
				if ($name === '') {
					$result['skipped']++;
					continue;
				}

				$type = sponsorBulkMapType((string) ($f['kategorie'] ?? ''), $defaultType);
				$localAllLeagues = $allLeagues;
				if (isset($f['liga']) && sponsorBulkNormalize((string) $f['liga']) === 'alleligen') $localAllLeagues = 1;
				$leagueId = $localAllLeagues ? 0 : $defaultLeagueId;

				$country = trim((string) ($f['landcode'] ?? $defaultCountry));
				$global = isset($f['globalverfuegbar'])
					? sponsorBulkBoolFromText($f['globalverfuegbar'], $defaultGlobal)
					: $defaultGlobal;

				$columns = array(
					'name' => $name,
					'source_type' => sponsorBulkNormalize($f['typ'] ?? '') === 'real' ? 'real' : (sponsorBulkNormalize($f['typ'] ?? '') === 'fiktiv' ? 'fictional' : 'custom'),
					'sponsor_type' => $type,
					'liga_id' => (string) (int) $leagueId,
					'league_level' => (string) max(0, min(3, sponsorBulkToInt($f['zielspielklasse'] ?? 0))),
					'country_code' => strtoupper(substr($country, 0, 2)),
					'is_global' => (string) (int) $global,
					'b_spiel' => (string) sponsorBulkToInt($f['praemieprospiel'] ?? 0),
					'b_heimzuschlag' => (string) sponsorBulkToInt($f['zuschlagbeiheimspielen'] ?? 0),
					'b_sieg' => (string) sponsorBulkToInt($f['zuschlagbeisieg'] ?? 0),
					'b_meisterschaft' => (string) sponsorBulkToInt(
						$f['bonusmeisterschaft'] ?? ($f['zuschlagbeigewinndermeisterschaft'] ?? ($f['zuschlagbeimeisterschaftssieg'] ?? 0))
					),
					'base_amount' => (string) sponsorBulkToInt($f['grundbetragprosaison'] ?? 0),
					'bonus_draw' => (string) sponsorBulkToInt($f['bonusbeiunentschieden'] ?? 0),
					'bonus_loss' => (string) sponsorBulkToInt($f['bonusbeiniederlage'] ?? 0),
					'bonus_goal' => (string) sponsorBulkToInt($f['bonusprotor'] ?? 0),
					'bonus_clean_sheet' => (string) sponsorBulkToInt($f['bonuszunull'] ?? 0),
					'bonus_top5' => (string) sponsorBulkToInt($f['bonustop5tabellenplatz'] ?? 0),
					'target_placement' => (string) max(1, sponsorBulkToInt($f['bonuszielplatzierung'] ?? ($f['maximalplatzierung'] ?? 5), 5)),
					'bonus_international' => (string) sponsorBulkToInt($f['bonusinternational'] ?? 0),
					'bonus_cl' => (string) sponsorBulkToInt($f['bonuschampionsleague'] ?? 0),
					'bonus_el' => (string) sponsorBulkToInt($f['bonuseuropaleague'] ?? 0),
					'bonus_cup' => (string) sponsorBulkToInt($f['bonuspokal'] ?? 0),
					'max_teams' => (string) max(0, sponsorBulkToInt($f['hoechstanzahlanteamsgleichzeitig'] ?? ($f['hoechstanzahlanteams'] ?? 0))),
					'min_platz' => (string) max(1, sponsorBulkToInt($f['bestezulaessigeplatzierung'] ?? ($f['mindestplatzierung'] ?? 1), 1)),
					'max_platz' => (string) max(0, sponsorBulkToInt($f['schlechtestezulaessigeplatzierung'] ?? ($f['maximalplatzierung'] ?? 0))),
					'min_contract_seasons' => (string) max(1, min(10, sponsorBulkToInt($f['mindestlaufzeit'] ?? 1, 1))),
					'max_contract_seasons' => (string) max(1, min(10, sponsorBulkToInt($f['maximallaufzeit'] ?? 10, 10))),
					'negotiation_profile' => sponsorBulkMapNegotiationProfile($f['verhandlungsprofil'] ?? 'normal')
				);
				if ((int) $columns['max_contract_seasons'] < (int) $columns['min_contract_seasons']) {
					$columns['max_contract_seasons'] = $columns['min_contract_seasons'];
				}
				// Optional logo from import block; else reuse existing logo by same name.
				$logoFromImport = trim((string) ($f['logo'] ?? ($f['bild'] ?? '')));
				if ($logoFromImport !== '') {
					$columns['bild'] = $logoFromImport;
				} else {
					$logoRes = $db->querySelect('bild', 'sponsor', "name = '%s' AND COALESCE(TRIM(bild), '') <> '' ORDER BY id DESC", array($name), 1);
					$logoRow = $logoRes ? $logoRes->fetch_array() : null;
					if ($logoRes) $logoRes->free();
					if ($logoRow && isset($logoRow['bild']) && trim((string) $logoRow['bild']) !== '') {
						$columns['bild'] = trim((string) $logoRow['bild']);
					}
				}

				$existsRes = $db->querySelect(
					'id',
					'sponsor',
					"name = '%s' AND sponsor_type = '%s' AND liga_id = %d AND league_level = %d AND country_code = '%s' AND is_global = %d",
					array($name, $type, (int) $leagueId, (int) $columns['league_level'], strtoupper(substr($country, 0, 2)), (int) $global),
					1
				);
				$exists = $existsRes->fetch_array();
				$existsRes->free();
				if ($exists) {
					if ($updateExisting) {
						$db->queryUpdate($columns, 'sponsor', 'id = %d', (int) ($exists['id'] ?? 0));
						$result['updated']++;
					} else {
						$result['skipped']++;
					}
				} else {
					$db->queryInsert($columns, 'sponsor');
					$result['created']++;
				}
			}

			$flash = '<p class="alert alert-success">' . escapeOutput(sprintf(getMessage('sponsor_bulk_result'), (int) $result['created'], (int) $result['updated'], (int) $result['skipped'])) . '</p>';
		} catch (Exception $e) {
			$flash = '<p class="alert alert-danger">' . escapeOutput(sprintf(getMessage('sponsor_bulk_error'), $e->getMessage())) . '</p>';
		}
	}
}

echo $flash;

$defaultType = (string) ($_POST['default_type'] ?? 'main');
$defaultLeagueId = (int) ($_POST['default_league_id'] ?? 0);
$allLeagues = !empty($_POST['all_leagues']);
$defaultCountry = (string) ($_POST['default_country_code'] ?? 'DE');
$defaultGlobal = !empty($_POST['default_global']);
$updateExisting = !empty($_POST['update_existing']);
$payload = (string) ($_POST['payload'] ?? '');

echo '<form method="post" class="form-horizontal">';
echo acActionField($acCsrf);
echo '<input type="hidden" name="sponsor_bulk_action" value="import" />';

echo '<div class="mb-2"><label class="control-label"><strong>' . escapeOutput(getMessage('sponsor_bulk_label_default_type')) . '</strong></label><div class="controls">';
echo '<select name="default_type" class="form-select">';
foreach (array('main', 'chest', 'outfitter', 'premium', 'side') as $opt) {
	$sel = ($defaultType === $opt) ? ' selected' : '';
	echo '<option value="' . $opt . '"' . $sel . '>' . escapeOutput(getMessage('option_' . $opt)) . '</option>';
}
echo '</select></div></div>';

echo '<div class="mb-2"><label class="control-label"><strong>' . escapeOutput(getMessage('sponsor_bulk_label_default_league')) . '</strong></label><div class="controls">';
echo '<select name="default_league_id" class="form-select">';
echo '<option value="0">-</option>';
$lres = $db->querySelect('id, land, name', 'liga', '1=1 ORDER BY land ASC, name ASC');
while ($l = $lres->fetch_array()) {
	$lid = (int) ($l['id'] ?? 0);
	$sel = ($defaultLeagueId === $lid) ? ' selected' : '';
	echo '<option value="' . $lid . '"' . $sel . '>' . escapeOutput(((string) ($l['land'] ?? '')) . ' - ' . ((string) ($l['name'] ?? ''))) . '</option>';
}
$lres->free();
echo '</select></div></div>';

echo '<div class="mb-2"><div class="form-check">';
echo '<input class="form-check-input" type="checkbox" id="all_leagues" name="all_leagues" value="1"' . ($allLeagues ? ' checked' : '') . '>';
echo '<label class="form-check-label" for="all_leagues">' . escapeOutput(getMessage('sponsor_bulk_label_all_leagues')) . '</label>';
echo '</div></div>';

echo '<div class="mb-2"><label class="control-label"><strong>' . escapeOutput(getMessage('sponsor_bulk_label_default_country')) . '</strong></label><div class="controls">';
echo '<select name="default_country_code" class="form-select">';
foreach (array('DE','GB','EN','ES','IT','FR','TR','PT','NL','BR','AR','US','SA') as $cc) {
	$sel = ($defaultCountry === $cc) ? ' selected' : '';
	echo '<option value="' . $cc . '"' . $sel . '>' . escapeOutput(getMessage('option_' . $cc)) . '</option>';
}
echo '</select></div></div>';

echo '<div class="mb-2"><div class="form-check">';
echo '<input class="form-check-input" type="checkbox" id="default_global" name="default_global" value="1"' . ($defaultGlobal ? ' checked' : '') . '>';
echo '<label class="form-check-label" for="default_global">' . escapeOutput(getMessage('sponsor_bulk_label_default_global')) . '</label>';
echo '</div></div>';

echo '<div class="mb-2"><div class="form-check">';
echo '<input class="form-check-input" type="checkbox" id="update_existing" name="update_existing" value="1"' . ($updateExisting ? ' checked' : '') . '>';
echo '<label class="form-check-label" for="update_existing">' . escapeOutput(getMessage('sponsor_bulk_label_update_existing')) . '</label>';
echo '</div></div>';

echo '<div class="mb-2"><label class="control-label"><strong>' . escapeOutput(getMessage('sponsor_bulk_label_payload')) . '</strong></label><div class="controls">';
echo '<textarea class="form-control" name="payload" rows="20" placeholder="1. Sponsorname&#10;Kategorie: Hauptsponsor&#10;Prämie pro Spiel: 15000&#10;...">' . escapeOutput($payload) . '</textarea>';
echo '</div></div>';

$template = "1. AutoLux Premium\n"
	. "Kategorie: Hauptsponsor\n"
	. "Landcode: DE\n"
	. "Global verfügbar: nein\n"
	. "Prämie pro Spiel: 15000\n"
	. "Zuschlag bei Heimspielen: 3000\n"
	. "Zuschlag bei Sieg: 7000\n"
	. "Zuschlag bei Gewinn der Meisterschaft: 250000\n"
	. "Grundbetrag pro Saison: 600000\n"
	. "Bonus bei Unentschieden: 1500\n"
	. "Bonus bei Niederlage: 0\n"
	. "Bonus pro Tor: 1200\n"
	. "Bonus Zu-Null: 2500\n"
	. "Bonus Top-5 Tabellenplatz: 120000\n"
	. "Bonus-Zielplatzierung: 5\n"
	. "Bonus International: 45000\n"
	. "Bonus Champions League: 80000\n"
	. "Bonus Europa League: 50000\n"
	. "Bonus Pokal: 30000\n"
	. "Höchstanzahl an Teams: 1\n"
	. "Beste zulässige Platzierung: 1\n"
	. "Schlechteste zulässige Platzierung: 10\n"
	. "Mindestlaufzeit: 1\n"
	. "Maximallaufzeit: 5\n"
	. "Verhandlungsprofil: normal\n\n"
	. "2. GreenFuel Side\n"
	. "Kategorie: Nebensponsor\n"
	. "Liga: Alle Ligen\n"
	. "Global verfügbar: ja\n"
	. "Prämie pro Spiel: 3500\n"
	. "Zuschlag bei Heimspielen: 700\n"
	. "Zuschlag bei Sieg: 1400\n"
	. "Grundbetrag pro Saison: 120000\n"
	. "Bonus bei Unentschieden: 400\n"
	. "Bonus pro Tor: 350\n"
	. "Höchstanzahl an Teams: 12\n"
	. "Mindestplatzierung: 18\n\n"
	. "3. AeroBank International\n"
	. "Kategorie: Premiumsponsor\n"
	. "Landcode: EN\n"
	. "Global verfügbar: ja\n"
	. "Prämie pro Spiel: 9000\n"
	. "Zuschlag bei Heimspielen: 1200\n"
	. "Zuschlag bei Sieg: 2500\n"
	. "Grundbetrag pro Saison: 380000\n"
	. "Bonus International: 30000\n"
	. "Bonus Champions League: 65000\n"
	. "Bonus Europa League: 40000\n"
	. "Bonus Pokal: 12000\n"
	. "Höchstanzahl an Teams: 6\n"
	. "Mindestplatzierung: 12\n";
echo '<div class="mb-2"><label class="control-label"><strong>' . escapeOutput(getMessage('sponsor_bulk_label_template')) . '</strong></label><div class="controls">';
echo '<textarea class="form-control" rows="16" readonly>' . escapeOutput($template) . '</textarea>';
echo '</div></div>';

echo '<div class="form-actions"><button class="btn btn-primary" type="submit">' . escapeOutput(getMessage('sponsor_bulk_submit')) . '</button></div>';
echo '</form>';

?>
