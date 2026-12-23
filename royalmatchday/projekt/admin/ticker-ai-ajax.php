<?php
/**
 * Standalone AJAX-Endpunkt fuer den KI-Liveticker-Generator.
 * Authentifizierung und CSRF-Prüfung über die AdminCenter-Sitzung.
 */
error_reporting(0);
ini_set('display_errors', '0');
ob_start();

// JSON-Helfer
function ajaxJson($data) {
    ob_end_clean();
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data);
    exit();
}

// POST pruefen
if (($_SERVER['REQUEST_METHOD']??'')!=='POST' || empty($_POST['ajax_generate_one'])) {
    http_response_code(405);
    ajaxJson(array('ok' => false, 'error' => 'Ungueltiger Aufruf.'));
}

define('BASE_FOLDER',__DIR__.'/..');
require __DIR__.'/adminglobal.inc.php';
require_once __DIR__.'/includes/admincenter-workspace.php';

$csrf=$_SESSION['admincenter_csrf']??'';
if (empty($admin) || !empty($admin['r_demo']) || (empty($admin['r_admin']) && empty($admin['r_daten']))
    || $csrf==='' || !AdminCenterWorkspace::actionConfirmed($csrf)) {
    http_response_code(403);
    ajaxJson(array('ok'=>false,'error'=>'Aktion nicht bestätigt oder keine Berechtigung.'));
}
session_write_close();
$mysqli=$db->connection;
if (!AdminCenterWorkspace::query($db,"SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='_ticker_ai_config'")) {
    http_response_code(409);
    ajaxJson(array('ok'=>false,'error'=>'Liveticker-Konfiguration fehlt. Bitte die vorhandene Datenbankmigration prüfen.'));
}

// Hilfsfunktion: Konfigurationswert lesen
function _ajax_getConf($mysqli, $name, $default = '') {
    $stmt = $mysqli->prepare(
        "SELECT `wert` FROM `_ticker_ai_config` WHERE `name` = ? LIMIT 1"
    );
    if (!$stmt) { return $default; }
    $stmt->bind_param('s', $name);
    $stmt->execute();
    $stmt->bind_result($wert);
    $found = $stmt->fetch();
    $stmt->close();
    return ($found && $wert !== null) ? (string) $wert : $default;
}

$ajaxApiKey = _ajax_getConf($mysqli, 'ticker_ai_api_key', '');
$ajaxProv   = _ajax_getConf($mysqli, 'ticker_ai_provider', 'openai');
$ajaxModel  = _ajax_getConf($mysqli, 'ticker_ai_model', '');
$ajaxCode   = trim((string) (isset($_POST['ajax_code'])  ? $_POST['ajax_code']  : ''));
$ajaxCount  = max(3, min(30, (int) (isset($_POST['ajax_count']) ? $_POST['ajax_count'] : 10)));

if ($ajaxCode === '' || $ajaxApiKey === '') {
    ajaxJson(array('ok' => false, 'error' => 'Kein Aktionstyp oder API-Schluessel.'));
}

require_once BASE_FOLDER.'/classes/services/TickerAiTextService.class.php';

if (!class_exists('TickerAiTextService')) {
    ajaxJson(array('ok' => false, 'error' => 'TickerAiTextService konnte nicht geladen werden.'));
}

// Texte generieren
set_time_limit(60);
$ajaxTexts = TickerAiTextService::generateTexts(
    $ajaxCode, $ajaxCount, $ajaxApiKey, $ajaxProv, $ajaxModel, false
);

if (empty($ajaxTexts)) {
    $ajaxRaw = TickerAiTextService::$_lastRawResponse;
    $ajaxDec = json_decode($ajaxRaw, true);
    $ajaxErr = isset($ajaxDec['error']['message'])
        ? (string) $ajaxDec['error']['message']
        : 'Keine Texte generiert. Rohantwort: ' . substr((string)$ajaxRaw, 0, 300);
    ajaxJson(array('ok' => false, 'error' => $ajaxErr));
}

// In spiel_text speichern
$ajaxSaved = 0;
foreach ($ajaxTexts as $ajaxText) {
    $ajaxText = trim((string) $ajaxText);
    if ($ajaxText === '') { continue; }
    $st = $mysqli->prepare('INSERT INTO `spiel_text` (`aktion`, `nachricht`) VALUES (?, ?)');
    if ($st) {
        $st->bind_param('ss', $ajaxCode, $ajaxText);
        $st->execute();
        $ajaxSaved++;
        $st->close();
    }
}

// Neue Gesamtzahl
$ajaxTotal = 0;
$res2 = $mysqli->query(
    "SELECT COUNT(*) AS c FROM `spiel_text` WHERE `aktion` = '"
    . $mysqli->real_escape_string($ajaxCode) . "'"
);
if ($res2) {
    $row = $res2->fetch_assoc();
    $ajaxTotal = (int) $row['c'];
    $res2->free();
}
$mysqli->close();

ajaxJson(array(
    'ok'    => true,
    'saved' => $ajaxSaved,
    'total' => $ajaxTotal,
    'texts' => $ajaxTexts,
));
