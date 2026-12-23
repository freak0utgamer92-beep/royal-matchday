<?php
define('BASE_FOLDER', __DIR__);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function communityOutput($data, $status = 200) {
    http_response_code($status);
    echo json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
try {
    require BASE_FOLDER . '/frontbase.inc.php';
    $uid = (int) $website->getUser()->id;
    if (!$uid) communityOutput(array('error'=>'Bitte zuerst einloggen.'),401);
    if (session_status() !== PHP_SESSION_ACTIVE) session_start();
    if (empty($_SESSION['community_csrf'])) $_SESSION['community_csrf'] = bin2hex(random_bytes(24));
    $action = $_SERVER['REQUEST_METHOD'] === 'POST' ? (string) ($_POST['action'] ?? '') : 'state';
    if ($action !== 'state' && !hash_equals($_SESSION['community_csrf'], (string) ($_POST['csrf'] ?? ''))) communityOutput(array('error'=>'Bitte den Chat neu öffnen.','csrf'=>$_SESSION['community_csrf']),403);
    $service = new CommunityChatService($db, $website);
    $data = $action === 'state' ? $service->state($_GET) : $service->mutate($action, $_POST);
    $data['csrf'] = $_SESSION['community_csrf'];
    communityOutput($data);
} catch (InvalidArgumentException|DomainException $e) {
    communityOutput(array('error'=>$e->getMessage()),422);
} catch (Throwable $e) {
    error_log('Community chat: ' . $e->getMessage());
    if (stripos($e->getMessage(), "doesn't exist") !== false || stripos($e->getMessage(), 'unknown column') !== false) {
        communityOutput(array('error'=>'Bitte im AdminCenter zuerst die Migration 202611050004 für Community Chat 2.0 ausführen.'),503);
    }
    if (stripos($e->getMessage(), 'command denied') !== false) {
        communityOutput(array('error'=>'Chat-Aktion nicht möglich: Der Datenbank fehlen Zugriffsrechte. Bitte die Administration informieren.', 'code'=>'database_permission_denied'),503);
    }
    communityOutput(array('error'=>'Chat derzeit nicht verfügbar. Bitte später erneut versuchen.'),503);
}
