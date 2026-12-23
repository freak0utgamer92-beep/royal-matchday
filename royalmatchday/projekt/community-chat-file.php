<?php
define('BASE_FOLDER',__DIR__);
try {
    require BASE_FOLDER.'/frontbase.inc.php';
    $service=new CommunityChatService($db,$website);
    $f=$service->attachment((int)($_GET['id']??0));
    $path=dirname(BASE_FOLDER).'/konzept-chat-storage/'.basename($f['stored_name']);
    if(!is_file($path))throw new RuntimeException('Anhang nicht verfügbar.');
    $inline=strpos($f['mime_type'],'image/')===0;
    header('Content-Type: '.$f['mime_type']);
    header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: default-src 'none'; sandbox");
    header('Cache-Control: private, no-store');
    header('Content-Disposition: '.($inline?'inline':'attachment').'; filename="download"; filename*=UTF-8\'\''.rawurlencode($f['original_name']));
    header('Content-Length: '.filesize($path));
    readfile($path);
}catch(Throwable $e){http_response_code(404);header('Content-Type: text/plain; charset=utf-8');echo 'Anhang nicht verfügbar.';}
