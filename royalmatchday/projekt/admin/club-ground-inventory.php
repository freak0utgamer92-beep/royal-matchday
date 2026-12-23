<?php
/** Explicit read-only administrator download; never imports, publishes or migrates. */
define('BASE_FOLDER',__DIR__.'/..');
require BASE_FOLDER.'/admin/adminglobal.inc.php';
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('Cross-Origin-Resource-Policy: same-origin');
$streaming=false;
try{
 if(empty($admin['r_admin'])||!empty($admin['r_demo'])){http_response_code(403);throw new RuntimeException('Administratorrechte erforderlich; kein Demoexport.');}
 if($_SERVER['REQUEST_METHOD']!=='GET'){http_response_code(405);throw new RuntimeException('Nur lesender GET-Aufruf erlaubt.');}
 $team=filter_var($_GET['team_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 if(!$team)throw new InvalidArgumentException('Gültigen Verein auswählen.');
 $mode=(string)($_GET['mode']??'report');
 if(!in_array($mode,['report','backup'],true))throw new InvalidArgumentException('Unbekannte Bestandsansicht.');
 session_write_close();$inventory=new ClubGroundInventory($db);
 if($mode==='report'){
  $result=$inventory->report($team);header('Content-Type: application/json; charset=utf-8');
  echo json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);exit;
 }
 // Validate existence before committing to an attachment response.
 $inventory->report($team);
 header('Content-Type: application/x-ndjson; charset=utf-8');
 header('Content-Disposition: attachment; filename="vereinsgelaende-bestand-'.$team.'-'.gmdate('Ymd-His').'.ndjson"');
 header("Content-Security-Policy: default-src 'none'; sandbox");
 $streaming=true;$inventory->export($team,static function(string $line){echo $line;});
}catch(Throwable $e){
 if(!$streaming){if(http_response_code()<400)http_response_code(400);header('Content-Type: application/json; charset=utf-8');}
 echo json_encode(['type'=>'error','error'=>'Bestandsausgabe fehlgeschlagen. Sicherung ohne complete-Abschluss nicht verwenden.','detail'=>$e instanceof InvalidArgumentException?$e->getMessage():'Serverprotokoll prüfen.'],JSON_UNESCAPED_UNICODE)."\n";
 error_log('Club ground inventory: '.$e->getMessage());
}
