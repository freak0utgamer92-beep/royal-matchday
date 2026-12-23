<?php
if(PHP_SAPI!=='cli'||!getenv('GROUND_ARTWORK_OUTPUT'))exit(2);
require __DIR__.'/club-ground30/bootstrap.php';
$out=getenv('GROUND_ARTWORK_OUTPUT');if(!is_dir($out))mkdir($out,0770,true);
ClubGroundEditorMigration202611090003::up($db);ClubGroundGeoMigration202611100001::up($db);ClubGroundAutoMigration202611100002::up($db);ClubGroundMigration202611100003::up($db);ClubGroundRegionalMigration202611100004::up($db);ClubGroundResearchMigration202611110002::up($db);ClubGroundResearchMigration202611110003::up($db);JobSchedulerService::installSchema($db);
$db->connection->query("CREATE TABLE verein(id INT PRIMARY KEY,name VARCHAR(160),bild VARCHAR(160),status CHAR(1),stadt VARCHAR(100),land VARCHAR(100),stadionname VARCHAR(100))");$db->connection->query("INSERT INTO verein VALUES(1,'FC Bayern München','','1','München','Deutschland','Allianz Arena')");
$db->connection->query('CREATE TABLE stadiumbuilding(id INT PRIMARY KEY,name VARCHAR(100))');$db->connection->query('CREATE TABLE buildings_of_team(team_id INT,building_id INT)');
$editor=new ClubGroundEditorService($db);$arena=$editor->create(1,'Allianz Arena – 2.5D','stadium',1);$editor->create(1,'Säbener Straße','training',1);$editor->create(1,'FC Bayern Campus','training',1);
$im=imagecreatetruecolor(160,90);imagefill($im,0,0,imagecolorallocate($im,20,60,90));imagepng($im,$out.'/replacement-test.png');imagedestroy($im);
// Preserved old OSM data are deliberately left unreviewed; artwork has its own pixel space.
$base=$arena['scene'];$base['meta']['latitude']=48.2187901;$base['meta']['longitude']=11.6236227;
$p=ClubGroundGeoGeometry::projection([48.216,11.620,48.222,11.627]);$g=ClubGroundGeoGeometry::scene($base,$p,0);$f=ClubGroundGeoGeometry::features(['elements'=>[['type'=>'way','id'=>99887,'tags'=>['building'=>'yes'],'geometry'=>[['lat'=>48.219,'lon'=>11.623],['lat'=>48.220,'lon'=>11.623],['lat'=>48.220,'lon'=>11.624],['lat'=>48.219,'lon'=>11.623]]]]]);$g['objects']=array_values(array_filter(array_map(fn($v)=>ClubGroundGeoGeometry::objects($v,$p),$f)));$g['canvas']=['width'=>1600,'height'=>1000];$g=ClubGroundScene::validate($g,[]);$arena=$editor->save($arena['id'],$arena['edit_version'],$g,1,'Existing OSM fixture');
file_put_contents($out.'/original-osm.json',json_encode($arena['scene']['objects']));
$_SESSION=['club_ground_csrf'=>'artwork-test-csrf'];$admin=['r_admin'=>1,'id'=>1];ob_start();include dirname(__DIR__).'/admin/pages/club-ground-editor.php';file_put_contents($out.'/editor.html',ob_get_clean());file_put_contents($out.'/fixture.json',json_encode(['site_id'=>$arena['id'],'other_sites'=>[2,3],'csrf'=>'artwork-test-csrf']));echo "PASS isolated three-site editor fixture\n";
