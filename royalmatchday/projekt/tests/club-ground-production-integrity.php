<?php
/** Isolated production-boundary regression. Fixtures are transport test pixels, never game graphics. */
require __DIR__.'/club-ground30/bootstrap.php';
$out=getenv('GROUND_PRODUCTION_OUTPUT');if(!$out)throw new RuntimeException('GROUND_PRODUCTION_OUTPUT required');if(!is_dir($out))mkdir($out,0770,true);
ClubGroundEditorMigration202611090003::up($db);$db->connection->query("CREATE TABLE IF NOT EXISTS verein(id INT PRIMARY KEY,name VARCHAR(160),status CHAR(1))");
$checks=[];function prodCheck($ok,$name){global $checks;if(!$ok)throw new RuntimeException($name);$checks[]=$name;echo 'PASS '.$name.PHP_EOL;}
function prodReject(callable $f,$name){$rejected=false;try{$f();}catch(RuntimeException $e){$rejected=true;}prodCheck($rejected,$name);}
$editor=new ClubGroundEditorService($db);
$cases=[['allianz','FC Bayern München','Allianz Arena',48.2187901,11.6236227],['saebener','FC Bayern München','Säbener Straße',48.1019444,11.5727778],['campus','FC Bayern München','FC Bayern Campus',48.2131871,11.5921871],['old-trafford','Manchester United','Old Trafford',53.4631,-2.2913],['carrington','Manchester United','Carrington Training Complex',53.429,-2.418],['heimstetten','SV Heimstetten','Sportpark Heimstetten',48.160,11.758]];
$rows=[];$scenes=[];$evidence=getenv('GROUND_PRODUCTION_EVIDENCE')?:'';
foreach($cases as $i=>[$key,$club,$name,$lat,$lon]){
 $id=$i+1;$s=$db->connection->prepare("INSERT INTO verein VALUES(?,?,'1')");$s->bind_param('is',$id,$club);$s->execute();
 $rawFile=$evidence.'/'.$key.'-osm.json';$real=is_file($rawFile);$raw=$real?json_decode(file_get_contents($rawFile),true,512,JSON_THROW_ON_ERROR):null;
 $bounds=$raw['bounds']??[$lat-.003,$lon-.004,$lat+.003,$lon+.004];
 $data=$raw?:['elements'=>[['type'=>'way','id'=>10000+$id,'tags'=>['building'=>'yes','name'=>'SYNTHETIC SAFETY FIXTURE'], 'geometry'=>[['lat'=>$lat,'lon'=>$lon],['lat'=>$lat+.0001,'lon'=>$lon],['lat'=>$lat+.0001,'lon'=>$lon+.0002],['lat'=>$lat,'lon'=>$lon+.0002],['lat'=>$lat,'lon'=>$lon]]]]];
 $p=ClubGroundGeoGeometry::projection($bounds,0,'aerial');$base=ClubGroundScene::blank($name,'training');$scene=ClubGroundGeoGeometry::scene($base,$p,0);$scene['objects']=[];$failed=[];
 foreach($data['elements'] as $element){try{foreach(ClubGroundGeoGeometry::features(['elements'=>[$element]]) as $feature){$o=ClubGroundGeoGeometry::objects($feature,$p);if($o)$scene['objects'][]=$o;}}catch(Throwable $e){$failed[]=$e->getMessage();}}
 $scene=ClubGroundScene::validate($scene,[]);$snapshot=json_encode($scene);$q=ClubGroundSceneQuality::inspect($scene,[],[]);
 prodCheck(!$q['graphics_ready']&&!$q['visual_production_ready'],$key.': Geodaten ohne Sprites sind kein fertiges Gelände');
 prodCheck(count(ClubGroundSceneQuality::productionIssues($scene))>0,$key.': Veröffentlichung ohne Originalgrafiken gesperrt');
 prodCheck(json_encode($scene)===$snapshot,$key.': Qualitätsprüfung verändert keine Koordinaten');
 $plan=ClubGroundAssetMatcher::productionPlan($scene,[]);prodCheck($plan['total']===$q['building_count'],$key.': jedes Gebäude erhält einen individuellen Produktionsauftrag');
 $plan['test_fixture_origin']=$real?'Actual cached Geofabrik PBF':'SYNTHETIC BOUNDARY TEST ONLY; no real geographic acceptance';
 file_put_contents($out.'/'.$key.'-plan.json',json_encode($plan,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT));
 $site=$editor->create($id,$name,'training',1);$before=$db->connection->query('SELECT draft_json,edit_version,published_revision_id FROM club_ground_sites WHERE id='.(int)$site['id'])->fetch_assoc();
 $editor->stageGenerated($site['id'],$site['edit_version'],$scene,1,99);
 $after=$db->connection->query('SELECT draft_json,edit_version,published_revision_id FROM club_ground_sites WHERE id='.(int)$site['id'])->fetch_assoc();prodCheck($before===$after,$key.': Prüfrevision lässt Entwurf und Veröffentlichung unverändert');
 $scenes[$key]=$scene;$rows[]=['key'=>$key,'club'=>$club,'site'=>$name,'origin'=>$plan['test_fixture_origin'],'geometry'=>$q['geometry_count'],'buildings'=>$q['building_count'],'skipped_invalid_elements'=>count($failed),'quality'=>$q,'generated_images'=>[]];
}
$scene=$scenes['old-trafford'];$changed=$scene;$changed['objects'][0]['x']+=20;prodReject(fn()=>ClubGroundGeneratorService::preserveGeography($scene,$changed),'Verschobene Gebäude werden zurückgewiesen');
$db->connection->query('CREATE TABLE stadiumbuilding(id INT PRIMARY KEY)');$db->connection->query('CREATE TABLE buildings_of_team(team_id INT,building_id INT)');
$unpictured=$scene;$unpictured['geo']['placeholder_acknowledged']=true;foreach($unpictured['objects'] as &$o)$o['reviewed']=true;unset($o);
$saved=$editor->save(4,1,$unpictured,1,'LOCAL NEGATIVE PUBLICATION TEST');$before=$db->connection->query('SELECT draft_json,edit_version,published_revision_id FROM club_ground_sites WHERE id=4')->fetch_assoc();$message='';try{$editor->publish(4,$saved['edit_version'],1);}catch(RuntimeException $e){$message=$e->getMessage();}
prodCheck(str_contains($message,'Individuelle 2D-Grafik fehlt'),'Echter Editor-Veröffentlichungspfad sperrt vollständig abgehakte OSM-Szene ohne Gebäudegrafik');
$after=$db->connection->query('SELECT draft_json,edit_version,published_revision_id FROM club_ground_sites WHERE id=4')->fetch_assoc();prodCheck($before===$after,'Abgelehnter Veröffentlichungsversuch ändert keine Daten');
$source=['target'=>'club','name'=>'Single training site fixture','scene'=>$scene,'role'=>'club','resolved'=>true,'confidence'=>'admin_confirmed','latitude'=>53.4631,'longitude'=>-2.2913,'source_url'=>'https://www.openstreetmap.org/way/10004'];
$single=ClubGroundAutoComposition::make(ClubGroundScene::blank('Single site','training'),'club',['club'=>$source],1);
prodCheck($single['generator']['composition']==='geographic','Ein einzelner Trainingsstandort ist keine logische Collage');
$singleObject=array_values(array_filter($single['objects'],fn($o)=>isset($o['geo'])))[0];prodCheck($singleObject['x']===$scene['objects'][0]['x']&&$singleObject['y']===$scene['objects'][0]['y'],'Einzelstandort bleibt ohne Zonenversatz auf seinen importierten Koordinaten');
$other=$source;$other['name']='Separate academy fixture';$other['latitude']+=.1;$other['role']='youth';$multi=ClubGroundAutoComposition::make(ClubGroundScene::blank('Multi-site','training'),'club',['club'=>$source,'youth'=>$other],1);
prodCheck($multi['generator']['composition']==='logical'&&count(ClubGroundSceneQuality::productionIssues($multi))>0,'Mehrstandort-Collage darf nicht als geografisch korrekt veröffentlicht werden');
$n=$scene['objects'][0]['geo'];$fakeAsset=[9=>['id'=>9,'kind'=>'reference','name'=>'osm_'.$n['osm_type'].'_'.$n['osm_id']]];
$prepared=ClubGroundAutomaticScene::prepare($single,['club'=>$source],$fakeAsset,['effective'=>1]);prodCheck(!$prepared['references'],'Dateinamen erzeugen keine individuelle Referenzzuordnung mehr');
$changed=$scene;array_shift($changed['objects']);prodReject(fn()=>ClubGroundGeneratorService::preserveGeography($scene,$changed),'Gelöschte kartierte Objekte werden zurückgewiesen');
ClubGroundGeneratorService::preserveGeography($scene,$scene);prodCheck(true,'Unveränderte Geometrie darf weitergegeben werden');
$im=imagecreatetruecolor(40,30);imagealphablending($im,false);imagesavealpha($im,true);imagefill($im,0,0,imagecolorallocatealpha($im,0,0,0,127));ob_start();imagepng($im);$blank=ob_get_clean();prodReject(fn()=>ClubGroundGeneratorService::validateSprite($blank),'Leere transparente PNG-Datei ist kein Asset');
imagefilledrectangle($im,5,5,30,25,imagecolorallocatealpha($im,255,0,180,0));ob_start();imagepng($im);$fixture=ob_get_clean();ClubGroundGeneratorService::validateSprite($fixture);prodCheck(true,'Transparenzprüfung akzeptiert technische Testpixel; keine Architekturabnahme');
imagefill($im,0,0,imagecolorallocatealpha($im,0,255,0,0));ob_start();imagepng($im);$opaque=ob_get_clean();imagedestroy($im);prodReject(fn()=>ClubGroundGeneratorService::validateSprite($opaque),'Undurchsichtige Fotos werden als Gebäudesprite abgelehnt');
$refs=[['id'=>1,'png_base64'=>base64_encode($fixture)]];$receipt=['status'=>'performed','provider'=>'LOCAL CONTRACT FIXTURE, NO VISION','model'=>'fixture','analyzed_at'=>time(),'images'=>[['reference_id'=>1,'sha256'=>hash('sha256',$fixture),'location'=>'confirmed','motif'=>'building_exterior','primary_eligible'=>true]]];
prodReject(fn()=>ClubGroundVisualAnalysis::validate([], $refs),'Leere Analyse ist kein visueller Nachweis');
foreach(['tunnel','construction','person','gameplay','model'] as $motif){$bad=$receipt;$bad['images'][0]['motif']=$motif;prodReject(fn()=>ClubGroundVisualAnalysis::validate($bad,$refs),'Primäre Bildanalyse sperrt '.$motif);}
$bad=$receipt;$bad['images'][0]['sha256']=str_repeat('0',64);prodReject(fn()=>ClubGroundVisualAnalysis::validate($bad,$refs),'Bildanalyse mit fremdem Bildhash wird abgelehnt');
$bad=$receipt;$bad['images'][0]['location']='wrong';prodReject(fn()=>ClubGroundVisualAnalysis::validate($bad,$refs),'Falscher Standort bleibt gesperrt');
prodCheck(ClubGroundVisualAnalysis::pending()['status']==='not_performed','Kein Bildanalysedienst wird vorgetäuscht');
$receiptScene=$scenes['old-trafford'];$receiptScene['references']=[['asset_id'=>1,'category'=>'aerial']];$receiptScene['objects'][0]['asset_id']=2;$a=ClubGroundArchitecture::building();$a['tracked']=true;$a['reference_ids']=[1];$a['production']=['status'=>'generated_pending_review','analysis'=>$receipt,'generated_at'=>time(),'asset_sha256'=>hash('sha256',$fixture)];$receiptScene['objects'][0]['architecture']=$a;
$assetMap=[1=>['id'=>1,'kind'=>'reference','sha256'=>hash('sha256',$fixture)],2=>['id'=>2,'kind'=>'sprite','sha256'=>hash('sha256',$fixture)]];
$normalized=ClubGroundScene::validate($receiptScene,$assetMap);prodCheck($normalized['objects'][0]['architecture']['production']===$a['production'],'Produktionsnachweis überlebt die vorhandene Szenenspeicherung');
$q=ClubGroundSceneQuality::inspect($normalized,[],$assetMap);prodCheck($q['stages']['graphics_generated']['count']===1&&!$q['visual_production_ready'],'Dateigebundener technischer Produktionsnachweis ersetzt keine visuelle Freigabe');
$assetMap[2]['sha256']=str_repeat('0',64);prodCheck(ClubGroundSceneQuality::inspect($normalized,[],$assetMap)['stages']['graphics_generated']['count']===0,'Geänderte Bilddatei macht alten Produktionsnachweis ungültig');
prodCheck(!ClubGroundGeneratorService::status()['configured'],'Ohne lokale Anbieter-Konfiguration keine automatische Produktion');
file_put_contents($out.'/scenes.json',json_encode($scenes,JSON_UNESCAPED_UNICODE));
file_put_contents($out.'/report.json',json_encode(['local_only'=>true,'full_pipeline_accepted'=>false,'checks'=>$checks,'cases'=>$rows,'missing'=>['Active image analysis service','Approved property-specific building references','Configured image production service','Actual generated individual sprites','Visual scene approval'],'generated_image_files'=>[]],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
echo 'PASS '.count($checks).' production-boundary checks; NO full production acceptance'.PHP_EOL;
