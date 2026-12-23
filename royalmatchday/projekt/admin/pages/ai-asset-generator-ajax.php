<?php
if (!defined('BASE_FOLDER')) {
	exit;
}

require_once(BASE_FOLDER . '/classes/services/AiAssetGeneratorService.class.php');

if (session_status() !== PHP_SESSION_ACTIVE && !headers_sent()) {
	@session_start();
}

header('Content-Type: application/json; charset=utf-8');

function aiAssetJson($payload, $statusCode = 200) {
	if (!headers_sent() && $statusCode !== 200) {
		http_response_code($statusCode);
	}
	echo json_encode($payload);
	exit;
}

function aiAssetParam($key, $default = '') {
	return isset($_REQUEST[$key]) ? $_REQUEST[$key] : $default;
}

function aiAssetBoolParam($key, $default = false) {
	if (!isset($_REQUEST[$key])) return $default;
	$value = $_REQUEST[$key];
	return $value === '1' || $value === 1 || $value === true || $value === 'true' || $value === 'on';
}

function aiAssetIdList($value) {
	if (is_array($value)) {
		$list = $value;
	} else {
		$list = preg_split('/\s*,\s*/', (string) $value);
	}
	$ids = array();
	foreach ($list as $id) {
		$id = (int) $id;
		if ($id > 0) $ids[] = $id;
	}
	return array_values(array_unique($ids));
}

if (empty($admin) || empty($admin['r_admin'])) {
	aiAssetJson(array('success' => false, 'message' => 'Keine Berechtigung für den KI-Asset-Generator.'), 403);
}

try {
	$service = new AiAssetGeneratorService($db);
	if (!$service->isInstalled()) {
		aiAssetJson(array('success' => false, 'message' => 'KI-Asset-Generator ist noch nicht installiert. Bitte Migration ausführen.'), 400);
	}

	$action = (string) aiAssetParam('action', '');
	if ($action === '') {
		aiAssetJson(array('success' => false, 'message' => 'Keine Aktion angegeben.'), 400);
	}

	if ($action !== 'entities') {
		$csrf = (string) aiAssetParam('csrf', '');
		if (empty($_SESSION['ai_asset_csrf']) || !hash_equals((string) $_SESSION['ai_asset_csrf'], $csrf)) {
			aiAssetJson(array('success' => false, 'message' => 'Sicherheitsprüfung fehlgeschlagen. Bitte Seite neu laden.'), 403);
		}
	}

	$adminId = 0;
	if (isset($admin) && is_array($admin) && isset($admin['id'])) {
		$adminId = (int) $admin['id'];
	} elseif (isset($_SESSION['userid'])) {
		$adminId = (int) $_SESSION['userid'];
	}

	if ($action === 'entities') {
		$category = (string) aiAssetParam('category', '');
		$search = (string) aiAssetParam('search', '');
		$onlyMissing = aiAssetBoolParam('only_missing', true);
		$limit = max(1, min(300, (int) aiAssetParam('limit', 80)));
		aiAssetJson(array('success' => true, 'entities' => $service->listEntities($category, $onlyMissing, $limit, $search)));
	}

	if ($action === 'save_settings') {
		$service->saveSettings($_POST);
		aiAssetJson(array('success' => true, 'message' => 'KI-Einstellungen gespeichert.'));
	}

	if ($action === 'test_provider') {
		$result = $service->testProvider();
		aiAssetJson(array('success' => true, 'message' => 'Provider erreichbar.', 'result' => $result));
	}

	if ($action === 'create_jobs') {
		$category = (string) aiAssetParam('category', '');
		$ids = aiAssetIdList(aiAssetParam('entity_ids', array()));
		$assetType = (string) aiAssetParam('asset_type', 'portrait');
		$variants = (int) aiAssetParam('variants', 1);
		$options = array(
			'style' => (string) aiAssetParam('style', 'Standard'),
			'palette' => (string) aiAssetParam('palette', ''),
			'transparent' => aiAssetBoolParam('transparent', false),
			'asset_format' => $assetType
		);
		$created = $service->createJobs($category, $ids, $variants, $assetType, $options, $adminId);
		aiAssetJson(array('success' => true, 'message' => $created . ' Job(s) angelegt.', 'created' => $created));
	}

	if ($action === 'process_queue') {
		$max = max(1, min(20, (int) aiAssetParam('max', 10)));
		$processed = 0;
		$results = array();
		for ($i = 0; $i < $max; $i++) {
			$result = $service->processNext();
			if (empty($result['processed'])) {
				break;
			}
			$processed++;
			$results[] = $result;
		}
		aiAssetJson(array('success' => true, 'message' => $processed . ' Job(s) verarbeitet.', 'processed' => $processed, 'results' => $results));
	}

	if ($action === 'approve') {
		$result = $service->approve((int) aiAssetParam('candidate_id', 0), $adminId);
		aiAssetJson(array('success' => true, 'message' => 'Asset übernommen.', 'result' => $result));
	}

	if ($action === 'reject') {
		$service->setCandidateStatus((int) aiAssetParam('candidate_id', 0), 'rejected', $adminId);
		aiAssetJson(array('success' => true, 'message' => 'Asset verworfen.'));
	}

	if ($action === 'regenerate') {
		$raw = (string) aiAssetParam('adjustments', '');
		$adjustments = array();
		foreach (preg_split('/[\r\n,]+/', $raw) as $item) {
			$item = trim($item);
			if ($item !== '') $adjustments[] = $item;
		}
		$result = $service->regenerate((int) aiAssetParam('candidate_id', 0), $adjustments, $adminId);
		aiAssetJson(array('success' => true, 'message' => 'Neu-Generierung wurde vorgemerkt.', 'result' => $result));
	}

	if ($action === 'upload_reference') {
		if (empty($_FILES['file'])) {
			aiAssetJson(array('success' => false, 'message' => 'Keine Datei erhalten.'), 400);
		}
		$result = $service->uploadReference((string) aiAssetParam('category', ''), (string) aiAssetParam('style_group', 'Standard'), (string) aiAssetParam('label', ''), $_FILES['file'], $adminId);
		aiAssetJson(array('success' => true, 'message' => 'Referenzbild gespeichert.', 'result' => $result));
	}

	aiAssetJson(array('success' => false, 'message' => 'Unbekannte Aktion: ' . $action), 400);
} catch (Throwable $e) {
	aiAssetJson(array('success' => false, 'message' => $e->getMessage()), 500);
} catch (Exception $e) {
	aiAssetJson(array('success' => false, 'message' => $e->getMessage()), 500);
}
