<?php
/** Shared, versioned OSM windows and a leased queue for the external processing worker. */
class ClubGroundRegionalPool {
 private $connection;
 private $config;
 public function __construct($db) {
  $this->connection = $db->connection;
  $file = defined('BASE_FOLDER') ? BASE_FOLDER . '/config/club-ground-regional.local.php' : '';
  $this->config = is_file($file) ? require $file : array();
 }
 public function enabled() { return strlen($this->secret()) >= 32; }
 public function secret() { return (string)($this->config['worker_secret'] ?? ''); }
 public function ready() {
  try { $this->rows('SELECT task_key FROM club_ground_region_tasks LIMIT 0'); return true; }
  catch (mysqli_sql_exception $e) { if ($e->getCode() === 1146) return false; throw $e; }
 }
 public function configurationStatus() {
  return $this->enabled()?'Worker-Zugang eingerichtet':'Worker-Zugang fehlt. Regionalaufträge warten auf die Einrichtung.';
 }

 private function statement($query, array $params) {
  $statement = $this->connection->prepare($query);
  if ($params) $statement->bind_param(str_repeat('s', count($params)), ...$params);
  if (!$statement->execute()) throw new RuntimeException('Regionale Geodatenbankaktion fehlgeschlagen.');
  return $statement;
 }
 private function rows($query, array $params = array()) {
  $statement = $this->statement($query, $params);
  $rows = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
  $statement->close();
  return $rows;
 }
 private function write($query, array $params) {
  $statement = $this->statement($query, $params);
  $changed = $statement->affected_rows;
  $statement->close();
  return $changed;
 }
 private static function json($value) { return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); }
 private static function key($kind, array $input) { return hash('sha256', $kind . self::json($input)); }
 public function task($kind, array $input, $create = false) {
  $key = self::key($kind, $input);
  if ($create) $this->write('INSERT IGNORE INTO club_ground_region_tasks(task_key,kind,input_json) VALUES(?,?,?)', array($key,$kind,self::json($input)));
  return $this->rows('SELECT * FROM club_ground_region_tasks WHERE task_key=?', array($key))[0] ?? null;
 }
 public static function windowInput(array $bounds) {
  return array('bounds'=>array_map(fn($value)=>round((float)$value,9),$bounds));
 }
 public function importWindows(array $bounds,$create=false) {
  $coverage=$this->coverage($bounds);
  $pending=false; $new=false; $error=''; $terminal=false; $statuses=array();$keys=array();
  foreach ($coverage['gaps'] as $gap) {
   $task=$this->task('window',self::windowInput($gap),$create);
   $statuses[]=$task['status']??'missing';if($task)$keys[]=$task['task_key'];
   if (!$task) $new=true;
   elseif (in_array($task['status'],array('retry','failed'),true)) {
    $error=$task['error'];
    $terminal=$terminal || $task['status']==='failed';
    $pending=$pending || $task['status']==='retry';
   }
   elseif ($task['status']!=='done') $pending=true;
  }
  return $coverage+array('new'=>$new,'pending'=>$pending,'error'=>$error,'terminal'=>$terminal,'statuses'=>$statuses,'task_keys'=>$keys);
 }
 /** Read-only diagnostics: configured credentials are not a worker heartbeat. */
 public function taskStatus(string $key): ?array {
  $r=$this->rows('SELECT * FROM club_ground_region_tasks WHERE task_key=?',array($key))[0]??null;if(!$r)return null;
  $state=$r['status'];$claimed=(int)$r['attempts']>0;$until=(int)$r['lease_until'];
  $messages=array('queued'=>$claimed?'Erneut zur Worker-Abholung bereit.':'Noch keine Worker-Abholung dieses Auftrags nachgewiesen.','running'=>$until>time()?'Vom Worker abgeholt; Verarbeitung / Rückgabe ausstehend.':'Worker-Lease abgelaufen; nächste Abholung kann übernehmen.','done'=>'Worker-Ergebnis gespeichert; Scheduler kann fortsetzen.','retry'=>'Worker meldete einen Fehler; Wiederholung zum geplanten Zeitpunkt.','failed'=>'Worker-Versuche ausgeschöpft; Fehler prüfen und gezielt erneut freigeben.');
  $result=json_decode($r['result_json']??'null',true);return array('task_key'=>$r['task_key'],'kind'=>$r['kind'],'status'=>$state,'attempts'=>(int)$r['attempts'],'claimed'=>$claimed,'lease_until'=>$until,'next_at'=>(int)$r['next_at'],'error'=>$r['error'],'worker_configured'=>$this->enabled(),'message'=>$messages[$state]??'Unbekannter Regionalstatus.','candidate_count'=>isset($result['candidates'])?count($result['candidates']):null,'rejected_candidates'=>$result['rejected_candidates']??0);
 }
 public function claim() {
  $now = time();
  $this->connection->begin_transaction();
  try {
   $task = $this->rows("SELECT * FROM club_ground_region_tasks WHERE status IN ('queued','running','retry') AND next_at<=? AND lease_until<=? ORDER BY CASE WHEN kind='locate' THEN 0 ELSE 1 END,next_at,task_key LIMIT 1 FOR UPDATE SKIP LOCKED", array($now,$now))[0] ?? null;
   if ($task) {
    $task['lease'] = bin2hex(random_bytes(16));
    $task['input'] = json_decode($task['input_json'], true, 64, JSON_THROW_ON_ERROR);
    $this->write("UPDATE club_ground_region_tasks SET status='running',lease=?,lease_until=?,attempts=attempts+1 WHERE task_key=?", array($task['lease'],$now+7200,$task['task_key']));
   }
   $this->connection->commit();
   return $task ? array_intersect_key($task,array_flip(array('task_key','kind','input','lease'))) : null;
  } catch (Throwable $e) { $this->connection->rollback(); throw $e; }
 }
 public function fail($key,$lease,$message) {
  return $this->write("UPDATE club_ground_region_tasks
   SET status=IF(attempts>=5,'failed','retry'),lease='',lease_until=0,next_at=?+900*POW(2,LEAST(attempts,5)-1),error=?
   WHERE task_key=? AND lease=? AND status='running'",array(time(),mb_substr($message,0,500),$key,$lease))===1;
 }
 public function retryFailed() {
  return $this->write("UPDATE club_ground_region_tasks SET status='queued',attempts=0,next_at=0 WHERE status='failed' OR (kind='locate' AND status='done' AND JSON_LENGTH(result_json,'$.candidates')=0)",array());
 }
 public function complete($key,$lease,array $result) {
  $this->connection->begin_transaction();
  try {
   $task = $this->rows("SELECT * FROM club_ground_region_tasks WHERE task_key=? AND lease=? AND status='running' AND lease_until>=? FOR UPDATE", array($key,$lease,time()))[0] ?? null;
   if (!$task) throw new RuntimeException('Regionalimport-Auftrag oder Lease ist abgelaufen.');
   $input = json_decode($task['input_json'], true, 64, JSON_THROW_ON_ERROR);
   if ($task['kind'] === 'window') {
    $raw = ClubGroundGeoProvider::mergeOverpass(array(), $result['osm'] ?? array());
    // Validate the same geometry format used by the existing renderer before marking coverage complete.
    ClubGroundGeoGeometry::features($raw);
    $source = (string)($result['source_url'] ?? '');
    $date = (string)($result['data_at'] ?? '');
    if (!preg_match('~^https://download\.geofabrik\.de/[a-z0-9/_-]+\.osm\.pbf$~D',$source) && $source !== 'https://www.openstreetmap.org/copyright') throw new InvalidArgumentException('Ungültige OSM-Quelle.');
    if (strlen($date)>40 || ($date !== '' && strtotime($date) === false)) throw new InvalidArgumentException('Ungültiger Datenstand.');
    $keys = array();
    foreach ($raw['elements'] as $element) {
     $payload = self::json($element);
     $elementKey = hash('sha256',$payload);
     $this->write('INSERT IGNORE INTO club_ground_region_elements(element_key,payload) VALUES(?,?)',array($elementKey,$payload));
     $keys[] = $elementKey;
    }
    $bounds = self::rectangle($input['bounds']);
    $this->write('INSERT INTO club_ground_region_windows(window_key,south,west,north,east,source_url,data_at,received_at,element_keys) VALUES(?,?,?,?,?,?,?,?,?)',array_merge(array($key),$bounds,array($source,$date,time(),self::json($keys))));
    $result = array('source_url'=>$source,'data_at'=>$date,'elements'=>count($keys));
   } else {
    $candidates = array();$rejected=0;
    foreach (array_slice($result['candidates'] ?? array(),0,12) as $candidate) {
     if (!preg_match('~^https://www\.openstreetmap\.org/(node|way|relation)/[1-9][0-9]*$~D',$candidate['source_url'] ?? '')) continue;
     if(!ClubGroundLocationResolver::validCoordinates($candidate)){$rejected++;continue;}
     $candidates[] = array('source_type'=>'osm','osm_class'=>mb_substr((string)($candidate['osm_class']??''),0,30),'name'=>mb_substr((string)$candidate['name'],0,200),'venue_name'=>mb_substr((string)$candidate['name'],0,160),
      'latitude'=>ClubGroundGeoGeometry::number($candidate['latitude'],-85,85),'longitude'=>ClubGroundGeoGeometry::number($candidate['longitude'],-180,180),
      'source_url'=>$candidate['source_url'],'osm_type'=>mb_substr((string)$candidate['osm_type'],0,30),'operator'=>mb_substr((string)($candidate['operator']??''),0,160));
    }
    $result = array('candidates'=>$candidates,'rejected_candidates'=>$rejected);
   }
   $this->write("UPDATE club_ground_region_tasks SET status='done',lease='',lease_until=0,error='',result_json=? WHERE task_key=?",array(self::json($result),$key));
   $this->connection->commit();
  } catch (Throwable $e) { $this->connection->rollback(); throw $e; }
 }

 private static function rectangle(array $bounds) {
  if (count($bounds)!==4 || $bounds[0]>=$bounds[2] || $bounds[1]>=$bounds[3]) throw new InvalidArgumentException('Ungültige Abdeckung.');
  return array_map('floatval',$bounds);
 }
 private static function subtract(array $area,array $cover) {
  [$s,$w,$n,$e]=$area;
  $low=max($s,$cover[0]); $left=max($w,$cover[1]); $high=min($n,$cover[2]); $right=min($e,$cover[3]);
  if ($low >= $high || $left >= $right) return array($area);
  return array_values(array_filter(array(array($s,$w,$low,$e),array($high,$w,$n,$e),array($low,$w,$high,$left),array($low,$right,$high,$e)),fn($b)=>$b[2]-$b[0]>1e-9 && $b[3]-$b[1]>1e-9));
 }
 public function coverage(array $bounds) {
  [$s,$w,$n,$e]=self::rectangle(self::windowInput($bounds)['bounds']);
  $windows=$this->rows('SELECT * FROM club_ground_region_windows WHERE south<? AND north>? AND west<? AND east>? ORDER BY received_at DESC,window_key LIMIT 128',array($n,$s,$e,$w));
  $gaps=array(self::windowInput($bounds)['bounds']); $used=array();
  foreach ($windows as $window) {
   $rect=array($window['south'],$window['west'],$window['north'],$window['east']);
   $next=array();
   foreach ($gaps as $gap) array_push($next,...self::subtract($gap,$rect));
   if ($next!==$gaps) $used[]=$window;
   $gaps=$next;
   if (!$gaps) break;
  }
  return array('gaps'=>$gaps,'windows'=>$used);
 }
 private static function intersects(array $element,array $bounds) {
  $geometry=$element['type']==='node'?array($element):($element['geometry']??array());
  foreach ($element['members']??array() as $member) array_push($geometry,...($member['geometry']??array()));
  if (!$geometry) return false;
  $lat=array_column($geometry,'lat'); $lon=array_column($geometry,'lon');
  return $lat && $lon && max($lat)>=$bounds[0] && min($lat)<=$bounds[2] && max($lon)>=$bounds[1] && min($lon)<=$bounds[3];
 }
 public function data(array $windows,array $bounds) {
  $keys=array();
  foreach (array_reverse($windows) as $window) foreach (json_decode($window['element_keys'],true,64,JSON_THROW_ON_ERROR) as $key) $keys[$key]=true;
  if(count($keys)>24000)throw new RuntimeException('Zu viele Geometrien im Regionalausschnitt.');
  $elements=array();
  foreach (array_chunk(array_keys($keys),150) as $chunk) {
   $rows=$this->rows('SELECT element_key,payload FROM club_ground_region_elements WHERE element_key IN ('.implode(',',array_fill(0,count($chunk),'?')).')',$chunk);
   $indexed=array_column($rows,'payload','element_key');
   foreach($chunk as $key){$element=json_decode($indexed[$key],true,64,JSON_THROW_ON_ERROR);if(self::intersects($element,$bounds))$elements[$element['type'].':'.$element['id']]=$element;}
  }
  return ClubGroundGeoProvider::mergeOverpass(array(),array('elements'=>array_values($elements)));
 }
}
