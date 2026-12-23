<?php
/** Isolated real-MySQL regressions. Provider failures are injected; not external live HTTP tests. */
require __DIR__.'/club-ground30/bootstrap.php';
function checkResearch($ok,$message){if(!$ok)throw new RuntimeException($message);echo 'PASS '.$message.PHP_EOL;}
$service=new ClubGroundResearchService($db);
if(!$service->ready())throw new RuntimeException('Run research integration in this isolated schema first.');
$initial=$service->view(1);$row=$db->connection->query('SELECT * FROM club_ground_research_jobs WHERE team_id=1')->fetch_assoc();
class FailingResearchProvider extends ClubGroundResearchProvider {
 public $calls=0;public $code=429;
 public function url(string $query):string{return parent::url('regression-'.$query);}
 public function fetch(string $url):array{$this->calls++;throw new ClubGroundResearchRetryException('Injected HTTP '.$this->code,time()+120,$this->code);}
}
$fake=new FailingResearchProvider;$failService=new ClubGroundResearchService($db,$fake);
$fetch=new ReflectionMethod(ClubGroundResearchService::class,'fetchCommons');
foreach(array(429,503,0)as$code){
 $db->connection->query("UPDATE club_ground_research_sources SET next_at=0 WHERE source_key='commons'");$fake->code=$code;
 try{$fetch->invoke($failService,'failure-'.$code);throw new LogicException('Failure swallowed');}catch(ClubGroundResearchRetryException $e){checkResearch($e->http===$code,'HTTP/cURL failure is explicit: '.$code);}
 $source=$db->connection->query("SELECT * FROM club_ground_research_sources WHERE source_key='commons'")->fetch_assoc();
 checkResearch((int)$source['next_at']>=time()+115&&$source['last_error']!=='','Retry-After persisted for '.$code);
 $calls=$fake->calls;try{$fetch->invoke($failService,'failure-'.$code);}catch(ClubGroundResearchRetryException $e){}
 checkResearch($fake->calls===$calls,'Shared source wait prevents extra HTTP request: '.$code);
}
// A stored public-source cooldown never prevents cached/local work.
$fetch->invoke($service,$initial['job']['state']['sources']['stadium']['queries'][0]);
checkResearch(true,'Cached successful response works during active public-source cooldown');
$state=$initial['job']['state'];$state['sources']=array('stadium'=>$state['sources']['stadium']);$s=&$state['sources']['stadium'];$s['phase']='geography';$s['next_at']=0;$s['queries_done']=0;$s['query_index']=0;$s['tries']=0;
$write=function($state,$lock=0)use($db){$q=$db->connection->prepare("UPDATE club_ground_research_jobs SET status='queued',state_json=?,next_at=0,locked_until=? WHERE team_id=1");$json=json_encode($state,JSON_THROW_ON_ERROR);$q->bind_param('si',$json,$lock);$q->execute();};
$write($state,time()-10);$service->processNext();
checkResearch($service->view(1)['job']['state']['sources']['stadium']['phase']==='commons','Expired lease and public cooldown permit local OSM processing');
// An actual competing database connection holding the team lock blocks manual processing.
$other=new mysqli('127.0.0.1',getenv('GROUND30_MYSQL_USER')?:'root',getenv('GROUND30_MYSQL_PASSWORD')?:'','',(int)(getenv('GROUND30_MYSQL_PORT')?:33189));
$other->query("SELECT GET_LOCK('ground_research_team_1',0)");checkResearch($service->step(1)===false,'Concurrent connection cannot process the same team');$other->query("SELECT RELEASE_LOCK('ground_research_team_1')");$other->close();
$state=$service->view(1)['job']['state'];$s=&$state['sources']['stadium'];$s['queries']=array('always-fails');$s['phase']='commons';$s['queries_done']=0;$s['query_index']=0;$s['queries_failed']=0;
for($i=0;$i<3;$i++){$s['next_at']=0;$write($state);$db->connection->query("UPDATE club_ground_research_sources SET next_at=0 WHERE source_key='commons'");$failService->step(1);$state=$failService->view(1)['job']['state'];$s=&$state['sources']['stadium'];}
checkResearch($s['queries_failed']===1&&$s['phase']==='extensions','Three actual persisted failures terminate the query without an endless loop');
checkResearch($failService->view(1)['job']['progress']<100,'Failed searches never become successful progress');
// Existing approved evidence is available to the existing asset production plan.
$plan=$service->enrichPlan(1,array('requests'=>array(array('source_id'=>'relation/18413487','site_source'=>array('role'=>'stadium')))));
checkResearch(!empty($plan['requests'][0]['researched_references']),'Existing production plan receives individual researched references');
checkResearch($plan['requests'][0]['research_profile']['confirmed_architecture']===false,'Research does not claim confirmed original architecture');
try{$service->sourceSave('official',true,2,'https://example.org/policy');throw new LogicException('Unconfigured provider activated');}catch(RuntimeException $e){checkResearch(str_contains($e->getMessage(),'Quellenadapter'),'Unconfigured official-website crawling remains disabled');}
$ref=$initial['references'][0]['metadata'];$ref['title']='File:Unrelated football player.jpg';$ref['description']='Portrait of a football player';$ref['person_image']=true;
$match=ClubGroundResearchEvidence::match($ref,$initial['job']['state']['sources']['stadium'],array());
checkResearch($match['state']==='irrelevant'&&$match['object']==='','Player portraits are not architecture references');
checkResearch(!ClubGroundResearchEvidence::allowedUrl('https://localhost/private',array('commons.wikimedia.org')),'Unexpected reference hosts rejected');
// Changed remote evidence must invalidate an old administrative approval.
$approved=array_values(array_filter($initial['references'],fn($r)=>$r['decision']==='approved'))[0];
$cachedRows=$db->connection->query("SELECT payload FROM club_ground_research_requests WHERE source_key='commons'")->fetch_all(MYSQLI_ASSOC);$page=null;
foreach($cachedRows as$c)foreach(json_decode($c['payload'],true)['query']['pages']??array()as$p)if(($p['imageinfo'][0]['descriptionurl']??'')===$approved['metadata']['source_url']){$page=$p;break 2;}
if(!$page)throw new RuntimeException('Actual approved photo missing from saved HTTP responses');
$page['imageinfo'][0]['sha1']='changed-fixture-sha1';
$src=$initial['job']['state']['sources'][$approved['site_key']];$refsMethod=new ReflectionMethod(ClubGroundResearchService::class,'references');
$db->connection->begin_transaction();
try{
 $refsMethod->invokeArgs($service,array(1,&$src,array('payload'=>array('query'=>array('pages'=>array($page))),'url'=>$approved['metadata']['request_url'],'cache'=>true)));
 $changed=array_values(array_filter($service->view(1)['references'],fn($r)=>$r['id']===$approved['id']))[0];
 checkResearch($changed['decision']==='pending'&&(int)$changed['rights_confirmed']===0&&$changed['assigned_object']==='','Changed photo evidence invalidates previous rights/assignment approval');
}finally{$db->connection->rollback();}
$page['imageinfo'][0]['extmetadata']['LicenseShortName']['value']='unknown terms';
$normalized=ClubGroundResearchEvidence::normalize(array('query'=>array('pages'=>array($page))));
checkResearch($normalized[0]['rights_status']==='unclear','Unknown licensing is explicitly marked unclear');
// Restore this test job to its prior state; production tables are never changed by these checks.
$q=$db->connection->prepare('UPDATE club_ground_research_jobs SET status=?,state_json=?,locked_until=?,next_at=?,last_error=? WHERE team_id=1');$q->bind_param('ssiis',$row['status'],$row['state_json'],$row['locked_until'],$row['next_at'],$row['last_error']);$q->execute();
$db->connection->query("UPDATE club_ground_research_sources SET next_at=0,last_error='' WHERE source_key='commons'");
echo "NOT LIVE: injected failure scenarios. Real HTTP evidence is documented separately.\n";
