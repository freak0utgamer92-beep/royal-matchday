<?php
// Run against an isolated MySQL 8.0 schema. The fixture directory is generated from real OSM extracts.
require __DIR__.'/club-ground30/bootstrap.php';
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
$fixtures=getenv('GROUND31_FIXTURES');
if (!$fixtures || !is_dir($fixtures)) throw new RuntimeException('GROUND31_FIXTURES fehlt.');
$directory=BASE_FOLDER.'/config';
if (!is_dir($directory)) mkdir($directory,0770,true);
$config=$directory.'/club-ground-regional.local.php';
$handle=fopen($config,'x');
if (!$handle) throw new RuntimeException('Test-Konfiguration ist bereits vorhanden.');
fwrite($handle,"<?php return ['worker_secret'=>'".bin2hex(random_bytes(32))."','public_fallback'=>false];");
fclose($handle);
register_shutdown_function(fn()=>is_file($config)?unlink($config):null);
function verify($condition,$message) {
 if (!$condition) throw new RuntimeException($message);
 echo "PASS $message\n";
}
function fixture($name) {
 global $fixtures;
 return json_decode(file_get_contents($fixtures.'/'.$name.'.json'),true,128,JSON_THROW_ON_ERROR);
}
function inputWindow($bounds) { return ClubGroundRegionalPool::windowInput($bounds); }
file_put_contents(JOBS_CONFIG_FILE,'<?xml version="1.0"?><jobs><job id="groundauto" name="Ground test" name_de="Gelände" class="ClubGroundAutoJob" interval="1" stop="0"/></jobs>');
ClubGroundEditorMigration202611090003::up($db);
ClubGroundGeoMigration202611100001::up($db);
ClubGroundAutoMigration202611100002::up($db);
ClubGroundMigration202611100003::up($db);
ClubGroundRegionalMigration202611100004::up($db);
ClubGroundRegionalMigration202611100004::up($db);
JobSchedulerService::installSchema($db);
file_put_contents(JOBS_CONFIG_FILE,'<?xml version="1.0"?><jobs><job id="groundauto" name="Ground test" name_de="Gelände" class="ClubGroundAutoJob" interval="1" stop="0"/></jobs>');
$db->connection->query("CREATE TABLE verein (id INT PRIMARY KEY,name VARCHAR(160),status CHAR(1),stadt VARCHAR(100),land VARCHAR(100),stadionname VARCHAR(100))");
$db->connection->query("INSERT INTO verein VALUES(1,'FC Bayern München','1','München','Deutschland','Allianz Arena'),(2,'Manchester United','1','Manchester','GB','Old Trafford'),(3,'Real Madrid','1','Madrid','ES','Santiago Bernabéu'),(4,'FC Andorra','1','Andorra la Vella','AD','Estadi Nacional'),(5,'Bolton Wanderers','1','Bolton','GB','Toughsheet Community Stadium')");
foreach(ClubGroundGeoBudget::limits() as $service=>$limit) {
 $stmt=$db->connection->prepare('INSERT INTO club_ground_geo_limits(service,day_key,used,next_at) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE day_key=VALUES(day_key),used=VALUES(used),next_at=VALUES(next_at)');
 $day=gmdate('Y-m-d'); $wait=time()+7200;
 $stmt->bind_param('ssii',$service,$day,$limit,$wait); $stmt->execute();
}
$db->connection->query("INSERT INTO club_ground_geo_limits(service,day_key,used,next_at) VALUES('overpass',UTC_DATE(),30,UNIX_TIMESTAMP()+49000) ON DUPLICATE KEY UPDATE day_key=VALUES(day_key),used=VALUES(used),next_at=VALUES(next_at)");
$limits=$db->connection->query('SELECT * FROM club_ground_geo_limits ORDER BY service')->fetch_all(MYSQLI_ASSOC);
$provider=new class extends ClubGroundGeoProvider {
 public function request($kind,$query) { throw new LogicException('Unexpected public request: '.$kind); }
 public function requestAt($kind,$query,$endpoint) { throw new LogicException('Unexpected public endpoint: '.$endpoint); }
};
$pool=new ClubGroundRegionalPool($db);
$geo=new ClubGroundGeoService($db,$provider);
$auto=new ClubGroundAutoService($db,$provider);
$names=[
 1=>['stadium'=>'oberbayern-stadium','club'=>'oberbayern-club','youth'=>'oberbayern-youth'],
 2=>['stadium'=>'greater-manchester-stadium','club'=>'greater-manchester-club'],
 3=>['stadium'=>'madrid-stadium','club'=>'madrid-club'],
 4=>['stadium'=>'andorra-stadium'],
 5=>['stadium'=>'bolton-stadium','club'=>'bolton-club']
];
$fixturesBySource=[];
foreach ($names as $team=>$sources) foreach ($sources as $role=>$name) $fixturesBySource[$team][$role]=fixture($name);
foreach ($fixturesBySource[1] as $role=>$source) {
 $c=$source['candidates'][0];
 $siteName=['stadium'=>'Allianz Arena','club'=>'Säbener Straße','youth'=>'FC Bayern Campus'][$role];
 $geo->confirm(1,['name'=>$siteName,'kind'=>$role==='stadium'?'stadium':'training','latitude'=>$c['latitude'],'longitude'=>$c['longitude'],
  'source_url'=>$c['source_url'],'confirmed'=>true],1);
}
function fixtureForBounds(array $source,array $bounds): ?array {
 foreach ($source['bounds'] as $index=>$point) {
  if (($index<2&&$bounds[$index]<$point-2e-7)||($index>=2&&$bounds[$index]>$point+2e-7)) return null;
 }
 $elements=array_filter($source['osm']['elements'],static function($element)use($bounds){
  $points=$element['type']==='node'?[$element]:($element['geometry']??[]);
  foreach($element['members']??[] as $member)$points=array_merge($points,$member['geometry']??[]);
  if(!$points)return false;
  $lat=array_column($points,'lat');$lon=array_column($points,'lon');
  return min($lat)<=$bounds[2]&&max($lat)>=$bounds[0]&&min($lon)<=$bounds[3]&&max($lon)>=$bounds[1];
 });
 return ['elements'=>array_values($elements)];
}
function seedLegacyBayern(array $start): array {
 global $db,$auto,$fixturesBySource;
 $id=$start['id'];
 for($i=0;$i<9;$i++){
  $auto->step($id);
  $state=json_decode($db->connection->query('SELECT state_json FROM club_ground_auto_runs WHERE id='.$id)->fetch_assoc()['state_json'],true);
  // Simulate an older build assigning the three source jobs before any worker was active.
  $db->connection->query('UPDATE club_ground_auto_runs SET next_at=0 WHERE id='.$id);
  if(!array_filter($state['sources'],fn($src)=>empty($src['import_id'])))break;
 }
 $db->connection->query('DELETE FROM club_ground_region_tasks');
 $legacy=[];
 foreach($state['sources'] as $role=>$src){
  $import=$src['import_id'];
  $row=$db->connection->query('SELECT projection_json FROM club_ground_imports WHERE id='.$import)->fetch_assoc();
  $projection=json_decode($row['projection_json'],true);
  $plan=ClubGroundGeoProvider::overpassTiles($projection['bounds']);
  $saved=['stadium'=>0,'club'=>8,'youth'=>6][$role];
  $legacy[$role]=['id'=>$import,'parts'=>$saved];
  $raw=['elements'=>[]];
  $stmt=$db->connection->prepare('INSERT INTO club_ground_import_parts(import_id,part_key,payload_json,endpoint,element_count,created_at) VALUES(?,?,?,?,?,?)');
  foreach(array_slice($plan,0,$saved) as $query){
   preg_match('/\((-?[0-9.]+),(-?[0-9.]+),(-?[0-9.]+),(-?[0-9.]+)\);/',$query,$match);
   $tile=array_map('floatval',array_slice($match,1));
   $part=fixtureForBounds($fixturesBySource[1][$role],$tile);
   $part['elements']=array_values(array_filter($part['elements'],fn($e)=>isset($e['tags']['building'])===str_contains($query,'nwr[building]')));
   $raw=ClubGroundGeoProvider::mergeOverpass($raw,$part);
   $partKey=hash('sha256',$query);$json=json_encode($part);$num=count($part['elements']);$now=time();$endpoint='legacy Overpass';
   $stmt->bind_param('isssii',$import,$partKey,$json,$endpoint,$num,$now);$stmt->execute();
   $legacy[$role]['hashes'][$partKey]=hash('sha256',$json);
  }
  $stmt->close();
  $projection['fetch_plan']=$plan;$projection['fetch_mode']='tiles21';$projection['fetch_total']=8;$projection['fetch_cursor']=$saved;
  $projectionJson=json_encode($projection);$featuresJson=json_encode($saved===8?ClubGroundGeoGeometry::features($raw):$raw);
  $status=$role==='stadium'?'failed':'waiting';$phase=$saved===8?'convert':'queued';$wait=time()+49000;
  $stmt=$db->connection->prepare("UPDATE club_ground_imports SET status=?,resume_status=?,projection_json=?,features_json=?,locked_until=?,lock_token='',last_error='Gemeinsame Dienstdrossel / Retry-After für overpass' WHERE id=?");
  $stmt->bind_param('ssssii',$status,$phase,$projectionJson,$featuresJson,$wait,$import);$stmt->execute();
  $db->connection->query("INSERT INTO club_ground_geo_transport(import_id,state_json,next_at,updated_at) VALUES($import,'{\"exhausted\":true}',$wait,UNIX_TIMESTAMP())");
 }
 $db->connection->query("UPDATE club_ground_auto_runs SET status='waiting',next_at=".(time()+49000).",last_error='Lokales Tagesbudget overpass: 30/30' WHERE id=".$id);
 return $legacy;
}
function satisfy(int $team): int {
 global $pool,$fixturesBySource;
 $completed=0;
 while ($task=$pool->claim()) {
  $input=$task['input'];
  if ($task['kind']==='locate') {
   $result=['candidates'=>$fixturesBySource[$team][$input['role']]['candidates']??[]];
  } else {
   $data=null;
   foreach ($fixturesBySource[$team] as $source) if(($candidate=fixtureForBounds($source,$input['bounds']))!==null){$data=$candidate;break;}
   if (!$data) throw new RuntimeException('Fehlender Testausschnitt '.json_encode($input));
   $result=['osm'=>$data,'source_url'=>'https://www.openstreetmap.org/copyright','data_at'=>'2026-11-09'];
  }
  $pool->complete($task['task_key'],$task['lease'],$result);
  $completed++;
 }
 return $completed;
}
function advance(int $id,int $team,bool $scheduler=false): array {
 global $db,$auto;
 for ($i=0;$i<270;$i++) {
  $db->connection->query('UPDATE club_ground_auto_runs SET next_at=0 WHERE status=\'waiting\' AND id='.$id);
  if ($scheduler) {
   $db->connection->query("UPDATE core_job_state SET next_run_at=0 WHERE job_id='groundauto'");
   JobSchedulerService::runDueJobs(new WebSoccer,$db,new I18n,1,'regional-test-cron');
   $run=$auto->view($id);
  } else $run=$auto->step($id);
  satisfy($team);
  if ($run['status']==='review') return $run;
  if ($run['status']==='failed') throw new RuntimeException($run['last_error']);
 }
 throw new RuntimeException('Auftrag wurde nicht fertig: '.json_encode($run,JSON_UNESCAPED_UNICODE));
}
$db->connection->query('ALTER TABLE club_ground_auto_runs AUTO_INCREMENT=14');
foreach ($names as $team=>$sources) {
 $start=$auto->start($team,1);
 if($team===1){
  $legacy=seedLegacyBayern($start);
  verify($start['id']===14&&$auto->view(14)['local_step_available'],'Reproduzierter Altauftrag #14 kann vor Ablauf von 49.000 Sekunden weiterlaufen');
  // A stale fallback flag and the absence of a configured worker must not activate Overpass.
  $savedConfig=file_get_contents($config);
  file_put_contents($config,"<?php return ['public_fallback'=>true];");
  for($i=0;$i<40;$i++){
   $run=$auto->step(14);
   if(!empty($run['sources']['club']['revision_id']))break;
  }
  verify(!empty($run['sources']['club']['revision_id']),'Säbener Straße wird bei wartendem Regionalimport aus 8/8 Teilen verarbeitet');
  verify(str_contains($run['regional_status'],'fehlt'),'Fehlende Worker-Konfiguration sichtbar, kein Overpass-Fallback');
  verify($run['sources']['stadium']['job']['data_route']['code']==='worker_wait','Alter Allianz-Arena-Fehler wechselt in die regionale Warteschlange');
  file_put_contents($config,$savedConfig);
 }
 $run=advance((int)$start['id'],$team,$team===1);
 verify(count($run['targets'])===2 && count(array_filter($run['targets'],fn($target)=>$target['revision_id']>0))===2,"Verein $team: zwei Entwurfsfassungen");
 foreach ($sources as $role=>$name) verify(!empty($run['sources'][$role]['revision_id']) && empty($run['sources'][$role]['partial']),"$name: OSM bis zur Quellvorschau verarbeitet");
 if ($team===1) {
  foreach($legacy as $role=>$checkpoint){
   verify($run['sources'][$role]['import_id']===$checkpoint['id'],'Quellauftrag bleibt erhalten: '.$role);
   $parts=$db->connection->query('SELECT part_key,payload_json FROM club_ground_import_parts WHERE import_id='.$checkpoint['id'])->fetch_all(MYSQLI_ASSOC);
   $hashes=array_column(array_map(fn($part)=>['key'=>$part['part_key'],'hash'=>hash('sha256',$part['payload_json'])],$parts),'hash','key');
   verify(array_intersect_assoc($checkpoint['hashes']??[],$hashes)===($checkpoint['hashes']??[]),'Gespeicherte Importteile unverändert: '.$role);
  }
  $campus=$run['sources']['youth']['job']['regional_sources'];
  verify(count($campus)===1 && abs((float)$campus[0]['south']-(($run['sources']['youth']['bounds'][0]+$run['sources']['youth']['bounds'][2])/2))<2e-7,'Campus ergänzt nur die fehlende Kachel');
  verify($run['sources']['youth']['target']==='club','Bayern Campus ist Quelle für das Vereinsgelände');
  $first=$run;
 }
}
verify($limits===$db->connection->query('SELECT * FROM club_ground_geo_limits ORDER BY service')->fetch_all(MYSQLI_ASSOC),'Lokale Verarbeitung belastet keine öffentlichen Kontingente');
$counts=fn()=>$db->connection->query('SELECT (SELECT COUNT(*) FROM club_ground_region_tasks) tasks,(SELECT COUNT(*) FROM club_ground_region_windows) windows,(SELECT COUNT(*) FROM club_ground_region_elements) elements')->fetch_assoc();
$before=$counts();
$auto->cancel($first['id'],1);
$again=$auto->start(1,1);
$again=advance((int)$again['id'],1);
verify($again['id']!==$first['id'] && $counts()===$before,'Abbruch und Neustart verwenden vorhandene Downloads');
$fixture=$fixturesBySource[1]['stadium'];
$bounds=$fixture['bounds'];
$extent=[$bounds[0]+.00002,$bounds[1]+.00002,$bounds[2]-.00002,$bounds[3]-.00002];
$covered=$pool->coverage($extent);
verify(!$covered['gaps'] && count($pool->data($covered['windows'],$extent)['elements'])>0,'Versetzter, abgedeckter Ausschnitt wird vereinsübergreifend gelesen');
$overlap=$geo->confirm(4,['name'=>'Überlappungstest','kind'=>'other','latitude'=>($extent[0]+$extent[2])/2,
 'longitude'=>($extent[1]+$extent[3])/2,'source_url'=>'https://www.openstreetmap.org/','confirmed'=>true],1);
$id=$geo->enqueue($overlap['id'],1,$extent,0,'isometric','',1,true);
$db->connection->query("UPDATE club_ground_imports SET status='waiting',locked_until=".(time()+7200)." WHERE id=".$id);
for ($step=0;$step<35;$step++) {
 $geo->processNext();
 $job=$geo->jobs($overlap['id'])[0];
 if ($job['status']==='review') break;
}
verify($job['status']==='review' && str_contains($job['last_part_source'],'Regionaler OSM-Pool'),'Anderer Verein nutzt Überlappung trotz gespeicherter Netz-Wartezeit');
verify($counts()===$before,'Überlappender Ausschnitt benötigt keinen neuen Downloadauftrag');
$half=$bounds;
$half[3]=($bounds[1]+$bounds[3])/2;
$half[1]-=.0002;
$gaps=$pool->importWindows($half);
verify(count($gaps['gaps'])===1 && abs($gaps['gaps'][0][3]-$bounds[1])<1e-8,'Nur die fehlende Fläche wird zum Import eingeplant');
$old=$db->connection->query('SELECT COUNT(*) n FROM club_ground_sites WHERE published_revision_id IS NOT NULL AND published_revision_id>0')->fetch_assoc()['n'];
verify((int)$old===0,'Entwürfe wurden nicht automatisch veröffentlicht');
echo 'MySQL '.$db->connection->server_info.' · PHP '.PHP_VERSION."\n";
$manualProvider=new class extends ClubGroundGeoProvider {
 public array $calls=[];
 public int $status=200;
 public function requestAt($kind,$query,$endpoint) {
  $this->calls[]=$endpoint;
  if($this->status!==200)throw new ClubGroundGeoRetryException('Testantwort',time()+240,false,$this->status);
  return ['elements'=>[]];
 }
};
$manual=new ClubGroundGeoService($db,$manualProvider);
$remote=new ReflectionMethod(ClubGroundGeoService::class,'remoteAttempt');
$endpoints=$manualProvider->endpoints();
$remote->invoke($manual,'overpass','Manual test query A',$endpoints[0]);
verify(count($manualProvider->calls)===1,'Ein manuell ausgelöster Anbieteraufruf ignoriert das alte 30/30-Limit');
try{
 $remote->invoke($manual,'overpass','Manual test query B',$endpoints[0]);
 throw new LogicException('Anbieterintervall nicht angewendet');
}catch(ClubGroundGeoRetryException $e){verify($e->reason==='service_cooldown','Anbieterintervall greift pro Host');}
foreach([429,503] as $index=>$code){
 $endpoint=$endpoints[$index+1];
 $manualProvider->status=$code;
 try{
  $remote->invoke($manual,'overpass','Manual error '.$code,$endpoint);
  throw new LogicException('Fehlerantwort nicht gewertet');
 }catch(ClubGroundGeoRetryException $e){verify($e->httpStatus===$code,'HTTP '.$code.' bleibt als Anbieterfehler erhalten');}
 $host=parse_url($endpoint,PHP_URL_HOST);$key='op:'.substr(hash('sha256',$host),0,16);
 $policy=$db->connection->query("SELECT next_at FROM club_ground_geo_limits WHERE service='$key'")->fetch_assoc();
 verify((int)$policy['next_at']>=time()+239,'Retry-After für HTTP '.$code.' beim betroffenen Anbieter gespeichert');
}
$manualProvider->status=200;
$remote->invoke($manual,'overpass','Manual test query on different host',$endpoints[3]);
verify(count($manualProvider->calls)===4,'Andere Anbieter teilen diese Wartezeiten nicht');

// Exercise the normal scheduler and manager model with the real Bayern windows
// already in MySQL. Only the application session and unrelated lookups are stubbed.
interface IModel {}
require dirname(__DIR__).'/classes/models/StadiumEnvironmentModel.class.php';
function hasMessage($key) { return false; }
function getMessage($key,...$args) { return $key; }
class TeamsDataService {
 public static function getTeamById($web,$db,$id) {
  return $db->querySelect('*','verein','id=%d',$id)->fetch_assoc();
 }
}
class StadiumsDataService {
 public static function getStadiumByTeamId($web,$db,$id) {
  return $db->querySelect('*','stadion','team_id=%d',$id)->fetch_assoc();
 }
}
class MatchesDataService {
 public static function getNextMatches(...$args) { return []; }
}
$manager=function(string $site='') use ($db) {
 $web=new class($site) extends WebSoccer {
  public function __construct(private string $site) {}
  public function getUser() { return new class { public function getClubId($web,$db) { return 1; } }; }
  public function getRequestParameter($key) { return $key==='site'?$this->site:''; }
 };
 set_error_handler(static function($severity,$message,$file,$line) {
  throw new ErrorException($message,0,$severity,$file,$line);
 },E_WARNING);
 try{return (new StadiumEnvironmentModel($db,new I18n,$web))->getTemplateParameters();}
 finally{restore_error_handler();}
};
$migration=new ReflectionMethod(DatabaseMigrationService::class,'migrateClubGroundAutomaticLevels');
$migration->invoke(null,$db);
$migration->invoke(null,$db);
$db->connection->query('CREATE TABLE spieler (id INT PRIMARY KEY,verein_id INT,status TINYINT,marktwert BIGINT)');
$db->connection->query('INSERT INTO spieler VALUES(1,1,1,350000000),(2,1,1,200000000),(3,1,0,900000000)');
$db->connection->query('CREATE TABLE stadion (team_id INT PRIMARY KEY,name VARCHAR(160),places_seats INT)');
$db->connection->query("INSERT INTO stadion VALUES(1,'Allianz Arena',75000)");
$db->connection->query('CREATE TABLE stadiumbuilding (id INT PRIMARY KEY,name VARCHAR(120),description VARCHAR(120),infra_area VARCHAR(40),infra_level INT,required_building_id INT DEFAULT 0,costs INT DEFAULT 0,construction_time_days INT DEFAULT 0,premiumfee INT DEFAULT 0,effect_training INT DEFAULT 0,effect_youthscouting INT DEFAULT 0,effect_tickets INT DEFAULT 0,effect_fanpopularity INT DEFAULT 0,effect_injury INT DEFAULT 0,effect_income INT DEFAULT 0)');
$db->connection->query("INSERT INTO stadiumbuilding(id,name,description,infra_area,infra_level,required_building_id,effect_training,effect_youthscouting) VALUES(10,'Training I','Training','training',1,0,2,0),(11,'Training II','Training','training',2,10,3,0),(20,'Jugend I','Jugend','youth',1,0,0,4)");
$db->connection->query('CREATE TABLE buildings_of_team (team_id INT,building_id INT,construction_deadline INT,construction_started INT,completion_notified INT,PRIMARY KEY(team_id,building_id))');
$levelService=new ClubGroundLevelSettings($db);
$levels=$levelService->read(1);
verify($levels['market_value_eur']===550000000&&$levels['suggested']>2,'Startstufe verwendet automatisch den aktiven Kaderwert');
$override=$levelService->save(1,null,2,array_keys($levels['thresholds']),1);
verify($override['effective']===2&&$override['market_override_eur']===null,'Admin-Stufe überschreibt die Empfehlung bei weiter automatischem Marktwert');
$migration->invoke(null,$db);
verify($levelService->read(1)['effective']===2,'Wiederholte Migration bewahrt Adminwerte');
$photo=dirname(__DIR__).'/tools/ground-assets/references/auto_stadium_osm_relation_18413487_0.jpg';
$editor=new ClubGroundEditorService($db);
$original=imagecreatefromjpeg($photo);
$scaled=imagescale($original,1024);
ob_start();
imagejpeg($scaled);
$photoBytes=ob_get_clean();
$reference=$editor->importPng(1,pathinfo($photo,PATHINFO_FILENAME),'reference',$photoBytes,1);
ob_start();
imagejpeg($scaled,null,70);
$photoId=$editor->importPng(1,'Historische Fotovorschau','image',ob_get_clean(),1);
$oldRun=(int)$again['id'];
$db->connection->query("UPDATE club_ground_auto_runs SET state_json=JSON_SET(state_json,'$.automatic_publication',true),last_error='Objekt ungeprüft: Neues Objekt' WHERE id=".$oldRun);
$savedExperiments=[];
foreach($again['targets'] as $role=>$target){
 $site=$editor->site($target['site_id']);
 $draft=$site['scene'];
 if($role==='stadium'){
  $draft['objects'][]=['id'=>'photo_site_background','name'=>'Original-Fotoansicht (nicht georeferenziert)','kind'=>'image','layer'=>'background','asset_id'=>$photoId,'width'=>1600,'height'=>900];
  foreach($draft['layers'] as &$layer)if(in_array($layer['id'],['terrain','environment','buildings'],true))$layer['visible']=false;
  unset($layer);
 }else{
  $draft['objects'][]=['id'=>'test_object','name'=>'Neues Objekt','kind'=>'building','layer'=>'buildings','x'=>10,'y'=>12];
  $draft['objects'][]=['id'=>'approved_building','name'=>'Geprüfter Bestand','kind'=>'building','layer'=>'buildings','x'=>12,'y'=>15,'width'=>8,'height'=>8,'reviewed'=>true,'slot_id'=>'approved_plot'];
  $draft['slots'][]=['id'=>'approved_plot','name'=>'Freigegebener Bauplatz','x'=>5,'y'=>5,'width'=>30,'height'=>30,'reviewed'=>true,'released'=>true,'decision'=>'approved'];
 }
 $savedExperiments[$role]=$editor->save($site['id'],$site['edit_version'],$draft,1);
}
$duplicate=$editor->create(1,'Historischer Stadion-Test','stadium',1);
$catalog=$editor->siteCatalog(1);
verify(array_column($catalog['current'],'label')===['Stadiongelände','Vereinsgelände']&&in_array($duplicate['id'],array_column($catalog['historical'],'id')),'Standortauswahl enthält zwei aktuelle Ziele und bewahrt das alte Stadion in der Historie');
verify(empty($manager()['ground']['published_scene']),'Manager sieht die vorhandenen Admin-Entwürfe vor Freigabe nicht');
$before=$counts();
$run=$auto->start(1,1,true);
verify($run['id']!==$oldRun&&array_column($run['targets'],'site_id')===array_column($again['targets'],'site_id'),'Standardstart ersetzt die Prüfung aus dem alten Auftrag auf denselben Zielstandorten');
verify($auto->start(1,1,true)['id']===$run['id'],'Doppelter Klick verwendet denselben Autoauftrag');
$tick=function(array $run) use ($db,$auto) {
 for($step=0;$step<120;$step++){
  $db->connection->query("UPDATE core_job_state SET next_run_at=0 WHERE job_id='groundauto'");
  JobSchedulerService::runDueJobs(new WebSoccer,$db,new I18n,1,'automatic-test-cron');
  $run=$auto->view($run['id']);
  if(in_array($run['status'],['completed','review','failed','needs_input'],true))return $run;
 }
 throw new RuntimeException('Automatischer Lauf blieb offen: '.json_encode($run,JSON_UNESCAPED_UNICODE));
};
$run=$tick($run);
verify($run['status']==='completed','Bayern veröffentlicht beide Ansichten über den Scheduler: '.($run['last_error']??''));
verify($counts()===$before,'Automatischer Bayern-Lauf benötigt keine neuen regionalen Downloads');
verify($auto->start(1,1,true)['id']===$run['id'],'Wiederholter Standardstart verwendet das veröffentlichte Ergebnis');
$published=[];
$root=dirname(__DIR__);
spl_autoload_register(static function($class) use ($root) {
 if(!str_starts_with($class,'Twig\\'))return;
 $file=$root.'/lib/Twig/'.str_replace('\\','/',substr($class,5)).'.php';
 if(is_file($file))require $file;
});
$twig=new Twig\Environment(new Twig\Loader\ChainLoader([
 new Twig\Loader\ArrayLoader(['layoutwithoutsidebar.twig'=>'{% block page_head_assets %}{% endblock %}{% block page_content %}{% endblock %}']),
 new Twig\Loader\FilesystemLoader($root.'/templates/default')
]));
$twig->addGlobal('env',new class {
 public function getConfig($key,$default='') { return $default; }
 public function getInternalUrl($page,$query='') { return '?page='.$page.'&'.$query; }
 public function getInternalActionUrl($action,$query='') { return '?action='.$action.'&'.$query; }
 public function getFormattedDatetime($stamp,$i18n=null) { return date('d.m.Y H:i',$stamp); }
});
$twig->addGlobal('i18n',new class { public function getMessage($key,...$args) { return $key; } });
foreach($run['targets'] as $role=>$target){
 $siteId=$target['site_id'];
 $page=$manager('site_'.$siteId);
 $scene=$page['ground']['published_scene']??[];
 $published[$role]=$page['ground']['published_revision_id']??0;
 verify($published[$role]>0&&count($scene['objects']??[])>50,'Manager lädt veröffentlichte Bayern-Geometrien: '.$role);
 verify(($scene['generator']['representation']??'')==='schematic_2_5d'&&!isset($scene['references']),'Manager erhält gekennzeichnete 2,5D-Szene ohne private Referenzen: '.$role);
 $html=$twig->render('views/stadiumenvironment.twig',$page);
 if (!empty($page['ground']['panorama'])) {
  preg_match('~id="cgPanoramaData">([^<]+)</script>~',$html,$match);
  $payload=json_decode($match[1]??'',true);
  verify(count($payload['areas']??[])===3&&count($page['ground']['panorama']['sprites'])===3,'Manager-Template verknüpft drei bestätigte Bereiche mit getrennten 2D-Grafiken: '.$role);
 } else {
  preg_match('~id="cgPublishedScene">([^<]+)</script>~',$html,$match);
  $payload=json_decode($match[1]??'',true);
  verify(($payload['scene']['generator']['target']??'')===$role&&count($payload['scene']['objects'])===count($scene['objects']),'Manager-Template enthält reale Renderdaten: '.$role);
 }
 verify(!array_filter($scene['slots'],fn($slot)=>str_starts_with($slot['id'],'auto_suggest_')&&$slot['released']),'Vorgeschlagene Bauflächen bleiben unveröffentlicht zur Bebauung: '.$role);
 echo 'Bayern '.$role.' · '.count($scene['objects']).' Objekte · '.count($scene['slots'])." Flächen\n";
}
$clubScene=$manager('site_'.$run['targets']['club']['site_id'])['ground']['published_scene'];
verify(isset($clubScene['generator']['facilities']['club'],$clubScene['generator']['facilities']['youth']),'Säbener Straße und Campus gehören derselben Manageransicht an');
verify(!in_array('test_object',array_column($clubScene['objects'],'id'),true)&&in_array('approved_building',array_column($clubScene['objects'],'id'),true),'Testobjekt bleibt im Altentwurf und geprüftes Gebäude erscheint im Spiel');
verify(!empty(array_column($clubScene['slots'],null,'id')['approved_plot']['released']),'Freigegebener Bauplatz bleibt erhalten');
$clubPoints=[];
foreach(['club','youth'] as $role){
 $points=array_filter($clubScene['objects'],fn($object)=>str_starts_with($object['id'],'auto_'.$role.'_'));
 $clubPoints[$role]=array_column($points,'x');
}
verify(max($clubPoints['club'])<min($clubPoints['youth']),'Säbener Straße und Campus liegen in getrennten Bereichen');
$stadiumDraft=$editor->site($run['targets']['stadium']['site_id'])['scene'];
verify(!in_array('photo_site_background',array_column($stadiumDraft['objects'],'id'),true)&&array_column($stadiumDraft['layers'],'visible','id')['buildings'],'Fotohintergrund fehlt in der Geoszene und Gebäudeebene ist sichtbar');
foreach($savedExperiments as $saved){
 $old=$editor->revisionView($saved['id'],$saved['saved_revision_id']);
 verify($old['scene']===$saved['scene'],'Alter Testentwurf ist als vollständige Revision erhalten');
}
verify(in_array((int)$reference,array_column($stadiumDraft['references'],'asset_id'),true),'Vorhandenes Allianz-Arena-Referenzbild wird über die OSM-ID zugeordnet');
$rows=$db->connection->query('SELECT building_id FROM buildings_of_team ORDER BY building_id')->fetch_all(MYSQLI_NUM);
verify(array_map('intval',array_column($rows,0))===[10,11,20],'Vorhandene Spielregeln begrenzen die automatisch initialisierten Gebäudestufen');
verify((int)$db->connection->query('SELECT places_seats FROM stadion')->fetch_row()[0]===75000,'Reale Stadionkapazität bleibt unverändert');
$office=['name'=>'Ungeklärte Geschäftsstelle','role'=>'office','target'=>'club','skipped'=>true,'partial'=>true];
$optional=ClubGroundAutoComposition::make(ClubGroundScene::blank('Test','training'),'club',['office'=>$office],$run['id'],true);
verify(!$optional['generator']['incomplete']&&in_array('Optionale Standortquelle offen: Ungeklärte Geschäftsstelle',$optional['generator']['missing_assets'],true),'Fehlende optionale Geschäftsstelle wird gekennzeichnet und blockiert keine vollständigen Hauptquellen');

$replacement=$auto->start(1,1,true,true);
$clubId=(int)$replacement['targets']['club']['site_id'];
$db->connection->query('UPDATE club_ground_sites SET edit_version=edit_version+1 WHERE id='.$clubId);
$replacement=$tick($replacement);
verify($replacement['status']==='review','Eine zeitgleiche Änderung verhindert die automatische Freigabe');
foreach($replacement['targets'] as $role=>$target){
 verify(($manager('site_'.$target['site_id'])['ground']['published_revision_id']??0)===$published[$role],'Parallele Bearbeitung erhält veröffentlichte Fassung: '.$role);
}
