<?php

echo '<h1>' . escapeOutput(getMessage('nationalteams_import_navlabel')) . '</h1>';

if (!$admin['r_admin'] && !$admin['r_demo'] && !$admin['r_spiele']) {
	echo createErrorMessage(getMessage('alert_error_title'), getMessage('error_access_denied'), true);
	return;
}

FederationDataService::bootstrap($db);
$hasTeamType = false;
$ttRes = @$db->connection->query("SHOW COLUMNS FROM `verein` LIKE 'team_type'");
if ($ttRes && $ttRes->num_rows > 0) { $hasTeamType = true; }
if ($ttRes) { $ttRes->free(); }

function nt_import_normalize_code($code) {
	$code = strtoupper(trim((string) $code));
	$code = preg_replace('/[^A-Z]/', '', $code);
	return substr($code, 0, 8);
}

function nt_import_parse_list($raw) {
	$raw = (string) $raw;
	$raw = str_replace("\r\n", "\n", $raw);
	$lines = preg_split('/\n/', $raw);

	$out = array();
	$currName = '';
	$currCode = '';
	$currFed = '';

	$flush = function() use (&$out, &$currName, &$currCode, &$currFed) {
		$name = trim((string) $currName);
		$code = nt_import_normalize_code($currCode);
		$fed = strtoupper(trim((string) $currFed));
		$currName = ''; $currCode = ''; $currFed = '';
		if (!strlen($name) || !strlen($code) || !strlen($fed)) return;
		$out[] = array('name' => $name, 'code' => $code, 'federation_code' => $fed);
	};

	foreach ($lines as $line) {
		$l = trim((string) $line);
		// ignore empty lines; do not flush early (input often has blank lines between fields)
		if (!strlen($l)) {
			continue;
		}
		if (stripos($l, 'Kürzel:') === 0 || stripos($l, 'Kuerzel:') === 0 || stripos($l, 'Kuerzel') === 0 || stripos($l, 'Kürzel') === 0) {
			$currCode = trim(substr($l, strpos($l, ':') + 1));
			continue;
		}
		if (stripos($l, 'Verband:') === 0 || stripos($l, 'Verband') === 0) {
			$currFed = trim(substr($l, strpos($l, ':') + 1));
			continue;
		}
		// assume it's a country/team name line.
		// If we already have a complete previous entry, start a new one.
		if (strlen(trim((string) $currName)) && strlen(nt_import_normalize_code($currCode)) && strlen(trim((string) $currFed))) {
			$flush();
		}
		$currName = $l;
	}
	$flush();
	return $out;
}

function nt_import_fetch_json($url) {
	if (!function_exists('curl_init')) {
		return null;
	}
	$ch = curl_init((string) $url);
	curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
	curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
	curl_setopt($ch, CURLOPT_TIMEOUT, 15);
	curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
	curl_setopt($ch, CURLOPT_USERAGENT, 'OWS-Nationalteam-Importer/1.0');
	curl_setopt($ch, CURLOPT_HTTPHEADER, array('Accept: application/json'));
	curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
	$body = curl_exec($ch);
	$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
	curl_close($ch);
	if ($body === false || $code >= 400 || !strlen((string) $body)) {
		// Retry once with relaxed SSL (some hosts lack CA bundle).
		$ch = curl_init((string) $url);
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
		curl_setopt($ch, CURLOPT_TIMEOUT, 15);
		curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
		curl_setopt($ch, CURLOPT_USERAGENT, 'OWS-Nationalteam-Importer/1.0');
		curl_setopt($ch, CURLOPT_HTTPHEADER, array('Accept: application/json'));
		curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
		curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
		$body2 = curl_exec($ch);
		$code2 = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
		curl_close($ch);
		if ($body2 === false || $code2 >= 400 || !strlen((string) $body2)) {
			return null;
		}
		$parsed2 = json_decode((string) $body2, true);
		return is_array($parsed2) ? $parsed2 : null;
	}
	$parsed = json_decode((string) $body, true);
	return is_array($parsed) ? $parsed : null;
}

function nt_import_upload_club_dir() {
	$base = defined('BASE_FOLDER') ? (string) BASE_FOLDER : (string) realpath(__DIR__ . '/../..');
	if (!strlen($base)) {
		$base = (string) realpath(__DIR__ . '/../..');
	}
	return rtrim($base, '/\\') . '/uploads/club';
}

function nt_import_is_flag_like_url($url, $countryName = '') {
	$u = (string) $url;
	$uLower = strtolower($u);
	if (strpos($uLower, 'flag_of_') !== false || strpos($uLower, 'flag-of-') !== false) return true;
	if (strpos($uLower, '/flag_') !== false || strpos($uLower, '/flag-') !== false) return true;
	if (strpos($uLower, 'flag') !== false && strpos($uLower, 'wikipedia') !== false) return true;
	if ($countryName !== '') {
		$cn = strtolower((string) $countryName);
		if (strpos($uLower, 'flag') !== false && strpos($uLower, str_replace(' ', '_', $cn)) !== false) return true;
	}
	return false;
}

function nt_import_get_wikipedia_crest_urls($countryName) {
	$name = trim((string) $countryName);
	if ($name === '') return array();

	// Prefer federation/association crests over national team pages (often show flags or photos).
	$candidates = array(
		$name . ' Football Association',
		$name . ' Football Federation',
		'Football Association of ' . $name,
		'Football Federation of ' . $name,
		$name . ' Fußball-Bund',
		$name . ' Fußballverband',
		$name . ' national football team',
		$name . ' Fußballnationalmannschaft',
		$name . ' national team',
	);

	$urls = array();
	foreach ($candidates as $title) {
		$title = trim((string) $title);
		if ($title === '') continue;
		$api = 'https://en.wikipedia.org/api/rest_v1/page/summary/' . rawurlencode($title);
		$j = nt_import_fetch_json($api);
		if (!is_array($j)) continue;
		if (!empty($j['thumbnail']['source'])) {
			$u = (string) $j['thumbnail']['source'];
			if (!nt_import_is_flag_like_url($u, $name)) {
				$urls[] = $u;
			}
		}
		if (!empty($j['originalimage']['source'])) {
			$u = (string) $j['originalimage']['source'];
			if (!nt_import_is_flag_like_url($u, $name)) {
				$urls[] = $u;
			}
		}
		if (count($urls)) {
			break;
		}
	}
	$clean = array();
	foreach ($urls as $u) {
		$u = trim((string) $u);
		if ($u === '' || !preg_match('#^https?://#i', $u)) continue;
		if (!in_array($u, $clean, true)) $clean[] = $u;
	}
	return $clean;
}

function nt_import_download_image($url, $dir, $baseName) {
	$url = trim((string) $url);
	if ($url === '' || !is_dir($dir) || !is_writable($dir) || !function_exists('curl_init')) {
		return '';
	}
	$ch = curl_init($url);
	curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
	curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
	curl_setopt($ch, CURLOPT_TIMEOUT, 25);
	curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
	curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
	curl_setopt($ch, CURLOPT_USERAGENT, 'OWS-Nationalteam-Importer/1.0');
	$data = curl_exec($ch);
	$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
	curl_close($ch);
	if ($data === false || $code >= 400 || strlen((string) $data) < 40) {
		// Retry once with relaxed SSL
		$ch = curl_init($url);
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
		curl_setopt($ch, CURLOPT_TIMEOUT, 25);
		curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
		curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
		curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
		curl_setopt($ch, CURLOPT_USERAGENT, 'OWS-Nationalteam-Importer/1.0');
		$data2 = curl_exec($ch);
		$code2 = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
		curl_close($ch);
		$data = $data2;
		$code = $code2;
		if ($data === false || $code >= 400 || strlen((string) $data) < 40) {
			return '';
		}
	}
	$ext = 'png';
	if (strncmp($data, "\xFF\xD8\xFF", 3) === 0) {
		$ext = 'jpg';
	} elseif (strncmp($data, 'GIF8', 4) === 0) {
		$ext = 'gif';
	} elseif (strncmp($data, "\x89PNG", 4) === 0) {
		$ext = 'png';
	}
	$file = preg_replace('/[^a-zA-Z0-9_\-]/', '_', (string) $baseName) . '.' . $ext;
	if (@file_put_contents($dir . '/' . $file, $data) === false) {
		return '';
	}
	return $file;
}

function nt_import_get_flag_urls($countryCode3, $countryName) {
	$code3 = strtoupper(trim((string) $countryCode3));
	$name = trim((string) $countryName);
	$urls = array();
	$cca2 = '';

	// Prefer alpha-code endpoint when possible.
	if (strlen($code3) >= 2) {
		$data = nt_import_fetch_json('https://restcountries.com/v3.1/alpha/' . rawurlencode($code3) . '?fields=flags,cca2,cca3,name');
		if (is_array($data) && isset($data[0]) && is_array($data[0])) {
			$row = $data[0];
			if (!empty($row['flags']['png'])) $urls[] = (string) $row['flags']['png'];
			if (!empty($row['flags']['svg'])) $urls[] = (string) $row['flags']['svg'];
			if (!empty($row['cca2'])) $cca2 = strtolower(trim((string) $row['cca2']));
		}
	}

	// Fallback by country name.
	if ($name !== '') {
		$data = nt_import_fetch_json('https://restcountries.com/v3.1/name/' . rawurlencode($name) . '?fields=flags,cca2,cca3,name');
		if (is_array($data) && isset($data[0]) && is_array($data[0])) {
			$row = $data[0];
			if (!empty($row['flags']['png'])) $urls[] = (string) $row['flags']['png'];
			if (!empty($row['flags']['svg'])) $urls[] = (string) $row['flags']['svg'];
			if ($cca2 === '' && !empty($row['cca2'])) $cca2 = strtolower(trim((string) $row['cca2']));
		}
	}

	// Second source fallback: FlagCDN (often available even if direct flag URL fails).
	if ($cca2 !== '' && preg_match('/^[a-z]{2}$/', $cca2)) {
		$urls[] = 'https://flagcdn.com/w320/' . $cca2 . '.png';
		$urls[] = 'https://flagcdn.com/h240/' . $cca2 . '.png';
	}

	// Deduplicate and keep valid URLs only.
	$clean = array();
	foreach ($urls as $u) {
		$u = trim((string) $u);
		if ($u === '' || !preg_match('#^https?://#i', $u)) {
			continue;
		}
		if (!in_array($u, $clean, true)) {
			$clean[] = $u;
		}
	}
	return $clean;
}

$raw = isset($_POST['raw_list']) ? (string) $_POST['raw_list'] : '';
$do = isset($_POST['do_import']) ? (int) $_POST['do_import'] : 0;

if (!$do) {
	echo '<p class="muted">Liste im Format: <em>Name</em>, <em>Kürzel: XXX</em>, <em>Verband: UEFA</em> (Blöcke durch Leerzeilen getrennt). Doppelte Kürzel werden automatisch übersprungen.</p>';
	echo '<form method="post" class="form-horizontal">';
	echo '<div class="control-group"><label class="control-label">Liste</label><div class="controls">';
	echo '<textarea name="raw_list" rows="18" style="width: 100%;" placeholder="Deutschland&#10;&#10;Kürzel: GER&#10;&#10;Verband: UEFA&#10;&#10;..."></textarea>';
	echo '</div></div>';
	echo '<div class="form-actions"><button type="submit" class="btn btn-primary" name="do_import" value="1">Import starten</button></div>';
	echo '</form>';
	return;
}

try {
	if ($admin['r_demo']) {
		throw new Exception(getMessage('validationerror_no_changes_as_demo'));
	}

	$items = nt_import_parse_list($raw);
	if (!count($items)) {
		echo createErrorMessage(getMessage('alert_error_title'), 'Keine gültigen Einträge erkannt.', true);
		return;
	}

	// dedupe by code (keep first)
	$deduped = array();
	$dupes = array();
	foreach ($items as $it) {
		$code = (string) $it['code'];
		if (isset($deduped[$code])) {
			$dupes[] = $it;
			continue;
		}
		$deduped[$code] = $it;
	}
	$items = array_values($deduped);

	$createdTeams = 0;
	$updatedTeams = 0;
	$createdCountries = 0;
	$updatedCountries = 0;
	$skippedMissingFed = array();
	$errors = array();
	$logosDownloaded = 0;
	$logosFailed = 0;

	foreach ($items as $it) {
	$name = trim((string) $it['name']);
	$code = nt_import_normalize_code($it['code']);
	$fedCode = strtoupper(trim((string) $it['federation_code']));
	if (!strlen($name) || !strlen($code) || !strlen($fedCode)) continue;

	// require federation exists
	$fRes = $db->querySelect('id,name,code', 'federation', "code = '%s'", $fedCode, 1);
	$f = $fRes->fetch_array();
	$fRes->free();
	$federationId = (int) ($f['id'] ?? 0);
	if ($federationId < 1) {
		$skippedMissingFed[] = $it;
		continue;
	}

	$logoFile = '';
	$uploadDir = nt_import_upload_club_dir();
	// Ranking and Nationalteam UI use flags as the primary identity. Fall back to
	// the association crest only when no country flag can be resolved.
	try {
		$logoUrls = array_merge(
			nt_import_get_flag_urls($code, $name),
			nt_import_get_wikipedia_crest_urls($name)
		);
		if (count($logoUrls)) {
			foreach ($logoUrls as $idx => $u) {
				$logoFile = nt_import_download_image($u, $uploadDir, 'nt_' . strtolower($code));
				if ($logoFile !== '') {
					break;
				}
			}
		}
	} catch (Exception $e) {
		$logoFile = '';
	}
	if ($logoFile !== '') {
		$logosDownloaded++;
	} else {
		$logosFailed++;
	}

	// upsert federation_country (key: country_code)
	$cRes = $db->querySelect('id', 'federation_country', "country_code = '%s'", $code, 1);
	$c = $cRes->fetch_array();
	$cRes->free();
	if ($c && (int) ($c['id'] ?? 0) > 0) {
		$db->queryUpdate(array(
			'name' => $name,
			'country_code' => $code,
			'continental_federation_id' => (string) $federationId
		), 'federation_country', 'id = %d', (int) $c['id']);
		$updatedCountries++;
	} else {
		$db->queryInsert(array(
			'name' => $name,
			'country_code' => $code,
			'continental_federation_id' => (string) $federationId,
			'national_federation_id' => null
		), 'federation_country');
		$createdCountries++;
	}

	// upsert team in verein (nationalteam=1, kurz=code)
	$tRes = $db->querySelect('id', 'verein', "nationalteam = '1' AND kurz = '%s'", $code, 1);
	$t = $tRes->fetch_array();
	$tRes->free();
	if ($t && (int) ($t['id'] ?? 0) > 0) {
		$upd = array(
			'name' => $name,
			'kurz' => $code,
			'nationalteam' => '1',
			'status' => '1'
		);
		if ($logoFile !== '') { $upd['bild'] = $logoFile; }
		if ($hasTeamType) { $upd['team_type'] = 'first'; }
		$db->queryUpdate($upd, 'verein', 'id = %d', (int) $t['id']);
		$updatedTeams++;
	} else {
		// avoid collision: if a non-national team uses this kurz, keep it and still insert national team
		$insert = array(
			'name' => $name,
			'kurz' => $code,
			'nationalteam' => '1',
			'status' => '1',
			'liga_id' => null,
			'user_id' => null,
			'interimmanager' => '0',
			'finanz_budget' => '0',
			'strength' => '0'
		);
		if ($logoFile !== '') { $insert['bild'] = $logoFile; }
		if ($hasTeamType) { $insert['team_type'] = 'first'; }
		$db->queryInsert($insert, 'verein');
		$createdTeams++;
	}

	// Ensure U19 national team exists for this country.
	$u19Name = $name . ' U19';
	$u19Where = $hasTeamType ? "nationalteam = '1' AND team_type = 'u19' AND kurz = '%s'" : "nationalteam = '1' AND name = '%s'";
	$u19Arg = $hasTeamType ? $code : $u19Name;
	$u19Res = $db->querySelect('id', 'verein', $u19Where, $u19Arg, 1);
	$u19 = $u19Res->fetch_array();
	$u19Res->free();
	if ($u19 && (int) ($u19['id'] ?? 0) > 0) {
		$u19upd = array(
			'name' => $u19Name,
			'kurz' => $code,
			'nationalteam' => '1',
			'status' => '1'
		);
		if ($logoFile !== '') { $u19upd['bild'] = $logoFile; }
		if ($hasTeamType) { $u19upd['team_type'] = 'u19'; }
		$db->queryUpdate($u19upd, 'verein', 'id = %d', (int) $u19['id']);
	} else {
		$u19insert = array(
			'name' => $u19Name,
			'kurz' => $code,
			'nationalteam' => '1',
			'status' => '1',
			'liga_id' => null,
			'user_id' => null,
			'interimmanager' => '0',
			'finanz_budget' => '0',
			'strength' => '0'
		);
		if ($logoFile !== '') { $u19insert['bild'] = $logoFile; }
		if ($hasTeamType) { $u19insert['team_type'] = 'u19'; }
		$db->queryInsert($u19insert, 'verein');
	}

	// Optional: mirror flag logo to national federation row for this country code.
	if ($logoFile !== '') {
		$nfRes = $db->querySelect('id', 'federation', "federation_type = 'national' AND country_code = '%s'", $code, 1);
		$nf = $nfRes ? $nfRes->fetch_array() : null;
		if ($nfRes) { $nfRes->free(); }
		if ($nf && (int) ($nf['id'] ?? 0) > 0) {
			$db->queryUpdate(array('logo' => $logoFile), 'federation', 'id = %d', (int) $nf['id']);
		}
	}
	}

echo '<div class="alert alert-success"><strong>Import abgeschlossen.</strong></div>';
echo '<ul>';
echo '<li>Teams: neu ' . (int) $createdTeams . ', aktualisiert ' . (int) $updatedTeams . '</li>';
echo '<li>Länder-Zuordnung: neu ' . (int) $createdCountries . ', aktualisiert ' . (int) $updatedCountries . '</li>';
echo '<li>Duplikate (übersprungen): ' . (int) count($dupes) . '</li>';
echo '<li>Übersprungen (Verband fehlt): ' . (int) count($skippedMissingFed) . '</li>';
echo '<li>Logos: geladen ' . (int) $logosDownloaded . ', fehlgeschlagen ' . (int) $logosFailed . '</li>';
echo '<li>Upload-Pfad: ' . escapeOutput(nt_import_upload_club_dir()) . ' (writable=' . (is_writable(nt_import_upload_club_dir()) ? 'yes' : 'no') . ')</li>';
echo '</ul>';

if (count($skippedMissingFed)) {
	echo '<div class="alert alert-warning"><strong>Einträge übersprungen, weil der Verbandscode nicht existiert:</strong><br>';
	foreach ($skippedMissingFed as $it) {
		echo escapeOutput($it['code'] . ' - ' . $it['name'] . ' (' . $it['federation_code'] . ')') . '<br>';
	}
	echo '</div>';
}

if (count($dupes)) {
	echo '<div class="alert alert-info"><strong>Duplikate erkannt (Kürzel mehrfach in Liste):</strong><br>';
	foreach ($dupes as $it) {
		echo escapeOutput($it['code'] . ' - ' . $it['name'] . ' (' . $it['federation_code'] . ')') . '<br>';
	}
	echo '</div>';
}

echo '<p>&raquo; <a href="?site=' . escapeOutput($site) . '">Zurück</a></p>';

?>
<?php
} catch (Exception $e) {
	echo createErrorMessage(getMessage('alert_error_title'), 'Nationalteams-Import fehlgeschlagen: ' . escapeOutput($e->getMessage()), true);
	echo '<p>&raquo; <a href="?site=' . escapeOutput($site) . '">Zurück</a></p>';
}
?>
