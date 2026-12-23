<?php
define('BASE_FOLDER',dirname(__DIR__));
require BASE_FOLDER.'/admin/adminglobal.inc.php';
if(empty($admin['r_admin']) || !empty($admin['r_demo'])){http_response_code(403);exit('Keine Berechtigung.');}
try {
    $id=(int)($_GET['match_id']??0);if($id<1)throw new InvalidArgumentException();
    $match=SpatialMatchRuntimeStore::load($db,$id);
    if(!$match)throw new OutOfBoundsException();
    $payload=array('match_id'=>$id,'checkpoint_minute'=>(int)$match->minute,
        'completed'=>(bool)$match->isCompleted,'last_event_id'=>(int)$match->standardEventSequence,
        'engine_signature'=>SpatialMatchRuntimeStore::engineSignature(),
        'worker'=>$match->spatialState['worker_diagnostics']??null);
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="match-'.$id.'-worker.json"');
    header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');
    echo json_encode($payload,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
} catch(Throwable $e) {
    http_response_code(409);header('Content-Type: text/plain; charset=utf-8');
    echo 'Workerdiagnose nicht verfügbar: Spiel-ID, Migrationen und unveränderte Engine-Konfiguration prüfen. Kein Checkpoint wurde verändert.';
}
