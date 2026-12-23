<?php
define('BASE_FOLDER',__DIR__);
$token=$_GET['photo']??null;
if (!is_string($token)||!preg_match('/^[0-9a-f]{48}$/D',$token)) {
    http_response_code(404);
    exit;
}
ob_start();
try {
    require BASE_FOLDER.'/admin/config/global.inc.php';
    if (session_status()===PHP_SESSION_ACTIVE) session_write_close();
    $row=FmtvAwardPortrait::ready($db)
        ? (FmtvService::rows($db,'SELECT image FROM fmtv_award_portrait WHERE token=?',[$token])[0]??null) : null;
} catch (Throwable $e) {
    error_log('fmTV Award-Foto: '.$e->getMessage());
    http_response_code(503);
    return;
} finally {
    ob_end_clean();
}
if (!$row) {
    http_response_code(404);
    exit;
}
header('Content-Type: image/webp');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=86400');
echo $row['image'];
