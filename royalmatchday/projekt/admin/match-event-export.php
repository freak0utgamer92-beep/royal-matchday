<?php
define('BASE_FOLDER',dirname(__DIR__));
require BASE_FOLDER.'/admin/adminglobal.inc.php';
if(empty($admin['r_admin']) || !empty($admin['r_demo'])){http_response_code(403);exit('Keine Berechtigung für diesen Export.');}
require __DIR__.'/match-event-export-service.php';
$export=null;
try {
    if((int)($_GET['match_id']??0)<1){http_response_code(400);exit('Bitte eine gültige Spiel-ID angeben.');}
    $export=AdminMatchEventExport::build($db,(int)($_GET['match_id']??0));
    header('Content-Type: application/x-ndjson; charset=utf-8');
    header('Content-Disposition: attachment; filename="match-'.$export['match_id'].'-engine.jsonl"');
    header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');
    echo json_encode(array('kind'=>'export_metadata','version'=>1,'match_id'=>$export['match_id'],'complete_snapshot'=>true,
        'counts'=>$export['counts'],'recorded_rulesets'=>$export['recorded_rulesets'],'source'=>'all_committed_rows_at_consistent_read_snapshot'),JSON_UNESCAPED_SLASHES)."\n";
    fpassthru($export['stream']);
} catch(OutOfBoundsException $e){http_response_code(404);header('Content-Type: text/plain; charset=utf-8');echo $e->getMessage();}
catch(Throwable $e){http_response_code(500);header('Content-Type: text/plain; charset=utf-8');echo 'Der vollständige Export konnte nicht erstellt werden. Bitte den Serverfehler prüfen.';error_log('Match event export: '.$e->getMessage());}
finally {if($export && is_resource($export['stream']))fclose($export['stream']);}
