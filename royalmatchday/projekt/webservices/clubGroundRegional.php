<?php
define('BASE_FOLDER', __DIR__.'/..');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$file = BASE_FOLDER.'/config/club-ground-regional.local.php';
$config = is_file($file) ? require $file : array();
$secret = (string)($config['worker_secret'] ?? '');
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || strlen($secret)<32 || !hash_equals($secret,(string)($_SERVER['HTTP_X_BLUEPRINT_WORKER'] ?? ''))) {
 http_response_code(403);
 echo '{"error":"Worker-Zugang verweigert"}';
 exit;
}
try {
 require BASE_FOLDER.'/admin/config/global.inc.php';
 $raw = file_get_contents('php://input',false,null,0,6291457);
 if (strlen($raw)>6291456) throw new InvalidArgumentException('Regionalpaket maximal 6 MB.');
 ClubGroundGeoGeometry::guardMemory(strlen($raw));
 $request = json_decode($raw,true,64,JSON_THROW_ON_ERROR);
 $pool = new ClubGroundRegionalPool($db);
 switch ($request['action'] ?? '') {
  case 'check':
   if(!$pool->ready())throw new RuntimeException('Migration 202611100004 erforderlich.');
   $response=array('ok'=>true,'php'=>PHP_VERSION,'database'=>$db->connection->server_info); break;
  case 'retry_failed': $response=array('requeued'=>$pool->retryFailed()); break;
  case 'claim': $response = array('task'=>$pool->claim()); break;
  case 'complete':
   $pool->complete($request['task_key'],$request['lease'],$request['result']);
   $response = array('ok'=>true); break;
  case 'fail': $response = array('ok'=>$pool->fail($request['task_key'],$request['lease'],$request['error'])); break;
  default: throw new InvalidArgumentException('Unbekannte Worker-Aktion.');
 }
 echo json_encode($response,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
 http_response_code(400);
 $message = $e instanceof mysqli_sql_exception ? 'Regionaldatenbank prüfen. Migration 202611100004 erforderlich.' : $e->getMessage();
 echo json_encode(array('error'=>$message),JSON_INVALID_UTF8_SUBSTITUTE);
}
