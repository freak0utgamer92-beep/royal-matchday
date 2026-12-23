<?php
// Real MySQL + real HTTP + existing generator job. No model / original-architecture claim.
require __DIR__.'/club-ground30/bootstrap.php';
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
function checkArch($ok,$message){if(!$ok)throw new RuntimeException($message);echo "PASS $message\n";}
ClubGroundEditorMigration202611090003::up($db);
JobSchedulerService::installSchema($db);
file_put_contents(JOBS_CONFIG_FILE,'<?xml version="1.0"?><jobs><job id="groundarchitecture" name="Architecture test" class="ClubGroundGeneratorJob" interval="1" stop="0"/></jobs>');
$db->connection->query("CREATE TABLE IF NOT EXISTS verein(id INT PRIMARY KEY,name VARCHAR(160),status CHAR(1))");
$db->connection->query("INSERT IGNORE INTO verein VALUES(1,'FC Bayern München','1')");
$sourceName=getenv('GROUND_ARCH_SOURCE_DB');
if(!preg_match('/^ground30_[a-z_]+$/D',(string)$sourceName)||$sourceName===getenv('GROUND30_TEST_DB'))throw new RuntimeException('Separate real-data source schema required.');
$source=new mysqli('127.0.0.1','root','',$sourceName,(int)getenv('GROUND30_MYSQL_PORT'));
$source->set_charset('utf8mb4');
$snapshot=$source->query('SELECT r.snapshot_json FROM club_ground_sites s JOIN club_ground_revisions r ON r.id=s.published_revision_id WHERE s.id=1')->fetch_assoc()['snapshot_json'];
$scene=json_decode($snapshot,true,512,JSON_THROW_ON_ERROR);
$arena=null;foreach($scene['objects']as$o)if(($o['geo']['category']??'')==='building'&&($o['geo']['osm_type']??'')==='relation'&&(int)($o['geo']['osm_id']??0)===18413487&&($o['geo']['tags']['building']??'')==='stadium'){$arena=$o;break;}
checkArch($arena!==null,'Actual imported Allianz Arena building found in isolated published-data fixture');
// Retain real geographic context, but discard any unrelated historical image identifiers in this isolated copy.
$scene['references']=array();$scene['architecture_profile']=ClubGroundArchitecture::profile();
foreach($scene['objects']as&$o){$o['asset_id']=0;$o['appearance']=array();$o['variants']=array();$o['architecture']=ClubGroundArchitecture::building();}unset($o);
$scene['objects']=array_values(array_filter($scene['objects'],fn($o)=>isset($o['geo'])));
$scene['slots']=array();$scene['routes']=array();$scene['camera']['reference_asset_id']=0;
$editor=new ClubGroundEditorService($db);$site=$editor->create(1,'Allianz Arena – isolierter Schnittstellentest','stadium',1);
$refFile=dirname(__DIR__).'/tools/ground-assets/references/auto_stadium_osm_relation_18413487_0.jpg';
$im=imagecreatefromjpeg($refFile);$scaled=imagescale($im,1200);ob_start();imagepng($scaled);$png=ob_get_clean();
$ref=$editor->importPng(1,'Vorhandene Arena-Fotocollage; keine vollständige Geländeprüfung','reference',$png,1);
$scene['references'][]=array('asset_id'=>$ref,'category'=>'stadium');
foreach($scene['objects']as&$o)if($o['id']===$arena['id'])$o['architecture']['reference_ids']=array($ref);unset($o);
$site=$editor->save($site['id'],$site['edit_version'],$scene,1);$scene=$site['scene'];
$before=json_encode($scene,JSON_THROW_ON_ERROR);
putenv('FTG_GROUND_GENERATOR_CLASS=ClubGroundReferenceHttpProvider');putenv('FTG_GROUND_MAX_JOB_CENTS=1');putenv('FTG_GROUND_DAILY_CENTS=100');
$inspection=(new ClubGroundArenaReferenceService($db))->inspect($site['id']);checkArch(!$inspection['ready_to_request']&&!$inspection['original_architecture_proven'],'Missing aerial reference blocks the real reference-test start');
try{(new ClubGroundArenaReferenceService($db))->start($site['id'],$site['edit_version'],1,1);throw new LogicException('Unexpected reference-test start');}catch(RuntimeException $e){checkArch(str_contains($e->getMessage(),'referenz')||str_contains($e->getMessage(),'Referenz'),'Insufficient evidence prevents reference-test preparation');}
checkArch((int)$db->connection->query('SELECT COUNT(*) n FROM club_ground_generation_jobs')->fetch_assoc()['n']===0,'Blocked reference test creates no jobs');
putenv('FTG_GROUND_ARCHITECTURE_TIMEOUT=5');
putenv('FTG_GROUND_ARCHITECTURE_URL');checkArch(!ClubGroundGeneratorService::status()['configured'],'Missing endpoint is reported as not configured');
$lastJob=null;
foreach(array('failure'=>'failed','wrong'=>'failed','timeout'=>'failed','ok'=>'review')as$mode=>$expected){
 putenv('FTG_GROUND_ARCHITECTURE_URL=http://127.0.0.1:18739/'.$mode);
 $id=$editor->prepareGeneration($site['id'],$site['edit_version'],'object',$arena['id'],'Allianz-Arena-Referenztest: Dach, Rautenfassade, erhöhte Plattform, Rampen und Verkehr getrennt prüfen.',array($ref),1,1);
 ClubGroundGeneratorService::queue($db,$id,1);
 // Same production execute() called by the central scheduler, without requiring an open browser.
 JobSchedulerService::runJobById(new WebSoccer,$db,new I18n,'groundarchitecture','architecture-http-test',true);
 $row=$db->connection->query('SELECT * FROM club_ground_generation_jobs WHERE id='.(int)$id)->fetch_assoc();
 checkArch($row['status']===$expected,'Real HTTP '.$mode.' => durable '.$expected.' status');
 if($expected==='failed')checkArch($row['last_error']!==''&&str_contains($row['last_error'],$mode==='failure'?'HTTP 502':($mode==='timeout'?'cURL 28':'Objektstand')),'Concrete failure is persisted');
 else $lastJob=$row;
 if($mode==='wrong'){$retryId=$id;putenv('FTG_GROUND_ARCHITECTURE_URL=http://127.0.0.1:18739/ok');ClubGroundGeneratorService::queue($db,$id,1);JobSchedulerService::runJobById(new WebSoccer,$db,new I18n,'groundarchitecture','architecture-http-retry',true);$retry=$db->connection->query('SELECT id,status FROM club_ground_generation_jobs WHERE id='.(int)$id)->fetch_assoc();checkArch((int)$retry['id']===$id&&$retry['status']==='review','Failed reference job retries with the same ID / remote idempotency key');}
}
$result=$editor->revisionView($site['id'],$lastJob['result_revision_id'])['scene'];
$target=array_values(array_filter($result['objects'],fn($o)=>$o['id']===$arena['id']))[0];
$original=array_values(array_filter($scene['objects'],fn($o)=>$o['id']===$arena['id']))[0];
checkArch($target['asset_id']>0&&$editor->asset($target['asset_id'])['kind']==='image','Generated transport-test PNG imported and associated with target object');
foreach(array('x','y','width','height','geo')as$key)checkArch($target[$key]===$original[$key],'Server-owned '.$key.' unchanged');
checkArch($target['architecture']['admin_confirmed']===false&&ClubGroundArchitecture::status($target,$result)==='needs_review','Transport success never grants original-architecture approval');
checkArch(count($target['architecture']['findings'])===12,'Nine individual features and platform/ramps/traffic findings persisted');
checkArch(json_encode($editor->site($site['id'])['scene'],JSON_THROW_ON_ERROR)===$before,'Current draft remains unchanged; result is a separate review revision');
checkArch($editor->site($site['id'])['published_revision_id']===null,'Nothing published by reference test');
// Transport-only positive guard/dedup test. This category marker is NOT a visual evidence claim.
$synthetic=$site['scene'];$synthetic['references'][0]['category']='aerial';
$testSite=$editor->create(1,'TEST ONLY – category/dedup fixture','stadium',1);
$testSite=$editor->save($testSite['id'],$testSite['edit_version'],$synthetic,1);
$arenaService=new ClubGroundArenaReferenceService($db);
$first=$arenaService->start($testSite['id'],$testSite['edit_version'],1,1);
$second=$arenaService->start($testSite['id'],$testSite['edit_version'],1,1);
checkArch(!$first['reused']&&$second['reused']&&$first['job_id']===$second['job_id'],'Repeated reference-test start reuses one queued job (synthetic category fixture only)');
checkArch(count($editor->jobs($testSite['id']))===1,'No duplicate image-production job created');
$asset=$editor->asset($target['asset_id']);
$out=getenv('GROUND_ARCH_OUTPUT');if(!$out)throw new RuntimeException('GROUND_ARCH_OUTPUT required');
if(!is_dir($out))mkdir($out,0770,true);
file_put_contents($out.'/browser.json',json_encode(array('scene'=>$result,'target'=>$target['id'],'asset_id'=>(int)$target['asset_id'],'png'=>base64_encode($asset['content'])),JSON_THROW_ON_ERROR));
echo "NOT RUN: real machine analysis / original-architecture generation / STRATO live test.\n";
