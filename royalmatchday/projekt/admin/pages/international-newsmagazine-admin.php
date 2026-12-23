<?php
@ini_set('display_errors', '1');
@ini_set('display_startup_errors', '1');
@error_reporting(E_ALL);

try {
	if (!$admin['r_admin'] && !$admin['r_demo']) {
		echo '<p>' . escapeOutput(getMessage('error_access_denied')) . '</p>';
		return;
	}

	$flash = '';
	if (isset($_POST['save_int_news_settings']) && empty($admin['r_demo'])) {
		$feedLimit = max(6, min(30, (int) (isset($_POST['intcomp_news_feed_limit']) ? $_POST['intcomp_news_feed_limit'] : 12)));
		$goals = max(4, min(12, (int) (isset($_POST['intcomp_news_goalfestival_threshold']) ? $_POST['intcomp_news_goalfestival_threshold'] : 6)));
		$upset = max(4, min(25, (int) (isset($_POST['intcomp_news_upset_strength_gap']) ? $_POST['intcomp_news_upset_strength_gap'] : 8)));
		$drama = max(40, min(220, (int) (isset($_POST['intcomp_news_drama_level_pct']) ? $_POST['intcomp_news_drama_level_pct'] : 100)));

		global $conf;
		if (!isset($conf) || !is_array($conf)) {
			$conf = array();
		}
		if (!class_exists('ConfigFileWriter')) {
			require_once dirname(__FILE__) . '/../../classes/ConfigFileWriter.class.php';
		}
		$newSettings = array(
			'intcomp_news_feed_limit' => (string) $feedLimit,
			'intcomp_news_goalfestival_threshold' => (string) $goals,
			'intcomp_news_upset_strength_gap' => (string) $upset,
			'intcomp_news_drama_level_pct' => (string) $drama,
		);
		ConfigFileWriter::getInstance($conf)->saveSettings($newSettings);
		foreach ($newSettings as $k => $v) {
			$conf[$k] = $v;
		}
		resetConfigCache();
		if (function_exists('opcache_invalidate') && defined('GLOBAL_CONFIG_FILE')) {
			@opcache_invalidate(GLOBAL_CONFIG_FILE, true);
		}
		$flash = '<p class="alert alert-success">Einstellungen gespeichert.</p>';
	}

	$feedLimit = (int) getConfig('intcomp_news_feed_limit', 12);
	$goals = (int) getConfig('intcomp_news_goalfestival_threshold', 6);
	$upset = (int) getConfig('intcomp_news_upset_strength_gap', 8);
	$drama = (int) getConfig('intcomp_news_drama_level_pct', 100);
	?>
	<h1>Internationales Newsmagazin</h1>
	<?php echo $flash; ?>

	<form method="post">
		<h3>Einstellungen</h3>

		<label>Anzahl Meldungen</label>
		<input type="number" class="input-small" min="6" max="30" name="intcomp_news_feed_limit" value="<?php echo (int) $feedLimit; ?>">
		<br>
		<label>Torfestival ab Toranzahl</label>
		<input type="number" class="input-small" min="4" max="12" name="intcomp_news_goalfestival_threshold" value="<?php echo (int) $goals; ?>">
		<br>
		<label>Sensation ab Stärke-Differenz</label>
		<input type="number" class="input-small" min="4" max="25" name="intcomp_news_upset_strength_gap" value="<?php echo (int) $upset; ?>">
		<br>
		<label>Dramaturgie-Level (%)</label>
		<input type="number" class="input-small" min="40" max="220" name="intcomp_news_drama_level_pct" value="<?php echo (int) $drama; ?>">

		<div style="margin-top:8px;">
			<button class="btn btn-primary" type="submit" name="save_int_news_settings" value="1">Speichern</button>
		</div>
	</form>

	<h3 style="margin-top:14px;">Hinweise</h3>
	<p class="alert alert-info">
		Das internationale Newsmagazin nutzt dieselbe Darstellungslogik im User-Panel wie das Ligamagazin,
		arbeitet aber mit den internationalen Wettbewerbsdaten (CL/EL/Super Cup).
	</p>
	<?php
} catch (Throwable $e) {
	echo '<p class="alert alert-error">Internationales Newsmagazin Admin-Fehler: ' . escapeOutput($e->getMessage()) . '</p>';
}

