<?php
define('BASE_FOLDER', __DIR__);
require BASE_FOLDER . '/frontbase.inc.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function forumOutput($data, $status = 200) {
    http_response_code($status);
    echo json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    if (!(int) $website->getUser()->id) forumOutput(array('error' => 'Bitte zuerst einloggen.'), 401);
    if (session_status() !== PHP_SESSION_ACTIVE) session_start();
    if (empty($_SESSION['community_forum_csrf'])) $_SESSION['community_forum_csrf'] = bin2hex(random_bytes(24));
    $isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
    $action = $isPost ? (string) ($_POST['action'] ?? '') : 'state';
    if ($isPost && !hash_equals((string) $_SESSION['community_forum_csrf'], (string) ($_POST['csrf'] ?? ''))) forumOutput(array('error' => 'Bitte das Forum neu öffnen.'), 403);
    $bucket=$action==='upload'?'upload':($action==='save-editor-draft'?'draft':((!$isPost&&($_GET['view']??'')==='mention-search')?'mention':''));
    if($bucket!==''){$limit=$bucket==='upload'?30:($bucket==='draft'?40:120);$key='forum_rate_'.$bucket.'_'.(int)$website->getUser()->id;$now=time();$rate=$_SESSION[$key]??array('start'=>$now,'count'=>0);if($now-$rate['start']>=60)$rate=array('start'=>$now,'count'=>0);if(++$rate['count']>$limit)forumOutput(array('error'=>'Zu viele Anfragen. Bitte kurz warten.'),429);$_SESSION[$key]=$rate;}
    $service = new CommunityForumService($db, $website);
    $data = $action === 'state' ? $service->state($_GET) : ($action === 'upload' ? $service->upload($_POST, $_FILES) : $service->mutate($action, $_POST));
    $data['csrf'] = $_SESSION['community_forum_csrf'];
    forumOutput($data);
} catch (InvalidArgumentException $e) {
    forumOutput(array('error' => $e->getMessage()), 422);
} catch (Throwable $e) {
    $reference=PageDiagnosticsHelper::logError($e,'forum/'.($isPost?'aktion':'ansicht'));
    forumOutput(array('error' => 'Forum-Aktion derzeit nicht verfügbar. Fehlerreferenz '.$reference.'.'), 503);
}
