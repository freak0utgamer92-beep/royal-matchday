<?php
/**
 * Konfiguration country_weather_config (Länder / Jahreszeiten).
 */
if (!class_exists('MatchWeatherService')) {
	echo '<p class="alert alert-warning">MatchWeatherService nicht geladen.</p>';
	return;
}

MatchWeatherService::ensureSchema($db);

$weatherPhaseLabel = function ($phase) {
	$key = 'weather_phase_' . $phase;
	return hasMessage($key) ? getMessage($key) : $phase;
};

$seasonPhaseOrder = array(
	'summer' => MatchWeatherService::PHASE_SUMMER,
	'autumn' => MatchWeatherService::PHASE_AUTUMN,
	'winter' => MatchWeatherService::PHASE_WINTER,
	'spring' => MatchWeatherService::PHASE_SPRING,
);

$weatherPageFlash = '';

if (isset($_POST['save_season_bands'])) {
	if (!empty($admin['r_demo'])) {
		$weatherPageFlash = '<p class="alert alert-danger">Im Demo-Modus keine Änderungen möglich.</p>';
	} else {
		$inputs = array();
		foreach ($seasonPhaseOrder as $postKey => $phaseConst) {
			$inputs[$phaseConst] = isset($_POST['season_band_' . $postKey]) ? (string) $_POST['season_band_' . $postKey] : '';
		}
		$merged = MatchWeatherService::mergeSeasonBandsFromInputs($inputs);
		$json = json_encode($merged, JSON_UNESCAPED_UNICODE);
		try {
			global $conf;
			ConfigFileWriter::getInstance($conf)->saveSettings(array('sim_weather_season_json' => $json));
			$conf['sim_weather_season_json'] = $json;
			$weatherPageFlash = '<p class="alert alert-success">Spieltag-Zuordnung gespeichert (wirksam ab nächster Nutzung; siehe <code>sim_weather_season_json</code> in der Konfiguration).</p>';
		} catch (Exception $e) {
			$weatherPageFlash = '<p class="alert alert-danger">' . escapeOutput($e->getMessage()) . '</p>';
		}
	}
}

if (isset($_POST['reset_season_builtin'])) {
	if (!empty($admin['r_demo'])) {
		$weatherPageFlash = '<p class="alert alert-danger">Im Demo-Modus keine Änderungen möglich.</p>';
	} else {
		try {
			global $conf;
			ConfigFileWriter::getInstance($conf)->saveSettings(array('sim_weather_season_json' => ''));
			$conf['sim_weather_season_json'] = '';
			$weatherPageFlash = '<p class="alert alert-success">Zurück auf den eingebauten Standard (JSON geleert).</p>';
		} catch (Exception $e) {
			$weatherPageFlash = '<p class="alert alert-danger">' . escapeOutput($e->getMessage()) . '</p>';
		}
	}
}

if (isset($_POST['save_row']) && isset($_POST['row_id'])) {
	$rid = (int) $_POST['row_id'];
	if ($rid > 0) {
		$upd = array(
			'pct_clear' => (string) max(0, min(100, (int) $_POST['pct_clear'])),
			'pct_cloudy' => (string) max(0, min(100, (int) $_POST['pct_cloudy'])),
			'pct_rain' => (string) max(0, min(100, (int) $_POST['pct_rain'])),
			'pct_snow' => (string) max(0, min(100, (int) $_POST['pct_snow'])),
			'temp_min' => (string) (int) $_POST['temp_min'],
			'temp_max' => (string) (int) $_POST['temp_max'],
			'wind_min' => (string) max(0, (int) $_POST['wind_min']),
			'wind_max' => (string) max(0, (int) $_POST['wind_max']),
			'enabled' => isset($_POST['enabled']) ? '1' : '0',
		);
		try {
			$db->queryUpdate($upd, 'country_weather_config', 'id = %d', $rid);
			$weatherPageFlash = '<p class="alert alert-success">Gespeichert.</p>';
		} catch (Exception $e) {
			$weatherPageFlash = '<p class="alert alert-danger">' . escapeOutput($e->getMessage()) . '</p>';
		}
	}
}

if (isset($_POST['add_country']) && strlen(trim($_POST['new_country']))) {
	$ck = trim($_POST['new_country']);
	$ph = isset($_POST['new_phase']) ? trim($_POST['new_phase']) : 'summer';
	if (!in_array($ph, array('summer', 'autumn', 'winter', 'spring'), true)) {
		$ph = 'summer';
	}
	try {
		$db->queryInsert(array(
			'country_key' => $ck,
			'season_phase' => $ph,
			'pct_clear' => '30',
			'pct_cloudy' => '30',
			'pct_rain' => '30',
			'pct_snow' => '10',
			'temp_min' => '10',
			'temp_max' => '20',
			'wind_min' => '5',
			'wind_max' => '20',
			'enabled' => '1',
		), 'country_weather_config');
		$weatherPageFlash = '<p class="alert alert-success">Land/Saison angelegt.</p>';
	} catch (Exception $e) {
		$weatherPageFlash = '<p class="alert alert-danger">' . escapeOutput($e->getMessage()) . '</p>';
	}
}

if (isset($_POST['seed_defaults'])) {
	try {
		@$db->connection->query('DELETE FROM country_weather_config');
		MatchWeatherService::installDefaultCountryProfiles($db);
		$weatherPageFlash = '<p class="alert alert-success">Standard-Profile neu eingespielt.</p>';
	} catch (Exception $e) {
		$weatherPageFlash = '<p class="alert alert-danger">' . escapeOutput($e->getMessage()) . '</p>';
	}
}

$editId = isset($_GET['edit']) ? (int) $_GET['edit'] : 0;
$editRow = null;
if ($editId > 0) {
	$res = $db->querySelect('*', 'country_weather_config', 'id = %d', $editId, 1);
	$editRow = $res->fetch_array();
	$res->free();
}

$res = $db->querySelect('*', 'country_weather_config', '1=1 ORDER BY country_key ASC, season_phase ASC LIMIT 2000', array());
$rows = array();
while ($r = $res->fetch_array()) {
	$rows[] = $r;
}
$res->free();

$effectiveBands = MatchWeatherService::getEffectiveSeasonBands();
$seasonInputStrings = MatchWeatherService::seasonBandsToInputStrings($effectiveBands);
$customSeasonJson = trim((string) getConfig('sim_weather_season_json'));
$usesBuiltinSeasonOnly = (strlen($customSeasonJson) < 3);
?>
<h1><?php echo escapeOutput(getMessage('weather-config_navlabel')); ?></h1>
<p class="muted">Wahrscheinlichkeiten beziehen sich auf Sonnig (klar) / Bewölkt / Regen / Schnee. Das System normalisiert auf 100&nbsp;%. Zuordnung über <code>liga.land</code> zum Feld <code>country_key</code>.</p>

<?php echo $weatherPageFlash; ?>

<h3>Spieltag → Jahreszeit</h3>
<p class="muted">Die Zuordnung steht standardmäßig im Programmcode; optional überschreiben Sie sie hier dauerhaft (wird in <code>sim_weather_season_json</code> in der globalen Konfiguration gespeichert — dieselbe Option finden Sie unter Systemeinstellungen → Simulation Experte). Pro Jahreszeit ein oder mehrere Bereiche im Format <code>von-bis</code>, mehrere durch Komma trennen (z.&nbsp;B. <code>1-5, 19-22</code> für Sommer). Leeres Feld = eingebauter Standard für diese Phase.</p>
<p><?php echo $usesBuiltinSeasonOnly
	? '<span class="badge bg-secondary">Aktuell: eingebauter Standard</span>'
	: '<span class="badge bg-info text-dark">Aktuell: eigene Zuordnung (JSON)</span>'; ?></p>
<form method="post" class="mb-3">
	<table class="table table-sm table-bordered" style="max-width:44rem">
		<thead><tr><th>Jahreszeit</th><th>Spieltag-Bereiche</th></tr></thead>
		<tbody>
		<?php foreach ($seasonPhaseOrder as $postKey => $phaseConst):
			$fid = 'season_band_' . $postKey;
			$val = isset($seasonInputStrings[$phaseConst]) ? $seasonInputStrings[$phaseConst] : '';
		?>
		<tr>
			<td><?php echo escapeOutput($weatherPhaseLabel($phaseConst)); ?></td>
			<td><input type="text" class="form-control form-control-sm" name="<?php echo escapeOutput($fid); ?>" id="<?php echo escapeOutput($fid); ?>" value="<?php echo escapeOutput($val); ?>" placeholder="z.B. 1-5"></td>
		</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<button type="submit" name="save_season_bands" value="1" class="btn btn-primary btn-sm">Zuordnung speichern</button>
</form>
<form method="post" class="mb-4 d-inline-block me-2" onsubmit="return confirm('Eigene Zuordnung verwerfen und wieder den eingebauten Standard nutzen?');">
	<button type="submit" name="reset_season_builtin" value="1" class="btn btn-outline-secondary btn-sm">Auf Code-Standard zurücksetzen</button>
</form>

<h4 class="mt-3">Vorschau (Spieltag 1–34)</h4>
<div class="table-responsive mb-4" style="max-width:36rem">
<table class="table table-sm table-striped">
<thead><tr><th>Spieltag</th><th>Jahreszeit</th></tr></thead>
<tbody>
<?php for ($md = 1; $md <= 34; $md++):
	$ph = MatchWeatherService::getSeasonPhaseForMatchday($md);
?>
<tr><td><?php echo (int) $md; ?></td><td><?php echo escapeOutput($weatherPhaseLabel($ph)); ?></td></tr>
<?php endfor; ?>
</tbody>
</table>
</div>

<h3>Neues Land / neue Jahreszeit</h3>
<form method="post" class="mb-4">
	<input type="text" name="new_country" class="form-control d-inline-block w-auto mb-1" placeholder="z.B. Schweiz" required>
	<select name="new_phase" class="form-select d-inline-block w-auto mb-1" style="max-width:12rem">
		<option value="summer"><?php echo escapeOutput($weatherPhaseLabel('summer')); ?></option>
		<option value="autumn"><?php echo escapeOutput($weatherPhaseLabel('autumn')); ?></option>
		<option value="winter"><?php echo escapeOutput($weatherPhaseLabel('winter')); ?></option>
		<option value="spring"><?php echo escapeOutput($weatherPhaseLabel('spring')); ?></option>
	</select>
	<button type="submit" name="add_country" value="1" class="btn btn-primary btn-sm">Anlegen</button>
</form>

<form method="post" class="mb-4" onsubmit="return confirm('Alle Einträge löschen und Standard-Länder neu einspielen?');">
	<button type="submit" name="seed_defaults" value="1" class="btn btn-warning btn-sm">Standard-Länder neu einspielen</button>
</form>

<?php if ($editRow): ?>
<h3>Eintrag bearbeiten #<?php echo (int) $editRow['id']; ?> — <?php echo escapeOutput($editRow['country_key']); ?> / <?php echo escapeOutput($weatherPhaseLabel($editRow['season_phase'])); ?></h3>
<form method="post" class="row g-2 mb-4">
	<input type="hidden" name="row_id" value="<?php echo (int) $editRow['id']; ?>">
	<div class="col-md-3"><label>Klar %</label><input type="number" name="pct_clear" class="form-control" value="<?php echo (int) $editRow['pct_clear']; ?>"></div>
	<div class="col-md-3"><label>Bewölkt %</label><input type="number" name="pct_cloudy" class="form-control" value="<?php echo (int) $editRow['pct_cloudy']; ?>"></div>
	<div class="col-md-3"><label>Regen %</label><input type="number" name="pct_rain" class="form-control" value="<?php echo (int) $editRow['pct_rain']; ?>"></div>
	<div class="col-md-3"><label>Schnee %</label><input type="number" name="pct_snow" class="form-control" value="<?php echo (int) $editRow['pct_snow']; ?>"></div>
	<div class="col-md-3"><label>Temp min °C</label><input type="number" name="temp_min" class="form-control" value="<?php echo (int) $editRow['temp_min']; ?>"></div>
	<div class="col-md-3"><label>Temp max °C</label><input type="number" name="temp_max" class="form-control" value="<?php echo (int) $editRow['temp_max']; ?>"></div>
	<div class="col-md-3"><label>Wind min km/h</label><input type="number" name="wind_min" class="form-control" value="<?php echo (int) $editRow['wind_min']; ?>"></div>
	<div class="col-md-3"><label>Wind max km/h</label><input type="number" name="wind_max" class="form-control" value="<?php echo (int) $editRow['wind_max']; ?>"></div>
	<div class="col-12"><label><input type="checkbox" name="enabled" value="1" <?php echo ((int) $editRow['enabled']) ? 'checked' : ''; ?>> Aktiv</label></div>
	<div class="col-12"><button type="submit" name="save_row" value="1" class="btn btn-success">Speichern</button>
	<a href="?site=weather-config" class="btn btn-link">Zurück</a></div>
</form>
<?php endif; ?>

<h3>Alle Einträge</h3>
<div class="table-responsive">
<table class="table table-sm table-bordered">
<thead><tr><th>ID</th><th>Land</th><th>Phase</th><th>K/B/R/S</th><th>°C</th><th>Wind</th><th>Aktiv</th><th></th></tr></thead>
<tbody>
<?php foreach ($rows as $r): ?>
<tr>
	<td><?php echo (int) $r['id']; ?></td>
	<td><?php echo escapeOutput($r['country_key']); ?></td>
	<td><?php echo escapeOutput($weatherPhaseLabel($r['season_phase'])); ?></td>
	<td><?php echo (int)$r['pct_clear'] . '/' . (int)$r['pct_cloudy'] . '/' . (int)$r['pct_rain'] . '/' . (int)$r['pct_snow']; ?></td>
	<td><?php echo (int)$r['temp_min'] . '…' . (int)$r['temp_max']; ?></td>
	<td><?php echo (int)$r['wind_min'] . '…' . (int)$r['wind_max']; ?></td>
	<td><?php echo (int)$r['enabled'] ? '✓' : '—'; ?></td>
	<td><a href="?site=weather-config&amp;edit=<?php echo (int) $r['id']; ?>">Bearbeiten</a></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
