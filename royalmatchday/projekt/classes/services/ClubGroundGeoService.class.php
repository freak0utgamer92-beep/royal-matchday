<?php
/** Admin geographic directory + resumable bounded import jobs. No runtime requests from manager pages. */
class ClubGroundGeoService {
 private $db,$editor,$provider,$lastFetchSource='';
 public function __construct($db,$provider=null){$this->db=$db;$this->editor=new ClubGroundEditorService($db);$this->provider=$provider?:new ClubGroundGeoProvider();}
 public function regionalPool() {
  $pool=new ClubGroundRegionalPool($this->db);
  return $pool->ready()?$pool:null;
 }
 private function regionalLocation(array &$src,array $team) {
  $pool=$this->regionalPool();
  if (!$pool) throw new ClubGroundGeoRetryException('Regionalimport benötigt Migration 202611100004.',time()+30,false,0,'regional_wait');
  $task=$pool->task('locate',array(
   'role'=>$src['role']??$src['target'],
   'aliases'=>$src['aliases']??array($src['name']),
   'club_name'=>$src['club_name']??$team['name'],
   'city'=>$src['city']??$team['city'],
   'country'=>$src['country']??$team['country']
  ),true);
  $src['regional_task_key']=$task['task_key'];
  if ($task['status']==='done') {
   $result=json_decode($task['result_json'],true,64,JSON_THROW_ON_ERROR);
   foreach($result['candidates']??array()as$i=>$candidate)if(ClubGroundLocationResolver::validCoordinates($candidate)&&preg_match('~^https://www\.openstreetmap\.org/(node|way|relation)/[1-9][0-9]*$~D',$candidate['source_url']??''))$result['candidates'][$i]['source_type']='osm';unset($candidate);
   return ClubGroundLocationResolver::choose($src,$result['candidates'])+array('done'=>true);
  }
  if ($task['status']==='failed') return array('done'=>true,'reason'=>'Regionalimport · Standortsuche: '.$task['error']);
  throw new ClubGroundGeoRetryException('Regionalimport · Standortsuche: '.($task['error']?:$pool->configurationStatus().'. Status: '.$task['status']),time()+30,false,0,'regional_wait');
 }
 public function regionalDependency(array $src): ?array {
  $pool=$this->regionalPool();if(!$pool)return null;$key=$src['regional_task_key']??'';
  if(!$key&&!empty($src['club_name'])){$task=$pool->task('locate',array('role'=>$src['role']??$src['target'],'aliases'=>$src['aliases']??array($src['name']),'club_name'=>$src['club_name'],'city'=>$src['city']??'','country'=>$src['country']??''),false);$key=$task['task_key']??'';}
  return $key?$pool->taskStatus($key):null;
 }
 public function regionalReady(array $src): bool {
  if(empty($src['resolved'])||!ClubGroundLocationResolver::validCoordinates($src)){$dep=$this->regionalDependency($src);return $dep&&in_array($dep['status'],array('done','failed'),true);}
  return false;
 }
 public function regionalStatus() {
  $pool=$this->regionalPool();
  return $pool?$pool->configurationStatus():'Migration 202611100004 fehlt.';
 }
 private function automaticImport($id) {
  return (bool)$this->one('SELECT 1 FROM club_ground_auto_imports WHERE import_id=? LIMIT 1',array($id));
 }
 private function allowPublic($id) {
  return $this->provider->manualOverpassEnabled() && !$this->automaticImport($id);
 }
 private function sql($q,$p=array()){$s=$this->db->connection->prepare($q);if($p){$v=array_values($p);$types=str_repeat('s',count($v));$s->bind_param($types,...$v);}if(!$s->execute())throw new RuntimeException('Geodaten-Datenbankaktion fehlgeschlagen.');return $s;}
 private function rows($q,$p=array()){$s=$this->sql($q,$p);$r=$s->get_result();$v=$r?$r->fetch_all(MYSQLI_ASSOC):array();$s->close();return $v;}
 private function one($q,$p=array()){return $this->rows($q,$p)[0]??null;}
 private function run($q,$p=array()){$s=$this->sql($q,$p);$id=(int)$this->db->connection->insert_id;$s->close();return $id;}
 private static function json($v){$s=json_encode($v,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);if(strlen($s)>6291456)throw new RuntimeException('Geodaten zu groß. Kleineren Ausschnitt wählen.');return $s;}
 private static function text($s,$max=160){if(!is_scalar($s)||mb_strlen(trim((string)$s))>$max)throw new InvalidArgumentException('Ungültige Standortangabe.');return trim((string)$s);}
 public function ready(){try{$this->rows('SELECT id FROM club_ground_imports LIMIT 0');return true;}catch(Throwable $e){return false;}}
 private function team($id){$team=$this->one("SELECT * FROM verein WHERE id=? AND status='1'",array((int)$id));if(!$team)throw new RuntimeException('Verein nicht gefunden.');return $team;}
 public function bootstrap($team,$site=0){$t=$this->team($team);$hints=array();$stadiumData=!empty($t['stadion_id'])?$this->one('SELECT * FROM stadion WHERE id=?',array((int)$t['stadion_id'])):array();$name=$t['name'];$city=$stadiumData['stadt']??$t['stadt']??$t['city']??'';$country=$stadiumData['land']??$t['land']??$t['country']??'';$stadium=$stadiumData['name']??$t['stadionname']??$t['stadium_name']??'';
 $hints=ClubGroundLocationResolver::hints(array('name'=>$name,'city'=>$city,'country'=>$country,'stadium'=>$stadium));
 foreach($this->editor->sites($team)as$existing){$es=$this->editor->site($existing['id'])['scene'];if($es['meta']['latitude']!==null&&$es['meta']['longitude']!==null)$hints[]=array('name'=>$es['meta']['name'],'kind'=>$es['meta']['kind'],'query'=>$es['meta']['name'].' '.$es['meta']['city'],'source_url'=>'','confidence'=>'Koordinaten im vorhandenen Standort: '.$es['meta']['latitude'].', '.$es['meta']['longitude'].' – erneut prüfen');}return array('ready'=>true,'geo_import'=>$site?$this->importEligibility($this->editor->site($site)):null,'provider'=>$this->provider->status(),'team'=>array('id'=>$t['id'],'name'=>$name,'city'=>$city,'country'=>$country,'stadium'=>$stadium),'hints'=>$hints,'directory'=>$this->directory($team),'imports'=>$site?$this->jobs($site):array());}
 private function directory($team){$rows=$this->rows('SELECT * FROM club_ground_geo_directory WHERE team_id=? ORDER BY confirmed_at DESC,id DESC',array((int)$team));foreach($rows as&$d){try{$site=$this->editor->site($d['site_id']);$m=$site['scene']['meta'];if((int)$site['team_id']!==(int)$team||$m['latitude']===null||$m['longitude']===null||abs((float)$m['latitude']-(float)$d['latitude'])>.00000011||abs((float)$m['longitude']-(float)$d['longitude'])>.00000011)$d['confidence']='stale_confirmation';}catch(RuntimeException $e){$d['confidence']='stale_confirmation';}}unset($d);return $rows;}
 // A single application-wide service throttle and daily cap; cache is shared across clubs.
 private static function providerKey($host) { return 'op:'.substr(hash('sha256',$host),0,16); }
 private function providerWaits(array $endpoints) {
  $waits=array();
  foreach($endpoints as $endpoint){
   $policy=$this->provider->overpassPolicy($endpoint);
   $row=$this->one('SELECT next_at FROM club_ground_geo_limits WHERE service=?',array(self::providerKey($policy['host'])));
   $waits[$endpoint]=(int)($row['next_at']??0);
  }
  return $waits;
 }
 private function remote($kind,$query,$importId=0){if($kind==='overpass'&&$importId){$key=hash('sha256',$kind.'|'.$query);$cached=$this->one('SELECT payload FROM club_ground_geo_cache WHERE cache_key=? AND expires_at>?',array($key,time()));if($cached){$this->lastFetchSource='cache';return json_decode($cached['payload'],true,128,JSON_THROW_ON_ERROR);}$transport=new ClubGroundGeoTransportService($this->db);if($transport->ready()&&method_exists($this->provider,'requestAt'))return $transport->fetch($importId,$this->provider->endpoints(),function($endpoint)use($kind,$query){return $this->remoteAttempt($kind,$query,$endpoint);},$key,$this->providerWaits($this->provider->endpoints()));}return $this->remoteAttempt($kind,$query);}
 private function remoteAttempt($kind,$query,$endpoint=null){$key=hash('sha256',$kind.'|'.$query);$cached=$this->one('SELECT payload FROM club_ground_geo_cache WHERE cache_key=? AND expires_at>?',array($key,time()));if($cached)return json_decode($cached['payload'],true,128,JSON_THROW_ON_ERROR);$policy=$kind==='overpass'?$this->provider->overpassPolicy($endpoint??$this->provider->endpoints()[0]):null;
 $service=$policy?self::providerKey($policy['host']):($kind==='search'?'nominatim':'wikidata');
 if($policy||$service==='wikidata')$this->run('INSERT IGNORE INTO club_ground_geo_limits(service) VALUES(?)',array($service));$this->db->connection->begin_transaction();try{$r=$this->one('SELECT * FROM club_ground_geo_limits WHERE service=? FOR UPDATE',array($service));if(!$r)throw new RuntimeException('Geodatenmigration unvollständig.');$now=time();$budget=$policy?array('used'=>0,'daily_exhausted'=>false,'cooldown_until'=>(int)$r['next_at'],'day_utc'=>''):ClubGroundGeoBudget::inspect($r,$service,$now);$used=$budget['used'];if($budget['daily_exhausted'])throw new ClubGroundGeoRetryException('Lokales Tagesbudget '.$service.': '.$used.'/'.$budget['limit'].' Netzversuche (UTC). Kein externes API-Limit. Vorhandene Daten werden bevorzugt; neue Netzabrufe frühestens ab '.gmdate('Y-m-d H:i',$budget['reset_at']).' UTC.',$budget['reset_at'],false,-1,'local_budget',$service);if($budget['cooldown_until']>$now)throw new ClubGroundGeoRetryException('Anbieterwartezeit / gespeichertes Retry-After für '.($policy['host']??$service).'.',$budget['cooldown_until'],false,-1,'service_cooldown',$service);$this->run('UPDATE club_ground_geo_limits SET next_at=?,day_key=?,used=? WHERE service=?',array($now+($policy['interval']??2),$budget['day_utc'],$used+1,$service));$this->db->connection->commit();}catch(Throwable $e){$this->db->connection->rollback();throw $e;}
 $this->lastFetchSource=$endpoint??$kind;try{$data=$endpoint?$this->provider->requestAt($kind,$query,$endpoint):$this->provider->request($kind,$query);}catch(ClubGroundGeoRetryException $e){if(in_array($e->httpStatus,array(429,503),true)){ $retry=max($e->nextAt,time()+($policy['retry_'.$e->httpStatus]??0)); if($retry>time())$this->run('UPDATE club_ground_geo_limits SET next_at=GREATEST(next_at,?) WHERE service=?',array($retry,$service)); if($policy)$e->nextAt=$retry; }throw $e;}if($kind==='overpass')ClubGroundGeoProvider::mergeOverpass(array(),$data);elseif($kind==='search'&&array_values($data)!==$data)throw new RuntimeException('Ungültige Standort-Suchantwort.');$payload=self::json($data);$this->run('DELETE FROM club_ground_geo_cache WHERE expires_at<?',array(time()));$this->run('INSERT INTO club_ground_geo_cache(cache_key,kind,payload,expires_at) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE payload=VALUES(payload),expires_at=VALUES(expires_at)',array($key,$kind,$payload,time()+($kind==='search'?2592000:604800)));return $data;}
 public function search($team,$query){$this->team($team);$query=self::text($query,250);if(mb_strlen($query)<4)throw new InvalidArgumentException('Bitte einen konkreten Standort mit Stadt/Land angeben.');try{$raw=$this->remote('search',$query);}catch(ClubGroundGeoRetryException $e){$raw=array();$searchFailure=$e;}catch(RuntimeException $e){$raw=array();$searchFailure=$e;}$out=array();foreach(array_slice($raw,0,6)as$r){if(!in_array($r['osm_type']??'',array('node','way','relation'),true)||!ctype_digit((string)($r['osm_id']??'')))continue;$class=(string)($r['category']??$r['class']??'');$type=(string)($r['type']??'');$out[]=array('name'=>mb_substr((string)($r['display_name']??$query),0,160),'venue_name'=>(string)($r['name']??''),'latitude'=>ClubGroundGeoGeometry::number($r['lat']??null,-85,85),'longitude'=>ClubGroundGeoGeometry::number($r['lon']??null,-180,180),'source_url'=>'https://www.openstreetmap.org/'.$r['osm_type'].'/'.$r['osm_id'],'source_type'=>'osm','confidence'=>in_array($type,array('stadium','sports_centre','pitch'),true)?'Sportstandort – Verein manuell prüfen':'Unsichere Zuordnung – manuell prüfen','osm_class'=>$class,'osm_type'=>$type,'operator'=>(string)($r['extratags']['operator']??''),'country_code'=>(string)($r['address']['country_code']??'')); }if(!$out&&isset($searchFailure))throw $searchFailure;return array('query'=>$query,'candidates'=>$out,'attribution'=>$out&&($out[0]['source_type']??'')==='google'?'Google Maps Geocoding':'© OpenStreetMap contributors');}
 /** One external request per invocation. Lookup state is part of the existing resumable run JSON. */
 public function resolveSource($team,array &$src){$data=$this->bootstrap($team);if(empty($src['discovery_version'])&&empty($src['import_id'])){foreach($data['hints']as$h){$wanted=$src['role']??(!empty($src['reference_only'])?'youth':$src['target']);if(($h['role']??'')!==$wanted)continue;foreach(array('aliases','queries','query','club_name','city','country','functions','role','timezone')as$k)if(isset($h[$k]))$src[$k]=$h[$k];break;}$src['discovery_version']=3;}$confirmed=ClubGroundLocationResolver::confirmed($src,$data['directory']);if($confirmed)return array('candidate'=>$confirmed,'done'=>true);return $this->regionalLocation($src,$data['team']);}
 public function confirm($team,array $input,$admin){$this->team($team);if(($input['confirmed']??false)!==true)throw new RuntimeException('Standortzuordnung ausdrücklich bestätigen.');$name=self::text($input['name']??'');if($name==='')throw new InvalidArgumentException('Standortname fehlt.');$kind=$input['kind']??'';if(!in_array($kind,array('stadium','training','other'),true))throw new InvalidArgumentException('Standorttyp fehlt.');$lat=ClubGroundGeoGeometry::number($input['latitude']??null,-85,85);$lon=round(ClubGroundGeoGeometry::number($input['longitude']??null,-180,180),7);$lat=round($lat,7);$url=self::text($input['source_url']??'',500);if(!preg_match('~^https://[^\s<>"\x00-\x20]+$~D',$url))throw new InvalidArgumentException('Öffentliche HTTPS-Quellenadresse erforderlich.');$zone=$input['timezone']??'Europe/Berlin';if(!in_array($zone,DateTimeZone::listIdentifiers(),true))throw new InvalidArgumentException('Ungültige Zeitzone.');
 $lock='ground_geo_confirm_'.(int)$team;$r=$this->one('SELECT GET_LOCK(?,2) acquired',array($lock));if(empty($r['acquired']))throw new RuntimeException('Standort wird gerade bestätigt.');try{$old=$this->one('SELECT * FROM club_ground_geo_directory WHERE team_id=? AND latitude=? AND longitude=?',array((int)$team,$lat,$lon));if($old)return $this->editor->site($old['site_id']);$scene=ClubGroundScene::blank($name,$kind);$scene['meta']['latitude']=$lat;$scene['meta']['longitude']=$lon;$scene['meta']['city']=self::text($input['city']??'');$scene['meta']['timezone']=$zone;$scene=ClubGroundScene::validate($scene,array());$this->db->connection->begin_transaction();try{$siteId=$this->run('INSERT INTO club_ground_sites(team_id,name,kind,active,draft_json,edit_version,updated_at,created_at) VALUES(?,?,?,1,?,1,?,?)',array((int)$team,$name,$kind,self::json($scene),time(),time()));$this->run('INSERT INTO club_ground_revisions(site_id,label,kind,snapshot_json,created_by,created_at) VALUES(?,?,?,?,?,?)',array($siteId,'Geografischer Standort bestätigt','create',self::json($scene),(int)$admin,time()));$this->run('INSERT INTO club_ground_geo_directory(team_id,site_id,name,kind,latitude,longitude,source_url,source_type,confidence,confirmed_by,confirmed_at) VALUES(?,?,?,?,?,?,?,?,?,?,?)',array((int)$team,$siteId,$name,$kind,$lat,$lon,$url,'admin','admin_confirmed',(int)$admin,time()));$this->db->connection->commit();return $this->editor->site($siteId);}catch(Throwable $e){$this->db->connection->rollback();throw $e;}}finally{$this->one('SELECT RELEASE_LOCK(?) released',array($lock));}}
 public function importEligibility(array $site){$m=$site['scene']['meta'];$row=$this->one('SELECT * FROM club_ground_geo_directory WHERE site_id=? AND team_id=?',array((int)$site['id'],(int)$site['team_id']));$reason='';if(!$row||!(int)$row['confirmed_at']||($row['confidence']??'')!=='admin_confirmed')$reason='Standort zuerst administrativ mit Quelle bestätigen.';elseif($m['latitude']===null||$m['longitude']===null||!is_numeric($m['latitude'])||!is_numeric($m['longitude'])||abs((float)$m['latitude'])>85||abs((float)$m['longitude'])>180)$reason='Gültige gespeicherte Standortkoordinaten fehlen.';elseif(round((float)$row['latitude'],7)!==round((float)$m['latitude'],7)||round((float)$row['longitude'],7)!==round((float)$m['longitude'],7))$reason='Gespeicherte Koordinaten weichen vom bestätigten Standort ab. Standortzuordnung erneut prüfen.';return array('site_id'=>(int)$site['id'],'confirmed'=>$reason==='','latitude'=>$m['latitude'],'longitude'=>$m['longitude'],'reason'=>$reason);}
 /** Derive UI and execution deadlines from the same persisted state. No new schema or clock override. */
 public static function timing(array $row,array $transport,$now,array $endpoints=array()){
  $until=(int)($row['locked_until']??0);$retry=max((int)($transport['next_at']??0),$row['status']==='waiting'?$until:0);$lease=$row['status']==='running'?$until:0;$due=max($until,$retry);$state=$transport['state']??array();$index=(int)($state['index']??0);
  return array('server_time'=>$now,'lease_seconds'=>max(0,$lease-$now),'wait_seconds'=>max(0,$retry-$now),'blocked_seconds'=>max(0,$due-$now),'next_run_at'=>$due,'retry_at'=>$retry,'lock_state'=>$row['status']==='running'?($lease>$now?'active':'expired'):($retry>$now?'cooldown':'free'),'last_endpoint'=>$state['last_endpoint']??'','active_endpoint'=>$row['status']==='running'&&$lease>$now?($state['active_endpoint']??''):'','next_endpoint'=>empty($state['exhausted'])?($endpoints[$index]??''):'','attempts'=>(int)($state['attempts']??0));
 }
 private function importTiming(array $row,array $transport,array $endpoints=array()) {
  // An old HTTP cooldown only governs HTTP. The regional worker has its own wait and lease.
  if (!$this->allowPublic($row['id']) || in_array($row['resume_status'],array('convert','finish'),true) || str_starts_with($row['last_error']??'','Regionalimport')) $transport['next_at']=0;
  return self::timing($row,$transport,time(),$endpoints);
 }
 private function importPlan(array $projection) {
  $cursor=(int)($projection['fetch_cursor']??0);
  return $projection['fetch_plan']??(($projection['fetch_mode']??($cursor===0?'tiles21':''))==='tiles21'
   ?ClubGroundGeoProvider::overpassTiles($projection['bounds']):ClubGroundGeoProvider::overpassParts($projection['bounds']));
 }
 private function localPart($id,$query,ClubGroundImportParts $store) {
  $key=hash('sha256',$query);
  $stored=$store->get($id,$key);
  if($stored!==null)return array($stored,'Persistenter Import #'.$id);
  $shared=$store->shared($id,$key);
  if($shared)return array($shared['raw'],'Gespeicherter Import #'.$shared['import_id']);
  $cached=$this->one('SELECT payload FROM club_ground_geo_cache WHERE cache_key=? AND expires_at>?',array(hash('sha256','overpass|'.$query),time()));
  return $cached?array(json_decode($cached['payload'],true,128,JSON_THROW_ON_ERROR),'Gemeinsamer Cache'):null;
 }
 private function regionalBounds(array $projection,array $plan,$cursor,$hasStoredParts) {
  if(!$hasStoredParts || !isset($plan[$cursor]))return $projection['bounds'];
  if(!preg_match('/\((-?[0-9.]+),(-?[0-9.]+),(-?[0-9.]+),(-?[0-9.]+)\);/',$plan[$cursor],$m))return $projection['bounds'];
  return array_map('floatval',array_slice($m,1));
 }
 private static function regionalSources(array $windows) {
  return array_map(fn($w)=>array_intersect_key($w,array_flip(array('window_key','source_url','data_at','south','west','north','east'))),$windows);
 }
 private function fetchRegional(ClubGroundRegionalPool $pool,array $bounds,array &$projection) {
  $coverage=$pool->importWindows($bounds,true);
  if($coverage['gaps']){
   if($coverage['terminal']&&!$coverage['pending'])throw new RuntimeException('Regionalimport fehlgeschlagen: '.$coverage['error']);
   $detail=$coverage['error']?:$pool->configurationStatus().' · '.implode(', ',array_unique($coverage['statuses']));
   throw new ClubGroundGeoRetryException('Regionalimport · '.$detail,time()+30,false,0,'regional_wait');
  }
  $projection['regional_sources']=array_values(array_unique(array_merge($projection['regional_sources']??array(),self::regionalSources($coverage['windows'])),SORT_REGULAR));
  return $pool->data($coverage['windows'],$bounds);
 }
 private function hasStoredParts($id,array $plan,$cursor,ClubGroundImportParts $store) {
  if($cursor>0)return true;
  foreach($plan as $query)if($store->available($id,hash('sha256',$query)))return true;
  return false;
 }
 public function jobs($site){$this->editor->site($site);$rows=$this->rows('SELECT id,site_id,base_version,status,resume_status,progress,cursor_pos,result_revision_id,last_error,locked_until,lock_token,projection_json,created_at,updated_at FROM club_ground_imports WHERE site_id=? ORDER BY id DESC LIMIT 30',array((int)$site));$transport=new ClubGroundGeoTransportService($this->db);$withTransport=$transport->ready();$endpoints=method_exists($this->provider,'endpoints')?$this->provider->endpoints():array();foreach($rows as&$row){$row['paused_by_generator']=$this->paused($row['id']);$row['transport']=$withTransport?$transport->state($row['id']):array();$row+=$this->importTiming($row,$row['transport'],$endpoints);$row['data_route']=$this->dataRoute($row);$row['local_step_available']=in_array($row['status'],array('queued','waiting','convert','finish','failed','partial'),true)&&$row['data_route']['ready'];$row['execution_blocked_seconds']=$row['lease_seconds']>0?$row['lease_seconds']:($row['local_step_available']?0:$row['blocked_seconds']);if($row['local_step_available']&&!$row['lease_seconds']){$row['next_run_at']=0;$row['blocked_seconds']=0;$row['wait_seconds']=0;$row['lock_state']='free';}if($withTransport&&$row['data_route']['code']==='external'&&empty($row['transport']['state']['exhausted'])){$choice=ClubGroundGeoTransportService::selectEndpoint($row['transport']['state'],$endpoints,$transport->health(),time(),$this->providerWaits($endpoints));$row['next_endpoint']=$choice['endpoint']??'';$row['provider_cooldown_until']=$choice['next_at'];}$projection=json_decode($row['projection_json'],true);$row['download_parts_done']=(in_array($row['status'],array('convert','finish','review','accepted'),true)||(in_array($row['status'],array('running','waiting','failed'),true)&&in_array($row['resume_status'],array('convert','finish'),true)))?(int)($projection['fetch_total']??2):(int)($projection['fetch_cursor']??0);if(isset($projection['fetch_total']))$row['download_parts_total']=(int)$projection['fetch_total'];elseif(($projection['fetch_mode']??'')==='tiles21'||((int)($projection['fetch_cursor']??0)===0&&$row['resume_status']==='queued'&&!in_array($row['status'],array('review','accepted'),true)))$row['download_parts_total']=count(ClubGroundGeoProvider::overpassTiles($projection['bounds']));else $row['download_parts_total']=2;$baseTotal=$row['download_parts_total'];if(!empty($projection['coverage_check'])){$row['download_stage']='coverage_check';$row['download_parts_total']=$baseTotal*2;$row['download_parts_done']+= $baseTotal;}else $row['download_stage']='initial';$row['last_part_source']=$projection['last_part_source']??'';$row['regional_sources']=$projection['regional_sources']??array();unset($row['projection_json'],$row['lock_token']);}unset($row);return $rows;}
 public function diagnostics(){return $this->provider->status()+array('application_budgets'=>$this->quotaStatus());}
 public function quotaStatus(){$out=array();foreach($this->rows('SELECT * FROM club_ground_geo_limits')as$row)if(isset(ClubGroundGeoBudget::limits()[$row['service']]))$out[]=ClubGroundGeoBudget::inspect($row,$row['service'],time());return $out;}
 private function affected($q,$p=array()){$s=$this->sql($q,$p);try{return (int)$s->affected_rows;}finally{$s->close();}}
 private function failStep($id,$token,Throwable $e){if($e instanceof ClubGroundGeoRetryException&&!$e->exhausted)return $this->affected('UPDATE club_ground_imports SET status=?,last_error=?,lock_token=?,locked_until=?,updated_at=? WHERE id=? AND lock_token=?',array('waiting',mb_substr($e->getMessage(),0,500),'',max(time()+1,$e->nextAt),time(),(int)$id,$token));$detail=mb_substr(preg_replace('/\s+/u',' ',get_class($e).': '.$e->getMessage()),0,430);if($e instanceof mysqli_sql_exception){error_log('ClubGroundGeo import #'.(int)$id.' '.$detail);$detail='Datenbankfehler (Code '.$e->getCode().'). PHP-Serverprotokoll prüfen.';}return $this->affected('UPDATE club_ground_imports SET status=?,last_error=?,lock_token=?,locked_until=0,updated_at=? WHERE id=? AND lock_token=?',array('failed',$detail,'',time(),(int)$id,$token));}
 private function checkpoint($row,$token,$status,$progress,$features,$scene,$cursor,$revision=null){$changed=$this->affected('UPDATE club_ground_imports SET status=?,resume_status=?,progress=?,projection_json=?,features_json=?,scene_json=?,cursor_pos=?,result_revision_id=?,last_error=?,lock_token=?,locked_until=0,updated_at=? WHERE id=? AND lock_token=?',array($status,$status,$progress,$row['projection_json'],self::json($features),self::json($scene),$cursor,$revision,'','',time(),(int)$row['id'],$token));if($changed!==1)throw new RuntimeException('Auftragssperre inzwischen geändert. Status aktualisieren; es wurde kein fremder Zwischenstand überschrieben.');}
 public function enqueue($site,$version,array $b,$angle,$view,$raw,$admin,$importChecked=false,$autoRun=0,$autoSource=null){if($importChecked!==true)throw new RuntimeException('Ausschnitt und Importvoraussetzungen zuerst ausdrücklich prüfen und bestätigen.');$s=$this->editor->site($site);if((int)$s['edit_version']!==(int)$version)throw new RuntimeException('Entwurf inzwischen geändert. Neu laden.');$eligibility=$this->importEligibility($s);if(!$autoRun&&!$eligibility['confirmed'])throw new RuntimeException($eligibility['reason']);$p=ClubGroundGeoGeometry::projection($b,$angle,$view);if($autoRun){$run=$this->one('SELECT team_id,state_json FROM club_ground_auto_runs WHERE id=?',array((int)$autoRun));$state=$run?json_decode($run['state_json'],true):array();$source=$state['sources'][$autoSource]??array();if(!$run||(int)$run['team_id']!==(int)$s['team_id']||(int)($state['targets'][$source['target']??'']['site_id']??0)!==(int)$site||($source['bounds']??null)!=$p['bounds'])throw new RuntimeException('Unzulässige automatische Importzuordnung.');$s['scene']['meta']['latitude']=$source['latitude'];$s['scene']['meta']['longitude']=$source['longitude'];}$features=null;if($raw!==''){if(!is_string($raw)||strlen($raw)>6291456)throw new InvalidArgumentException('OSM-JSON maximal 6 MB.');ClubGroundGeoGeometry::guardMemory(strlen($raw));$data=ClubGroundOsmFile::read($raw);$features=ClubGroundGeoGeometry::features($data);}$this->db->connection->begin_transaction();try{$locked=$this->one('SELECT edit_version FROM club_ground_sites WHERE id=? FOR UPDATE',array((int)$site));if(!$locked||(int)$locked['edit_version']!==(int)$version)throw new RuntimeException('Entwurf inzwischen geändert.');$eligibility=$this->importEligibility($s);if(!$autoRun&&!$eligibility['confirmed'])throw new RuntimeException($eligibility['reason']);$active=$this->rows("SELECT id,bounds_json FROM club_ground_imports WHERE site_id=? AND status IN ('queued','convert','finish','running','waiting') ORDER BY id",array((int)$site));
 foreach($active as $job) if(json_decode($job['bounds_json'],true)==$p['bounds']){
  if($autoRun)$this->attachAutomaticImport($autoRun,$autoSource,$job['id']);
  $this->db->connection->commit();
  return (int)$job['id'];
 }
 // An automatic run can have several independent source windows for one target, e.g. training and youth.
 // They only stage separate revisions. Manual imports still wait for the current site's import.
 if($active && !$autoRun) throw new RuntimeException('Für diesen Standort läuft bereits Import #'.$active[0]['id'].'. Diesen Auftrag fortsetzen, statt einen weiteren anzulegen.');
 $id=$this->run('INSERT INTO club_ground_imports(site_id,base_version,status,resume_status,progress,bounds_json,projection_json,features_json,scene_json,created_by,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)',array((int)$site,(int)$version,$features?'convert':'queued',$features?'convert':'queued',$features?25:0,self::json($p['bounds']),self::json($p),$features?self::json($features):null,self::json(ClubGroundGeoGeometry::scene($s['scene'],$p,0)),(int)$admin,time(),time()));if($autoRun)$this->attachAutomaticImport($autoRun,$autoSource,$id);$this->db->connection->commit();return $id;}catch(Throwable $e){$this->db->connection->rollback();throw $e;}}
 private function attachAutomaticImport($run,$source,$id) {
  $this->run('INSERT INTO club_ground_auto_imports(run_id,source_key,import_id) VALUES(?,?,?) ON DUPLICATE KEY UPDATE import_id=VALUES(import_id)',array($run,$source,$id));
 }
 public function paused($id){$transport=new ClubGroundGeoTransportService($this->db);return $transport->ready()&&(bool)$this->one("SELECT m.import_id FROM club_ground_auto_imports m JOIN club_ground_auto_runs a ON a.id=m.run_id WHERE m.import_id=? AND a.status IN ('paused','cancelled') AND NOT EXISTS (SELECT 1 FROM club_ground_auto_imports n JOIN club_ground_auto_runs b ON b.id=n.run_id WHERE n.import_id=m.import_id AND b.status IN ('queued','running','waiting','needs_input')) LIMIT 1",array((int)$id));}
 public function processNext(){foreach($this->rows("SELECT id,site_id FROM club_ground_imports WHERE status='waiting' OR (status IN ('queued','convert','finish') AND locked_until>0 AND lock_token='') ORDER BY updated_at,id LIMIT 100")as$waiting)if(!$this->paused($waiting['id']))$this->wakeCached($waiting['site_id'],$waiting['id']);$transport=new ClubGroundGeoTransportService($this->db);$exclude=$transport->ready()?" AND NOT EXISTS (SELECT 1 FROM club_ground_auto_imports m JOIN club_ground_auto_runs a ON a.id=m.run_id WHERE m.import_id=club_ground_imports.id AND a.status IN ('paused','cancelled') AND NOT EXISTS (SELECT 1 FROM club_ground_auto_imports n JOIN club_ground_auto_runs b ON b.id=n.run_id WHERE n.import_id=m.import_id AND b.status IN ('queued','running','waiting','needs_input')))":'';$r=$this->one("SELECT id FROM club_ground_imports WHERE status IN ('queued','convert','finish','running','waiting') AND locked_until<=?".$exclude." ORDER BY updated_at,id LIMIT 1",array(time()));return $r?$this->step($r['id']):null;}
 public function step($id,$site=0){
  $row=$this->one('SELECT * FROM club_ground_imports WHERE id=?',array((int)$id));
  if(!$row||($site&&(int)$row['site_id']!==(int)$site))throw new RuntimeException('Importauftrag nicht gefunden.');
  if($this->paused($id))return $this->jobs($row['site_id']);if($row['status']!=='running'&&$this->wakeCached($row['site_id'],$id))$row=$this->one('SELECT * FROM club_ground_imports WHERE id=?',array((int)$id));
  if(!in_array($row['status'],array('queued','convert','finish','running','waiting'),true))return $this->jobs($row['site_id']);
  $phase=in_array($row['status'],array('running','waiting'),true)?$row['resume_status']:$row['status'];
  if(!in_array($phase,array('queued','convert','finish'),true))throw new RuntimeException('Ungültige gespeicherte Importphase. Serverprotokoll prüfen.');
  $transport=new ClubGroundGeoTransportService($this->db);$timing=$this->importTiming($row,$transport->ready()?$transport->state($id):array());if($timing['blocked_seconds']>0&&($row['status']==='running'||!$this->canResumeCached($row['site_id'],$id)))return $this->jobs($row['site_id']);
  $token=bin2hex(random_bytes(16));
  // Read the statement counter BEFORE close(). mysqlnd resets the connection counter on COM_STMT_CLOSE.
  $changed=$this->affected('UPDATE club_ground_imports SET status=?,resume_status=?,progress=?,last_error=?,lock_token=?,locked_until=?,updated_at=? WHERE id=? AND locked_until<=? AND status=? AND cursor_pos=? AND projection_json=? AND lock_token=?',array('running',$phase,max((int)$row['progress'],$phase==='queued'?5:0),'',$token,time()+90,time(),(int)$id,time(),$row['status'],$row['cursor_pos'],$row['projection_json'],$row['lock_token']));
  if($changed!==1)return $this->jobs($row['site_id']);
  $done=false;$reserve=str_repeat('x',262144);
  if(function_exists('register_shutdown_function'))register_shutdown_function(function()use(&$done,&$reserve,$id,$token){$reserve=null;if($done)return;$last=error_get_last();if(!$last||!in_array($last['type'],array(E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR),true))return;try{$this->failStep($id,$token,new RuntimeException('PHP-Ausführung abgebrochen (Zeit-/Speicherlimit oder fataler Fehler). Serverprotokoll prüfen und denselben Auftrag wiederaufnehmen.'));}catch(Throwable $ignored){error_log('ClubGroundGeo #'.(int)$id.': Abbruchstatus konnte nicht gespeichert werden; Lease ermöglicht spätere Wiederaufnahme.');}});
  try{
   $p=json_decode($row['projection_json'],true,128,JSON_THROW_ON_ERROR);
   $scene=json_decode($row['scene_json'],true,128,JSON_THROW_ON_ERROR);
   if(!is_array($p)||!is_array($scene))throw new RuntimeException('Gespeicherter Importzwischenstand fehlt oder ist ungültig.');
   $scene['geo']['import_id']=(int)$id;$cursor=(int)$row['cursor_pos'];
   $features=$row['features_json']?json_decode($row['features_json'],true,128,JSON_THROW_ON_ERROR):null;
   if($phase==='queued'){
    $pool=$this->regionalPool();
    $part=(int)($p['fetch_cursor']??0);
    $parts=$this->importPlan($p);
    $p['fetch_plan']=$parts;
    $p['fetch_total']=count($parts);
    if($part===count($parts)&&is_array($features)){
     $features=isset($features['elements'])?ClubGroundGeoGeometry::features($features):$features;
     $p['last_part_source']='Vollständiger gespeicherter Import';
     $row['projection_json']=self::json($p);
     $this->checkpoint($row,$token,$features?'convert':'empty',$features?25:100,$features,$scene,0);
     return $this->jobs($row['site_id']);
    }
    if(!isset($parts[$part]))throw new RuntimeException('Ungültiger gespeicherter Downloadschritt.');
    $store=new ClubGroundImportParts($this->db);
    if(!$store->ready())throw new RuntimeException('Migration 202611100003 für dauerhafte Importteile ausführen.');
    $cached=$this->localPart($id,$parts[$part],$store);
    if($cached){
     [$download,$origin]=$cached;
    }elseif(!$this->allowPublic($id)){
     if(!$pool)throw new RuntimeException('Regionalimport benötigt Migration 202611100004.');
     $hasStoredParts=$this->hasStoredParts($id,$parts,$part,$store);
     $bounds=$this->regionalBounds($p,$parts,$part,$hasStoredParts);
     $download=$this->fetchRegional($pool,$bounds,$p);
     $origin='Regionaler OSM-Pool';
     if(!$hasStoredParts){
      $p['fetch_total']=1;
      $p['fetch_cursor']=1;
      $p['last_part_source']=$origin;
      unset($p['coverage_check']);
      $features=ClubGroundGeoGeometry::features($download);
      $row['projection_json']=self::json($p);
      $this->checkpoint($row,$token,$features?'convert':'empty',$features?25:100,$features,$scene,0);
      return $this->jobs($row['site_id']);
     }
    }elseif($pool&&!$pool->importWindows($p['bounds'])['gaps']){
     $download=$this->fetchRegional($pool,$this->regionalBounds($p,$parts,$part,true),$p);
     $origin='Regionaler OSM-Pool';
    }else{
     $download=$this->remote('overpass',$parts[$part],$id);
     $origin=$this->lastFetchSource;
    }
    $p['last_part_source']=$origin;
    $store->save($id,hash('sha256',$parts[$part]),$download,$origin,$token);
    // Permanent import parts take precedence over duplicate regional objects from the same tile.
    $previous=$part>0&&is_array($features)?$features:array();
    $raw=$origin==='Regionaler OSM-Pool'&&isset($previous['elements'])
     ?ClubGroundGeoProvider::mergeOverpass($download,$previous):ClubGroundGeoProvider::mergeOverpass($previous,$download);
    $p['fetch_cursor']=$part+1;
    if($part+1<count($parts)){
     if($this->affected('UPDATE club_ground_imports SET status=?,resume_status=?,progress=?,projection_json=?,features_json=?,last_error=?,lock_token=?,locked_until=0,updated_at=? WHERE id=? AND lock_token=?',array('queued','queued',5+(int)(20*($part+1)/count($parts)),self::json($p),self::json($raw),'','',time(),(int)$id,$token))!==1)throw new RuntimeException('Download-Zwischenstand inzwischen geändert.');
    }else{ $features=ClubGroundGeoGeometry::features($raw);if(!$features){if($this->allowPublic($id)&&empty($p['coverage_check'])&&count($this->provider->endpoints())>1){$p['coverage_check']=1;$p['fetch_cursor']=0;$p['fetch_plan']=array_map(function($q){return $q.' /*single coverage verification*/';},$parts);(new ClubGroundGeoTransportService($this->db))->verifyEmptyElsewhere($id,$this->provider->endpoints());$row['projection_json']=self::json($p);$this->checkpoint($row,$token,'queued',15,array(),$scene,0);$done=true;return $this->jobs($row['site_id']);}$row['projection_json']=self::json($p);$this->checkpoint($row,$token,'empty',100,array(),$scene,0);$done=true;return $this->jobs($row['site_id']);}$row['projection_json']=self::json($p);$this->checkpoint($row,$token,'convert',25,$features,$scene,0);}
   }elseif($phase==='convert'){
    if(!is_array($features)||!count($features)||$cursor>count($features))throw new RuntimeException('Gespeicherte Geodaten oder Importcursor sind ungültig.');
    $stop=min(count($features),$cursor+40);
    for(;$cursor<$stop;$cursor++){$object=ClubGroundGeoGeometry::objects($features[$cursor],$p);if($object){$existing=array_search($object['id'],array_column($scene['objects'],'id'),true);if($existing===false)$scene['objects'][]=$object;else $scene['objects'][$existing]=$object;}}
    $status=$cursor===count($features)?'finish':'convert';$progress=25+(int)(65*$cursor/count($features));
    $scene=ClubGroundScene::validate($scene,$this->editor->assetMap($this->editor->site($row['site_id'])['team_id']));
    $this->checkpoint($row,$token,$status,$progress,$features,$scene,$cursor);
   }else{
    if(count($scene['objects'])<2)throw new RuntimeException('Keine Geometrie im gewählten Ausschnitt.');
    $scene=ClubGroundScene::validate($scene,$this->editor->assetMap($this->editor->site($row['site_id'])['team_id']));
    // Candidate creation and queue completion commit together: a resumed finish cannot duplicate the result.
    $this->db->connection->begin_transaction();
    try{
     $owned=$this->one('SELECT result_revision_id FROM club_ground_imports WHERE id=? AND lock_token=? FOR UPDATE',array((int)$id,$token));
     if(!$owned)throw new RuntimeException('Auftragssperre inzwischen geändert. Status aktualisieren.');
     $revision=(int)($owned['result_revision_id']??0);
     if(!$revision)$revision=$this->run('INSERT INTO club_ground_revisions(site_id,label,kind,snapshot_json,created_by,created_at) VALUES(?,?,?,?,?,?)',array($row['site_id'],'OSM-Import #'.(int)$id.' – Prüfung erforderlich','geo_generated',self::json($scene),$row['created_by'],time()));
     $this->checkpoint($row,$token,'review',100,$features,$scene,$cursor,$revision);
     $this->db->connection->commit();
    }catch(Throwable $e){$this->db->connection->rollback();throw $e;}
   }
  }catch(Throwable $e){
   try{if($this->failStep($id,$token,$e)!==1)throw new RuntimeException('Auftragsstatus konnte nicht gespeichert werden. Status aktualisieren und Serverprotokoll prüfen.');}
   catch(Throwable $writeError){throw new RuntimeException('Import #'.(int)$id.': '.$e->getMessage().' Statusspeicherung fehlgeschlagen: '.$writeError->getMessage(),0,$writeError);}
  }finally{$done=true;$reserve=null;}
  return $this->jobs($row['site_id']);
 }
 /** Stage only a separate partial candidate; original cursor/raw data remain resumable. */
 private function dataRoute(array $row) {
  $status=$row['status'];
  if($status==='running'&&(int)$row['locked_until']>time())return array('code'=>'processing','ready'=>false);
  if(in_array($row['resume_status'],array('convert','finish'),true))return array('code'=>'local_processing','ready'=>true);
  if($row['resume_status']!=='queued')return array('code'=>'finished','ready'=>false);
  $projection=json_decode($row['projection_json'],true,128,JSON_THROW_ON_ERROR);
  $plan=$this->importPlan($projection);
  $cursor=(int)($projection['fetch_cursor']??0);
  if($cursor===count($plan))return array('code'=>'local_processing','ready'=>$status!=='failed');
  if(!isset($plan[$cursor]))return array('code'=>'error','ready'=>false);
  $id=(int)$row['id'];
  $store=new ClubGroundImportParts($this->db);
  $query=$plan[$cursor];
  if($store->ready()&&$store->available($id,hash('sha256',$query)))return array('code'=>'saved_part','ready'=>true);
  if($this->one('SELECT 1 FROM club_ground_geo_cache WHERE cache_key=? AND expires_at>?',array(hash('sha256','overpass|'.$query),time())))return array('code'=>'cache','ready'=>true);
  $pool=$this->regionalPool();
  if($this->allowPublic($id)&&(!$pool||$pool->importWindows($projection['bounds'])['gaps']))return array('code'=>'external','ready'=>false);
  if(!$pool)return array('code'=>'migration_missing','ready'=>$status!=='failed'&&!str_contains($row['last_error']??'','202611100004'));
  $bounds=$this->regionalBounds($projection,$plan,$cursor,$this->hasStoredParts($id,$plan,$cursor,$store));
  $coverage=$pool->importWindows($bounds);
  if(!$coverage['gaps'])return array('code'=>'regional_cache','ready'=>true);
  if($coverage['new'])return array('code'=>'missing_region','ready'=>true);
  if($coverage['terminal']&&!$coverage['pending'])return array('code'=>'error','ready'=>$status!=='failed'&&$status!=='partial','error'=>$coverage['error']);
  return array('code'=>in_array('running',$coverage['statuses'],true)?'worker_running':(in_array('retry',$coverage['statuses'],true)?'worker_retry':'worker_wait'),
   'ready'=>in_array($status,array('queued','waiting'),true)&&(int)$row['locked_until']>time()&&($row['lock_token']??'')===''&&!str_starts_with($row['last_error']??'','Regionalimport'),'configured'=>$pool->enabled(),'regional_tasks'=>array_values(array_filter(array_map(fn($key)=>$pool->taskStatus($key),$coverage['task_keys']))),'worker_statuses'=>$coverage['statuses'],'error'=>$coverage['error']);
 }
 public function canResumeCached($site,$id) {
  $row=$this->one('SELECT * FROM club_ground_imports WHERE id=? AND site_id=?',array((int)$id,(int)$site));
  return $row&&$this->dataRoute($row)['ready'];
 }
 public function wakeCached($site,$id) {
  if(!$this->canResumeCached($site,$id))return false;
  return $this->affected("UPDATE club_ground_imports SET status=resume_status,lock_token='',locked_until=0,updated_at=? WHERE id=? AND site_id=? AND (status IN ('waiting','failed') OR (status IN ('queued','convert','finish') AND lock_token='' AND locked_until>?))",array(time(),$id,$site,time()))>0;
 }
 public function partial($site,$id,$admin){$this->db->connection->begin_transaction();try{$r=$this->one('SELECT * FROM club_ground_imports WHERE id=? AND site_id=? FOR UPDATE',array((int)$id,(int)$site));if(!$r)throw new RuntimeException('Quellimport fehlt.');if(in_array($r['status'],array('review','partial'),true)){$this->db->connection->commit();return (int)$r['result_revision_id'];}if($r['status']==='running'&&(int)$r['locked_until']>time())throw new RuntimeException('Quellschritt arbeitet noch.');$scene=json_decode($r['scene_json'],true,128,JSON_THROW_ON_ERROR);$p=json_decode($r['projection_json'],true);$data=$r['features_json']?json_decode($r['features_json'],true,128,JSON_THROW_ON_ERROR):array();$features=array();try{if(isset($data['elements'])&&$data['elements'])$features=ClubGroundGeoGeometry::features($data);elseif(!isset($data['elements']))$features=$data;}catch(InvalidArgumentException $invalid){$features=array();/* Keep invalid/oversized raw evidence in the job; only previously validated scene objects enter this partial candidate. */}foreach(array_slice($features,(int)$r['cursor_pos'])as$f){$o=ClubGroundGeoGeometry::objects($f,$p);if($o&&!in_array($o['id'],array_column($scene['objects'],'id'),true))$scene['objects'][]=$o;}$scene['geo']['placeholder_acknowledged']=false;$scene=ClubGroundScene::validate($scene,$this->editor->assetMap($this->editor->site($site)['team_id']));$rev=$this->run('INSERT INTO club_ground_revisions(site_id,label,kind,snapshot_json,created_by,created_at) VALUES(?,?,?,?,?,?)',array($site,'Unvollständige OSM-Quelle #'.$id.' – gespeicherte Teildaten','geo_partial',self::json($scene),$admin,time()));$this->run('UPDATE club_ground_imports SET status=?,result_revision_id=?,lock_token=?,locked_until=0,updated_at=? WHERE id=?',array('partial',$rev,'',time(),$id));$this->db->connection->commit();return $rev;}catch(Throwable $e){$this->db->connection->rollback();throw $e;}}
 public function resumePartial($site,$id){$this->db->connection->begin_transaction();try{$r=$this->one('SELECT * FROM club_ground_imports WHERE id=? AND site_id=? FOR UPDATE',array((int)$id,(int)$site));if(!$r||!in_array($r['status'],array('partial','empty'),true))throw new RuntimeException('Keine unvollständige Quelle.');$transport=new ClubGroundGeoTransportService($this->db);if($transport->ready())$transport->reset($id);$p=json_decode($r['projection_json'],true);if($r['status']==='empty'){$p['fetch_cursor']=0;$p['empty_retry']=(int)($p['empty_retry']??0)+1;$cycle=$p['empty_retry'];$p['fetch_plan']=array_map(function($q)use($cycle){return $q.' /*explicit empty retry '.$cycle.'*/';},ClubGroundGeoProvider::overpassTiles($p['bounds']));unset($p['coverage_check']);$this->run('UPDATE club_ground_imports SET projection_json=?,features_json=NULL,resume_status=? WHERE id=?',array(self::json($p),'queued',$id));$r['resume_status']='queued';}$progress=$r['resume_status']==='queued'?5+(int)(20*($p['fetch_cursor']??0)/max(1,$p['fetch_total']??2)):25;$this->run('UPDATE club_ground_imports SET status=resume_status,progress=?,result_revision_id=NULL,lock_token=?,locked_until=0,updated_at=? WHERE id=?',array($progress,'',time(),$id));$this->db->connection->commit();}catch(Throwable $e){$this->db->connection->rollback();throw $e;}}
 public function resumeWithJson($site,$id,$raw){if(!is_string($raw)||strlen($raw)>6291456)throw new RuntimeException('OSM-JSON maximal 6 MB.');ClubGroundGeoGeometry::guardMemory(strlen($raw));$manual=ClubGroundOsmFile::read($raw);$features=ClubGroundGeoGeometry::features($manual);if(!$features)throw new RuntimeException('Die Datei enthält keine darstellbaren Geometrien; keine vorhandenen Daten werden ersetzt.');$this->db->connection->begin_transaction();try{$r=$this->one('SELECT * FROM club_ground_imports WHERE id=? AND site_id=? FOR UPDATE',array((int)$id,(int)$site));if(!$r||!in_array($r['status'],array('failed','waiting','queued','partial','empty','review'),true))throw new RuntimeException('Dateiimport nur für einen ruhenden oder fehlgeschlagenen Import; laufende Verarbeitung zuerst pausieren.');$saved=$r['features_json']?json_decode($r['features_json'],true,128,JSON_THROW_ON_ERROR):array();if(isset($saved['elements']))$features=ClubGroundGeoGeometry::features(ClubGroundGeoProvider::mergeOverpass($saved,$manual));elseif($saved){$byId=array();foreach(array_merge($saved,$features)as$f)$byId[$f['id']]=$f;$features=array_values($byId);}$this->run('INSERT IGNORE INTO club_ground_import_parts(import_id,part_key,payload_json,endpoint,element_count,created_at) VALUES(?,?,?,?,?,?)',array($id,hash('sha256','manual|'.$raw),self::json($manual),'manual_osm_file',count($manual['elements']),time()));$this->run('UPDATE club_ground_imports SET features_json=?,status=?,resume_status=?,cursor_pos=0,result_revision_id=NULL,progress=25,last_error=?,locked_until=0,lock_token=?,updated_at=? WHERE id=?',array(self::json($features),'convert','convert','','',time(),(int)$id));$this->db->connection->commit();}catch(Throwable $e){$this->db->connection->rollback();throw $e;}return $this->jobs($site);}
 public function retry($site,$id){$this->editor->site($site);$this->db->connection->begin_transaction();try{$r=$this->one('SELECT * FROM club_ground_imports WHERE id=? AND site_id=? FOR UPDATE',array((int)$id,(int)$site));if(!$r||$r['status']!=='failed')throw new RuntimeException('Kein fehlgeschlagener Import.');if(!in_array($r['resume_status'],array('queued','convert','finish'),true))throw new RuntimeException('Ungültige Wiederaufnahmephase.');$transport=new ClubGroundGeoTransportService($this->db);if($transport->ready())$transport->reset($id);$next=$this->allowPublic($id)&&$transport->ready()?$transport->state($id)['next_at']:0;if($this->affected('UPDATE club_ground_imports SET status=resume_status,lock_token=?,locked_until=?,updated_at=? WHERE id=? AND site_id=? AND status=?',array('',(int)$next,time(),(int)$id,(int)$site,'failed'))!==1)throw new RuntimeException('Auftrag inzwischen geändert.');$this->db->connection->commit();}catch(Throwable $e){$this->db->connection->rollback();throw $e;}return $this->jobs($site);}
 public function decide($site,$version,$id,$accept,$admin){$transport=new ClubGroundGeoTransportService($this->db);if($transport->ready()&&$this->one('SELECT run_id FROM club_ground_auto_imports WHERE import_id=? LIMIT 1',array((int)$id)))throw new RuntimeException('Dieser Quellimport gehört zum Ein-Klick-Generator. Dort die zusammengeführten Ergebnisse prüfen und übernehmen; einzelne Quellen ersetzen keinen Entwurf.');$this->db->connection->begin_transaction();try{$r=$this->one('SELECT * FROM club_ground_imports WHERE id=? AND site_id=? FOR UPDATE',array((int)$id,(int)$site));$s=$this->one('SELECT * FROM club_ground_sites WHERE id=? FOR UPDATE',array((int)$site));if(!$r||!$s||$r['status']!=='review'||!$r['result_revision_id'])throw new RuntimeException('Kein prüfbares Importergebnis.');if($accept&&((int)$version!==(int)$r['base_version']||(int)$s['edit_version']!==(int)$version))throw new RuntimeException('Entwurf inzwischen geändert. Importergebnis in Versionen ansehen und bei Bedarf bewusst wiederherstellen.');if($accept){$candidate=$this->editor->revisionView($site,$r['result_revision_id'])['scene'];$candidate=ClubGroundScene::validate($candidate,$this->editor->assetMap($s['team_id']));$this->run('INSERT INTO club_ground_revisions(site_id,label,kind,snapshot_json,created_by,created_at) VALUES(?,?,?,?,?,?)',array((int)$site,'Geodatenimport übernommen #'.(int)$id,'geo_accept',self::json($candidate),(int)$admin,time()));$this->run('UPDATE club_ground_sites SET draft_json=?,edit_version=edit_version+1,updated_at=? WHERE id=?',array(self::json($candidate),time(),(int)$site));}$this->run('UPDATE club_ground_imports SET status=?,updated_at=? WHERE id=?',array($accept?'accepted':'rejected',time(),(int)$id));$this->db->connection->commit();return $this->editor->site($site);}catch(Throwable $e){$this->db->connection->rollback();throw $e;}}
}

