<?php
/**
 * Dedicated JSON endpoint for sidebar global search (no module block cache required).
 */
define('BASE_FOLDER', __DIR__);

require BASE_FOLDER . '/frontbase.inc.php';

header('Content-Type: application/json; charset=utf-8');

header('Cache-Control: private, no-store');

if (($_GET['scope'] ?? '') === 'header') {
    if (!(int)$website->getUser()->id) {
        http_response_code(401);
        echo json_encode(['error'=>'Bitte anmelden.']);
        exit;
    }
    if (session_status() !== PHP_SESSION_ACTIVE) session_start();
    $now = time();
    $rate = (array)($_SESSION['rmd_search_rate'] ?? []);
    $rate = array_values(array_filter($rate, static function ($time) use ($now) {return $time > $now-10;}));
    if (count($rate) >= 30) {
        http_response_code(429);
        session_write_close();
        echo json_encode(['error'=>'Bitte warte einen Moment.']);
        exit;
    }
    $rate[] = $now;
    $_SESSION['rmd_search_rate'] = $rate;
    session_write_close();
    require_once BASE_FOLDER.'/classes/services/RmdHeaderSearch.class.php';
    try {
        echo json_encode(RmdHeaderSearch::search($website,$db,(string)($_GET['query']??''),(int)($_GET['p']??1)), JSON_INVALID_UTF8_SUBSTITUTE|JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        error_log('RMD Suche: '.$e->getMessage());
        http_response_code(503);
        echo json_encode(['error'=>'Die Suche ist derzeit nicht verfügbar.']);
    }
    exit;
}

$items = array();
$query = trim((string) $website->getRequestParameter('query'));
$matches = array();
$labels = array();
$rawLabels = isset($_POST['labels']) ? (string) $_POST['labels'] : '';
if ($rawLabels !== '') {
	$decodedLabels = json_decode($rawLabels, true);
	if (is_array($decodedLabels)) $labels = $decodedLabels;
}

if (strlen($query) >= 2 || count($labels)) {
	$svc = BASE_FOLDER . '/classes/services/GlobalSearchService.class.php';
	if (is_file($svc)) {
		require_once $svc;
	}
	try {
		if (class_exists('GlobalSearchService')) {
			if (count($labels)) {
				$matches = GlobalSearchService::resolveExactLabels($website, $db, $labels, 200);
			} else {
				$items = GlobalSearchService::search($website, $db, $query, GlobalSearchService::MAX_RESULTS);
			}
		}
	} catch (Exception $e) {
		$items = array();
		$matches = array();
	}
}

echo json_encode(array('items' => $items, 'matches' => $matches), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
