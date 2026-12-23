<?php
/** All new attachments are served through the forum's authenticated access check. */
define('BASE_FOLDER',__DIR__);
require BASE_FOLDER.'/frontbase.inc.php';
header('X-Content-Type-Options: nosniff');header('Cache-Control: private, no-store');
try{
    if(!(int)$website->getUser()->id)throw new InvalidArgumentException('Bitte einloggen.');
    $service=new CommunityForumService($db,$website);$f=$service->downloadAttachment((int)($_GET['id']??0),!empty($_GET['thumb']));
    header('Content-Type: '.$f['mime']);header('Content-Length: '.filesize($f['path']));
    $image=strpos($f['mime'],'image/')===0;
    header("Content-Disposition: ".($image?'inline':'attachment')."; filename=\"download\"; filename*=UTF-8''".rawurlencode($f['name']));
    header("Content-Security-Policy: default-src 'none'; sandbox");readfile($f['path']);
}catch(Throwable $e){http_response_code(403);header('Content-Type: text/plain; charset=utf-8');echo 'Anhang nicht verfügbar.';}
