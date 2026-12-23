<?php
/** Resumable, physical-site-only research alongside the existing ground pipeline. Never publishes scenes. */
class ClubGroundResearchService {
 private $db,$provider;
 public function __construct($db,$provider=null){$this->db=$db;$this->provider=$provider?:new ClubGroundResearchProvider;}
 private function stmt($q,array $p=array()){$s=$this->db->connection->prepare($q);if($p){$t=str_repeat('s',count($p));$s->bind_param($t,...$p);}$s->execute();return $s;}
 private function rows($q,array $p=array()){$s=$this->stmt($q,$p);$r=$s->get_result();$out=$r?$r->fetch_all(MYSQLI_ASSOC):array();$s->close();return $out;}
 private function run($q,array $p=array()){$s=$this->stmt($q,$p);$s->close();return (int)$this->db->connection->insert_id;}
 private static function json($v){return json_encode($v,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);}
 private function curationMap(int $team): array {
  $out=array();foreach($this->rows('SELECT reference_id,curation_json FROM club_ground_research_curation WHERE team_id=?',array($team))as$r)$out[(int)$r['reference_id']]=json_decode($r['curation_json'],true)?:array();return $out;
 }
 public function curate(int $team,int $id,array $input,int $admin): array {
  $key='ground_research_team_'.$team;if(empty($this->rows('SELECT GET_LOCK(?,0) ok',array($key))[0]['ok']))throw new RuntimeException('Recherche verarbeitet gerade diesen Verein. Bitte erneut versuchen.');
  try{
   if(!$this->rows('SELECT id FROM club_ground_research_references WHERE team_id=? AND id=?',array($team,$id)))throw new RuntimeException('Referenz fehlt.');
   $old=$this->curationMap($team)[$id]??array();
   if(array_key_exists('category',$input)){if($input['category']!==''&&!in_array($input['category'],ClubGroundReferenceQuality::CATEGORIES,true))throw new RuntimeException('Ungültige Kategorie.');if($input['category']==='')unset($old['category']);else $old['category']=$input['category'];}
   if(array_key_exists('spatial_types',$input)){if(!is_array($input['spatial_types'])||array_diff($input['spatial_types'],array_keys(ClubGroundSpatialReferences::TYPES)))throw new RuntimeException('Ungültiger räumlicher Referenztyp.');$old['spatial_types']=array_values(array_unique($input['spatial_types']));}
   foreach(array('hidden','preferred')as$k)if(array_key_exists($k,$input))$old[$k]=$input[$k]===true;
   $stored=$this->rows('SELECT metadata_json,site_key FROM club_ground_research_references WHERE id=? AND team_id=?',array($id,$team))[0];$job=$this->rows('SELECT state_json FROM club_ground_research_jobs WHERE team_id=?',array($team))[0];$jobState=json_decode($job['state_json'],true);$site=$jobState['sources'][$stored['site_key']]??array('name'=>$stored['site_key']);$site['_identity_context']=$jobState['sources'];$metadata=json_decode($stored['metadata_json'],true);
   foreach(array('identity','temporal')as$field)if(array_key_exists($field,$input)){
    $review=$input[$field];if(!is_array($review))throw new RuntimeException('Prüfung muss strukturiert übergeben werden.');$state=(string)($review['state']??'');$allowed=$field==='identity'?array('auto','confirmed','unclear','wrong'):array('auto','current','historical');if(!in_array($state,$allowed,true))throw new RuntimeException('Ungültiger Prüfstatus.');
    if($state==='auto'){unset($old[$field]);continue;}
    $reason=ClubGroundResearchEvidence::plain($review['reason']??'',1000);$url=(string)($review['source_url']??'');if($reason===''||!preg_match('~^https://[^\s<>]+$~D',$url))throw new RuntimeException('Begründung und HTTPS-Beleg für die manuelle Prüfung erforderlich.');
    if($field==='identity'&&$state==='confirmed'&&ClubGroundReferenceIdentity::inspect($metadata,$site)['hard_conflict'])throw new RuntimeException('Standortwiderspruch: falscher Standort kann nicht über Kategorie oder Bevorzugung freigegeben werden.');
    if($field==='temporal'&&$state==='current'&&ClubGroundReferenceQuality::evaluate($metadata,$site)['historical'])throw new RuntimeException('Historisches Aufnahmedatum widerspricht aktuellem Zustand. Neuere Referenz hinterlegen.');
    $old[$field]=array('state'=>$state,'reason'=>$reason,'source_url'=>$url,'admin'=>$admin,'at'=>time());
   }
   if(array_key_exists('property_review',$input)){
    if(!is_array($input['property_review']))throw new RuntimeException('Eigenschaftsprüfung muss strukturiert sein.');
    foreach($input['property_review']as$property=>$review){
     if(!isset(ClubGroundReferenceReview::PROPERTIES[$property])||!is_array($review))throw new RuntimeException('Unbekannte Eigenschaft.');
     $state=$review['state']??'pending';if(!in_array($state,array('pending','approved','not_suitable'),true))throw new RuntimeException('Ungültige Eigenschaftsprüfung.');
     if($state==='pending'){unset($old['property_review'][$property]);continue;}
     $reason=ClubGroundResearchEvidence::plain($review['reason']??'',1000);$url=(string)($review['source_url']??'');if(!$reason||!preg_match('~^https://[^\s<>]+$~D',$url))throw new RuntimeException('Begründung und HTTPS-Beleg erforderlich.');
     $old['property_review'][$property]=array('state'=>$state,'reason'=>$reason,'source_url'=>$url,'current_equivalence_confirmed'=>($review['current_equivalence_confirmed']??false)===true,'admin'=>$admin,'at'=>time());
    }
   }
   $old['admin']=$admin;$old['at']=time();
   $this->run('INSERT INTO club_ground_research_curation(reference_id,team_id,curation_json,updated_at) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE curation_json=VALUES(curation_json),updated_at=VALUES(updated_at)',array($id,$team,self::json($old),time()));
   return $this->view($team);
  }finally{$this->rows('SELECT RELEASE_LOCK(?)',array($key));}
 }
 public function manualReference(int $team,string $siteKey,array $input,int $admin): array {
  $view=$this->view($team);$site=$view['job']['state']['sources'][$siteKey]??null;if(!$site)throw new RuntimeException('Realen Standort auswählen.');
  $source=(string)($input['source_url']??'');$image=(string)($input['image_url']??'');$assetId=(int)($input['_asset_id']??0);$asset=null;if($assetId){$asset=(new ClubGroundEditorService($this->db))->asset($assetId,true);if((int)$asset['team_id']!==$team||!in_array($asset['kind'],array('reference','research_private'),true))throw new RuntimeException('Bild gehört nicht zu diesem Verein.');$image='club-ground-api.php?op='.($asset['kind']==='research_private'?'research_asset':'asset').'&id='.$assetId.($asset['kind']==='research_private'?'&team_id='.$team:'');}
  foreach($asset?array_filter(array($source)):array($source,$image)as$url){$host=parse_url($url,PHP_URL_HOST);if(!$host||!str_contains($host,'.')||filter_var($host,FILTER_VALIDATE_IP)||!ClubGroundResearchEvidence::allowedUrl($url,array($host)))throw new RuntimeException('Öffentliche HTTPS-Quellen- und Bildadresse erforderlich.');}
  $category=(string)($input['category']??'unknown');if(!in_array($category,ClubGroundReferenceQuality::CATEGORIES,true))throw new RuntimeException('Ungültige Kategorie.');
  $title=ClubGroundResearchEvidence::plain($input['title']??'Manuelle Referenz',500);if($title==='')throw new RuntimeException('Titel erforderlich.');
  $m=array('title'=>$title,'description'=>ClubGroundResearchEvidence::plain($input['description']??''),'categories'=>'','site_name'=>$site['name'],'source_url'=>$source,'image_url'=>$image,'thumbnail_url'=>$image,'manual_site_key'=>$siteKey,'source_key'=>'manual','private_reference'=>!empty($asset)&&$asset['kind']==='research_private','image_types'=>array('unknown'),'captured_at'=>ClubGroundResearchEvidence::plain($input['captured_at']??'',100),'license'=>ClubGroundResearchEvidence::plain($input['license']??'',200),'license_url'=>'','rights_status'=>'unclear','artist'=>'','credit'=>'','usage_terms'=>'','restrictions'=>'','sha1'=>'','asset_id'=>$assetId,'content_sha256'=>$asset['sha256']??'','width'=>(int)($asset['width']??0),'height'=>(int)($asset['height']??0),'latitude'=>null,'longitude'=>null,'retrieved_at'=>time(),'match'=>array('object'=>'','state'=>'needs_review','reason'=>'Manuelle Vorlage; Motiv, Aktualität und Rechte prüfen.'),'evidence_hash'=>hash('sha256',$source.'|'.$image));
  $key=hash('sha256','manual|'.$source.'|'.$image);
  $this->run("INSERT INTO club_ground_research_references(team_id,site_key,source_key,reference_key,metadata_json,updated_at) VALUES(?,?,'manual',?,?,?) ON DUPLICATE KEY UPDATE reference_key=VALUES(reference_key)",array($team,$siteKey,$key,self::json($m),time()));
  $id=(int)$this->rows('SELECT id FROM club_ground_research_references WHERE team_id=? AND site_key=? AND reference_key=?',array($team,$siteKey,$key))[0]['id'];
  return $this->curate($team,$id,array('category'=>$category,'preferred'=>true),$admin);
 }
 public function uploadReference(int $team,string $site,array $input,string $bytes,int $admin): array {
  $view=$this->view($team);if(!isset($view['job']['state']['sources'][$site]))throw new RuntimeException('Realen Standort wählen.');
  $asset=(new ClubGroundEditorService($this->db))->importPng($team,ClubGroundResearchEvidence::plain($input['title']??'Manuelle Referenz',160),'research_private',$bytes,$admin);
  $input['_asset_id']=$asset;return $this->manualReference($team,$site,$input,$admin);
 }
 public function privateAsset(int $team,int $id): array {
  $a=(new ClubGroundEditorService($this->db))->asset($id,true);if((int)$a['team_id']!==$team||$a['kind']!=='research_private')throw new RuntimeException('Private Prüfvorlage nicht verfügbar.');return $a;
 }
 public function foundation(int $team,string $key): array {
  $job=$this->rows('SELECT state_json FROM club_ground_research_jobs WHERE team_id=?',array($team))[0]??null;$state=$job?json_decode($job['state_json'],true):array();$site=$state['sources'][$key]??null;if(!$site)throw new RuntimeException('Realen Standort wählen.');
  if(!is_numeric($site['latitude']??null)||!is_numeric($site['longitude']??null)||abs((float)$site['latitude'])>90||abs((float)$site['longitude'])>180)throw new RuntimeException('Zuerst belastbare Standortkoordinaten hinterlegen.');$bounds=self::bounds($site);$elements=array();$pool=new ClubGroundRegionalPool($this->db);$complete=false;
  if($pool->ready()){$coverage=$pool->coverage($bounds);$complete=empty($coverage['gaps']);$elements=$pool->data($coverage['windows'],$bounds)['elements'];}
  $used=array();try{$elements=array_merge($elements,array_values($this->savedImports($team,$bounds,$used)));}catch(mysqli_sql_exception $e){if($e->getCode()!==1146)throw $e;}
  $profiles=$this->profiles($team,$key);foreach($this->rows('SELECT id,object_key,admin_json FROM club_ground_research_buildings WHERE team_id=? AND site_key=?',array($team,$key))as$row){$annotations=json_decode($row['admin_json']??'[]',true)?:array();$profiles[$row['object_key']]['review_id']=(int)$row['id'];$profiles[$row['object_key']]['use_review']=$annotations['club_use']??null;}$rows=array();foreach($elements as$e){$id=$e['type'].'_'.$e['id'];$rows[$id]=$e;}
  foreach($site['pitch_evidence']??array()as$pitch)if(!empty($pitch['geometry'])&&preg_match('~^https://(?:www\.)?openstreetmap.org/(node|way|relation)/(\d+)$~D',$pitch['source_url']??'',$match)){$id=$match[1].'_'.$match[2];if(!isset($rows[$id]))$rows[$id]=array('type'=>$match[1],'id'=>$match[2],'tags'=>$pitch['tags']??array('leisure'=>'pitch'),'geometry'=>$pitch['geometry']);}
  foreach($profiles as$id=>$p)if(!isset($rows[$id])){$parts=explode('_',$id);$rows[$id]=array('type'=>$parts[0],'id'=>$parts[1]??0,'tags'=>$p['tags'],'geometry'=>$p['geometry']);}
  return ClubGroundTerrainFoundation::build($site,array_values($rows),$profiles,$complete);
 }
 public function completeReview(int $team): array {
  $view=$this->view($team);if(($view['job']['status']??'')!=='review')throw new RuntimeException('Recherche muss zuerst den Prüfstatus erreichen.');
  foreach($view['references']as$r)if($r['decision']==='pending'&&!$r['metadata']['unsuitable']&&empty($r['metadata']['manual']['hidden']))throw new RuntimeException('Geeignete sichtbare Referenzen zuerst prüfen oder ausblenden.');
  $this->run("UPDATE club_ground_research_jobs SET status='completed',updated_at=? WHERE team_id=? AND status='review'",array(time(),$team));return $this->view($team);
 }
 public function nextDue(): int {
  $row=$this->rows("SELECT MIN(next_at) due_at FROM club_ground_research_jobs WHERE status IN ('queued','running','waiting','retrying') AND locked_until<=?",array(time()))[0]??array();return (int)($row['due_at']??0);
 }
 public function pumpTeam(int $team): array {
  $started=microtime(true);for($i=0;$i<48&&microtime(true)-$started<3;$i++){
   if($this->step($team))continue;
   $job=$this->rows('SELECT status,next_at,locked_until FROM club_ground_research_jobs WHERE team_id=?',array($team))[0]??null;$delay=$job?(int)$job['next_at']-time():0;
   if($job&&in_array($job['status'],array('queued','waiting','retrying'),true)&&(int)$job['locked_until']<=time()&&$delay>0&&$delay<=2&&microtime(true)-$started+$delay<2.75)usleep($delay*1000000);else break;
  }return $this->view($team);
 }
 public function ready(): bool {try{$this->rows('SELECT id FROM club_ground_research_jobs LIMIT 0');$this->rows('SELECT reference_id FROM club_ground_research_curation LIMIT 0');return true;}catch(mysqli_sql_exception $e){if($e->getCode()===1146)return false;throw $e;}}
 private function adapters(): array {$raw=json_decode((string)getenv('FTG_GROUND_RESEARCH_ADAPTERS'),true);$out=array();foreach(is_array($raw)?$raw:array()as$key=>$class)if(is_string($class)&&preg_match('/^[A-Za-z][A-Za-z0-9_]{0,119}$/D',$class)&&class_exists($class)&&is_subclass_of($class,ClubGroundReferenceSourceProvider::class))$out[$key]=$class;return $out;}
 public function sources(): array {$out=$this->rows('SELECT * FROM club_ground_research_sources ORDER BY source_key');$adapters=$this->adapters();foreach($out as&$s){$s['policy']=json_decode($s['policy_json'],true);$extra=json_decode((string)getenv('FTG_GROUND_RESEARCH_POLICIES'),true);if(isset($extra[$s['source_key']])&&is_array($extra[$s['source_key']]))$s['policy']=array_replace($s['policy'],$extra[$s['source_key']]);unset($s['policy_json']);$s['adapter_available']=in_array($s['source_key'],array('commons','osm_local'),true)||(isset($adapters[$s['source_key']])&&!empty($s['policy']['automation_allowed'])&&!empty($s['policy']['page_hosts'])&&!empty($s['policy']['image_hosts'])&&empty($s['policy']['paid']));$s['effective_enabled']=(bool)$s['enabled']&&$s['adapter_available'];}return $out;}
 public function sourceSave(string $key,bool $enabled,int $interval,string $policy): array {
  $source=array_values(array_filter($this->sources(),fn($s)=>$s['source_key']===$key))[0]??null;if(!$source)throw new RuntimeException('Quelle fehlt.');
  if($enabled&&!$source['adapter_available'])throw new RuntimeException('Zuerst einen zugelassenen serverseitigen Quellenadapter einrichten.');
  if($enabled&&!preg_match('~^https://[^\s<>]+$~D',$policy))throw new RuntimeException('Dokumentierte Nutzungsrichtlinie erforderlich.');
  if($interval<1||$interval>3600)throw new RuntimeException('Quellenabstand muss 1–3600 Sekunden betragen.');
  $p=$source['policy'];$p['interval_seconds']=$interval;$p['policy_url']=$policy;
  $this->run('UPDATE club_ground_research_sources SET enabled=?,policy_json=?,updated_at=? WHERE source_key=?',array((int)$enabled,self::json($p),time(),$key));return $this->sources();
 }
 public function start(int $team,int $admin,bool $refresh=false): array {
  if(!$this->ready())throw new RuntimeException('Migrationen 202611110002 und 202611110003 für Architektur & Referenzen erforderlich.');
  $lockKey='ground_research_team_'.$team;$lock=$this->rows('SELECT GET_LOCK(?,0) ok',array($lockKey));if(empty($lock[0]['ok']))return $this->view($team);
  try{
   $old=$this->rows('SELECT * FROM club_ground_research_jobs WHERE team_id=?',array($team))[0]??null;
   if($old&&in_array($old['status'],array('queued','running','waiting','retrying'),true))return $this->view($team);
   if($old&&!$refresh)return $this->view($team);
$oldState=$old?json_decode($old['state_json'],true):array();
   $geo=new ClubGroundGeoService($this->db);$data=$geo->bootstrap($team);$plan=ClubGroundLocationResolver::plan($data);$sources=array();
   foreach($plan as$key=>$src){$src['key']=$key;$src['phase']='location';$src['next_at']=0;$src['tries']=0;$src['query_index']=0;$src['queries_done']=0;$src['queries_failed']=0;$src['error']='';$src['found']=0;$src['processed_requests']=$oldState['sources'][$key]['processed_requests']??array();$src['structured_requests']=$oldState['sources'][$key]['structured_requests']??array();$src['queries']=ClubGroundReferenceQuality::queries($src);$src['photo_queries']=$src['queries'];$sources[$key]=$src;}
   $state=array('schema'=>2,'started_at'=>microtime(true),'active_ms'=>0,'last_success_at'=>0,'metrics'=>array('requests_ok'=>0,'requests_failed'=>0,'cache_hits'=>0,'found'=>0,'rejected'=>0),'team'=>$data['team'],'sources'=>$sources,'log'=>array(),'message'=>'Recherche für getrennte reale Standorte vorbereitet.');
   $this->run("INSERT INTO club_ground_research_jobs(team_id,created_by,status,state_json,created_at,updated_at) VALUES(?,?,'queued',?,?,?) ON DUPLICATE KEY UPDATE created_by=VALUES(created_by),status='queued',state_json=VALUES(state_json),locked_until=0,next_at=0,attempts=0,last_error='',updated_at=VALUES(updated_at)",array($team,$admin,self::json($state),time(),time()));
   return $this->view($team);
  }finally{$this->rows('SELECT RELEASE_LOCK(?)',array($lockKey));}
 }
 private static function bounds(array $src): array {$dy=600/111320;$dx=600/(111320*cos(deg2rad($src['latitude'])));return array($src['latitude']-$dy,$src['longitude']-$dx,$src['latitude']+$dy,$src['longitude']+$dx);}
 private function profiles(int $team,string $site): array {$rows=$this->rows('SELECT object_key,profile_json FROM club_ground_research_buildings WHERE team_id=? AND site_key=?',array($team,$site));$out=array();foreach($rows as$r)$out[$r['object_key']]=json_decode($r['profile_json'],true,128,JSON_THROW_ON_ERROR);return $out;}
 private function savedImports(int $team,array $bounds,array &$used): array {
  $elements=array();foreach($this->rows("SELECT i.id,i.scene_json FROM club_ground_imports i JOIN club_ground_sites s ON s.id=i.site_id WHERE s.team_id=? AND i.scene_json IS NOT NULL AND i.status<>'rejected' ORDER BY i.id DESC LIMIT 24",array($team))as$row){
   $scene=json_decode($row['scene_json'],true);$found=false;
   foreach($scene['objects']??array()as$o){$g=$o['geo']??array();$geometry=$g['geometry']??array();if(!$geometry||empty($g['osm_type'])||empty($g['osm_id']))continue;
    $lat=array_column($geometry,0);$lon=array_column($geometry,1);if(!$lat||!$lon||max($lat)<$bounds[0]||min($lat)>$bounds[2]||max($lon)<$bounds[1]||min($lon)>$bounds[3])continue;
    $key=$g['osm_type'].':'.$g['osm_id'];if(isset($elements[$key]))continue;
    $elements[$key]=array('type'=>$g['osm_type'],'id'=>$g['osm_id'],'tags'=>$g['tags'],'geometry'=>array_map(fn($p)=>array('lat'=>$p[0],'lon'=>$p[1]),$geometry));$found=true;
   }if($found)$used[]=(int)$row['id'];
  }return $elements;
 }
 private function geometries(int $team,array &$src): void {
  $osm=$this->rows("SELECT enabled FROM club_ground_research_sources WHERE source_key='osm_local'")[0]??array();
  if(empty($osm['enabled'])){$src['geodata_note']='Lokale OSM-Recherche ist deaktiviert.';return;}
  $pool=new ClubGroundRegionalPool($this->db);if(!$pool->ready())throw new RuntimeException('Regionaler OSM-Pool fehlt.');$bounds=self::bounds($src);$coverage=$pool->coverage($bounds);
  $elements=$pool->data($coverage['windows'],$bounds)['elements'];$used=array();$saved=$this->savedImports($team,$bounds,$used);$indexed=array();foreach($elements as$e)$indexed[$e['type'].':'.$e['id']]=$e;$elements=array_values($indexed+$saved);$src['saved_import_ids']=$used;
  if(!$elements){$worker=$pool->importWindows($bounds,true);$src['regional_window_keys']=$worker['task_keys'];if(!empty($worker['terminal']))throw new RuntimeException($worker['error']?:'Regionalimport fehlgeschlagen.');throw new ClubGroundResearchRetryException('Fehlende lokale Region an vorhandenen OSM-Worker übergeben.',time()+60,0);}
  $count=0;$types=array();$elevation=array();$environment=array();$pitches=array();$existing=$this->profiles($team,$src['key']);foreach($elements as$e){$t=$e['tags']??array();foreach(array('highway','bridge','incline','ele','amenity','leisure','waterway','natural','landuse','railway','barrier','embankment','man_made')as$tag)if(isset($t[$tag])){$types[$tag.':'.$t[$tag]]=($types[$tag.':'.$t[$tag]]??0)+1;if(in_array($tag,array('bridge','incline','ele'),true))$elevation[]=array('source_url'=>'https://www.openstreetmap.org/'.$e['type'].'/'.$e['id'],'tag'=>$tag,'value'=>$t[$tag]);}
   if(array_intersect(array_keys($t),array('highway','railway','waterway','natural','landuse','barrier','incline','ele','bridge','embankment','amenity','leisure')))$environment[]=array('osm_type'=>$e['type'],'osm_id'=>$e['id'],'source_url'=>'https://www.openstreetmap.org/'.$e['type'].'/'.$e['id'],'tags'=>$t);
   if(($t['leisure']??'')==='pitch'&&ClubGroundResearchEvidence::geometry($e)){$pp=ClubGroundResearchEvidence::profile($e,$src,array());$pitches[]=array('source_url'=>$pp['source_url'],'geometry'=>$pp['geometry'],'footprint'=>$pp['footprint'],'tags'=>$t,'method'=>'osm_outline_approximation','club_ownership_confirmed'=>false);}
   if(empty($t['building'])||$t['building']==='no'||!ClubGroundResearchEvidence::geometry($e))continue;
   $objectKey=$e['type'].'_'.$e['id'];if(isset($existing[$objectKey])){$count++;continue;}
   $p=ClubGroundResearchEvidence::profile($e,$src,$elements);$clubText=ClubGroundLocationResolver::text(($t['operator']??'').' '.($t['name']??''));$clubName=ClubGroundLocationResolver::text($src['club_name']??'');$p['club_use']=$clubName!==''&&str_contains($clubText,$clubName)?'osm_club_name_evidence':(in_array($t['building']??'',array('house','residential','apartments'),true)?'surrounding_residential':'unverified');
   $this->run('INSERT INTO club_ground_research_buildings(team_id,site_key,object_key,name,profile_json,updated_at) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE object_key=VALUES(object_key)',array($team,$src['key'],$p['object_key'],$p['name'],self::json($p),time()));$count++;
  }
  $src['environment_evidence']=array_slice($environment,0,2000);$src['pitch_evidence']=$pitches;$src['geography_bounds']=$bounds;$src['environment_geometry_source']='existing_regional_pool_or_saved_imports';$src['buildings']=$count;$src['geometries']=count($elements);$src['geography_complete']=!$coverage['gaps'];$src['infrastructure']=$types;$src['elevation_evidence']=array_slice($elevation,0,100);$src['geodata_source']=$used?'local_regional_pool + saved_imports':'local_regional_pool';
  if($coverage['gaps']){$pool->importWindows($bounds,true);$src['geodata_note']='Teilbestand verarbeitet; fehlende Region beim OSM-Worker angefordert.';}
 }
 private function fetchCommons(string $query): array {
  $url=$this->provider->url($query);$key=hash('sha256',$url);$cached=$this->rows('SELECT payload FROM club_ground_research_requests WHERE cache_key=? AND expires_at>?',array($key,time()))[0]??null;
  if($cached)return array('payload'=>json_decode($cached['payload'],true,64,JSON_THROW_ON_ERROR),'url'=>$url,'cache'=>true);
  $lock=$this->rows("SELECT GET_LOCK('ground_research_commons',0) ok");if(empty($lock[0]['ok']))throw new ClubGroundResearchRetryException('Andere Commons-Anfrage läuft; lokale Verarbeitung bleibt verfügbar.',time()+3);
  try{
   $source=$this->rows("SELECT * FROM club_ground_research_sources WHERE source_key='commons'")[0];
   if(!(int)$source['enabled'])throw new RuntimeException('Commons ist administrativ deaktiviert.');
   if((int)$source['next_at']>time())throw new ClubGroundResearchRetryException('Commons-Mindestabstand / Retry-After.',(int)$source['next_at']);
   $policy=json_decode($source['policy_json'],true);$interval=max(1,min(3600,(int)($policy['interval_seconds']??2)));
   $this->run("UPDATE club_ground_research_sources SET next_at=?,updated_at=? WHERE source_key='commons'",array(time()+$interval,time()));
   try{$json=$this->provider->fetch($url);}catch(ClubGroundResearchRetryException $e){$next=max(time()+30,$e->nextAt);$this->run("UPDATE club_ground_research_sources SET next_at=?,last_http=?,last_error=?,updated_at=? WHERE source_key='commons'",array($next,$e->http,mb_substr($e->getMessage(),0,500),time()));throw $e;}
   $this->run('INSERT INTO club_ground_research_requests(cache_key,source_key,request_url,payload,fetched_at,expires_at) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE payload=VALUES(payload),fetched_at=VALUES(fetched_at),expires_at=VALUES(expires_at)',array($key,'commons',$url,self::json($json),time(),time()+604800));
   $this->run("UPDATE club_ground_research_sources SET last_http=200,last_error='',updated_at=? WHERE source_key='commons'",array(time()));
   return array('payload'=>$json,'url'=>$url,'cache'=>false,'http_metrics'=>$this->provider->lastMetrics??array());
  }finally{$this->rows("SELECT RELEASE_LOCK('ground_research_commons')");}
 }
 /** Optional adapters use the same persistent cache and per-source request spacing. */
 private function fetchExtension(array $source,array $site,string $class): array {
  $key=hash('sha256',self::json(array($source['source_key'],$site['name'],$site['latitude'],$site['longitude'])));
  $cached=$this->rows('SELECT payload,request_url FROM club_ground_research_requests WHERE cache_key=? AND expires_at>?',array($key,time()))[0]??null;
  if($cached)return array('payload'=>json_decode($cached['payload'],true,64,JSON_THROW_ON_ERROR),'url'=>$cached['request_url'],'cache'=>true);
  $lockKey='ground_research_'.hash('sha1',$source['source_key']);
  if(empty($this->rows('SELECT GET_LOCK(?,0) ok',array($lockKey))[0]['ok']))throw new ClubGroundResearchRetryException('Quellenadapter wird bereits verwendet.',time()+3);
  try{
   $current=$this->rows('SELECT next_at FROM club_ground_research_sources WHERE source_key=?',array($source['source_key']))[0];
   if((int)$current['next_at']>time())throw new ClubGroundResearchRetryException('Quellenadapter: Mindestabstand / Retry-After.',(int)$current['next_at']);
   $this->run('UPDATE club_ground_research_sources SET next_at=? WHERE source_key=?',array(time()+max(1,(int)($source['policy']['interval_seconds']??2)),$source['source_key']));
   try{$raw=(new $class())->search($source,$site,$site['name']);}catch(ClubGroundResearchRetryException $e){$this->run('UPDATE club_ground_research_sources SET next_at=?,last_http=?,last_error=? WHERE source_key=?',array(max(time()+30,$e->nextAt),$e->http,mb_substr($e->getMessage(),0,500),$source['source_key']));throw $e;}
   $url=$raw['_request_url']??'';
   if(!ClubGroundResearchEvidence::allowedUrl($url,$source['policy']['page_hosts']))throw new RuntimeException('Quellenadapter muss eine zulässige tatsächliche _request_url liefern.');
   $payload=self::json($raw);if(strlen($payload)>2097152)throw new RuntimeException('Adapterantwort überschreitet 2 MiB.');
   $this->run('INSERT INTO club_ground_research_requests(cache_key,source_key,request_url,payload,fetched_at,expires_at) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE payload=VALUES(payload),fetched_at=VALUES(fetched_at),expires_at=VALUES(expires_at)',array($key,$source['source_key'],$url,$payload,time(),time()+604800));
   $this->run("UPDATE club_ground_research_sources SET last_http=200,last_error='' WHERE source_key=?",array($source['source_key']));
   return array('payload'=>$raw,'url'=>$url,'cache'=>false);
  }finally{$this->rows('SELECT RELEASE_LOCK(?)',array($lockKey));}
 }
 private static function sourceFingerprint(array $ref): string {
  $fields=array('commons_page_id','title','description','categories','source_url','image_url','thumbnail_url','license','license_url','artist','credit','usage_terms','captured_at','restrictions','rights_status','width','height','sha1','latitude','longitude');$base=array();foreach($fields as$key)$base[$key]=$ref[$key]??null;return hash('sha256',self::json($base));
 }
 private function references(int $team,array &$src,array $result,string $source='commons'): int {
  $revision=$this->rows('SELECT COUNT(*) n,MAX(id) last_id,MAX(updated_at) last_change FROM club_ground_research_buildings WHERE team_id=? AND site_key=?',array($team,$src['key']))[0];
  $siteFields=array_intersect_key($src,array_flip(array('name','key','role','club_name','city','country','latitude','longitude','source_url','aliases')));
  $fingerprint=hash('sha256',self::json(array('v'=>'1.3.3','payload'=>$result['payload'],'site'=>$siteFields,'profile'=>ClubGroundReferenceQuality::config($src),'revision'=>$revision)));
  $request=hash('sha256',$source.'|'.$result['url']);$previous=$src['processed_requests'][$request]??null;
  if($previous&&$previous['fingerprint']===$fingerprint){$src['metrics']['processing_reused']=($src['metrics']['processing_reused']??0)+1;$src['metrics']['rows_reused']=($src['metrics']['rows_reused']??0)+$previous['count'];$src['metrics']['found']=($src['metrics']['found']??0)+$previous['count'];$src['metrics']['rejected']=($src['metrics']['rejected']??0)+$previous['rejected'];return $previous['count'];}
  $profiles=$this->profiles($team,$src['key']);$existing=array();foreach($this->rows('SELECT reference_key,metadata_json FROM club_ground_research_references WHERE team_id=? AND site_key=?',array($team,$src['key']))as$row)$existing[$row['reference_key']]=json_decode($row['metadata_json'],true);
  $count=0;$rejected=0;$policy=array_values(array_filter($this->sources(),fn($s)=>$s['source_key']===$source))[0]['policy']??array();
  foreach(ClubGroundResearchEvidence::normalize($result['payload'],$policy['page_hosts']??array('commons.wikimedia.org'),$policy['image_hosts']??array('upload.wikimedia.org'))as$ref){
   $key=hash('sha256',$source.'|'.$ref['source_url']);$old=$existing[$key]??null;$inputHash=self::sourceFingerprint($ref);$count++;
   if($old&&($old['_processing_version']??'')==='1.3.3'&&($old['_source_fingerprint']??self::sourceFingerprint($old))===$inputHash){$src['metrics']['rows_reused']=($src['metrics']['rows_reused']??0)+1;$rejected+=(int)($old['_auto_rejected']??false);continue;}
   $evaluated=ClubGroundReferenceQuality::evaluate($ref,$src);$isRejected=$evaluated['unsuitable'];$rejected+=(int)$isRejected;
   $match=ClubGroundResearchEvidence::match($evaluated,$src,$profiles);if($evaluated['spatial']['residential'])$match=array('object'=>'','state'=>'site_candidate','reason'=>'Wohngebäude der Umgebung; keine Vereinsnutzung bestätigt.');
   if($old)foreach(array('structured_data','structured_source_url','_structured_hash')as$field)if(isset($old[$field]))$ref[$field]=$old[$field];
   $ref['match']=$match;$ref['request_url']=$result['url'];$ref['retrieved_at']=time();$ref['source_key']=$source;$ref['site_name']=$src['name'];$ref['_source_fingerprint']=$inputHash;$ref['_processing_version']='1.3.3';$ref['_auto_rejected']=$isRejected;$ref['evidence_hash']=hash('sha256',self::json(array($ref['sha1'],$ref['image_url'],$ref['license'],$ref['license_url'],$ref['restrictions'])));
   $this->run("INSERT INTO club_ground_research_references(team_id,site_key,source_key,reference_key,metadata_json,proposed_object,updated_at) VALUES(?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE decision=IF(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(metadata_json,'$.evidence_hash')),'')=JSON_UNQUOTE(JSON_EXTRACT(VALUES(metadata_json),'$.evidence_hash')),decision,'pending'),rights_confirmed=IF(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(metadata_json,'$.evidence_hash')),'')=JSON_UNQUOTE(JSON_EXTRACT(VALUES(metadata_json),'$.evidence_hash')),rights_confirmed,0),assigned_object=IF(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(metadata_json,'$.evidence_hash')),'')=JSON_UNQUOTE(JSON_EXTRACT(VALUES(metadata_json),'$.evidence_hash')),assigned_object,''),proposed_object=VALUES(proposed_object),updated_at=VALUES(updated_at),metadata_json=VALUES(metadata_json)",array($team,$src['key'],$source,$key,self::json($ref),$match['object'],time()));$existing[$key]=$ref;$src['metrics']['reference_writes']=($src['metrics']['reference_writes']??0)+1;
  }
  $src['metrics']['found']=($src['metrics']['found']??0)+$count;$src['metrics']['rejected']=($src['metrics']['rejected']??0)+$rejected;$src['processed_requests'][$request]=array('fingerprint'=>$fingerprint,'count'=>$count,'rejected'=>$rejected);return $count;
 }
 public function processNext(): bool {if(!$this->ready())return false;foreach($this->rows("SELECT team_id,next_at,state_json FROM club_ground_research_jobs WHERE status IN ('queued','running','waiting','retrying') AND locked_until<=? ORDER BY next_at,updated_at,id LIMIT 100",array(time()))as$r)if(((int)$r['next_at']<=time()||$this->regionalWake(json_decode($r['state_json'],true)))&&$this->step((int)$r['team_id']))return true;return false;}
 private function regionalSourceReady(array $src,ClubGroundGeoService $geo): bool {
  if(($src['phase']??'')==='location')return $geo->regionalReady($src);
  if(($src['phase']??'')==='geography'&&!ClubGroundLocationResolver::validCoordinates($src))return true;
  if(($src['phase']??'')==='geography'&&ClubGroundLocationResolver::validCoordinates($src)){$pool=$geo->regionalPool();if($pool){$c=$pool->importWindows(self::bounds($src),false);return !$c['gaps']||($c['terminal']&&!$c['pending']);}}
  return false;
 }
 private function regionalWake(array $state): bool {$geo=new ClubGroundGeoService($this->db);foreach($state['sources']??array()as$src)if($this->regionalSourceReady($src,$geo))return true;return false;}
 public function step(int $team): bool {
  $key='ground_research_team_'.$team;$lock=$this->rows('SELECT GET_LOCK(?,0) ok',array($key));if(empty($lock[0]['ok']))return false;
  try{
   $job=$this->rows('SELECT * FROM club_ground_research_jobs WHERE team_id=?',array($team))[0]??null;
   if(!$job||!in_array($job['status'],array('queued','running','waiting','retrying'),true))return false;
   $this->run("UPDATE club_ground_research_jobs SET status='running',locked_until=?,updated_at=? WHERE id=?",array(time()+90,time(),$job['id']));
   $state=json_decode($job['state_json'],true,128,JSON_THROW_ON_ERROR);$geo=new ClubGroundGeoService($this->db);foreach($state['sources']as&$src){
    if(($src['phase']??'')==='geography'&&!ClubGroundLocationResolver::validCoordinates($src)){$src['resolved']=false;$src['phase']='location';$src['next_at']=0;$src['error']='Koordinaten unvollständig; Standortauflösung erforderlich.';}
    if(empty($src['photo_queries'])&&empty($src['query_index'])&&empty($src['queries_done'])&&in_array($src['phase'],array('location','geography'),true)){
     $geoQueries=array_slice(array_values(array_unique(array_map(fn($a)=>trim($a.' '.($src['city']??'').' '.($src['country']??'')),$src['aliases']??array($src['name'])))),0,3);
     if(($src['queries']??array())===$geoQueries){$src['queries']=ClubGroundReferenceQuality::queries($src);$src['query_repair']='Unbegonnene Fotoabfragen von überschriebenen Geocoder-Suchtexten getrennt.';}
     $src['photo_queries']=$src['queries'];
    }
    if($this->regionalSourceReady($src,$geo))$src['next_at']=0;
   }unset($src);$stepStarted=microtime(true);$worked=false;$message='';
   foreach($state['sources']as&$src){if(in_array($src['phase'],array('done','failed'),true)||(int)$src['next_at']>time())continue;
    // A public-source wait must not prevent another site's local preparation.
    if($src['phase']==='commons'){$wait=$this->rows("SELECT next_at,enabled FROM club_ground_research_sources WHERE source_key='commons'")[0];$cached=$this->rows('SELECT cache_key FROM club_ground_research_requests WHERE cache_key=? AND expires_at>?',array(hash('sha256',$this->provider->url($src['queries'][$src['query_index']??0])),time()));if((int)$wait['enabled']&&(int)$wait['next_at']>time()&&!$cached){$src['next_at']=(int)$wait['next_at'];continue;}}
    $phase=$src['phase'];$phaseStarted=microtime(true);$result=null;$success=false;$state['current']=array('site'=>$src['name'],'source'=>in_array($phase,array('commons','structured'),true)?'commons':($phase==='geography'?'osm_local':$phase),'step'=>$phase,'started_at'=>time());$this->run('UPDATE club_ground_research_jobs SET state_json=? WHERE id=?',array(self::json($state),$job['id']));
    try{
     if($phase==='location'){
      if(empty($src['resolved'])||!ClubGroundLocationResolver::validCoordinates($src)){$src['resolved']=false;$photoQueries=$src['photo_queries']??$src['queries'];try{$result=(new ClubGroundGeoService($this->db))->resolveSource($team,$src);}finally{$src['queries']=$photoQueries;$src['photo_queries']=$photoQueries;}if(empty($result['candidate']))throw new RuntimeException($result['reason']??'Standort nicht eindeutig gefunden.');$src=array_replace($src,$result['candidate']);$src['resolved']=true;}
      $src['phase']='geography';$message=$src['name'].': realer Standort getrennt zugeordnet.';
     }elseif($phase==='geography'){$this->geometries($team,$src);$src['phase']='commons';$message=$src['name'].': lokale OSM-Befunde verarbeitet.';}
     elseif($phase==='commons'&&empty($wait['enabled'])){$src['phase']='extensions';$message=$src['name'].': Commons administrativ deaktiviert.';}
     elseif($phase==='commons'){$result=$this->fetchCommons($src['queries'][$src['query_index']]);$n=$this->references($team,$src,$result);$src['found']+=$n;$src['queries_done']++;$src['query_index']++;$src['phase']=$src['query_index']>=count($src['queries'])?'structured':'commons';$message=$src['name'].': '.$n.' Fotometadaten, '.($result['cache']?'Cache':'Live-API').'.';}
     elseif($phase==='structured'){
      $rows=$this->rows("SELECT id,metadata_json FROM club_ground_research_references WHERE team_id=? AND site_key=? AND source_key='commons' ORDER BY id LIMIT 150",array($team,$src['key']));$ids=array();foreach($rows as$r){$m=json_decode($r['metadata_json'],true);if(!empty($m['commons_page_id']))$ids[]='M'.$m['commons_page_id'];}$ids=array_values(array_unique($ids));sort($ids);$batches=array_chunk($ids,50);$batch=(int)($src['structured_index']??0);
      if(isset($batches[$batch])){$result=$this->fetchCommons('__mediainfo__:'.implode(',',$batches[$batch]));foreach($rows as$r){$m=json_decode($r['metadata_json'],true);$id='M'.($m['commons_page_id']??0);if(!isset($result['payload']['entities'][$id]))continue;$entity=$result['payload']['entities'][$id];$structured=$entity['statements']??$entity['claims']??array();$structuredHash=hash('sha256',self::json($structured));if(($m['_structured_hash']??hash('sha256',self::json($m['structured_data']??array())))===$structuredHash){$src['metrics']['structured_rows_reused']=($src['metrics']['structured_rows_reused']??0)+1;continue;}$m['_structured_hash']=$structuredHash;$m['structured_data']=$entity['statements']??$entity['claims']??array();$m['structured_source_url']='https://commons.wikimedia.org/entity/'.$id;$this->run('UPDATE club_ground_research_references SET metadata_json=? WHERE id=?',array(self::json($m),$r['id']));$src['metrics']['structured_writes']=($src['metrics']['structured_writes']??0)+1;}$src['structured_index']=$batch+1;}
      $src['phase']=$batch+1>=count($batches)?'extensions':'structured';if($src['phase']==='extensions')$src['structured_done']=true;$message=$src['name'].': strukturierte Commons-Metadaten gebündelt verarbeitet; keine Bildanalyse.';
     }
     elseif($phase==='extensions'){
      $adapters=$this->adapters();$processed=$src['adapter_done']??array();$pending=false;
      foreach($this->sources()as$source){$sk=$source['source_key'];if(!isset($adapters[$sk])||!$source['effective_enabled']||in_array($sk,$processed,true))continue;
       $result=$this->fetchExtension($source,$src,$adapters[$sk]);$this->references($team,$src,$result,$sk);$src['adapter_done'][]=$sk;$pending=true;break;
      }$src['phase']=$pending?'extensions':'done';$message=$src['name'].': Recherchebefunde zur Prüfung bereit.';
     }
     $src['tries']=0;$src['error']='';$src['next_at']=0;$worked=true;$success=true;$state['last_success_at']=time();
    }catch(Throwable $e){$regionalWait=($e instanceof ClubGroundResearchRetryException&&$phase==='geography')||($e instanceof ClubGroundGeoRetryException&&$phase==='location');$httpFailure=$e instanceof ClubGroundResearchRetryException&&$e->http!==0;$sourceWait=$e instanceof ClubGroundResearchRetryException&&in_array($phase,array('commons','structured'),true)&&$e->http===0&&$e->nextAt>time();if(!$regionalWait&&!$sourceWait)$src['tries']++;if(!$sourceWait&&!$regionalWait)$src['metrics']['requests_failed']=($src['metrics']['requests_failed']??0)+1;$src['error']=mb_substr($e->getMessage(),0,1000);$next=($e instanceof ClubGroundResearchRetryException||$e instanceof ClubGroundGeoRetryException)?$e->nextAt:0;
     $src['next_at']=($sourceWait||$regionalWait)?max(time()+1,$next):max($next,time()+min(3600,30*(2**min(6,$src['tries']-1))));
     if($src['tries']>=3){if($phase==='structured'){$src['phase']='extensions';$src['structured_error']=$src['error'];$src['tries']=0;$src['next_at']=0;}elseif($phase==='commons'){$src['queries_failed']++;$src['query_index']++;$src['phase']=$src['query_index']>=count($src['queries'])?'extensions':'commons';$src['tries']=0;$src['next_at']=0;}else $src['phase']='failed';}
     $message=$src['name'].': '.$src['error'];$worked=true;
    }
    $duration=round((microtime(true)-$phaseStarted)*1000,2);$src['active_ms']=($src['active_ms']??0)+$duration;$src['phase_ms'][$phase]=($src['phase_ms'][$phase]??0)+$duration;if($result!==null){$metric=!empty($result['cache'])?'cache_hits':'requests_ok';$src['metrics'][$metric]=($src['metrics'][$metric]??0)+1;}
    $state['log'][]=array('at'=>time(),'site'=>$src['key'],'source'=>$state['current']['source'],'phase'=>$phase,'duration_ms'=>$duration,'success'=>$success,'cache'=>$result['cache']??false,'http_metrics'=>$result['http_metrics']??array(),'message'=>$message);break;
   }unset($src);
   $pending=array_filter($state['sources'],fn($s)=>!in_array($s['phase'],array('done','failed'),true));$next=0;
   if($pending){$times=array_map(fn($s)=>(int)$s['next_at'],$pending);$next=min($times);}
   $status=$pending?($next>time()?(array_filter($pending,fn($s)=>($s['tries']??0)>0)?'retrying':'waiting'):'queued'):(count(array_filter($state['sources'],fn($s)=>$s['phase']!=='failed'))?'review':'failed');$state['active_ms']=($state['active_ms']??0)+round((microtime(true)-$stepStarted)*1000,2);$state['wall_seconds']=round(microtime(true)-($state['started_at']??microtime(true)),3);$state['metrics']=array('requests_ok'=>0,'requests_failed'=>0,'cache_hits'=>0,'found'=>0,'rejected'=>0);foreach($state['sources']as$s)foreach($s['metrics']??array()as$k=>$v)$state['metrics'][$k]=($state['metrics'][$k]??0)+$v; $state['wait_reason']=$next>time()?implode(' | ',array_map(fn($s)=>$s['error']?:'Quellenabstand / Retry-After bis '.date('c',$s['next_at']),array_filter($pending,fn($s)=>$s['next_at']>time()))):'';$state['log']=array_slice($state['log'],-100);$state['message']=$message?:'Wartet auf fällige Quelle; lokale Daten und bisherige Ergebnisse bleiben verfügbar.';
   $errors=array_filter(array_column($state['sources'],'error'));
   $this->run('UPDATE club_ground_research_jobs SET status=?,state_json=?,locked_until=0,next_at=?,last_error=?,updated_at=? WHERE id=?',array($status,self::json($state),$next,mb_substr(implode(' | ',$errors),0,1000),time(),$job['id']));return $worked;
  }finally{$this->rows('SELECT RELEASE_LOCK(?)',array($key));}
 }
 public function view(int $team): array {
  $viewStart=microtime(true);if(!$this->ready())return array('ready'=>false,'message'=>'Migrationen 202611110002 und 202611110003 erforderlich.');
  $job=$this->rows('SELECT * FROM club_ground_research_jobs WHERE team_id=?',array($team))[0]??null;$out=array('ready'=>true,'sources'=>$this->sources(),'job'=>null,'buildings'=>array(),'references'=>array(),'pipeline_version'=>'2.0','spatial_types'=>ClubGroundSpatialReferences::TYPES);if(!$job)return $out;
  $state=json_decode($job['state_json'],true,128,JSON_THROW_ON_ERROR);$extra=(($state['schema']??1)>=2)?2:0;$total=array_sum(array_map(fn($s)=>2+$extra+count($s['queries']),$state['sources']));$done=0;foreach($state['sources']as$s){$done+=!empty($s['resolved'])&&ClubGroundLocationResolver::validCoordinates($s)?1:0;$done+=isset($s['buildings'])?1:0;$done+=min(count($s['queries']),(int)$s['queries_done']);if($extra){$done+=!empty($s['structured_done'])?1:0;$done+=($s['phase']==='done')?1:0;}}
  $out['job']=array('id'=>(int)$job['id'],'team_id'=>$team,'status'=>$job['status'],'updated_at'=>(int)$job['updated_at'],'next_at'=>(int)$job['next_at'],'locked_until'=>(int)$job['locked_until'],'completed_steps'=>$done,'total_steps'=>$total,'progress'=>$total?floor(100*$done/$total):0,'state'=>$state);
  $buildings=$this->rows('SELECT * FROM club_ground_research_buildings WHERE team_id=? ORDER BY site_key,id LIMIT 2001',array($team));$references=$this->rows('SELECT * FROM club_ground_research_references WHERE team_id=? ORDER BY site_key,id',array($team));$out['truncated']=count($buildings)>2000;
  foreach(array_slice($buildings,0,2000)as$r){$r['profile']=json_decode($r['profile_json'],true);$r['admin_annotations']=json_decode($r['admin_json']??'[]',true);unset($r['profile_json'],$r['admin_json']);$out['buildings'][]=$r;}
  $curations=$this->curationMap($team);$cache=new ClubGroundResearchDerivedCache($this->db);$inputs=array();$keys=array();
  foreach($references as$r){$site=$state['sources'][$r['site_key']]??array('name'=>$r['site_key']);$site['_identity_context']=$state['sources'];$manual=$curations[(int)$r['id']]??array();$key=ClubGroundResearchDerivedCache::key($r['metadata_json'],$site,$manual);$keys[]=$key;$inputs[]=array($r,$site,$manual,$key);}
  $cache->warm($keys);
  foreach($inputs as[$r,$site,$manual,$key]){
   $raw=json_decode($r['metadata_json'],true);$raw['site_name']=$raw['site_name']??$site['name'];$r['metadata']=$cache->evaluate($key,$raw,$site,$manual);unset($r['metadata_json']);$m=&$r['metadata'];
   $r['approval_scope']=$manual['approval_scope']['scope']??'building';$scopeSafe=!$m['spatial']['residential']||$r['approval_scope']==='environment';
   $r['effective_approved']=$r['decision']==='approved'&&(bool)$r['rights_confirmed']&&$m['identity']['state']==='confirmed'&&($m['architecture_eligible']??!$m['unsuitable'])&&empty($manual['hidden'])&&$scopeSafe&&empty($m['private_reference']);
   $r['effective_proposed_object']=($m['spatial']['residential']||!empty($m['review20']['primary_blocked'])||$m['identity']['state']==='wrong')?'':$r['proposed_object'];
   if($m['identity']['state']==='wrong')$m['match']=array('object'=>'','state'=>'irrelevant','reason'=>implode(' ',$m['identity']['conflicts']));
   elseif(!empty($m['review20']['primary_blocked']))$m['match']=array('object'=>'','state'=>'irrelevant','reason'=>'Keine primäre Gelände-/Gebäudevorlage: '.implode(' ',$m['exclusion_reasons']));
   elseif($m['spatial']['residential'])$m['match']=array('object'=>'','state'=>'site_candidate','reason'=>'Umgebungswohnhaus: keine automatische Vereinsgebäude-Zuordnung. Standort separat prüfen.');
   if($r['decision']==='rejected'||!empty($manual['hidden']))$m['review20']['group']='unsuitable';$r['generation_properties']=ClubGroundReferenceReview::allowedProperties($r);$r['generation_usage']='not_recorded';$r['management_status']=ClubGroundSpatialReferences::managementStatus($r);$out['references'][]=$r;unset($m);
  }
  $out['references']=ClubGroundReferenceQuality::groups($out['references']);foreach($out['references']as&$r)$r['metadata']['quality']['stage']='final_grouped_projection';unset($r);
  foreach($out['job']['state']['sources']as$key=>&$site){$site['key']=$key;$site['coordinates_valid']=ClubGroundLocationResolver::validCoordinates($site);if(!$site['coordinates_valid']){$site['latitude']=null;$site['longitude']=null;}$geo=new ClubGroundGeoService($this->db);$site['regional_dependency']=$geo->regionalDependency($site);$pool=$geo->regionalPool();$site['regional_windows']=$pool?array_values(array_filter(array_map(fn($key)=>$pool->taskStatus($key),$site['regional_window_keys']??array()))):array();$site['coverage']=ClubGroundSpatialReferences::report($site,$out['references']);}unset($site);
  $index=array();foreach($out['references']as$r){if($r['metadata']['spatial']['residential']||empty($r['metadata']['architecture_eligible'])||!empty($r['metadata']['manual']['hidden'])||$r['decision']==='rejected')continue;foreach(array_unique(array_filter(array($r['assigned_object'],$r['effective_proposed_object'])))as$object)$index[$r['site_key']][$object]=array_merge($index[$r['site_key']][$object]??array(),$r['metadata']['image_types']??array());}
  foreach($out['buildings']as&$b)$b['profile']['available_perspectives']=array_values(array_unique($index[$b['site_key']][$b['object_key']]??array()));unset($b);
  $out['view_metrics']=array('derived_cache_hits'=>$cache->hits,'derived_evaluations'=>$cache->misses,'loaded_references'=>count($out['references']),'duration_ms'=>round((microtime(true)-$viewStart)*1000,3));
  return $out;
 }
 public function profileReview(int $team,int $id,string $feature,string $value,string $source,int $admin): array {
  $building=$this->rows('SELECT * FROM club_ground_research_buildings WHERE id=? AND team_id=?',array($id,$team))[0]??null;if(!$building)throw new RuntimeException('Gebäude fehlt.');
  $p=json_decode($building['profile_json'],true);if($feature==='club_use'&&!in_array($value,array('club_building','surrounding_residential','unverified'),true))throw new RuntimeException('Ungültige Vereinsnutzungsprüfung.');
  if(($feature!=='club_use'&&!isset($p['features'][$feature]))||trim($value)===''||mb_strlen($value)>500||!preg_match('~^https://[^\s<>]+$~D',$source))throw new RuntimeException('Gültiges Merkmal, Wert und HTTPS-Beleg erforderlich.');
  $a=json_decode($building['admin_json']??'[]',true);$a[$feature]=array('value'=>$value,'source_url'=>$source,'state'=>'admin_confirmed','reviewed_by'=>$admin,'reviewed_at'=>time());
  $this->run('UPDATE club_ground_research_buildings SET admin_json=? WHERE id=? AND team_id=?',array(self::json($a),$id,$team));return $this->view($team);
 }
 public function enrichPlan(int $team,array $plan): array {
  if(!$this->ready())return $plan;$view=$this->view($team);
  $plan['research_site_evidence']=$view['job']['state']['sources']??array();
  $contextRefs=array_values(array_filter($view['references'],fn($r)=>$r['approval_scope']!=='building'&&!empty($r['effective_approved'])&&!empty($r['generation_properties'])&&empty($r['metadata']['private_reference'])));
  $plan['reviewed_site_reference_constraints']=array_map(function($r){$m=$r['metadata'];return array('reference_id'=>(int)$r['id'],'site_key'=>$r['site_key'],'scope'=>$r['approval_scope'],'approved_properties'=>$r['generation_properties'],'source_url'=>$m['source_url'],'image_url'=>$m['image_url'],'license'=>$m['license'],'license_url'=>$m['license_url'],'artist'=>$m['artist'],'period'=>$m['period'],'current_state_confirmed'=>$m['current_state_confirmed'],'expansion_slot'=>false,'usage_state'=>'selected_for_plan_not_proof_of_rendering');},$contextRefs);
  $plan['research_geography_note']='OSM remains the coordinate authority. Environment tags and elevation evidence are source reports, not visually confirmed geometry.';
  foreach($plan['requests']??array()as$i=>$request){$key=str_replace('/','_',$request['source_id']??'');$role=$request['site_source']['role']??null;
   $buildings=array_values(array_filter($view['buildings'],fn($b)=>$b['object_key']===$key&&(!$role||$b['site_key']===$role)));if(count($buildings)!==1)continue;
   $b=$buildings[0];$plan['requests'][$i]['research_profile']=$b['profile'];$plan['requests'][$i]['admin_annotations']=$b['admin_annotations'];
   $refs=array_values(array_filter($view['references'],fn($r)=>$r['site_key']===$b['site_key']&&$r['assigned_object']===$key&&$r['approval_scope']==='building'&&!empty($r['effective_approved'])&&!empty($r['generation_properties'])&&empty($r['metadata']['private_reference'])));
   usort($refs,fn($a,$b)=>((int)!empty($b['metadata']['manual']['preferred'])<=>(int)!empty($a['metadata']['manual']['preferred']))?:($b['metadata']['review20']['terrain']['score']<=>$a['metadata']['review20']['terrain']['score']));
   $plan['requests'][$i]['researched_references']=array_map(function($r)use($key){$m=$r['metadata'];return array('reference_id'=>(int)$r['id'],'review20'=>$m['review20'],'approved_properties'=>$r['generation_properties'],'current_state_confirmed'=>$m['current_state_confirmed'],'usage_state'=>'selected_for_plan_not_proof_of_rendering','source_url'=>$m['source_url'],'image_url'=>$m['image_url'],'license'=>$m['license'],'license_url'=>$m['license_url'],'artist'=>$m['artist'],'image_types'=>$m['image_types'],'identity'=>$m['identity'],'period'=>$m['period'],'visual_analysis'=>$m['visual_analysis'],'category'=>$m['category'],'features'=>$m['features'],'quality'=>$m['quality'],'historical'=>$m['historical'],'preferred'=>!empty($m['manual']['preferred']),'scope'=>$r['approval_scope'],'spatial'=>$m['spatial'],'approved'=>$r['decision']==='approved'&&(bool)$r['rights_confirmed']&&$r['assigned_object']===$key,'not_original_architecture_proof'=>true);},$refs);
  }return $plan;
 }
 public function decide(int $team,int $id,string $object,string $decision,bool $rights,int $admin,string $scope='building'): array {
  $key='ground_research_team_'.$team;if(empty($this->rows('SELECT GET_LOCK(?,0) ok',array($key))[0]['ok']))throw new RuntimeException('Recherche verarbeitet diesen Verein. Prüfung erneut versuchen.');
  try{return $this->decideLocked($team,$id,$object,$decision,$rights,$admin,$scope);}finally{$this->rows('SELECT RELEASE_LOCK(?)',array($key));}
 }
 private function decideLocked(int $team,int $id,string $object,string $decision,bool $rights,int $admin,string $scope='building'): array {
  if(!in_array($scope,array('site','environment','building'),true))throw new RuntimeException('Ungültiger Freigabebezug.');
  if(!in_array($decision,array('approved','rejected','pending'),true))throw new RuntimeException('Ungültige Freigabe.');
  $ref=$this->rows('SELECT * FROM club_ground_research_references WHERE id=? AND team_id=?',array($id,$team))[0]??null;if(!$ref)throw new RuntimeException('Referenz fehlt.');$meta=json_decode($ref['metadata_json'],true);
  if($decision==='approved'){
   if(!empty($meta['private_reference']))throw new RuntimeException('Private Prüfvorlagen bleiben von Veröffentlichung und automatischer Generierung ausgeschlossen.');
   if(!$rights)throw new RuntimeException('Nutzungsrecht und Motiv ausdrücklich prüfen und bestätigen.');
   $view=$this->view($team);$checked=array_values(array_filter($view['references'],fn($item)=>(int)$item['id']===$id))[0]??null;if(!$checked||$checked['metadata']['identity']['state']!=='confirmed')throw new RuntimeException('Standortidentität muss vor der Freigabe bestätigt sein. Falsche Standorte sind gesperrt.');if(!($checked['metadata']['architecture_eligible']??!$checked['metadata']['unsuitable']))throw new RuntimeException('Ungeeignetes Referenzmotiv kann nicht freigegeben werden.');
   if($checked['metadata']['spatial']['residential']&&$scope!=='environment')throw new RuntimeException('Wohngebäude der Umgebung darf nur als Umgebungsreferenz freigegeben werden. Vereinsnutzung ist nicht bestätigt.');
   if($scope==='building'){$p=$this->rows('SELECT id FROM club_ground_research_buildings WHERE team_id=? AND site_key=? AND object_key=?',array($team,$ref['site_key'],$object));if(!$p)throw new RuntimeException('Gebäude gehört nicht zu diesem realen Standort.');}else $object='';
  }else $object='';
  $rightsConfirmed=(int)($decision==='approved'&&$rights);
  $this->db->connection->begin_transaction();try{
   if($decision==='approved'){$manual=$this->curationMap($team)[$id]??array();$manual['approval_scope']=array('scope'=>$scope,'admin'=>$admin,'at'=>time(),'note'=>'Keine automatische Eigentums- oder Vereinsnutzungsbestätigung.');$this->run('INSERT INTO club_ground_research_curation(reference_id,team_id,curation_json,updated_at) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE curation_json=VALUES(curation_json),updated_at=VALUES(updated_at)',array($id,$team,self::json($manual),time()));}
   $this->run('UPDATE club_ground_research_references SET decision=?,assigned_object=?,reviewed_by=?,reviewed_at=?,rights_confirmed=? WHERE id=? AND team_id=?',array($decision,$object,$admin,time(),$rightsConfirmed,$id,$team));$this->db->connection->commit();
  }catch(Throwable $e){$this->db->connection->rollback();throw $e;}return $this->view($team);
 }
}
