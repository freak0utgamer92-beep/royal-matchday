<?php
/** Isolated 142-row reproduction, not an export of the administrator's STRATO database.
 * Run using the existing club-ground30 bootstrap and GROUND30_TEST_DB / GROUND_RESEARCH_OUTPUT.
 */
require __DIR__.'/club-ground30/bootstrap.php';
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
function displayCheck($ok,$text){if(!$ok)throw new RuntimeException($text);echo 'PASS '.$text.PHP_EOL;}
$out=getenv('GROUND_RESEARCH_OUTPUT');if(!$out)throw new RuntimeException('GROUND_RESEARCH_OUTPUT required');if(!is_dir($out))mkdir($out,0770,true);
file_put_contents(JOBS_CONFIG_FILE,'<?xml version="1.0"?><jobs><job id="groundresearch" name="Display test" class="ClubGroundResearchJob" interval="1" stop="0"/></jobs>');
ClubGroundEditorMigration202611090003::up($db);ClubGroundResearchMigration202611110002::up($db);ClubGroundResearchMigration202611110003::up($db);
displayCheck((int)$db->connection->query('SELECT COUNT(*) n FROM club_ground_research_references')->fetch_assoc()['n']===0,'Use an empty isolated test schema');
$sites=array();foreach(array('stadium'=>array('Allianz Arena',48.2187901,11.6236227,90,88,58),'club'=>array('Säbener Straße',48.1019444,11.5727778,21,14,5),'youth'=>array('FC Bayern Campus',48.2131871,11.5921871,31,27,3))as$key=>$spec){
 [$name,$lat,$lon,$count,$historic,$good]=$spec;
 $sites[$key]=array('name'=>$name,'key'=>$key,'role'=>$key,'city'=>'München','country'=>'Deutschland','club_name'=>'FC Bayern München','latitude'=>$lat,'longitude'=>$lon,'phase'=>'done','resolved'=>true,'buildings'=>0,'queries'=>array(),'queries_done'=>0,'structured_done'=>true,'confidence'=>'admin_confirmed');
 $scene=json_encode(ClubGroundScene::blank($name,$key==='stadium'?'stadium':'training'));$q=$db->connection->prepare('INSERT INTO club_ground_sites(team_id,name,kind,draft_json,updated_at,created_at) VALUES(1,?,?,?,1,1)');$kind=$key==='stadium'?'stadium':'training';$q->bind_param('sss',$name,$kind,$scene);$q->execute();
 for($i=0;$i<$count;$i++){
  $old=$i<$historic;$usable=$old?$i<$good:($key!=='stadium'&&$i===$historic);
  $title=$usable?($name.($key==='club'?' road in München':' aerial overview München')):($name.' assistant referee portrait München');
  $description=$usable?($name.' in München: '.($key==='club'?'road and footpath':'aerial overview, training pitches, buildings, roads, parking and trees')):'Assistant referee portrait';
  // Keep one example each for all management filters without increasing the reported totals.
  if($i===$count-1){$title='Unidentified structure';$description='No location evidence';}
  if($i===$historic-1){$title=$name.' players tunnel München';$description='Spielertunnel';}
  if($key==='stadium'&&$i===$count-3){$title='Weserstadion Bremen aerial view';$description='Weserstadion in Bremen';}
  if($key==='club'&&$i===$count-3){$title='Säbener Straße Bayreuth street sign';$description='Straßenschild in Bayreuth';}
  $m=array('title'=>$title,'description'=>$description,'categories'=>'','site_name'=>$name,'source_url'=>'https://commons.wikimedia.org/wiki/File:Display-'.$key.'-'.$i.'.jpg','image_url'=>'https://example.org/display-'.$key.'-'.$i.'.png','thumbnail_url'=>'https://example.org/display-'.$key.'-'.$i.'.png','source_key'=>'fixture','captured_at'=>$old?'2006-01-01':'2025-01-01','width'=>4000,'height'=>2500,'latitude'=>null,'longitude'=>null,'license'=>'unverified','license_url'=>'','rights_status'=>'unclear','artist'=>'fixture','credit'=>'','usage_terms'=>'','restrictions'=>'','image_types'=>array(),'match'=>array('object'=>'','state'=>'site_candidate','reason'=>'Controlled display fixture'));
  if($i===$historic-1){$m['width']=0;$m['height']=0;}
  $json=json_encode($m,JSON_UNESCAPED_UNICODE);$hash=hash('sha256',$key.$i);$q=$db->connection->prepare("INSERT INTO club_ground_research_references(team_id,site_key,source_key,reference_key,metadata_json,updated_at) VALUES(1,?,'fixture',?,?,1)");$q->bind_param('sss',$key,$hash,$json);$q->execute();
 }
}
$state=json_encode(array('schema'=>2,'sources'=>$sites,'message'=>'Controlled display fixture','metrics'=>array(),'log'=>array()));$q=$db->connection->prepare("INSERT INTO club_ground_research_jobs(team_id,created_by,status,state_json,created_at,updated_at) VALUES(1,1,'review',?,1,1)");$q->bind_param('s',$state);$q->execute();
$service=new ClubGroundResearchService($db);$initial=$service->view(1);displayCheck(count($initial['references'])===142,'SQL query loads every one of the 142 stored rows');
$old=$initial['references'][0];$proof=array('state'=>'confirmed','reason'=>'Controlled test: site independently verified','source_url'=>'https://example.org/verified-site');$service->curate(1,(int)$old['id'],array('identity'=>$proof),1);$service->decide(1,(int)$old['id'],'','approved',true,1,'site');
$approved=$service->view(1);$approvedRow=array_values(array_filter($approved['references'],fn($r)=>(int)$r['id']===(int)$old['id']))[0];
displayCheck($approvedRow['effective_approved']&&$approvedRow['metadata']['architecture_eligible']&&!$approvedRow['metadata']['current_state_confirmed'],'Historical architecture can be approved without confirming present-day state');
foreach($approved['references']as$r){$m=$r['metadata'];if($m['identity']['state']==='wrong'||$m['person_image']){displayCheck(!$m['architecture_eligible']&&!$r['effective_approved'],'Wrong-location/person reference remains blocked #'.$r['id']);}}
// End-to-end approval guards, not merely a label in the browser.
foreach(array('Weserstadion','Bayreuth','assistant referee')as$needle){$r=array_values(array_filter($approved['references'],fn($r)=>str_contains($r['metadata']['title'],$needle)))[0];try{$service->curate(1,(int)$r['id'],array('identity'=>$proof),1);$service->decide(1,(int)$r['id'],'','approved',true,1,'site');throw new LogicException('Unsafe approval '.$needle);}catch(RuntimeException $e){displayCheck(true,'Approval service blocks '.$needle);}}
$snapshot=fn()=>array('references'=>$db->connection->query('SELECT * FROM club_ground_research_references ORDER BY id')->fetch_all(MYSQLI_ASSOC),'scenes'=>$db->connection->query('SELECT * FROM club_ground_sites ORDER BY id')->fetch_all(MYSQLI_ASSOC),'curation'=>$db->connection->query('SELECT * FROM club_ground_research_curation ORDER BY reference_id')->fetch_all(MYSQLI_ASSOC));
$before=$snapshot();$timings=array();for($i=0;$i<3;$i++){$v=$service->view(1);$timings[]=$v['view_metrics'];}displayCheck($before===$snapshot(),'Status reads preserve raw reference data, decisions, rights, curation and scenes');displayCheck($v['view_metrics']['derived_evaluations']===0&&$v['view_metrics']['derived_cache_hits']===142,'Warm status read reuses all 142 classifications');
$funnel=array();foreach(array(''=>'Alle Standorte','stadium'=>'Allianz Arena','club'=>'Säbener Straße','youth'=>'FC Bayern Campus')as$key=>$name){$rows=array_values(array_filter($v['references'],fn($r)=>!$key||$r['site_key']===$key));foreach(array('all','suitable','historical','unclear','downgraded','excluded','approved')as$status)$funnel[]=array('site'=>$key,'name'=>$name,'status'=>$status,'stored'=>142,'site_count'=>count($rows),'status_count'=>count(array_filter($rows,fn($r)=>$r['management_status'][$status])));}
file_put_contents($out.'/research-browser.json',json_encode($v,JSON_UNESCAPED_UNICODE));file_put_contents($out.'/display-report.json',json_encode(array('fixture'=>'Synthetic 142-row reproduction; not the STRATO database','php'=>PHP_VERSION,'mysql'=>$db->connection->server_info,'first_view'=>$initial['view_metrics'],'warm_views'=>$timings,'funnel'=>$funnel),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
$_SESSION=array('club_ground_csrf'=>'display-test');$admin=array('r_admin'=>1,'id'=>1);ob_start();include dirname(__DIR__).'/admin/pages/club-ground-editor.php';file_put_contents($out.'/editor.html',ob_get_clean());
