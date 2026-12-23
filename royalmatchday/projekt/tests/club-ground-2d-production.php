<?php
// Read-only integration checks over genuine saved regional imports and revisions.
require __DIR__.'/club-ground30/bootstrap.php';
$directory=$argv[1]??'';
if(!is_dir($directory))throw new RuntimeException('Vorhandener Ergebnispfad erforderlich.');
$editor=new ClubGroundEditorService($db);
$before=$db->connection->query('SELECT id,published_revision_id,edit_version FROM club_ground_sites ORDER BY id')->fetch_all(MYSQLI_ASSOC);
$assertions=0;
function assertProduction($ok,$text){global $assertions;if(!$ok)throw new RuntimeException($text);$assertions++;echo 'PASS '.$text.PHP_EOL;}
foreach([1=>'Bayern',5=>'Bolton'] as $team=>$name){
 $run=(new ClubGroundAutoService($db))->latest($team);
 if(!$run)throw new RuntimeException('Regressionsauftrag fehlt für '.$name);
 foreach($run['targets'] as $role=>$target){
  if(empty($target['revision_id']))continue;
  $revision=$editor->revisionView($target['site_id'],$target['revision_id']);
  $plan=ClubGroundAssetMatcher::productionPlan($revision['scene'],$editor->assetMap($team));
  assertProduction($plan['total']>0,$name.' '.$role.' erstellt individuelle 2D-Aufträge aus gespeicherten Geometrien');
  $all=$plan['requests'];
  while($plan['next_offset']!==null){
   $plan=ClubGroundAssetMatcher::productionPlan($revision['scene'],$editor->assetMap($team),$plan['next_offset']);
   $all=array_merge($all,$plan['requests']);
  }
  assertProduction(count($all)===$plan['total']&&count(array_unique(array_column($all,'job_key')))===count($all),$name.' '.$role.' Vollständige paginierte Auftragsliste ohne Duplikate');
  $geographic=array_filter($all,fn($task)=>!empty($task['geography']['geometry']));
  assertProduction(count($geographic)>0,$name.' '.$role.' erhält unveränderte reale WGS84-Gebäudepositionen');
  assertProduction(!array_filter($all,fn($task)=>$task['rendering']['mode']!=='2d_sprite'||!$task['rendering']['appearance_independent_of_level']),$name.' '.$role.' feste 2D-Assets unabhängig von Ausbaustufen');
  assertProduction(!array_filter($all,fn($task)=>!$task['requires_admin_approval']),$name.' '.$role.' individuelle Architekturfreigabe erforderlich');
  $plan['requests']=$all;$plan['next_offset']=null;$plan['offset']=0;
  file_put_contents($directory.'/asset-plan-'.strtolower($name).'-'.$role.'.json',json_encode($plan,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT));
 }
}
$published=$editor->published(1);
$rows=[];
foreach($published as $row)$rows['site_'.$row['id']]=$row;
$method=new ReflectionMethod(ClubGroundPublishedViewService::class,'panorama');
$illustration=$method->invoke(null,$rows,['slots'=>[]],[]);
assertProduction(count($illustration['areas']??[])===3&&count($illustration['sprites']??[])===3,'Bayern-Illustration erfordert alle drei bestätigten Standortidentitäten');
$altered=$rows;
foreach($altered as &$row)foreach($row['scene']['generator']['sources'] as &$source)$source['url']='https://www.openstreetmap.org/way/999999999';
unset($source,$row);
assertProduction($method->invoke(null,$altered,['slots'=>[]],[])===[],'Bayern-Grafiken werden keinem gleichnamigen anderen Standort zugeordnet');
assertProduction($method->invoke(null,array_slice($rows,0,1,true),['slots'=>[]],[])===[],'Fehlender veröffentlichter Standort verhindert eine scheinbar vollständige Gesamtgrafik');
$after=$db->connection->query('SELECT id,published_revision_id,edit_version FROM club_ground_sites ORDER BY id')->fetch_all(MYSQLI_ASSOC);
assertProduction($before===$after,'Grafikplanung verändert keine gespeicherten Entwürfe oder Freigaben');
echo 'PASS '.$assertions.' Produktionsprüfungen mit MySQL und realen gespeicherten OSM-Geometrien'.PHP_EOL;
