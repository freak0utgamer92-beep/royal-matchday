<?php
/**
 * Doppelte IP-Adressen: User mit gleicher gespeicherter IP, zugehörige Vereine.
 * Zusätzlich: Benutzer mit mehreren Vereinen; optional Verlaufs-Log der Login-IPs.
 * Admin: ?site=duplicate-ip-users
 *
 * Datenbasis: Tabelle `user` (Felder ip, ip_time). Verein: aktiver Manager =
 * COALESCE(NULLIF(user_id_actual,0), user_id).
 */
if (!$admin['r_admin']) {
	echo '<p>' . getMessage('error_access_denied') . '</p>';
	exit;
}

$mainTitle = getMessage('duplicate_ip_users_navlabel');

echo '<h1>' . escapeOutput($mainTitle) . '</h1>';
echo '<p class="text-muted">' . escapeOutput(getMessage('duplicate_ip_users_intro')) . '</p>';

if (!isset($db) || !is_object($db) || !isset($db->connection)) {
	echo createErrorMessage(getMessage('alert_error_title'), 'DB', true);
	return;
}

$conn = $db->connection;

/**
 * Letzte maxBytes aus einer Textdatei lesen (für Log-Tail).
 */
function duplicate_ip_users_tail_file($path, $maxBytes = 5242880) {
	if (!is_readable($path)) {
		return '';
	}
	$size = @filesize($path);
	if ($size === false || $size < 1) {
		return '';
	}
	$start = ($size > $maxBytes) ? ($size - $maxBytes) : 0;
	$data = @file_get_contents($path, false, null, $start);
	if ($data === false) {
		return '';
	}
	if ($start > 0) {
		$p = strpos($data, "\n");
		if ($p !== false) {
			$data = substr($data, $p + 1);
		}
	}
	return $data;
}

/**
 * Zeitstempel für Admin-Anzeige oder Gedankenstrich.
 */
function duplicate_ip_users_format_ts($ts) {
	$ts = (int) $ts;
	if ($ts < 1) {
		return '–';
	}
	if (function_exists('getFormattedDatetime')) {
		return getFormattedDatetime($ts);
	}
	return date('d.m.Y H:i', $ts);
}

/**
 * Registrierung, letzte Aktivität, gespeicherte IP (inkl. ip_time).
 */
function duplicate_ip_users_print_profile_times($u) {
	$reg = duplicate_ip_users_format_ts((int) ($u['datum_anmeldung'] ?? 0));
	$lo = duplicate_ip_users_format_ts((int) ($u['lastonline'] ?? 0));
	echo '<br><small>' . escapeOutput(getMessage('duplicate_ip_users_registration_date')) . ': ' . escapeOutput($reg) . '</small>';
	echo '<br><small>' . escapeOutput(getMessage('duplicate_ip_users_last_online')) . ': ' . escapeOutput($lo) . '</small>';
	$ip = trim((string) ($u['ip'] ?? ''));
	$ipt = (int) ($u['ip_time'] ?? 0);
	$ipDisp = $ip !== '' ? $ip : '–';
	echo '<br><small>' . escapeOutput(getMessage('duplicate_ip_users_stored_ip')) . ': ' . escapeOutput($ipDisp);
	if ($ipt > 0) {
		echo ' <span class="text-muted">(' . escapeOutput(duplicate_ip_users_format_ts($ipt)) . ')</span>';
	}
	echo '</small>';
}

// --- 1. Aktuelle user.ip mit Duplikaten
$sqlDup = "SELECT TRIM(ip) AS ip_norm, COUNT(*) AS cnt
	FROM `user`
	WHERE ip IS NOT NULL AND TRIM(ip) <> ''
	GROUP BY TRIM(ip)
	HAVING COUNT(*) > 1
	ORDER BY cnt DESC, ip_norm ASC";

$resDup = @$conn->query($sqlDup);
if (!$resDup) {
	echo createErrorMessage(getMessage('alert_error_title'), escapeOutput($conn->error), true);
	return;
}

$duplicateIps = array();
while ($row = $resDup->fetch_assoc()) {
	$duplicateIps[] = array(
		'ip' => (string) ($row['ip_norm'] ?? ''),
		'cnt' => (int) ($row['cnt'] ?? 0),
	);
}
$resDup->free();

echo '<h2>' . escapeOutput(getMessage('duplicate_ip_users_section_current_ip')) . '</h2>';

if (empty($duplicateIps)) {
	echo createInfoMessage(getMessage('duplicate_ip_users_empty_title'), getMessage('duplicate_ip_users_empty_body'), true);
} else {
	$sqlUsers = "SELECT u.id, u.nick, u.email, u.status, u.ip, u.ip_time, u.datum_anmeldung, u.lastonline,
		v.id AS verein_id, v.name AS verein_name, v.team_type, v.is_reserve
	FROM `user` u
	LEFT JOIN `verein` v ON COALESCE(NULLIF(v.user_id_actual, 0), v.user_id) = u.id
	WHERE TRIM(u.ip) IN (" . implode(',', array_map(function ($ip) use ($conn) {
		return "'" . $conn->real_escape_string($ip) . "'";
	}, array_column($duplicateIps, 'ip'))) . ")
	ORDER BY TRIM(u.ip) ASC, u.id ASC, v.id ASC";

	$resU = @$conn->query($sqlUsers);
	if (!$resU) {
		echo createErrorMessage(getMessage('alert_error_title'), escapeOutput($conn->error), true);
		return;
	}

	$byIp = array();
	while ($row = $resU->fetch_assoc()) {
		$ipKey = trim((string) ($row['ip'] ?? ''));
		if ($ipKey === '') {
			continue;
		}
		if (!isset($byIp[$ipKey])) {
			$byIp[$ipKey] = array();
		}
		$uid = (int) ($row['id'] ?? 0);
		if (!isset($byIp[$ipKey][$uid])) {
			$byIp[$ipKey][$uid] = array(
				'user' => $row,
				'clubs' => array(),
			);
		}
		$vid = (int) ($row['verein_id'] ?? 0);
		if ($vid > 0) {
			$clubLabel = (string) ($row['verein_name'] ?? '') . ' (ID ' . $vid . ')';
			$tt = (string) ($row['team_type'] ?? 'first');
			if ($tt !== 'first' || (int) ($row['is_reserve'] ?? 0) === 1) {
				$clubLabel .= ' [' . $tt . ']';
			}
			$byIp[$ipKey][$uid]['clubs'][$vid] = $clubLabel;
		}
	}
	$resU->free();

	echo '<table class="table table-bordered table-striped table-hover">';
	echo '<thead><tr>';
	echo '<th>' . escapeOutput(getMessage('duplicate_ip_users_col_ip')) . '</th>';
	echo '<th>' . escapeOutput(getMessage('duplicate_ip_users_col_accounts')) . '</th>';
	echo '<th>' . escapeOutput(getMessage('duplicate_ip_users_col_users_clubs')) . '</th>';
	echo '</tr></thead><tbody>';

	foreach ($duplicateIps as $dip) {
		$ip = $dip['ip'];
		$cnt = $dip['cnt'];
		if (!isset($byIp[$ip])) {
			continue;
		}
		echo '<tr>';
		echo '<td><strong>' . escapeOutput($ip) . '</strong><br><small class="text-muted">' . (int) $cnt . ' ' . escapeOutput(getMessage('duplicate_ip_users_accounts')) . '</small></td>';

		$userRows = $byIp[$ip];
		echo '<td>' . count($userRows) . '</td>';

		echo '<td><ul class="mb-0">';
		foreach ($userRows as $uid => $pack) {
			$u = $pack['user'];
			$st = (string) ($u['status'] ?? '0');
			$stLabel = getMessage('duplicate_ip_users_status_' . $st);
			if (strpos($stLabel, 'duplicate_ip_users_status_') === 0) {
				$stLabel = 'status=' . $st;
			}
			echo '<li class="mb-2">';
			echo '<strong>' . escapeOutput((string) ($u['nick'] ?? '')) . '</strong>';
			echo ' <small class="text-muted">(User-ID ' . (int) $uid . ')</small>';
			echo '<br><small>' . escapeOutput(getMessage('duplicate_ip_users_email')) . ': ' . escapeOutput((string) ($u['email'] ?? '')) . '</small>';
			echo '<br><small>' . escapeOutput(getMessage('duplicate_ip_users_status')) . ': ' . escapeOutput($stLabel) . '</small>';
			duplicate_ip_users_print_profile_times($u);

			$clubs = $pack['clubs'];
			if (empty($clubs)) {
				echo '<br><small class="text-warning">' . escapeOutput(getMessage('duplicate_ip_users_no_club')) . '</small>';
			} else {
				echo '<br><small><strong>' . escapeOutput(getMessage('duplicate_ip_users_clubs')) . ':</strong> ';
				echo escapeOutput(implode('; ', $clubs));
				echo '</small>';
			}
			echo '</li>';
		}
		echo '</ul></td>';
		echo '</tr>';
	}

	echo '</tbody></table>';
}

// --- 2. Mehrere Vereine pro Benutzer
echo '<h2>' . escapeOutput(getMessage('duplicate_ip_users_section_multi')) . '</h2>';
echo '<p class="text-muted">' . escapeOutput(getMessage('duplicate_ip_users_multi_intro')) . '</p>';

$sqlMulti = "SELECT u.id, u.nick, u.email, u.status, u.ip, u.ip_time, u.datum_anmeldung, u.lastonline,
		v.id AS verein_id, v.name AS verein_name, v.team_type, v.is_reserve,
		gc.club_cnt
	FROM (
		SELECT t.mgr AS uid, COUNT(*) AS club_cnt
		FROM (
			SELECT COALESCE(NULLIF(v2.user_id_actual, 0), NULLIF(v2.user_id, 0)) AS mgr
			FROM `verein` v2
		) t
		WHERE t.mgr IS NOT NULL AND t.mgr > 0
		GROUP BY t.mgr
		HAVING COUNT(*) > 1
	) gc
	INNER JOIN `user` u ON u.id = gc.uid
	LEFT JOIN `verein` v ON COALESCE(NULLIF(v.user_id_actual, 0), v.user_id) = u.id
	ORDER BY gc.club_cnt DESC, u.id ASC, v.id ASC";

$resM = @$conn->query($sqlMulti);
if (!$resM) {
	echo createErrorMessage(getMessage('alert_error_title'), escapeOutput($conn->error), true);
	return;
}

$multiByUser = array();
while ($row = $resM->fetch_assoc()) {
	$uid = (int) ($row['id'] ?? 0);
	if ($uid < 1) {
		continue;
	}
	if (!isset($multiByUser[$uid])) {
		$multiByUser[$uid] = array(
			'user' => $row,
			'club_cnt' => (int) ($row['club_cnt'] ?? 0),
			'clubs' => array(),
		);
	}
	$vid = (int) ($row['verein_id'] ?? 0);
	if ($vid > 0) {
		$clubLabel = (string) ($row['verein_name'] ?? '') . ' (ID ' . $vid . ')';
		$tt = (string) ($row['team_type'] ?? 'first');
		if ($tt !== 'first' || (int) ($row['is_reserve'] ?? 0) === 1) {
			$clubLabel .= ' [' . $tt . ']';
		}
		$multiByUser[$uid]['clubs'][$vid] = $clubLabel;
	}
}
$resM->free();

if (empty($multiByUser)) {
	echo createInfoMessage('', getMessage('duplicate_ip_users_multi_empty'), true);
} else {
	echo '<table class="table table-bordered table-striped table-hover">';
	echo '<thead><tr>';
	echo '<th>' . escapeOutput(getMessage('duplicate_ip_users_multi_col_user')) . '</th>';
	echo '<th>' . escapeOutput(getMessage('duplicate_ip_users_multi_col_count')) . '</th>';
	echo '<th>' . escapeOutput(getMessage('duplicate_ip_users_multi_col_clubs')) . '</th>';
	echo '</tr></thead><tbody>';
	foreach ($multiByUser as $uid => $pack) {
		$u = $pack['user'];
		$st = (string) ($u['status'] ?? '0');
		$stLabel = getMessage('duplicate_ip_users_status_' . $st);
		if (strpos($stLabel, 'duplicate_ip_users_status_') === 0) {
			$stLabel = 'status=' . $st;
		}
		echo '<tr>';
		echo '<td><strong>' . escapeOutput((string) ($u['nick'] ?? '')) . '</strong>';
		echo ' <small class="text-muted">(User-ID ' . (int) $uid . ')</small>';
		echo '<br><small>' . escapeOutput((string) ($u['email'] ?? '')) . '</small>';
		echo '<br><small>' . escapeOutput(getMessage('duplicate_ip_users_status')) . ': ' . escapeOutput($stLabel) . '</small>';
		duplicate_ip_users_print_profile_times($u);
		echo '</td>';
		echo '<td>' . (int) $pack['club_cnt'] . '</td>';
		echo '<td><small>' . escapeOutput(implode('; ', $pack['clubs'])) . '</small></td>';
		echo '</tr>';
	}
	echo '</tbody></table>';
}

// --- 3. Verlaufs-Log (generated/user_login_ip.log)
echo '<h2>' . escapeOutput(getMessage('duplicate_ip_users_section_history')) . '</h2>';
echo '<p class="text-muted">' . escapeOutput(getMessage('duplicate_ip_users_history_intro')) . '</p>';

$logPath = dirname(__FILE__) . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'generated' . DIRECTORY_SEPARATOR . 'user_login_ip.log';
$logTail = duplicate_ip_users_tail_file($logPath);

if ($logTail === '') {
	echo createInfoMessage('', getMessage('duplicate_ip_users_history_empty_file'), true);
} else {
	$ipToUids = array();
	foreach (explode("\n", $logTail) as $line) {
		$line = trim($line);
		if ($line === '') {
			continue;
		}
		$parts = explode("\t", $line);
		if (count($parts) < 2) {
			continue;
		}
		$uid = (int) $parts[0];
		$ip = trim((string) $parts[1]);
		if ($uid < 1 || $ip === '') {
			continue;
		}
		if (!isset($ipToUids[$ip])) {
			$ipToUids[$ip] = array();
		}
		$ipToUids[$ip][$uid] = true;
	}
	$dupLogIps = array();
	foreach ($ipToUids as $ip => $uids) {
		if (count($uids) > 1) {
			$dupLogIps[] = $ip;
		}
	}
	sort($dupLogIps);

	if (empty($dupLogIps)) {
		echo createInfoMessage('', getMessage('duplicate_ip_users_history_empty'), true);
	} else {
		$idsFlat = array();
		foreach ($dupLogIps as $dip) {
			foreach ($ipToUids[$dip] as $uid => $_) {
				$idsFlat[(int) $uid] = true;
			}
		}
		$idList = implode(',', array_map('intval', array_keys($idsFlat)));

		$userRows = array();
		if ($idList !== '') {
			$sqlU = "SELECT id, nick, email, status, ip, ip_time, datum_anmeldung, lastonline FROM `user` WHERE id IN (" . $idList . ")";
			$resU2 = @$conn->query($sqlU);
			if ($resU2) {
				while ($ur = $resU2->fetch_assoc()) {
					$userRows[(int) $ur['id']] = $ur;
				}
				$resU2->free();
			}
		}

		echo '<table class="table table-bordered table-striped table-hover">';
		echo '<thead><tr>';
		echo '<th>' . escapeOutput(getMessage('duplicate_ip_users_history_col_ip')) . '</th>';
		echo '<th>' . escapeOutput(getMessage('duplicate_ip_users_col_users_clubs')) . '</th>';
		echo '</tr></thead><tbody>';
		foreach ($dupLogIps as $ip) {
			echo '<tr>';
			echo '<td><strong>' . escapeOutput($ip) . '</strong></td>';
			echo '<td><ul class="mb-0">';
			foreach (array_keys($ipToUids[$ip]) as $uid) {
				$uid = (int) $uid;
				$u = isset($userRows[$uid]) ? $userRows[$uid] : null;
				if ($u) {
					echo '<li class="mb-2"><strong>' . escapeOutput((string) ($u['nick'] ?? '')) . '</strong>';
					echo ' <small class="text-muted">(User-ID ' . $uid . ')</small>';
					echo '<br><small>' . escapeOutput((string) ($u['email'] ?? '')) . '</small>';
					duplicate_ip_users_print_profile_times($u);
					echo '</li>';
				} else {
					echo '<li>User-ID ' . (int) $uid . '</li>';
				}
			}
			echo '</ul></td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
	}
}
