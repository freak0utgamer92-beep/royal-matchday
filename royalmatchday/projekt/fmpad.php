<?php
define('BASE_FOLDER',__DIR__);
require BASE_FOLDER.'/frontbase.inc.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');
try {
    if((int)$website->getUser()->id<1){http_response_code(401);throw new InvalidArgumentException('Bitte zuerst einloggen.');}
    if(session_status()!==PHP_SESSION_ACTIVE)session_start();
    if(empty($_SESSION['fmpad_csrf']))$_SESSION['fmpad_csrf']=bin2hex(random_bytes(24));
    $write=$_SERVER['REQUEST_METHOD']==='POST';
    if($write&&!hash_equals($_SESSION['fmpad_csrf'],(string)($_POST['csrf']??''))){http_response_code(403);throw new InvalidArgumentException('Sitzung abgelaufen. fmPad bitte neu öffnen.');}
    $service=new FmPadService($db,$website,$i18n);
    $p=$write?$_POST:$_GET;$action=(string)($p['action']??'bootstrap');
    $out=$write?$service->mutate($action,$p):$service->read($action,$p);
    $out['ok']=true;$out['csrf']=$_SESSION['fmpad_csrf'];
    echo json_encode($out,JSON_INVALID_UTF8_SUBSTITUTE|JSON_UNESCAPED_UNICODE);
}catch(InvalidArgumentException $e){if(http_response_code()<400)http_response_code(422);echo json_encode(array('error'=>$e->getMessage()));}
catch(Throwable $e){error_log('fmPad: '.$e->getMessage());http_response_code(503);echo json_encode(array('error'=>'fmPad-Daten konnten nicht geladen werden. Bitte Migration 202611060001 und die aktivierten Datenquellen prüfen.'));}
