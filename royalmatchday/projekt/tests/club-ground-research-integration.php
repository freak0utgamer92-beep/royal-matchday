<?php
/** Actual Commons HTTP + actual MySQL + existing scheduler, isolated from production. */
require __DIR__.'/club-ground30/bootstrap.php';
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
if(getenv('GROUND_RESEARCH_LIVE')!=='1')throw new RuntimeException('Explicit GROUND_RESEARCH_LIVE=1 required for real public API requests.');
function verifyResearch($ok,$message){if(!$ok)throw new RuntimeException($message);echo 'PASS '.$message.PHP_EOL;}
$source=getenv('GROUND_RESEARCH_SOURCE_DB');$target=getenv('GROUND30_TEST_DB');
if(!preg_match('/^ground30_[a-z_]+$/D',(string)$source)||!preg_match('/^ground30_[a-z_]+$/D',(string)$target)||$source===$target)throw new RuntimeException('Separate isolated source and target databases required.');
ClubGroundEditorMigration202611090003::up($db);ClubGroundGeoMigration202611100001::up($db);ClubGroundRegionalMigration202611100004::up($db);
foreach(array('verein','club_ground_sites','club_ground_geo_directory','club_ground_imports','club_ground_region_windows','club_ground_region_elements')as$table){
 $exists=$db->connection->query("SHOW TABLES LIKE '$table'")->num_rows;if(!$exists)$db->connection->query("CREATE TABLE `$target`.`$table` LIKE `$source`.`$table`");
 if($db->connection->query("SELECT COUNT(*) n FROM `$target`.`$table`")->fetch_assoc()['n'])throw new RuntimeException('Use a fresh empty test schema.');
 $db->connection->query("INSERT INTO `$target`.`$table` SELECT * FROM `$source`.`$table`");
}
ClubGroundResearchMigration202611110002::up($db);ClubGroundResearchMigration202611110002::up($db);JobSchedulerService::installSchema($db);
$cacheSource=getenv('GROUND_RESEARCH_CACHE_DB');if($cacheSource){if(!preg_match('/^ground30_[a-z_]+$/D',$cacheSource))throw new RuntimeException('Invalid isolated cache schema');$db->connection->query("INSERT IGNORE INTO club_ground_research_requests SELECT * FROM `$cacheSource`.club_ground_research_requests");echo 'Reused actual prior HTTP replies: '.$db->connection->query('SELECT COUNT(*) n FROM club_ground_research_requests')->fetch_assoc()['n'].PHP_EOL;}
file_put_contents(JOBS_CONFIG_FILE,'<?xml version="1.0"?><jobs><job id="groundresearch" name="Research integration" class="ClubGroundResearchJob" interval="1" stop="0"/></jobs>');
$before=$db->connection->query('SELECT id,draft_json,edit_version,published_revision_id FROM club_ground_sites ORDER BY id')->fetch_all(MYSQLI_ASSOC);
$service=new ClubGroundResearchService($db);$first=$service->start(1,1);$again=$service->start(1,1);
verifyResearch($first['job']['id']===$again['job']['id'],'Repeated start reuses research job');
verifyResearch(count($first['job']['state']['sources'])===3,'Bayern planned as three separate physical research sites');
$deadline=time()+180;
while(time()<$deadline){
 JobSchedulerService::runJobById(new WebSoccer,$db,new I18n,'groundresearch','research-real-http-test',true);
 $view=$service->view(1);if($view['job']['status']==='review')break;
 usleep(250000);
}
$view=$service->view(1);
$out=getenv('GROUND_RESEARCH_OUTPUT');if(!$out)throw new RuntimeException('GROUND_RESEARCH_OUTPUT required');if(!is_dir($out))mkdir($out,0770,true);
file_put_contents($out.'/research-live.json',json_encode($view,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
verifyResearch($view['job']['status']==='review','Real HTTP research reaches review through existing central scheduler');
foreach($view['job']['state']['sources']as$key=>$site){$refs=array_filter($view['references'],fn($r)=>$r['site_key']===$key);$assigned=array_filter($refs,fn($r)=>$r['proposed_object']!=='');
 echo $site['name'].': '.count($refs).' distinct references, '.count($assigned).' building proposals, '.($site['buildings']??0).' OSM building outlines'.PHP_EOL;
 verifyResearch(count($refs)>0,$site['name'].' has actual reference metadata');verifyResearch(count($assigned)>0,$site['name'].' has individual building proposals');
}
$keys=array_column($view['references'],'proposed_object');
foreach(array('relation_18413487','way_32771232','way_531130554')as$key)verifyResearch(in_array($key,$keys,true),'Actual building linked: '.$key);
verifyResearch(!array_filter($view['references'],fn($r)=>$r['decision']!=='pending'||(int)$r['rights_confirmed']!==0),'No automatic rights or architecture approval');
$cached=$db->connection->query('SELECT cache_key,fetched_at,payload FROM club_ground_research_requests ORDER BY cache_key')->fetch_all(MYSQLI_ASSOC);
verifyResearch(count($cached)>0,'Successful Commons replies persisted in shared cache');
class NoNetworkResearchProvider extends ClubGroundResearchProvider{public function fetch(string $url):array{throw new LogicException('Unexpected network download during cached rerun');}}
$cachedService=new ClubGroundResearchService($db,new NoNetworkResearchProvider);
$cachedService->start(1,1,true);
for($i=0;$i<40;$i++){$cachedService->step(1);if($cachedService->view(1)['job']['status']==='review')break;}
verifyResearch($cachedService->view(1)['job']['status']==='review','Complete rerun uses saved Commons replies with network forbidden');
verifyResearch(count($cachedService->view(1)['references'])===count($view['references']),'Rerun creates no duplicate references');
verifyResearch($db->connection->query('SELECT id,draft_json,edit_version,published_revision_id FROM club_ground_sites ORDER BY id')->fetch_all(MYSQLI_ASSOC)===$before,'All pre-existing drafts and publication pointers unchanged');
$ref=array_values(array_filter($view['references'],fn($r)=>$r['site_key']==='stadium'&&$r['proposed_object']==='relation_18413487'))[0];
try{$service->decide(1,(int)$ref['id'],'way_32771232','approved',true,1);throw new LogicException('Cross-site approval accepted');}catch(RuntimeException $e){verifyResearch(str_contains($e->getMessage(),'Standort'),'Cross-site building assignment rejected');}
try{$service->decide(1,(int)$ref['id'],'relation_18413487','approved',false,1);throw new LogicException('Rights not checked');}catch(RuntimeException $e){verifyResearch(str_contains($e->getMessage(),'Nutzungsrecht'),'Approval requires explicit rights review');}
$after=$service->decide(1,(int)$ref['id'],'relation_18413487','approved',true,1);
verifyResearch(count(array_filter($after['references'],fn($r)=>$r['decision']==='approved'))===1,'Explicit administrator approval only affects chosen reference');
$arena=array_values(array_filter($after['buildings'],fn($b)=>$b['site_key']==='stadium'&&$b['object_key']==='relation_18413487'))[0];
$after=$service->profileReview(1,(int)$arena['id'],'roof_shape','Test annotation (not a production fact)',$arena['profile']['source_url'],1);
verifyResearch(!empty(array_values(array_filter($after['buildings'],fn($b)=>(int)$b['id']===(int)$arena['id']))[0]['admin_annotations']['roof_shape']),'Manual evidence annotation kept separately from original OSM tags');
file_put_contents($out.'/research-browser.json',json_encode($after,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
$_SESSION=array('club_ground_csrf'=>'local-research-test');$admin=array('r_admin'=>1,'id'=>1,'name'=>'Testadministrator');
ob_start();include dirname(__DIR__).'/admin/pages/club-ground-editor.php';$html=ob_get_clean();file_put_contents($out.'/editor.html',$html);
echo "NOT RUN: STRATO live session, machine visual recognition, original-architecture image generation.\n";
