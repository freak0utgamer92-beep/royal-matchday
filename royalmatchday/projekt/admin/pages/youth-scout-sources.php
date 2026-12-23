<?php
/******************************************************
 * Jugend-Scout Quellen pro Land (Transfermarkt Links)
 ******************************************************/

$mainTitle = getMessage('youth_scout_sources_navlabel');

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

if (class_exists('YouthScoutingMissionService')) {
	YouthScoutingMissionService::ensureSchema($db);
}
$scoutingCountries = array();
if (class_exists('YouthPlayersDataService')) {
	$confMap = YouthPlayersDataService::getScoutingConfederations();
	if (is_array($confMap)) {
		foreach ($confMap as $confRow) {
			$list = isset($confRow['countries']) ? (array) $confRow['countries'] : array();
			foreach ($list as $c) {
				$c = trim((string) $c);
				if ($c !== '') {
					$scoutingCountries[$c] = $c;
				}
			}
		}
	}
}
if (!count($scoutingCountries)) {
	$scoutingCountries = array('Deutschland' => 'Deutschland');
}
ksort($scoutingCountries, SORT_NATURAL | SORT_FLAG_CASE);

function youthScoutSourcesNormalizeCountry($c) {
	$c = trim((string) $c);
	$c = preg_replace('/\s+/', ' ', $c);
	return $c;
}

function youthScoutSourcesParseUrls($raw) {
	$raw = (string) $raw;
	$lines = preg_split('/\r\n|\n|\r/', $raw);
	$out = array();
	$seen = array();
	foreach ($lines as $l) {
		$l = trim((string) $l);
		if ($l === '') continue;
		// accept plain URLs; ignore other text
		if (!preg_match('#^https?://#i', $l)) continue;
		$l = preg_replace('/\s+/', '', $l);
		if (strlen($l) > 1024) $l = substr($l, 0, 1024);
		$key = strtolower($l);
		if (isset($seen[$key])) continue;
		$seen[$key] = true;
		$out[] = $l;
		if (count($out) >= 50) break;
	}
	return $out;
}

function youthScoutSourcesToInt($v, $min = 0, $max = 99, $default = 0) {
	$n = (int) trim((string) $v);
	if ($n < $min) $n = $default;
	if ($n > $max) $n = $max;
	return $n;
}

function youthScoutSourcesText($newKey, $oldKey, $fallback) {
	$txt = (string) getMessage($newKey);
	if ($txt === '' || strpos($txt, '???') === 0) {
		$txt = (string) getMessage($oldKey);
	}
	if ($txt === '' || strpos($txt, '???') === 0) {
		$txt = (string) $fallback;
	}
	return $txt;
}

$msg = '';
$err = '';
$selectedCountry = '';
$formCountryUrls = array();
$formClubUrls = array();
$formPlayerUrls = array();
$formMinAge = 14;
$formMaxAge = 18;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$action = (string) ($_POST['action'] ?? '');
	if ($action === 'save') {
		$country = youthScoutSourcesNormalizeCountry($_POST['country'] ?? '');
		$selectedCountry = $country;
		$countryUrls = youthScoutSourcesParseUrls($_POST['country_urls'] ?? '');
		$clubUrls = youthScoutSourcesParseUrls($_POST['club_urls'] ?? '');
		$playerUrls = youthScoutSourcesParseUrls($_POST['player_urls'] ?? '');
		$blockedClubSources = 0;
		if (class_exists('YouthScoutingMissionService')) {
			$clubUrls = YouthScoutingMissionService::filterProtectedClubSourceUrls($db, $clubUrls, $blockedClubSources);
		}
		$minAge = youthScoutSourcesToInt($_POST['min_age'] ?? 14, 0, 30, 14);
		$maxAge = youthScoutSourcesToInt($_POST['max_age'] ?? 18, 0, 30, 18);
		$formCountryUrls = $countryUrls;
		$formClubUrls = $clubUrls;
		$formPlayerUrls = $playerUrls;
		$formMinAge = $minAge;
		$formMaxAge = $maxAge;
		if ($minAge > 0 && $maxAge > 0 && $maxAge < $minAge) {
			$tmp = $minAge;
			$minAge = $maxAge;
			$maxAge = $tmp;
		}
		if ($country === '') {
			$err = getMessage('youth_scout_sources_err_country_required');
		} else {
			// Replace full country set (simple + predictable)
			$db->queryDelete(YouthScoutingMissionService::TABLE_SOURCES, "country = '%s'", array($country));
			$now = time();
			foreach ($countryUrls as $u) {
				$db->queryInsert(array(
					'country' => $country,
					'source_type' => 'country',
					'source_url' => $u,
					'min_age' => (string) $minAge,
					'max_age' => (string) $maxAge,
					'active' => '1',
					'created_at' => (string) $now
				), YouthScoutingMissionService::TABLE_SOURCES);
			}
			foreach ($clubUrls as $u) {
				$db->queryInsert(array(
					'country' => $country,
					'source_type' => 'club',
					'source_url' => $u,
					'min_age' => (string) $minAge,
					'max_age' => (string) $maxAge,
					'active' => '1',
					'created_at' => (string) $now
				), YouthScoutingMissionService::TABLE_SOURCES);
			}
			foreach ($playerUrls as $u) {
				$db->queryInsert(array(
					'country' => $country,
					'source_type' => 'player',
					'source_url' => $u,
					'min_age' => '0',
					'max_age' => '0',
					'active' => '1',
					'created_at' => (string) $now
				), YouthScoutingMissionService::TABLE_SOURCES);
			}
			$total = count($countryUrls) + count($clubUrls) + count($playerUrls);
			$msg = sprintf(
				youthScoutSourcesText(
					'youth_scout_sources_msg_saved_fmt',
					'youth-scout-sources_msg_saved_fmt',
					'Quellen fuer "%s" gespeichert (%d Links).'
				),
				escapeOutput($country),
				$total
			);
			if ($blockedClubSources > 0) {
				$msg .= ' ' . sprintf(getMessage('youth_scout_sources_msg_protected_clubs_skipped'), $blockedClubSources);
			}
		}
	} elseif ($action === 'toggle') {
		$id = (int) ($_POST['id'] ?? 0);
		$val = (int) ($_POST['active'] ?? 0);
		if ($id > 0) {
			$db->queryUpdate(
				array('active' => (string) ($val ? 1 : 0)),
				YouthScoutingMissionService::TABLE_SOURCES,
				'id = %d',
				array($id)
			);
			$msg = getMessage('youth_scout_sources_msg_updated');
		}
	} elseif ($action === 'delete') {
		$id = (int) ($_POST['id'] ?? 0);
		if ($id > 0) {
			$db->queryDelete(YouthScoutingMissionService::TABLE_SOURCES, 'id = %d', array($id));
			$msg = youthScoutSourcesText('youth_scout_sources_msg_deleted', 'youth-scout-sources_msg_deleted', 'Quelle gelöscht.');
		}
	}
}

echo '<h1>' . escapeOutput($mainTitle) . '</h1>';
echo '<style>
	.yss-form-wrap{max-width:1100px;}
	.yss-form-wrap label{display:block;}
	.yss-form-wrap select{width:420px;max-width:100%;height:34px;}
	.yss-form-wrap textarea{width:100%;max-width:100%;min-height:120px;resize:vertical;}
	.yss-form-wrap .age-input{width:100px;height:34px;}
</style>';

if (strlen($err)) {
	echo createErrorMessage($err, '');
} elseif (strlen($msg)) {
	echo createSuccessMessage($msg, '');
}

// Load current sources grouped by country
$res = $db->querySelect('*', YouthScoutingMissionService::TABLE_SOURCES, "1=1 ORDER BY country ASC, active DESC, id DESC", array(), 2000);
$byCountry = array();
while ($r = $res->fetch_array()) {
	$c = (string) ($r['country'] ?? '');
	if (!isset($byCountry[$c])) $byCountry[$c] = array();
	$byCountry[$c][] = $r;
}
$res->free();

// Edit mode: load existing links of selected country into the form for quick extending/updating.
$editCountry = youthScoutSourcesNormalizeCountry($_REQUEST['edit_country'] ?? $selectedCountry);
if ($editCountry !== '' && isset($byCountry[$editCountry])) {
	$selectedCountry = $editCountry;
	$formCountryUrls = array();
	$formClubUrls = array();
	$formPlayerUrls = array();
	$ageDetected = false;
	foreach ($byCountry[$editCountry] as $row) {
		$type = strtolower(trim((string) ($row['source_type'] ?? 'country')));
		$url = trim((string) ($row['source_url'] ?? ''));
		if ($url !== '') {
			if ($type === 'club') {
				$formClubUrls[] = $url;
			} elseif ($type === 'player') {
				$formPlayerUrls[] = $url;
			} else {
				$formCountryUrls[] = $url;
			}
		}
		if (!$ageDetected && ($type === 'country' || $type === 'club')) {
			$minA = (int) ($row['min_age'] ?? 0);
			$maxA = (int) ($row['max_age'] ?? 0);
			if ($minA > 0 || $maxA > 0) {
				$formMinAge = ($minA > 0) ? $minA : $formMinAge;
				$formMaxAge = ($maxA > 0) ? $maxA : $formMaxAge;
				$ageDetected = true;
			}
		}
	}
}

if (!count($formCountryUrls) && !count($formClubUrls) && !count($formPlayerUrls)) {
	$formMinAge = 14;
	$formMaxAge = 18;
}

if ($selectedCountry === '' && count($scoutingCountries)) {
	$keys = array_keys($scoutingCountries);
	$selectedCountry = (string) $keys[0];
}

function youthScoutSourcesTypeLabel($type) {
	$t = strtolower(trim((string) $type));
	if ($t === 'club') return 'Vereinssuche';
	if ($t === 'player') return 'Spielersuche';
	return 'Laendersuche';
}

echo '<fieldset style="margin:10px 0;">';
echo '<legend>' . escapeOutput(youthScoutSourcesText('youth_scout_sources_legend_add', 'youth-scout-sources_legend_add', 'Quellen pro Land pflegen')) . '</legend>';
echo '<form method="post" class="yss-form-wrap" action="' . htmlspecialchars($_SERVER['PHP_SELF'] . '?site=' . rawurlencode($site), ENT_QUOTES, 'UTF-8') . '">';
echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '">';
echo '<input type="hidden" name="action" value="save">';
echo '<p><label><strong>' . escapeOutput(youthScoutSourcesText('youth_scout_sources_country', 'youth-scout-sources_country', 'Scouting-Land')) . '</strong><br>';
echo '<select name="country">';
foreach ($scoutingCountries as $countryOpt) {
	$sel = ($selectedCountry !== '' && $selectedCountry === $countryOpt) ? ' selected' : '';
	echo '<option value="' . escapeOutput($countryOpt) . '"' . $sel . '>' . escapeOutput($countryOpt) . '</option>';
}
echo '</select></label></p>';
echo '<p><label><strong>' . escapeOutput(youthScoutSourcesText('youth_scout_sources_urls_country', 'youth-scout-sources_urls_country', 'Laender-/Such-Links')) . '</strong><br>';
echo '<textarea name="country_urls" rows="5" placeholder="https://www.transfermarkt.de/schnellsuche/ergebnis/schnellsuche?query=...">' . escapeOutput(implode("\n", $formCountryUrls)) . '</textarea>';
echo '</label></p>';
echo '<p><label><strong>' . escapeOutput(youthScoutSourcesText('youth_scout_sources_urls_club', 'youth-scout-sources_urls_club', 'Vereinslinks')) . '</strong><br>';
echo '<textarea name="club_urls" rows="5" placeholder="https://www.transfermarkt.de/fc-.../startseite/verein/...">' . escapeOutput(implode("\n", $formClubUrls)) . '</textarea>';
echo '</label></p>';
echo '<p><label><strong>' . escapeOutput(youthScoutSourcesText('youth_scout_sources_urls_player', 'youth-scout-sources_urls_player', 'Spielerprofil-Links')) . '</strong><br>';
echo '<textarea name="player_urls" rows="5" placeholder="https://www.transfermarkt.de/.../profil/spieler/...">' . escapeOutput(implode("\n", $formPlayerUrls)) . '</textarea>';
echo '</label></p>';
echo '<p><label><strong>' . escapeOutput(youthScoutSourcesText('youth_scout_sources_age_range', 'youth-scout-sources_age_range', 'Altersfilter')) . '</strong><br>';
echo '<input type="number" class="age-input" name="min_age" min="0" max="30" value="' . (int) $formMinAge . '"> - ';
echo '<input type="number" class="age-input" name="max_age" min="0" max="30" value="' . (int) $formMaxAge . '">';
echo '</label>';
echo '<br><small>' . escapeOutput(youthScoutSourcesText('youth_scout_sources_hint', 'youth-scout-sources_hint', 'Mehrere Links pro Land moeglich.')) . '</small></p>';
echo '<p><button type="submit" class="btn btn-primary btn-large" style="font-weight:700;padding:9px 16px;box-shadow:0 2px 8px rgba(0,0,0,.18);">' . escapeOutput(youthScoutSourcesText('youth_scout_sources_btn_save', 'youth-scout-sources_btn_save', 'Speichern')) . '</button></p>';
echo '</form>';
echo '</fieldset>';

echo '<fieldset style="margin:10px 0;">';
echo '<legend>' . escapeOutput(youthScoutSourcesText('youth_scout_sources_legend_list', 'youth-scout-sources_legend_list', 'Aktive Quellen')) . '</legend>';
if (!count($byCountry)) {
	echo '<p>' . escapeOutput(youthScoutSourcesText('youth_scout_sources_empty', 'youth-scout-sources_empty', 'Noch keine Quellen hinterlegt.')) . '</p>';
} else {
	foreach ($byCountry as $c => $rows) {
		echo '<h3 style="margin:10px 0 6px 0;">' . escapeOutput($c) . '</h3>';
		echo '<table class="table table-striped" style="max-width:1100px;">';
		echo '<thead><tr>';
		echo '<th>' . escapeOutput(youthScoutSourcesText('youth_scout_sources_col_active', 'youth-scout-sources_col_active', 'Aktiv')) . '</th>';
		echo '<th>' . escapeOutput(youthScoutSourcesText('youth_scout_sources_col_type', 'youth-scout-sources_col_type', 'Typ')) . '</th>';
		echo '<th>' . escapeOutput(youthScoutSourcesText('youth_scout_sources_col_age', 'youth-scout-sources_col_age', 'Alter')) . '</th>';
		echo '<th>' . escapeOutput(youthScoutSourcesText('youth_scout_sources_col_url', 'youth-scout-sources_col_url', 'URL')) . '</th>';
		echo '<th>' . escapeOutput(youthScoutSourcesText('youth_scout_sources_col_actions', 'youth-scout-sources_col_actions', 'Aktionen')) . '</th>';
		echo '</tr></thead><tbody>';
		foreach ($rows as $r) {
			$id = (int) ($r['id'] ?? 0);
			$active = (int) ($r['active'] ?? 0) === 1;
			$url = (string) ($r['source_url'] ?? '');
			$type = strtolower(trim((string) ($r['source_type'] ?? 'country')));
			$minAge = (int) ($r['min_age'] ?? 0);
			$maxAge = (int) ($r['max_age'] ?? 0);
			echo '<tr>';
			echo '<td style="width:120px;">';
			echo '<form method="post" action="' . htmlspecialchars($_SERVER['PHP_SELF'] . '?site=' . rawurlencode($site), ENT_QUOTES, 'UTF-8') . '" style="margin:0;">';
			echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '">';
			echo '<input type="hidden" name="action" value="toggle">';
			echo '<input type="hidden" name="id" value="' . $id . '">';
			echo '<input type="hidden" name="active" value="' . ($active ? '0' : '1') . '">';
			echo '<button type="submit" class="btn btn-small ' . ($active ? 'btn-success' : 'btn-warning') . '">' . ($active ? escapeOutput(youthScoutSourcesText('youth_scout_sources_on', 'youth-scout-sources_on', 'AN')) : escapeOutput(youthScoutSourcesText('youth_scout_sources_off', 'youth-scout-sources_off', 'AUS'))) . '</button>';
			echo '</form>';
			echo '</td>';
			echo '<td style="width:140px;">' . escapeOutput(youthScoutSourcesTypeLabel($type)) . '</td>';
			echo '<td style="width:100px;">' . (($minAge > 0 || $maxAge > 0) ? (escapeOutput((string) $minAge) . '-' . escapeOutput((string) $maxAge)) : '-') . '</td>';
			echo '<td style="word-break:break-all;">' . escapeOutput($url) . '</td>';
			echo '<td style="width:230px;">';
			echo '<a class="btn btn-small" style="margin-right:6px;" href="' . htmlspecialchars($_SERVER['PHP_SELF'] . '?site=' . rawurlencode($site) . '&edit_country=' . rawurlencode((string) ($r['country'] ?? '')), ENT_QUOTES, 'UTF-8') . '">Bearbeiten</a>';
			echo '<form method="post" action="' . htmlspecialchars($_SERVER['PHP_SELF'] . '?site=' . rawurlencode($site), ENT_QUOTES, 'UTF-8') . '" style="margin:0;">';
			echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '">';
			echo '<input type="hidden" name="action" value="delete">';
			echo '<input type="hidden" name="id" value="' . $id . '">';
			echo '<button type="submit" class="btn btn-small btn-danger" onclick="return confirm(\'' . escapeOutput(youthScoutSourcesText('youth_scout_sources_confirm_delete', 'youth-scout-sources_confirm_delete', 'Quelle wirklich loeschen?')) . '\');">' . escapeOutput(youthScoutSourcesText('delete', 'btn_delete', 'Loeschen')) . '</button>';
			echo '</form>';
			echo '</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
	}
}
echo '</fieldset>';

