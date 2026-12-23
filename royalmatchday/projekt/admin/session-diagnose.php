<?php
/**
 * Temporäre Session-/Cookie-Diagnose für das Admin-Backend.
 *
 * 1) Per FTP/Texteditor im Ordner admin/ eine Datei anlegen (eine Zeile, zufällige Zeichenkette):
 *    • .session_diag_secret  oder  session_diag_secret.txt (falls „Punkt-Dateien“ am FTP schwer sind)
 * 2) Im Browser aufrufen: …/admin/session-diagnose.php?k=DEIN_GEHEIMNIS
 * 3) Ausgabe an Support/Entwickler schicken, dann diese PHP-Datei UND .session_diag_secret wieder löschen.
 */
define('BASE_FOLDER', __DIR__ . '/..');
if (!defined('OWSPRO_ADMIN_SESSION')) {
	define('OWSPRO_ADMIN_SESSION', true);
}

// Mögliche Pfade: direkt in admin/, plus eine Ebene darüber (falls beim Upload versehentlich in websoccer/ gelegt).
$secretCandidates = array(
	__DIR__ . DIRECTORY_SEPARATOR . '.session_diag_secret',
	__DIR__ . DIRECTORY_SEPARATOR . 'session_diag_secret.txt',
	dirname(__DIR__) . DIRECTORY_SEPARATOR . 'session_diag_secret.txt',
	dirname(__DIR__) . DIRECTORY_SEPARATOR . '.session_diag_secret',
);
$usedSecretPath = '';
$expected = '';
foreach ($secretCandidates as $path) {
	if (is_readable($path)) {
		$raw = (string) file_get_contents($path);
		$expected = trim($raw, " \t\n\r\0\x0B");
		if ($expected !== '') {
			$usedSecretPath = $path;
			break;
		}
	}
}
$given = isset($_GET['k']) ? trim((string) $_GET['k']) : '';

header('Content-Type: text/plain; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

$secretOk = ($expected !== '' && $given !== '' && strlen($expected) === strlen($given) && hash_equals($expected, $given));
if (!$secretOk) {
	http_response_code(403);
	echo "Zugriff verweigert — das Geheimnis passt nicht oder fehlt.\n\n";

	echo "--- Wo PHP nach der Datei sucht (FTP muss GENAU hier hin) ---\n";
	echo "Ordner dieser Diagnose (__DIR__):\n  " . __DIR__ . "\n";
	echo "Diese PHP-Datei:\n  " . __FILE__ . "\n";
	if (function_exists('realpath')) {
		$rp = @realpath(__DIR__);
		if ($rp) {
			echo "realpath(__DIR__):\n  {$rp}\n";
		}
	}
	echo "Im FTP-Client: in den Ordner wechseln, in dem auch session-diagnose.php liegt,\n";
	echo "dort session_diag_secret.txt hochladen (nicht nur lokal anlegen).\n\n";

	echo "--- Was der Server sieht ---\n";
	foreach ($secretCandidates as $path) {
		$bn = basename($path);
		echo "Datei „{$bn}“: ";
		if (!file_exists($path)) {
			echo "existiert nicht unter\n  {$path}\n";
		} elseif (!is_readable($path)) {
			echo "existiert, ist aber nicht lesbar (Rechte?). Pfad:\n  {$path}\n";
		} else {
			$len = (int) @filesize($path);
			$inside = trim((string) file_get_contents($path));
			echo "existiert, Größe {$len} Bytes, nach trim Länge " . strlen($inside) . " Zeichen\n";
		}
	}

	echo "\n--- URL prüfen ---\n";
	echo "Parameter ?k= muss exakt dem Inhalt der Secret-Datei entsprechen (kein Leerzeichen am Ende).\n";
	echo "Beispiel: …/admin/session-diagnose.php?k=MeinGeheimwort\n";
	if ($given === '') {
		echo "Aktuell: Parameter „k“ fehlt oder ist leer.\n";
	} elseif ($expected === '') {
		echo "Aktuell: Secret-Datei fehlt oder ist leer — bitte eine der beiden Dateien mit einer Zeile Text anlegen.\n";
	} else {
		echo "Aktuell: Parameter „k“ ist gesetzt, stimmt aber nicht mit der Datei überein.\n";
	}

	echo "\n--- Anleitung ---\n";
	echo "1) Im Ordner admin/ (dort wo auch session-diagnose.php liegt) per FTP eine Datei anlegen:\n";
	echo "   • .session_diag_secret  ODER  session_diag_secret.txt\n";
	echo "2) Genau eine Zeile ohne Anführungszeichen, z.B.: MeinGeheimwort2026\n";
	echo "3) Aufrufen: …/admin/session-diagnose.php?k=MeinGeheimwort2026\n";
	echo "4) Danach beide Secret-Dateien und session-diagnose.php wieder löschen.\n";
	exit;
}

require_once BASE_FOLDER . '/admin/config/global.inc.php';

$lines = array();
$lines[] = '=== owsPro Admin Session-Diagnose ===';
$lines[] = 'Zeit (Server): ' . date('c');
$lines[] = 'PHP: ' . PHP_VERSION;
$lines[] = '';
$lines[] = '--- Request ---';
$lines[] = 'REQUEST_URI: ' . (isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '');
$lines[] = 'HTTP_HOST: ' . (isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '');
$lines[] = 'HTTPS: ' . (isset($_SERVER['HTTPS']) ? (string) $_SERVER['HTTPS'] : '(nicht gesetzt)');
$lines[] = 'SERVER_PORT: ' . (isset($_SERVER['SERVER_PORT']) ? (string) $_SERVER['SERVER_PORT'] : '');
$lines[] = 'HTTP_X_FORWARDED_PROTO: ' . (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) ? (string) $_SERVER['HTTP_X_FORWARDED_PROTO'] : '(nicht gesetzt)');
$lines[] = 'SCRIPT_NAME: ' . (isset($_SERVER['SCRIPT_NAME']) ? (string) $_SERVER['SCRIPT_NAME'] : '');
$lines[] = '';
$lines[] = '--- Cookie / Session ---';
$lines[] = 'CookieHelper::isHttpsConnection(): ' . (CookieHelper::isHttpsConnection() ? 'true' : 'false');
if (function_exists('getConfig')) {
	try {
		$lines[] = 'trust_forwarded_https_proto (Config): ' . getConfig('trust_forwarded_https_proto', '0');
	} catch (Throwable $e) {
		$lines[] = 'trust_forwarded_https_proto: (getConfig Fehler)';
	}
	try {
		$lines[] = 'context_root: ' . getConfig('context_root', '');
	} catch (Throwable $e) {
		$lines[] = 'context_root: (getConfig Fehler)';
	}
}
$lines[] = 'session_name(): ' . session_name();
$lines[] = 'session_id(): ' . session_id();
$lines[] = 'session_status: ' . session_status();
$lines[] = 'HTTP_COOKIE (gekürzt wenn sehr lang):';
$ck = isset($_SERVER['HTTP_COOKIE']) ? (string) $_SERVER['HTTP_COOKIE'] : '';
$lines[] = (strlen($ck) > 500) ? (substr($ck, 0, 500) . '…') : ($ck === '' ? '(leer)' : $ck);
$lines[] = '';
$lines[] = '$_SESSION (Schlüssel + Typen, keine Passwörter):';
if (!isset($_SESSION) || !is_array($_SESSION)) {
	$lines[] = '(keine Session-Daten)';
} else {
	foreach ($_SESSION as $k => $v) {
		$lines[] = '  ' . $k . ' => ' . gettype($v) . ' ' . (is_scalar($v) ? var_export($v, true) : '(nicht-skalär)');
	}
}
$lines[] = '';
$lines[] = 'SecurityUtil::isAdminLoggedIn(): ' . (SecurityUtil::isAdminLoggedIn() ? 'JA' : 'NEIN');

// Optional: letzte Session-Zeile in DB (gleiche session_id)
if (isset($db) && $db instanceof DbConnection) {
	$sid = session_id();
	if (strlen($sid)) {
		try {
			$res = $db->querySelect('expires, LEFT(session_data,200) AS preview', 'session', 'session_id = \'%s\'', array($sid), 1);
			$row = $res->fetch_array();
			$res->free();
			$lines[] = '';
			$lines[] = '--- DB session (nur diese session_id) ---';
			if ($row) {
				$lines[] = 'expires: ' . $row['expires'] . ' | now+offset: ' . getNowAsTimestamp();
				$lines[] = 'session_data (Anfang): ' . str_replace(array("\r", "\n"), ' ', (string) $row['preview']);
			} else {
				$lines[] = '(keine Zeile für diese session_id – Cookie evtl. neu oder noch nicht geschrieben)';
			}
		} catch (Throwable $e) {
			$lines[] = '';
			$lines[] = 'DB session lookup Fehler: ' . $e->getMessage();
		}
	}
}

$lines[] = '';
$lines[] = '=== Ende (Datei session-diagnose.php und .session_diag_secret löschen) ===';
echo implode("\n", $lines);
