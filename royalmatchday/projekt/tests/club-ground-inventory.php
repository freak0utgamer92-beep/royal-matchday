<?php
// Isolated MySQL regression; never run against an application database.
require __DIR__.'/club-ground30/bootstrap.php';
require dirname(__DIR__).'/tools/verify-club-ground-inventory.php';
mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
$out=getenv('GROUND_INVENTORY_OUTPUT');if(!$out||!is_dir($out))throw new RuntimeException('Isolated output directory required.');
$c=$db->connection;$checks=[];
function invCheck($ok,$name){global $checks;if(!$ok)throw new RuntimeException($name);$checks[]=$name;}
ClubGroundEditorMigration202611090003::up($db);
$c->query("CREATE TABLE verein(id INT PRIMARY KEY,name VARCHAR(160),bild VARCHAR(100),status CHAR(1))");
$c->query("INSERT INTO verein VALUES(1,'Test club','','1'),(2,'Other club','','1')");
$c->query('CREATE TABLE club_ground_auto_runs(id INT PRIMARY KEY,team_id INT,status VARCHAR(24),state_json MEDIUMTEXT)');
$c->query('CREATE TABLE club_ground_geo_directory(id INT PRIMARY KEY,team_id INT,site_id INT,name VARCHAR(160))');
$editor=new ClubGroundEditorService($db);$blank=ClubGroundScene::blank('Test stadium','stadium');
$scenes=[];
foreach([1,5,6,13,14] as $id){
 $scene=$blank;$scene['meta']['name']='Site '.$id;$scene['meta']['kind']=in_array($id,[1,5],true)?'stadium':'training';
 if($id===1)$scene['artwork_map']=['enabled'=>true,'asset_id'=>1,'night_asset_id'=>2,'hotspots'=>[['id'=>'arena','points'=>[['x'=>10,'y'=>20]]]],'reviewed'=>false,'rights_confirmed'=>false];
 if($id===13)$scene['generator']=['sources'=>[['role'=>'club'],['role'=>'youth']]];
 $scenes[$id]=$scene;$raw=json_encode($scene,JSON_THROW_ON_ERROR);
 $q=$c->prepare('INSERT INTO club_ground_sites(id,team_id,name,kind,active,draft_json,edit_version,updated_at,created_at) VALUES(?,1,?,?,1,?,1,1,1)');$name=$scene['meta']['name'];$kind=$scene['meta']['kind'];$q->bind_param('isss',$id,$name,$kind,$raw);$q->execute();
}
$pub=$scenes[5];$pub['references']=[['asset_id'=>3,'category'=>'roof']];
foreach([[98,5,$pub],[99,13,$scenes[13]]] as [$id,$site,$scene]){
 $raw=json_encode($scene,JSON_THROW_ON_ERROR);$q=$c->prepare("INSERT INTO club_ground_revisions(id,site_id,label,kind,snapshot_json,created_by,created_at) VALUES(?,?,'Published','publish',?,1,1)");$q->bind_param('iis',$id,$site,$raw);$q->execute();$c->query('UPDATE club_ground_sites SET published_revision_id='.$id.' WHERE id='.$site);
}
// More than the ordinary UI's 100-row page, plus an inactive historic asset reference.
for($id=100;$id<212;$id++){$raw=json_encode($scenes[1]);$q=$c->prepare("INSERT INTO club_ground_revisions(id,site_id,label,kind,snapshot_json,created_by,created_at) VALUES(?,1,'Older revision','save',?,1,1)");$q->bind_param('is',$id,$raw);$q->execute();}
foreach([1,2,3,4] as $id){$bytes=$id===2?random_bytes(460000):'original-bytes-'.$id;$owner=$id===3?0:1;$sha=hash('sha256',$bytes);$length=strlen($bytes);$q=$c->prepare("INSERT INTO club_ground_assets(id,team_id,name,kind,mime,width,height,bytes,sha256,content,created_by,created_at) VALUES(?,?,'Inventory test','image','image/png',1,1,?,?,?,1,1)");$q->bind_param('iiiss',$id,$owner,$length,$sha,$bytes);$q->execute();}
$c->query("INSERT INTO club_ground_auto_runs VALUES(7,1,'review','{\"targets\":{\"stadium\":{\"site_id\":1}}}')");
$fingerprint=function()use($c){$state=[];foreach(['club_ground_sites','club_ground_revisions','club_ground_assets','club_ground_auto_runs'] as $table)$state[$table]=$c->query('SELECT * FROM '.$table.' ORDER BY id')->fetch_all(MYSQLI_ASSOC);return hash('sha256',serialize($state));};
$before=$fingerprint();$audit=new ClubGroundInventory($db);$report=$audit->report(1);$byId=array_column($report['sites'],null,'site_id');
invCheck($byId[1]['publication_state']==='unpublished'&&$byId[14]['publication_state']==='unpublished','Unpublished sites are explicit; no invented snapshots');
invCheck($byId[5]['comparison']['changed_sections']===['references'],'Draft compared with exact referenced publication, including shared historic reference');
invCheck($byId[13]['comparison']['equal'],'Unchanged published scene is reported equal');
invCheck(count($byId[1]['revisions'])===112,'Inventory includes revisions beyond UI pagination');
invCheck((int)$editor->siteCatalog(1)['current'][0]['id']===5,'Published stadium wins over stale generator target');
$backup=$out.'/inventory.ndjson';$f=fopen($backup,'wb');$audit->export(1,fn($line)=>fwrite($f,$line));fclose($f);
$verified=verifyClubGroundInventory($backup);
invCheck($verified['sites']===5&&$verified['revisions']===114&&$verified['assets']===4,'Complete backup includes all snapshots, pending night, shared reference and owned unused asset');
invCheck($fingerprint()===$before,'Inventory, snapshot comparison and backup leave all rows and blobs unchanged');
$raw=file_get_contents($backup);file_put_contents($out.'/truncated.ndjson',substr($raw,0,strrpos(rtrim($raw),"\n")+1));
try{verifyClubGroundInventory($out.'/truncated.ndjson');throw new RuntimeException('Truncation accepted');}catch(RuntimeException $e){invCheck($e->getMessage()!=='Truncation accepted','Truncated backup rejected');}
$c->query('UPDATE club_ground_sites SET published_revision_id=9999 WHERE id=6');$broken=array_column($audit->report(1)['sites'],null,'site_id');
invCheck($broken[6]['publication_state']==='broken_revision_link','Broken publication pointer identified without repair');
$c->query('UPDATE club_ground_sites SET published_revision_id=NULL WHERE id=6');
try{$audit->export(1,function($line)use($c){$c->query("UPDATE club_ground_sites SET name='forbidden' WHERE id=1");});throw new RuntimeException('Write accepted');}
catch(mysqli_sql_exception $e){invCheck($fingerprint()===$before,'Backup transaction enforces READ ONLY and rolls back attempted writes');}
file_put_contents($out.'/report.json',json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
file_put_contents($out.'/checks.json',json_encode(['checks'=>$checks,'passed'=>count($checks),'php'=>PHP_VERSION,'mysql'=>$c->server_info,'strato_new_code_tested'=>false],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
file_put_contents($out.'/snapshot-response.json',json_encode(['id'=>98,'label'=>'Published','scene'=>$pub],JSON_THROW_ON_ERROR));
file_put_contents($out.'/draft-scene.json',json_encode($scenes[5],JSON_THROW_ON_ERROR));
echo 'PASS '.count($checks).' isolated inventory checks'.PHP_EOL;
