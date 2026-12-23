<?php

define('BASE_FOLDER', __DIR__);
require(BASE_FOLDER . '/frontbase.inc.php');

header('Content-type: application/json; charset=utf-8');

function managerPhoneOutput(array $payload, $status = 200) {
	http_response_code($status);
	echo json_encode($payload);
	exit;
}

try {
	$userId = (int) $website->getUser()->id;
	if ($userId < 1) managerPhoneOutput(array('ok' => false, 'error' => 'Bitte zuerst einloggen.'), 401);

	if (session_status() !== PHP_SESSION_ACTIVE) @session_start();
	if (empty($_SESSION['manager_phone_csrf'])) {
		$_SESSION['manager_phone_csrf'] = bin2hex(random_bytes(24));
	}
	$action = isset($_REQUEST['action']) ? trim((string) $_REQUEST['action']) : 'list';
	if ($action !== 'list') {
		$token = isset($_POST['csrf']) ? (string) $_POST['csrf'] : '';
		if (!hash_equals((string) $_SESSION['manager_phone_csrf'], $token)) {
			managerPhoneOutput(array('ok' => false, 'error' => 'Sitzung abgelaufen. Bitte das Handy neu oeffnen.'), 403);
		}
	}

	if ($action === 'list') {
		$view = isset($_GET['view']) ? (string) $_GET['view'] : 'open';
		$data = ManagerPhoneService::listTasks($db, $userId, $view);
		$currentClubId = (int) $website->getUser()->getClubId($website, $db);
		$data['context'] = ManagerPhoneService::getManagerContext($db, $currentClubId, $website->getUser()->username);
		$data['home'] = ManagerPhoneService::getHomeData($db, $userId, $currentClubId);
		$data['notes'] = ManagerPhoneService::listNotes($db, $userId);
		$data['more'] = ManagerPhoneService::getMoreData($db, $userId);
		$data['ok'] = true;
		$data['csrf'] = $_SESSION['manager_phone_csrf'];
		managerPhoneOutput($data);
	}

	$clubId = (int) $website->getUser()->getClubId($website, $db);
	if ($action === 'save') {
		$id = ManagerPhoneService::saveTask($db, $userId, $_POST, $clubId);
		managerPhoneOutput(array('ok' => true, 'id' => $id));
	}
	if ($action === 'toggle') {
		ManagerPhoneService::toggleTask($db, $userId, isset($_POST['id']) ? $_POST['id'] : 0, !empty($_POST['done']));
		managerPhoneOutput(array('ok' => true));
	}
	if ($action === 'delete') {
		ManagerPhoneService::deleteItem($db, $userId, isset($_POST['type']) ? $_POST['type'] : 'task', isset($_POST['id']) ? $_POST['id'] : 0);
		managerPhoneOutput(array('ok' => true));
	}
	if ($action === 'save-note') {
		$id = ManagerPhoneService::saveNote($db, $userId, $_POST);
		managerPhoneOutput(array('ok' => true, 'id' => $id));
	}
	if ($action === 'pin-note') {
		ManagerPhoneService::pinNote($db, $userId, isset($_POST['id']) ? $_POST['id'] : 0, !empty($_POST['pinned']));
		managerPhoneOutput(array('ok' => true));
	}
	if ($action === 'note-to-task') {
		$id = ManagerPhoneService::noteToTask($db, $userId, isset($_POST['id']) ? $_POST['id'] : 0, $clubId);
		managerPhoneOutput(array('ok' => true, 'id' => $id));
	}
	if ($action === 'restore') {
		ManagerPhoneService::restoreItem($db, $userId, isset($_POST['type']) ? $_POST['type'] : 'task', isset($_POST['id']) ? $_POST['id'] : 0);
		managerPhoneOutput(array('ok' => true));
	}
	if ($action === 'save-settings') {
		ManagerPhoneService::saveSettings($db, $userId, $_POST);
		managerPhoneOutput(array('ok' => true));
	}
	managerPhoneOutput(array('ok' => false, 'error' => 'Unbekannte Aktion.'), 400);
} catch (InvalidArgumentException $e) {
	managerPhoneOutput(array('ok' => false, 'error' => $e->getMessage()), 422);
} catch (Exception $e) {
	managerPhoneOutput(array('ok' => false, 'error' => $e->getMessage()), 500);
}
