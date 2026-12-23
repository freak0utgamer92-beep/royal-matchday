<?php
/******************************************************

This file is part of OpenWebSoccer-Sim.

OpenWebSoccer-Sim is free software: you can redistribute it
and/or modify it under the terms of the
GNU Lesser General Public License as published by the Free
Software Foundation, either version 3 of the License, or any
later version.

******************************************************/

function prepareFielfValueForSaving($fieldValue) {
	return stripslashes(trim($fieldValue));
}

function isYouthAcademyDedicatedSetting($settingId) {
	if (strpos((string) $settingId, 'youth_academy_') === 0) return true;
	return in_array((string) $settingId, array(
		'youth_professionalmove_technique',
		'youth_professionalmove_stamina',
		'youth_professionalmove_freshness',
		'youth_professionalmove_satisfaction'
	), true);
}

function settingsHubEsc($value) {
	return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function settingsHubSlug($value) {
	$value = strtolower((string) $value);
	$value = preg_replace('/[^a-z0-9_-]+/', '-', $value);
	return trim($value, '-');
}

function settingsHubSettingLabel($settingId) {
	$explicitLabels = array(
		'woltlab_forum_transfer_visible_board_ids' => 'Sichtbare Transfermarkt-Board-IDs',
		'woltlab_forum_transfer_hidden_board_ids' => 'Ausgeblendete Transfermarkt-Board-IDs',
		'woltlab_forum_transfer_create_board_ids' => 'Boards für neue WebSoccer-Threads',
		'woltlab_forum_transfer_reply_board_ids' => 'Boards für WebSoccer-Antworten'
	);
	if (isset($explicitLabels[$settingId])) return $explicitLabels[$settingId];
	$messageKey = 'settings_label_' . $settingId;
	if (hasMessage($messageKey)) {
		return getMessage($messageKey);
	}

	$label = str_replace('_', ' ', strtolower((string) $settingId));
	$terms = array(
		'ai transfer' => 'KI-Transfer',
		'transferroom' => 'TransferRoom',
		'dressing room' => 'Kabinenklima',
		'veteran' => 'Veteranen',
		'morale' => 'Moral',
		'bonus' => 'Bonus',
		'malus' => 'Malus',
		'enabled' => 'aktivieren',
		'minimum' => 'Minimum',
		'maximum' => 'Maximum',
		'min' => 'Minimum',
		'max' => 'Maximum',
		'pct' => '(%)',
		'hours' => '(Stunden)',
		'days' => '(Tage)',
		'seconds' => '(Sekunden)',
		'players' => 'Spieler',
		'player' => 'Spieler',
		'clubs' => 'Vereine',
		'club' => 'Verein',
		'actions' => 'Aktionen',
		'retries' => 'Wiederholungen',
		'timeout' => 'Zeitlimit',
		'lock' => 'Sperre',
		'age' => 'Alter',
		'strength' => 'Stärke',
		'budget' => 'Budget'
	);
	foreach ($terms as $from => $to) {
		$label = preg_replace('/\b' . preg_quote($from, '/') . '\b/i', $to, $label);
	}
	return ucfirst(trim(preg_replace('/\s+/', ' ', $label)));
}

function settingsHubTransferForumDefaults() {
	return array(
		'woltlab_forum_base_url' => 'https://forum.football-to-glory.de/forum',
		'woltlab_forum_board_id' => '12',
		'woltlab_forum_board_id_transfer' => '20',
		'woltlab_forum_board_id_transfer_loan' => '21',
		'woltlab_forum_board_id_transfer_free' => '0',
		'woltlab_forum_api_endpoint' => 'https://forum.football-to-glory.de/websoccer-squadbridge.php',
		'woltlab_forum_api_key' => '8f4d9c3b7a1e4e2db6c9a1f0d7e3b8a5c2f9e1d4a7b6c0e8f3d1a9b5c7e2f6a1',
		'woltlab_forum_transfer_root_board_id' => '11',
		'woltlab_forum_transfer_root_title' => 'FTG-Transfermarkt',
		'woltlab_forum_transfer_visible_board_ids' => '11,12,14,15,17,18,19,20,21',
		'woltlab_forum_transfer_hidden_board_ids' => '',
		'woltlab_forum_transfer_create_board_ids' => '12,14,15,17,18,19',
		'woltlab_forum_transfer_reply_board_ids' => '12,14,15,17,18,19'
	);
}

function settingsHubApplyTransferForumDisplayDefaults(&$conf) {
	$defaults = settingsHubTransferForumDefaults();
	foreach ($defaults as $key => $defaultValue) {
		$current = isset($conf[$key]) ? trim((string) $conf[$key]) : '';
		$legacyUrl = stripos($current, 'champions-football-manager.de') !== false;
		$missingList = strpos($current, '???') === 0;
		$oldForumEndpoint = $key === 'woltlab_forum_api_endpoint' && rtrim($current, '/') === 'https://forum.football-to-glory.de/forum/websoccer-squadbridge.php';
		$useDefault = $current === '' || $legacyUrl || $missingList || $oldForumEndpoint;
		if ($key === 'woltlab_forum_board_id' && ((int) $current <= 0 || (int) $current === 11)) $useDefault = true;
		if (in_array($key, array('woltlab_forum_board_id_transfer', 'woltlab_forum_board_id_transfer_loan', 'woltlab_forum_transfer_root_board_id'), true) && (int) $current <= 0) $useDefault = true;
		if ($key === 'woltlab_forum_transfer_root_title' && ($current === 'FTG | Transfermarkt' || $current === 'Transfermarkt')) $useDefault = true;
		// An empty hidden-board list is a valid, intentional value.
		if ($key === 'woltlab_forum_transfer_hidden_board_ids' && !$missingList) $useDefault = false;
		if ($useDefault) $conf[$key] = $defaultValue;
	}
}

/**
 * Moves settings into the main area where an administrator expects them.
 * This only changes the presentation; the setting IDs and saving logic stay untouched.
 */
function settingsHubMainCategory($category, $settingId) {
	$id = strtolower((string) $settingId);
	if (strpos($id, 'webjobexecution_') === 0 || strpos($id, 'ai_transfer_job_') === 0) {
		return 'jobscron';
	}
	if (strpos($id, 'board_') === 0) {
		return 'game';
	}
	return (string) $category;
}

function settingsHubGroup($category, $settingId) {
	$id = strtolower((string) $settingId);
	$rules = array(
		'simulation' => array(
			array('^live_match_', 'live-match', 'Live-Spiel & Darstellung'),
			array('confidence|mentality', 'mentalitaet', 'Mentalität & Form'),
			array('live|allow_offensivechanges|ambient', 'live', 'Live-Spiel'),
			array('formation|noformation', 'aufstellung', 'Aufstellungen'),
			array('injur|card|shoot|goal|corner|home_field|weight_strength|wrongposition', 'berechnung', 'Spielberechnung'),
			array('time|minute|delay|block|played', 'zeit', 'Zeitsteuerung'),
			array('observer|log|debug', 'protokolle', 'Protokolle'),
			array('.*', 'allgemein', 'Allgemein')
		),
		'simulation_expert' => array(
			array('observer|external|web|url', 'extern', 'Externe Ausführung'),
			array('log|debug|profiler', 'protokolle', 'Protokolle'),
			array('.*', 'engine', 'Engine & Gewichtung')
		),
		'game' => array(
            array('^formation_', 'aufstellung-taktik', 'Aufstellung & Taktik'),
			array('^board_fan_', 'fans', 'Fans'),
			array('^board_.*fire|^board_relegation|^board_takeover', 'entlassung', 'Managerentlassung'),
			array('^board_', 'vorstand', 'Vorstand'),
			array('friendly|formation|assign_team|max_number_teams|no_transactions', 'grundregeln', 'Grundregeln'),
			array('contract|lending|transfer', 'vertraege', 'Verträge & Wechsel'),
			array('fanshop|ticket|finance|stockmarket|sponsor', 'finanzen', 'Finanzen & Vermarktung'),
			array('training|trainingcamp', 'training', 'Training'),
			array('manager_', 'manager', 'Manager & Karriere'),
			array('intcomp|national|cup|competition', 'wettbewerbe', 'Wettbewerbe'),
			array('player_|playstyle|hierarchy|strength|resignation', 'spieler', 'Spielerregeln'),
			array('fanforum|halloffame|support_ticket', 'community', 'Community & Sonderregeln'),
			array('.*', 'sonstiges', 'Weitere Spielsysteme')
		),
		'general' => array(
			array('project|homepage|context|forum_public', 'website', 'Website'),
			array('email', 'email', 'E-Mail'),
			array('session|password|privacy|trust|profiler|secret', 'sicherheit', 'Sicherheit & Datenschutz'),
			array('language|date_|time_', 'regional', 'Sprache, Datum & Zeit'),
			array('.*', 'system', 'System')
		),
		'offlinemode' => array(
			array('times', 'zeitplan', 'Zeitplan'),
			array('.*', 'allgemein', 'Allgemein')
		),
		'social' => array(
			array('api|key|secret', 'schnittstellen', 'Schnittstellen'),
			array('feed|post|message', 'inhalte', 'Inhalte'),
			array('.*', 'allgemein', 'Allgemein')
		),
		'users' => array(
			array('login|authentication|password', 'anmeldung', 'Anmeldung'),
			array('registration|captcha|illegal|max_number', 'registrierung', 'Registrierung'),
			array('picture|gravatar', 'profile', 'Profile & Bilder'),
			array('highscore', 'highscore', 'Highscore'),
			array('message', 'nachrichten', 'Nachrichten'),
			array('.*', 'sonstiges', 'Weitere Benutzerregeln')
		),
		'frontend' => array(
			array('skin|navigation|entries|home_', 'darstellung', 'Darstellung & Navigation'),
			array('ads_', 'werbung', 'Werbung'),
			array('media_center', 'medien', 'Mediencenter'),
			array('social_feed', 'feed', 'Social Feed'),
			array('notification|supportbot', 'meldungen', 'Meldungen & Hilfe'),
			array('head_code', 'code', 'Eigener Code'),
			array('.*', 'sonstiges', 'Weitere Frontendoptionen')
		),
		'injuries' => array(
			array('training', 'training', 'Training'),
			array('match', 'spiel', 'Spielverletzungen'),
			array('doctor', 'medizin', 'Ärzte & Behandlung'),
			array('freshness', 'frische', 'Frische & Belastung'),
			array('.*', 'allgemein', 'Allgemein')
		),
		'language' => array(
			array('course', 'kurse', 'Sprachkurse'),
			array('mismatch|translator', 'verstaendigung', 'Verständigung'),
			array('.*', 'allgemein', 'Allgemein')
		),
		'players' => array(
			array('public|social|newsmagazine|interview', 'oeffentlichkeit', 'Öffentlichkeit'),
			array('leak', 'interna', 'Interna & Leaks'),
			array('.*', 'gespraeche', 'Spielergespräche')
		),
		'transfermarket' => array(
			array('^transferroom_', 'transferroom', 'TransferRoom'),
			array('cooldown|spam|block', 'cooldowns', 'Cooldowns & Anti-Spam'),
			array('loan|lending|leihe', 'leihen', 'Leihen'),
			array('auction', 'auktionen', 'Auktionen'),
			array('offer|bid|negoti', 'angebote', 'Angebote & Verhandlungen'),
			array('chain|replacement', 'ketten', 'Transferketten'),
			array('rumor|news|forum', 'meldungen', 'Meldungen & Forum'),
			array('ai_transfer|aitrans', 'ki', 'KI-Transfers'),
			array('.*', 'allgemein', 'Allgemein')
		),
		'stadium' => array(
			array('construction|build|expand', 'ausbau', 'Ausbau'),
			array('ticket|audience|capacity', 'zuschauer', 'Zuschauer & Tickets'),
			array('maintenance|cost|price', 'finanzen', 'Kosten & Wartung'),
			array('.*', 'allgemein', 'Allgemein')
		),
		'federations' => array(
			array('required|level', 'anforderungen', 'Anforderungen'),
			array('penalty|sanction|fine', 'sanktionen', 'Sanktionen'),
			array('.*', 'allgemein', 'Allgemein')
		),
		'staff' => array(
			array('salary|cost|market', 'markt', 'Markt & Gehälter'),
			array('trainer|coach', 'trainer', 'Trainer'),
			array('doctor|medical', 'medizin', 'Medizin'),
			array('scout', 'scouting', 'Scouting'),
			array('.*', 'allgemein', 'Allgemein')
		),
		'youth' => array(
			array('^youth_scout', 'scouting', 'Scouting'),
			array('^youth_dev|strengthchange', 'entwicklung', 'Entwicklung'),
			array('^youth_camp', 'camp', 'Jugendcamp'),
			array('match|league', 'spiele', 'Spiele & Liga'),
			array('contract|professionalmove|promote|transition', 'uebergang', 'Übergang & Verträge'),
			array('.*', 'grundregeln', 'Grundregeln')
		),
		'premium' => array(
			array('paypal|sofort|micropayment', 'zahlung', 'Zahlungsanbieter'),
			array('price|currency|credit|exchange', 'preise', 'Preise & Guthaben'),
			array('.*', 'allgemein', 'Allgemein')
		),
		'jobscron' => array(
			array('^webjobexecution_', 'extern', 'Externe Ausführung'),
			array('^ai_transfer_job_', 'ki-jobs', 'KI-Transfer-Jobs'),
			array('.*', 'verwaltung', 'Jobverwaltung')
		)
	);

	$categoryRules = isset($rules[$category]) ? $rules[$category] : array(array('.*', 'allgemein', 'Allgemein'));
	foreach ($categoryRules as $rule) {
		if (preg_match('/' . $rule[0] . '/i', $id)) {
			return array('id' => $rule[1], 'label' => $rule[2]);
		}
	}
	return array('id' => 'allgemein', 'label' => 'Allgemein');
}

function settingsHubMainLabel($category) {
	$labels = array(
		'simulation' => 'Simulation',
		'game' => 'Spiel',
		'general' => 'Allgemein',
		'offlinemode' => 'Offline-Modus',
		'social' => 'Soziale Netzwerke',
		'users' => 'Benutzer',
		'frontend' => 'Frontend',
		'injuries' => 'Verletzungen',
		'language' => 'Sprachkenntnisse',
		'players' => 'Spieler',
		'transfermarket' => 'Transfermarkt',
		'premium' => 'Premiumkonten',
		'simulation_expert' => 'Simulation (für Experten)',
		'stadium' => 'Stadien',
		'federations' => 'Verbände',
		'staff' => 'Mitarbeiter',
		'youth' => 'Jugendbereich',
		'jobscron' => 'Jobs & Cronjobs'
	);
	return isset($labels[$category]) ? $labels[$category] : ucfirst($category);
}

function settingsHubLoadJobs() {
	$jobs = array();
	if (!defined('JOBS_CONFIG_FILE') || !is_readable(JOBS_CONFIG_FILE)) return $jobs;
	$xml = JobConfigFileService::load(JOBS_CONFIG_FILE, true);
	if (!$xml) return $jobs;
	foreach ($xml->job as $job) {
		$jobs[] = array(
			'id' => (string) $job['id'],
			'name' => strlen((string) $job['name_de']) ? (string) $job['name_de'] : (string) $job['name'],
			'interval' => (int) $job['interval'],
			'last_ping' => (int) $job['last_ping'],
			'stop' => (string) $job['stop'] === '1',
			'error' => (string) $job['error']
		);
	}
	return $jobs;
}

function settingsHubJobTokenFile() {
	return dirname(__DIR__) . '/config/jobtokens.inc.php';
}

function settingsHubLoadJobTokens() {
	$file = settingsHubJobTokenFile();
	if (!is_file($file)) return array();
	$tokens = include $file;
	return is_array($tokens) ? $tokens : array();
}

function settingsHubSaveJobTokens($tokens) {
	$file = settingsHubJobTokenFile();
	$content = "<?php\n// Automatically managed in Admin > Systemeinstellungen > Jobs & Cronjobs.\nreturn "
		. var_export($tokens, true) . ";\n";
	if (@file_put_contents($file, $content, LOCK_EX) === false) {
		throw new Exception('Die Job-Token-Datei konnte nicht geschrieben werden: ' . $file);
	}
}

function settingsHubEnsureJobTokens($jobs, $allowWrite) {
	$tokens = settingsHubLoadJobTokens();
	$changed = false;
	foreach ($jobs as $job) {
		$id = (string) $job['id'];
		if (!isset($tokens[$id]) || !preg_match('/^[a-f0-9]{64}$/', (string) $tokens[$id])) {
			if ($allowWrite) {
				$tokens[$id] = bin2hex(random_bytes(32));
				$changed = true;
			}
		}
	}
	if ($changed) settingsHubSaveJobTokens($tokens);
	return $tokens;
}

function settingsHubBaseUrl() {
	$homepage = trim((string) getConfig('homepage'));
	if (strlen($homepage)) return rtrim($homepage, '/');
	$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
	$host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost';
	$root = rtrim((string) getConfig('context_root'), '/');
	return $scheme . '://' . $host . $root;
}

function settingsHubSaveConfig($setting, &$conf, $overrides) {
	$newSettings = array();
	foreach ($setting as $settingId => $settingData) {
		if (isYouthAcademyDedicatedSetting($settingId)) continue;
		$newSettings[$settingId] = array_key_exists($settingId, $overrides)
			? $overrides[$settingId]
			: (string) getConfig($settingId);
	}
	$cf = ConfigFileWriter::getInstance($conf);
	$cf->saveSettings($newSettings);
	foreach ($newSettings as $key => $value) {
		$conf[$key] = $value;
	}
	if (function_exists('opcache_invalidate')) {
		@opcache_invalidate(GLOBAL_CONFIG_FILE, true);
	}
	return $newSettings;
}

function settingsHubEnsureExternalExecutionKey($setting, &$conf, $allowWrite) {
	$current = trim((string) getConfig('webjobexecution_key', ''));
	if (preg_match('/^[a-f0-9]{64}$/', $current)) {
		return $current;
	}
	if (!$allowWrite) {
		return $current;
	}

	$current = bin2hex(random_bytes(32));
	settingsHubSaveConfig($setting, $conf, array('webjobexecution_key' => $current));
	return $current;
}

$mainTitle = getMessage('all_settings_title');
$configCache = ConfigCacheRuntimeLoader::load(CONFIGCACHE_SETTINGS, array('setting'), array('setting' => array()));
$setting = $configCache['setting'];

if (!$admin['r_admin'] && !$admin['r_demo']) {
	echo '<p>' . getMessage('error_access_denied') . '</p>';
	exit;
}

require_once BASE_FOLDER.'/admin/includes/admincenter-settings-patch.php';
if(empty($_SESSION['admincenter_csrf']))$_SESSION['admincenter_csrf']=bin2hex(random_bytes(24));
if($_SERVER['REQUEST_METHOD']==='POST'&&!hash_equals($_SESSION['admincenter_csrf'],(string)($_POST['admincenter_csrf']??''))){http_response_code(403);echo '<div class="alert alert-danger">Das Formular ist abgelaufen. Bitte neu laden.</div>';return;}
$acPatch=array();if($show==='speichern'){
 $defs=$setting;$defs['blueprint_team_url']=array('type'=>'url');$defs['blueprint_partner_url']=array('type'=>'url');
 try{$acPatch=AdminCenterSettingsPatch::decode($_POST['_ac_patch']??'', $defs);}catch(Throwable $e){echo '<div class="alert alert-danger">'.settingsHubEsc($e->getMessage()).'</div><p><a href="index.php?site=all_settings">Zurück zu den Einstellungen</a></p>';return;}
}
$notice = '';
$noticeType = 'success';
// Displaying settings must not mutate existing configuration values.
try {
	$externalExecutionKey = settingsHubEnsureExternalExecutionKey($setting, $conf, $_SERVER['REQUEST_METHOD']==='POST'&&!$admin['r_demo']);
} catch (Throwable $e) {
	$externalExecutionKey = (string) getConfig('webjobexecution_key', '');
	$notice = 'Der Sicherheitsschlüssel für die externe Ausführung konnte nicht automatisch erzeugt werden: ' . $e->getMessage();
	$noticeType = 'danger';
}
if ($show === 'configure_transfer_forum') {
	if ($admin['r_demo']) {
		$notice = getMessage('validationerror_no_changes_as_demo');
		$noticeType = 'danger';
	} else {
		try {
			settingsHubSaveConfig($setting, $conf, settingsHubTransferForumDefaults());
			$notice = 'Die FTG-Transfermarkt-Bridge wurde mit Forum, Boards und Bot-Konto 27 vollständig konfiguriert.';
		} catch (Throwable $e) {
			$notice = 'Die Transfermarkt-Konfiguration konnte nicht gespeichert werden: ' . $e->getMessage();
			$noticeType = 'danger';
		}
	}
	$show = '';
}
if ($show === 'test_transfer_forum') {
	try {
		$bridgeFile = BASE_FOLDER . '/classes/services/WoltLabForumBridgeService.class.php';
		if (!class_exists('WoltLabForumBridgeService') && is_file($bridgeFile)) require_once $bridgeFile;
		if (!class_exists('WoltLabForumBridgeService')) throw new Exception('Die WebSoccer-Bridge-Klasse fehlt.');
		$health = WoltLabForumBridgeService::healthCheck();
		if (empty($health['ok'])) throw new Exception(isset($health['error']) ? (string) $health['error'] : 'Keine gültige Antwort vom Forum.');
		$botName = isset($health['botUsername']) ? (string) $health['botUsername'] : 'FTG|Transfermarkt';
		$notice = 'Forum-Verbindung erfolgreich. Bot: ' . $botName . ' (User-ID ' . (int) ($health['botUserId'] ?? 27) . '), alle Transfermarkt-Boards erreichbar.';
	} catch (Throwable $e) {
		$notice = 'Forum-Verbindung fehlgeschlagen: ' . $e->getMessage();
		$noticeType = 'danger';
	}
	$show = '';
}
if ($show === 'post_test_transfer_forum' || $show === 'post_test_loan_forum') {
	if ($admin['r_demo']) {
		$notice = getMessage('validationerror_no_changes_as_demo');
		$noticeType = 'danger';
	} else {
		try {
			$bridgeFile = BASE_FOLDER . '/classes/services/WoltLabForumBridgeService.class.php';
			if (!class_exists('WoltLabForumBridgeService') && is_file($bridgeFile)) require_once $bridgeFile;
			if (!class_exists('WoltLabForumBridgeService')) throw new Exception('Die WebSoccer-Bridge-Klasse fehlt.');
			$publisherFile = BASE_FOLDER . '/classes/services/TransferForumPublisherService.class.php';
			if (!class_exists('TransferForumPublisherService') && is_file($publisherFile)) require_once $publisherFile;
			if (!class_exists('TransferForumPublisherService')) throw new Exception('Die Transfer-Forum-Layoutklasse fehlt.');
			$isLoanTest = ($show === 'post_test_loan_forum');
			$boardConfig = $isLoanTest ? 'woltlab_forum_board_id_transfer_loan' : 'woltlab_forum_board_id_transfer';
			$boardFallback = $isLoanTest ? 21 : 20;
			$boardId = (int) getConfig($boardConfig, $boardFallback);
			if ($boardId < 1) $boardId = $boardFallback;
			$kind = $isLoanTest ? 'Bestätigte Leihe' : 'Bestätigter Transfer';
			$result = WoltLabForumBridgeService::publishSquadThread(array(
				'boardId' => $boardId,
				'title' => '[TEST] ' . $kind,
				'message' => TransferForumPublisherService::buildForumLiveTestCard($website, $db, $isLoanTest)
			));
			if (empty($result['ok'])) throw new Exception((string) ($result['error'] ?? 'Keine gültige Antwort vom Forum.'));
			$forumUrl = trim((string) ($result['url'] ?? ''));
			$notice = 'Testbeitrag „' . $kind . '“ wurde im Forum-Board ' . $boardId . ' veröffentlicht.' . ($forumUrl !== '' ? ' <a href="' . htmlspecialchars($forumUrl, ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener">Im Forum öffnen</a>' : '');
		} catch (Throwable $e) {
			$notice = 'Testbeitrag konnte nicht veröffentlicht werden: ' . $e->getMessage();
			$noticeType = 'danger';
		}
	}
	$show = '';
}if ($show === 'regenerate_job_token') {
	if ($admin['r_demo']) {
		$notice = getMessage('validationerror_no_changes_as_demo');
		$noticeType = 'danger';
	} else {
		try {
			$jobId = isset($_POST['cron_job_id']) ? preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $_POST['cron_job_id']) : '';
			$known = false;
			foreach (settingsHubLoadJobs() as $job) {
				if ($job['id'] === $jobId) {
					$known = true;
					break;
				}
			}
			if (!$known) throw new Exception('Unbekannter Job.');
			$tokens = settingsHubLoadJobTokens();
			$tokens[$jobId] = bin2hex(random_bytes(32));
			settingsHubSaveJobTokens($tokens);
			$notice = 'Der Sicherheitsschlüssel für „' . $jobId . '“ wurde neu erzeugt. Der bisherige Link ist ab sofort ungültig.';
		} catch (Throwable $e) {
			$notice = $e->getMessage();
			$noticeType = 'danger';
		}
	}
	$show = '';
}
if ($show === 'post_test_manager_resignation_forum' || $show === 'post_test_manager_dismissal_forum') {
	if ($admin['r_demo']) {
		$notice = getMessage('validationerror_no_changes_as_demo');
		$noticeType = 'danger';
	} else {
		try {
			if (!class_exists('ManagerDepartureForumPublisherService')) throw new Exception('ManagerDepartureForumPublisherService ist nicht verfügbar.');
			$isDismissalTest = $show === 'post_test_manager_dismissal_forum';
			if (!ManagerDepartureForumPublisherService::publishTest($db, $isDismissalTest)) throw new Exception('Der Forum-Test konnte nicht veröffentlicht werden. Bitte Bridge, Board 58 und FTG|Vorstand (ID 46) prüfen.');
			$notice = 'TEST-' . ($isDismissalTest ? 'Entlassung' : 'Rücktritt') . ' wurde im Forum-Board 58 veröffentlicht. Es wurde kein Manager oder Verein verändert.';
			$noticeType = 'success';
		} catch (Throwable $e) {
			$notice = $e->getMessage();
			$noticeType = 'danger';
		}
	}
}
if ($show === 'post_test_club_news_forum') {
	if ($admin['r_demo']) {
		$notice = getMessage('validationerror_no_changes_as_demo');
		$noticeType = 'danger';
	} else {
		try {
			$serviceFile = BASE_FOLDER . '/classes/services/ClubNewsForumPublisherService.class.php';
			if (!class_exists('ClubNewsForumPublisherService') && is_file($serviceFile)) require_once $serviceFile;
			if (!class_exists('ClubNewsForumPublisherService')) throw new Exception('Die Vereinsnews-Forum-Klasse ist nicht verfügbar.');
			if (!ClubNewsForumPublisherService::publishTest($db, $website)) throw new Exception('Der Testbeitrag konnte nicht veröffentlicht werden. Bitte Forum-Bridge, Board 59 und FTG|Vorstand (ID 46) prüfen.');
			$notice = 'TEST-Vereinsnews wurde als neues Thema im Forum-Board 59 veröffentlicht. Es wurde keine Vereinsnews verändert.';
			$noticeType = 'success';
		} catch (Throwable $e) {
			$notice = $e->getMessage();
			$noticeType = 'danger';
		}
	}
	$show = '';
}
if ($show === 'post_test_club_takeover_forum') {
	if ($admin['r_demo']) {
		$notice = getMessage('validationerror_no_changes_as_demo');
		$noticeType = 'danger';
	} else {
		try {
			$serviceFile = BASE_FOLDER . '/classes/services/FreeClubsForumSyncService.class.php';
			if (!class_exists('FreeClubsForumSyncService') && is_file($serviceFile)) require_once $serviceFile;
			if (!class_exists('FreeClubsForumSyncService')) throw new Exception('Die Forum-Übernahme-Klasse ist nicht verfügbar.');
			if (!FreeClubsForumSyncService::publishTest($db)) throw new Exception('Der Testbeitrag konnte nicht veröffentlicht werden. Bitte Forum-Bridge, Board 34 und FTG|Vorstand (ID 46) prüfen.');
			$notice = 'TEST-Vereinsübernahme wurde als Antwort im bestehenden Thread „Freie Vereine“ veröffentlicht. Es wurde kein Verein und keine Managerzuordnung verändert.';
			$noticeType = 'success';
		} catch (Throwable $e) {
			$notice = $e->getMessage();
			$noticeType = 'danger';
		}
	}
	$show = '';
}

if (!$show) {
	$mainOrder = array(
		'simulation', 'game', 'general', 'offlinemode', 'social', 'users', 'frontend',
		'injuries', 'language', 'players', 'transfermarket', 'premium',
		'simulation_expert', 'stadium', 'federations', 'staff', 'youth', 'jobscron'
	);
	$sections = array();
	$groupLabels = array();
	$renderedSettingCount = 0;

	foreach ($setting as $settingId => $settingData) {
		if (isYouthAcademyDedicatedSetting($settingId)) continue;
		$settingInfo = json_decode($settingData, true);
		$mainCategory = settingsHubMainCategory($settingInfo['category'], $settingId);
		$group = settingsHubGroup($mainCategory, $settingId);
		$sections[$mainCategory][$group['id']][$settingId] = $settingInfo;
		$groupLabels[$mainCategory][$group['id']] = $group['label'];
		$renderedSettingCount++;
	}
	foreach ($mainOrder as $mainCategory) {
		if (!isset($sections[$mainCategory])) $sections[$mainCategory] = array();
	}
	$mainOrder=array_values(array_unique(array_merge($mainOrder,array_keys($sections))));
	$jobs = settingsHubLoadJobs();
	$activeJobs = 0;
	$errorJobs = 0;
	$lastRun = 0;
	foreach ($jobs as $job) {
		if (!$job['stop']) $activeJobs++;
		if (strlen($job['error'])) $errorJobs++;
		if ($job['last_ping'] > $lastRun) $lastRun = $job['last_ping'];
	}
	try {
		$jobTokens = settingsHubEnsureJobTokens($jobs, $_SERVER['REQUEST_METHOD']==='POST'&&!$admin['r_demo']);
	} catch (Throwable $e) {
		$jobTokens = settingsHubLoadJobTokens();
		if (!strlen($notice)) {
			$notice = $e->getMessage();
			$noticeType = 'danger';
		}
	}
	$tokenCount = count($jobTokens);
	?>
	<div class="settings-hub">
		<header class="settings-hub__header">
			<div>
				<h1><?= settingsHubEsc($mainTitle) ?></h1>
				<p>Konfiguriere die vorhandenen Funktionen von Konzept FM. Fachlich geprüfte Feldtypen bleiben erhalten.</p>
			</div>
			<div class="settings-hub__saved"><i class="fa-regular fa-clock"></i> <?= $renderedSettingCount ?> Einstellungen vollständig erfasst</div>
		</header>

		<?php if (strlen($notice)): ?>
			<div class="alert alert-<?= settingsHubEsc($noticeType) ?>"><?= settingsHubEsc($notice) ?></div>
		<?php endif; ?>

		<form action="<?= settingsHubEsc($_SERVER['PHP_SELF']) ?>" method="post" class="form-horizontal settings-hub__form" id="settingsHubForm" novalidate>
			<input type="hidden" name="admincenter_csrf" value="<?= settingsHubEsc($_SESSION['admincenter_csrf']) ?>"><input type="hidden" name="_ac_patch" value="{}"><input type="hidden" name="show" value="speichern">
			<input type="hidden" name="site" value="<?= settingsHubEsc($site) ?>">

			<nav class="settings-main-tabs" role="tablist" aria-label="Hauptbereiche">
				<?php $firstMain = true; ?>
				<?php foreach ($mainOrder as $mainCategory): ?>
					<button class="settings-main-tab<?= $firstMain ? ' is-active' : '' ?>" type="button"
						data-settings-main="<?= settingsHubEsc($mainCategory) ?>">
						<?= settingsHubEsc(settingsHubMainLabel($mainCategory)) ?>
					</button>
					<?php $firstMain = false; ?>
				<?php endforeach; ?>
			</nav>

			<div class="settings-search">
				<i class="fa-solid fa-magnifying-glass"></i>
				<input type="search" id="settingsSearch" placeholder="Alle Einstellungen, Beschreibungen und Kennungen durchsuchen …" autocomplete="off">
				<select class="ac-settings-filter" id="ac-settings-filter" aria-label="Einstellungen filtern"><option value="all">Alle Einstellungen</option><option value="changed">Ungespeicherte Änderungen</option><option value="enabled">Aktivierte Schalter</option><option value="disabled">Deaktivierte Schalter</option><option value="advanced">Experteneinstellungen</option><option value="warnings">Prüfhinweise</option><option value="favorites">Meine Favoriten</option><option value="recent">Kürzlich bearbeitet</option></select><span id="settingsSearchCount"></span>
			</div>

			<?php $firstMain = true; ?>
			<?php foreach ($mainOrder as $mainCategory): ?>
				<section class="settings-main-panel<?= $firstMain ? ' is-active' : '' ?>"
					data-settings-panel="<?= settingsHubEsc($mainCategory) ?>">
					<?php if ($mainCategory === 'jobscron'): ?>
						<nav class="settings-sub-tabs" aria-label="Jobs und Cronjobs">
							<button type="button" class="settings-sub-tab is-active" data-settings-sub="jobs-overview">Übersicht</button>
							<button type="button" class="settings-sub-tab" data-settings-sub="jobs-management">Jobverwaltung</button>
							<button type="button" class="settings-sub-tab" data-settings-sub="jobs-external">Externe Cronjobs</button>
							<button type="button" class="settings-sub-tab" data-settings-sub="jobs-tokens">Tokens & Sicherheit</button>
							<button type="button" class="settings-sub-tab" data-settings-sub="jobs-history">Verlauf & Fehler</button>
							<?php foreach ($sections[$mainCategory] as $groupId => $settings): ?>
								<button type="button" class="settings-sub-tab" data-settings-sub="group-<?= settingsHubEsc($mainCategory . '-' . $groupId) ?>">
									<?= settingsHubEsc($groupLabels[$mainCategory][$groupId]) ?>
								</button>
							<?php endforeach; ?>
						</nav>

						<div class="settings-sub-panel is-active" data-settings-sub-panel="jobs-overview">
							<div class="settings-stat-grid">
								<div class="settings-stat"><span>Aktive Jobs</span><strong><?= $activeJobs ?></strong></div>
								<div class="settings-stat<?= $errorJobs ? ' has-error' : '' ?>"><span>Fehlerhafte Jobs</span><strong><?= $errorJobs ?></strong></div>
								<div class="settings-stat"><span>Konfigurierte Jobs</span><strong><?= count($jobs) ?></strong></div>
								<div class="settings-stat"><span>Letzte Ausführung</span><strong class="settings-stat__date"><?= $lastRun ? settingsHubEsc(getFormattedDatetime($lastRun)) : '-' ?></strong></div>
							</div>
							<div class="settings-card">
								<div class="settings-card__title">
									<div><i class="fa-solid fa-list-check"></i><span><strong>Jobstatus</strong><small>Zentrale Übersicht der vorhandenen Hintergrundaufgaben</small></span></div>
									<a class="btn btn-outline-primary" href="index.php?site=jobs">Vollständige Jobverwaltung</a>
								</div>
								<div class="table-responsive">
									<table class="table settings-job-table">
										<thead><tr><th>Job</th><th>Status</th><th>Intervall</th><th>Letzter Lauf</th><th>Ergebnis</th></tr></thead>
										<tbody>
										<?php foreach ($jobs as $job): ?>
											<tr>
												<td><strong><?= settingsHubEsc($job['name']) ?></strong><small><?= settingsHubEsc($job['id']) ?></small></td>
												<td><span class="settings-status <?= $job['stop'] ? 'is-off' : 'is-on' ?>"><?= $job['stop'] ? 'Inaktiv' : 'Aktiv' ?></span></td>
												<td><?= (int) $job['interval'] ?> Minuten</td>
												<td><?= $job['last_ping'] ? settingsHubEsc(getFormattedDatetime($job['last_ping'])) : '-' ?></td>
												<td><?= strlen($job['error']) ? '<span class="text-danger">Fehler</span>' : '<span class="text-success">Bereit</span>' ?></td>
											</tr>
										<?php endforeach; ?>
										</tbody>
									</table>
								</div>
							</div>
						</div>

						<div class="settings-sub-panel" data-settings-sub-panel="jobs-management">
							<div class="settings-card settings-empty">
								<i class="fa-solid fa-gears"></i>
								<h3>Jobs verwalten und manuell testen</h3>
								<p>Starten, stoppen und echte manuelle Läufe erfolgen weiterhin über die bestehende Jobverwaltung. So bleibt die bewährte Sperr- und Fehlerlogik erhalten.</p>
								<a class="btn btn-primary" href="index.php?site=jobs">Jobverwaltung öffnen</a>
							</div>
						</div>

						<div class="settings-sub-panel" data-settings-sub-panel="jobs-external">
							<div class="settings-card">
								<div class="settings-card__title">
									<div><i class="fa-solid fa-link"></i><span><strong>Copy-&-Paste-Links</strong><small>Vollständige URLs für externe Cronjob-Anbieter</small></span></div>
								</div>
								<div class="settings-callout">
									<strong>Nur einen Cronjob beim Hoster einrichten.</strong>
									<span>Der zentrale Scheduler entscheidet selbst, welche Jobs fällig sind. Einzelne <code>executeJob.php</code>-URLs sind nur noch für die kontrollierte Übergangsphase vorgesehen.</span>
								</div>
								<div class="settings-cron-list">
									<?php
										$schedulerToken = (string) getConfig('webjobexecution_key');
										// Externe Cron-Anbieter behandeln den HTTP→HTTPS-Redirect teilweise als Fehler.
										$schedulerBaseUrl = preg_replace('#^http://#i', 'https://', settingsHubBaseUrl());
										$schedulerUrl = $schedulerBaseUrl . '/webservices/executeScheduler.php?sectoken=' . rawurlencode($schedulerToken);
									?>
									<div class="settings-cron-row">
										<div><strong>Zentraler Job-Scheduler</strong><small>Empfohlen: jede Minute · GET · führt ausschließlich fällige Jobs aus</small></div>
										<div class="input-group">
											<input class="form-control cron-url-field" type="password" readonly value="<?= settingsHubEsc(strlen($schedulerToken) ? $schedulerUrl : '') ?>" placeholder="Globaler Sicherheitsschlüssel erforderlich">
											<button class="btn btn-outline-primary reveal-cron-url" type="button" title="URL anzeigen"><i class="fa-regular fa-eye"></i></button>
											<button class="btn btn-primary copy-cron-url" type="button" title="URL kopieren"><i class="fa-regular fa-copy"></i></button>
										</div>
									</div>
								</div>
							</div>
						</div>

						<div class="settings-sub-panel" data-settings-sub-panel="jobs-tokens">
							<div class="settings-card">
								<div class="settings-card__title">
									<div><i class="fa-solid fa-shield-halved"></i><span><strong>Legacy-Tokens</strong><small>Nur für die kontrollierte Übergangsphase alter Einzel-Cron-Aufrufe.</small></span></div>
									<span class="settings-status <?= $tokenCount === count($jobs) ? 'is-on' : 'is-off' ?>"><?= $tokenCount === count($jobs) ? 'Übergang vorbereitet' : 'Nicht vollständig' ?></span>
								</div>
								<?php foreach ($jobs as $job): ?>
									<?php $jobToken = isset($jobTokens[$job['id']]) ? (string) $jobTokens[$job['id']] : ''; ?>
									<div class="settings-token-box">
										<div>
											<strong><?= settingsHubEsc($job['name']) ?></strong>
											<span><?= settingsHubEsc($job['id']) ?></span>
											<code><?= strlen($jobToken) ? settingsHubEsc(substr($jobToken, 0, 6) . str_repeat('*', 24) . substr($jobToken, -6)) : 'Nicht eingerichtet' ?></code>
										</div>
										<button class="btn btn-warning" type="submit" name="show" value="regenerate_job_token"
											formnovalidate onclick="this.form.cron_job_id.value='<?= settingsHubEsc($job['id']) ?>'; return confirm('Der bisherige Link für diesen Job wird sofort ungültig. Schlüssel neu erzeugen?');">
											<i class="fa-solid fa-arrows-rotate"></i> Neu erzeugen
										</button>
									</div>
								<?php endforeach; ?>
								<div class="settings-callout">
									<strong>Sicherheitshinweis</strong>
									<span>Nur HTTPS verwenden. Der Schlüssel wird ausschließlich Administratoren angezeigt; Job-Locks verhindern parallele Doppelausführungen.</span>
								</div>
							</div>
						</div>

						<div class="settings-sub-panel" data-settings-sub-panel="jobs-history">
							<div class="settings-card">
								<div class="settings-card__title">
									<div><i class="fa-solid fa-clock-rotate-left"></i><span><strong>Letzte Zustände & Fehler</strong><small>Ausführungsstatus aus der bestehenden Jobkonfiguration</small></span></div>
								</div>
								<?php $hasHistory = false; ?>
								<?php foreach ($jobs as $job): ?>
									<?php if (!$job['last_ping'] && !strlen($job['error'])) continue; $hasHistory = true; ?>
									<div class="settings-history-row">
										<i class="fa-solid <?= strlen($job['error']) ? 'fa-circle-exclamation text-danger' : 'fa-circle-check text-success' ?>"></i>
										<div><strong><?= settingsHubEsc($job['name']) ?></strong><span><?= strlen($job['error']) ? settingsHubEsc($job['error']) : 'Letzter Kontakt erfolgreich' ?></span></div>
										<time><?= $job['last_ping'] ? settingsHubEsc(getFormattedDatetime($job['last_ping'])) : '-' ?></time>
									</div>
								<?php endforeach; ?>
								<?php if (!$hasHistory): ?><div class="settings-empty"><p>Noch keine Ausführungsdaten vorhanden.</p></div><?php endif; ?>
							</div>
						</div>
					<?php else: ?>
						<nav class="settings-sub-tabs" aria-label="<?= settingsHubEsc(settingsHubMainLabel($mainCategory)) ?> Unterbereiche">
							<?php $firstGroup = true; ?>
							<?php foreach ($sections[$mainCategory] as $groupId => $settings): ?>
								<button type="button" class="settings-sub-tab<?= $firstGroup ? ' is-active' : '' ?>"
									data-settings-sub="group-<?= settingsHubEsc($mainCategory . '-' . $groupId) ?>">
									<?= settingsHubEsc($groupLabels[$mainCategory][$groupId]) ?>
									<span><?= count($settings) ?></span>
								</button>
								<?php $firstGroup = false; ?>
							<?php endforeach; ?>
						</nav>
					<?php endif; ?>

					<?php $firstGroup = true; ?>
					<?php foreach ($sections[$mainCategory] as $groupId => $settings): ?>
						<div class="settings-sub-panel<?= ($mainCategory !== 'jobscron' && $firstGroup) ? ' is-active' : '' ?>"
							data-settings-sub-panel="group-<?= settingsHubEsc($mainCategory . '-' . $groupId) ?>">
							<div class="settings-card">
								<div class="settings-card__title">
									<div>
										<i class="fa-solid fa-sliders"></i>
										<span>
											<strong><?= settingsHubEsc($groupLabels[$mainCategory][$groupId]) ?></strong>
											<small><?= count($settings) ?> zugehörige Einstellungen</small>
										</span>
									</div>
								</div>
								<?php if ($groupId === 'live-match'): ?>
									<button type="button" class="btn btn-outline-light" data-live-match-reset>
										<i class="fa-solid fa-arrow-rotate-left"></i> Standardwerte wiederherstellen
									</button>
								<?php endif; ?>
								<?php if ($mainCategory === 'transfermarket' && $groupId === 'meldungen'): ?>
									<div class="settings-callout settings-forum-bridge">
										<strong><i class="fa-solid fa-link"></i> FTG-Transfermarkt-Forum-Bridge</strong>
										<span>WebSoccer-Manager benötigen kein Forumkonto. Neue Beiträge erscheinen im Forum über <b>FTG|Transfermarkt</b> (User-ID 27); der Managername bleibt im Beitrag und im WebSoccer sichtbar.</span>
										<span>Root-Board 11 · Kader 12 · Kauf 14/15 · Leihe 17/18 · Bestätigungen 19/20/21</span>
										<div class="settings-forum-bridge__actions">
											<button class="btn btn-warning" type="submit" name="show" value="configure_transfer_forum" formnovalidate><i class="fa-solid fa-wand-magic-sparkles"></i> FTG-Standardwerte übernehmen</button>
											<button class="btn btn-outline-light" type="submit" name="show" value="test_transfer_forum" formnovalidate><i class="fa-solid fa-plug-circle-check"></i> Verbindung testen</button>
									<button class="btn btn-outline-primary" type="submit" name="show" value="post_test_transfer_forum" formnovalidate onclick="return confirm('Einen klar markierten TEST-Transfer im Forum veröffentlichen?');"><i class="fa-solid fa-flask"></i> Test-Transfer posten</button>
									<button class="btn btn-outline-primary" type="submit" name="show" value="post_test_loan_forum" formnovalidate onclick="return confirm('Eine klar markierte TEST-Leihe im Forum veröffentlichen?');"><i class="fa-solid fa-flask"></i> Test-Leihe posten</button>
									<button class="btn btn-outline-primary" type="submit" name="show" value="post_test_manager_resignation_forum" formnovalidate onclick="return confirm('Einen TEST-Rücktritt im Forum veröffentlichen? Es werden keine Managerdaten verändert.');"><i class="fa-solid fa-flask"></i> Test-Rücktritt posten</button>
									<button class="btn btn-outline-primary" type="submit" name="show" value="post_test_manager_dismissal_forum" formnovalidate onclick="return confirm('Eine TEST-Entlassung im Forum veröffentlichen? Es werden keine Managerdaten verändert.');"><i class="fa-solid fa-flask"></i> Test-Entlassung posten</button>
									<button class="btn btn-outline-primary" type="submit" name="show" value="post_test_club_news_forum" formnovalidate onclick="return confirm('Eine TEST-Vereinsnews im Forum-Board 59 veröffentlichen? Es wird keine WebSoccer-News verändert.');"><i class="fa-solid fa-flask"></i> Test-Vereinsnews posten</button>
									<button class="btn btn-outline-primary" type="submit" name="show" value="post_test_club_takeover_forum" formnovalidate onclick="return confirm('Eine TEST-Vereinsübernahme als Antwort im Thread Freie Vereine veröffentlichen? Es werden keine Vereins- oder Managerdaten verändert.');"><i class="fa-solid fa-flask"></i> Test-Vereinsübernahme posten</button>
									<a class="btn btn-outline-primary" href="https://forum.football-to-glory.de/forum/index.php?board/11-ftg-transfermarkt/" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square"></i> Forum öffnen</a>
										</div>
									</div>
								<?php endif; ?>
								<div class="settings-fields">
									<?php foreach ($settings as $settingId => $settingInfo): ?>
										<?php
											$label = settingsHubSettingLabel($settingId);
           $helpKey='settings_label_'.$settingId.'_help';$hasHelp=hasMessage($helpKey);$help=$hasHelp?strip_tags(getMessage($helpKey)):'';
           $missingHelp=!$hasHelp;$advanced=$mainCategory==='simulation_expert'||preg_match('/debug|trace|expert|weight_/', $settingId);
           $sensitive=preg_match('/password|passwort|secret|token|api_key|execution_key/', $settingId);
           $default=$sensitive?'Geschützter Wert':(isset($settingInfo['default'])?(string)$settingInfo['default']:'Kein Standardwert hinterlegt');
											ob_start();
											if ($settingId === 'formation_ui_formations') {
                                                require_once BASE_FOLDER.'/admin/includes/formation-workspace-settings.php';
                                                echo formationWorkspaceSettingsField($label, getConfig($settingId));
                                            } else {
                                                FormBuilder::createFormGroup($i18n, $settingId, $settingInfo, getConfig($settingId), 'settings_label_', $label);
                                            }
											$fieldHtml = str_replace('Leave a comment here','Text eingeben …',ob_get_clean());
										?>
										<div class="settings-field" data-setting-id="<?=settingsHubEsc($settingId)?>" data-setting-type="<?=settingsHubEsc($settingInfo['type'])?>" data-setting-warning="<?=$missingHelp?'1':'0'?>" data-setting-advanced="<?=$advanced?'1':'0'?>" data-settings-search="<?= settingsHubEsc(mb_strtolower($settingId . ' ' . $label . ' ' . $help . ' ' . settingsHubMainLabel($mainCategory) . ' ' . $groupLabels[$mainCategory][$groupId])) ?>">
											<?= $fieldHtml ?>
           <div class="ac-setting-meta"><details><summary>Hilfe & Wertebereich<?= $missingHelp?' · Beschreibung prüfen':'' ?></summary><p><?=settingsHubEsc($help?:'Für diese Einstellung ist noch keine fachliche Beschreibung im Modul hinterlegt. Die technische Kennung und der vorhandene Datentyp bleiben sichtbar; konkrete Auswirkungen werden nicht erfunden.')?></p><p>Datentyp: <?=settingsHubEsc(array('boolean'=>'Ja/Nein','number'=>'Zahl','percent'=>'Prozent','text'=>'Text','url'=>'Webadresse','email'=>'E-Mail','textarea'=>'Mehrzeiliger Text','selection'=>'Auswahl')[$settingInfo['type']]??$settingInfo['type'])?> · Standard: <?=settingsHubEsc($default)?></p><?php foreach(array('min'=>'Minimum','max'=>'Maximum') as $attr=>$attrLabel)if(isset($settingInfo[$attr])):?><p><?=$attrLabel?>: <?=settingsHubEsc($settingInfo[$attr])?></p><?php endif;?><code><?=settingsHubEsc($settingId)?></code></details><button type="button" class="ac-setting-favorite" data-setting-favorite="<?=settingsHubEsc($settingId)?>" title="Einstellung merken">★</button></div>
										</div>
									<?php endforeach; ?>
								</div>
							</div>
						</div>
						<?php $firstGroup = false; ?>
					<?php endforeach; ?>
				</section>
				<?php $firstMain = false; ?>
			<?php endforeach; ?>

			<div class="settings-savebar">
				<div>
					<strong id="settingsDirtyLabel">Keine ungespeicherten Änderungen</strong>
					<span>Die Änderungen werden erst nach dem Speichern aktiv.</span>
				</div>
				<div>
					<button type="reset" class="btn btn-outline-light"><i class="fa-solid fa-arrow-rotate-left"></i> Zurücksetzen</button>
					<button type="submit" class="btn btn-primary" accesskey="s" title="Alt + S"><i class="fa-regular fa-floppy-disk"></i> Änderungen speichern</button>
				</div>
			</div>
			<div class="settings-card" style="margin-top:18px">
				<h3>Konzept FM – Footer-Seiten</h3>
				<p class="muted">Hier können die öffentlichen Seiten für Team und Partner hinterlegt werden. Leer lassen, um den internen Standardlink zu verwenden.</p>
				<div class="form-group"><label for="blueprint_team_url">Team-Seite URL</label><input class="form-control" type="url" id="blueprint_team_url" name="blueprint_team_url" value="<?= settingsHubEsc(getConfig('blueprint_team_url', '')) ?>" placeholder="https://…/team"></div>
				<div class="form-group"><label for="blueprint_partner_url">Partner-Seite URL</label><input class="form-control" type="url" id="blueprint_partner_url" name="blueprint_partner_url" value="<?= settingsHubEsc(getConfig('blueprint_partner_url', '')) ?>" placeholder="https://…/partner"></div>
			</div>
			<input type="hidden" name="cron_job_id" value="">
		</form>
	</div>
	<script defer src="js/settings-hub.js?v=<?= urlencode((string) @filemtime(BASE_FOLDER . '/admin/js/settings-hub.js')) ?>"></script>
	<?php
} elseif ($show === 'speichern') {
	if ($admin['r_demo']) $err[] = getMessage('validationerror_no_changes_as_demo');
	if (isset($err)) {
		include('validationerror.inc.php');
	} else {
		$newSettings = array();
		$oldSettings = array();
		foreach ($setting as $settingId => $settingData) {
			if (isYouthAcademyDedicatedSetting($settingId)||!array_key_exists($settingId,$acPatch)) continue;
			$oldSettings[$settingId] = (string) getConfig($settingId);
			$value = $acPatch[$settingId];
			if ($settingId === 'webjobexecution_key' && !preg_match('/^[a-f0-9]{64}$/', trim((string) $value))) {
				$value = bin2hex(random_bytes(32));
			}
			$newSettings[$settingId] = $value;
		}
		foreach (array('blueprint_team_url', 'blueprint_partner_url') as $blueprintSetting) {
            if(!array_key_exists($blueprintSetting,$acPatch))continue;
			$oldSettings[$blueprintSetting] = (string) getConfig($blueprintSetting, '');
			$newSettings[$blueprintSetting] = $acPatch[$blueprintSetting];
		}
		try {
			$cf = ConfigFileWriter::getInstance($conf);
			$cf->saveSettings($newSettings);
			foreach ($newSettings as $key => $value) $conf[$key] = $value;
			if (function_exists('opcache_invalidate')) @opcache_invalidate(GLOBAL_CONFIG_FILE, true);
			try {
				if (!class_exists('AdminAuditLogService')) {
					require_once BASE_FOLDER . '/classes/services/AdminAuditLogService.class.php';
				}
				$changedSettings = array();
				foreach ($newSettings as $key => $value) {
					$oldValue = isset($oldSettings[$key]) ? (string) $oldSettings[$key] : '';
					if ($oldValue !== (string) $value) {
						$changedSettings[] = (string) $key;
					}
				}
				AdminAuditLogService::record(
					$db,
					isset($admin['id']) ? (int) $admin['id'] : 0,
					isset($admin['name']) ? (string) $admin['name'] : '',
					'settings.save',
					'settings',
					'all',
					'Systemeinstellungen gespeichert',
					array('setting_count'=>count($newSettings),'changed_settings'=>array_slice($changedSettings,0,80),'changes'=>array_map(function($key)use($oldSettings,$newSettings){$hidden=preg_match('/password|passwort|secret|token|key/',$key);return array('setting'=>$key,'old'=>$hidden?'[geschützt]':mb_substr((string)($oldSettings[$key]??''),0,500),'new'=>$hidden?'[geschützt]':mb_substr((string)$newSettings[$key],0,500));},array_slice($changedSettings,0,80))),
					'warn'
				);
			} catch (Throwable $auditError) {
				// Audit darf das Speichern der Einstellungen nicht blockieren.
			}
			include('success.inc.php');
			echo createWarningMessage(
				getMessage('settings_saved_note_restartjobs'),
				getMessage('settings_saved_note_restartjobs_details')
			);
			echo '<p><a class="btn btn-primary" href="index.php?site=all_settings">Zurück zu den Systemeinstellungen</a></p>';
		} catch (Exception $e) {
			echo createErrorMessage(getMessage('subpage_error_alertbox_title'), $e->getMessage(), true);
		}
	}
}



