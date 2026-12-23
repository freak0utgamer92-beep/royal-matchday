<?php
require_once BASE_FOLDER.'/classes/services/FmtvAwardTestStudio.class.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
try {
    $allowed = !empty($admin['r_admin']) && empty($admin['r_demo']);
    if (!$allowed || $_SERVER['REQUEST_METHOD']!=='POST' || !is_string($_POST['csrf']??null)
        || !hash_equals($_SESSION['fmtv_admin_token']??'',$_POST['csrf']) || $_POST['csrf']==='') {
        http_response_code(403);
        throw new InvalidArgumentException('Das Award-Teststudio benötigt eine gültige Admin-Sitzung.');
    }
    $data = isset($_POST['roster_search']) ? FmtvAwardTestStudio::players($db,true,$_POST)
        : (isset($_POST['scope']) ? FmtvAwardTestStudio::preview($db,true,$_POST) : FmtvAwardTestStudio::options($db,true));
    echo RmdAwardCeremony::encode($data);
} catch (InvalidArgumentException $exception) {
    if (http_response_code()!==403) http_response_code(400);
    echo RmdAwardCeremony::encode(['error'=>$exception->getMessage()]);
} catch (Throwable $exception) {
    error_log('fmTV Award-Teststudio: '.$exception->getMessage());
    http_response_code(500);
    echo RmdAwardCeremony::encode(['error'=>'Die Testübertragung konnte nicht vorbereitet werden.']);
}

