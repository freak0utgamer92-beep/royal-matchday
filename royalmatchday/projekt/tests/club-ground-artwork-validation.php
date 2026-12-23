<?php
// Run only against the isolated schema created by club-ground-artwork.cjs.
require __DIR__.'/club-ground30/bootstrap.php';
$editor=new ClubGroundEditorService($db);$site=$editor->site(1);$scene=$site['scene'];$assets=$editor->assetMap(1);$checks=[];
function artworkCheck($ok,$name){global $checks;if(!$ok)throw new RuntimeException($name);$checks[]=$name;echo 'PASS '.$name.PHP_EOL;}
function artworkReject(callable $f,$name){$rejected=false;try{$f();}catch(InvalidArgumentException $e){$rejected=true;}artworkCheck($rejected,$name);}
artworkCheck(ClubGroundArtworkMap::active($scene),'Originale veröffentlichte Spielkarte geladen');
$bad=$scene;$bad['artwork_map']['width']*=.8;artworkReject(fn()=>ClubGroundScene::validate($bad,$assets),'Verzerrte Bildproportionen werden abgelehnt');
$bad=$scene;$bad['artwork_map']['asset_id']=999999;artworkReject(fn()=>ClubGroundScene::validate($bad,$assets),'Nicht berechtigtes Kartenasset wird abgelehnt');
$bad=$scene;$bad['artwork_map']['hotspots'][0]['points'][0]['x']=-1;artworkReject(fn()=>ClubGroundScene::validate($bad,$assets),'Hotspot außerhalb der Kartengrenzen wird abgelehnt');
$bad=$scene;$bad['artwork_map']['rights_confirmed']=false;artworkCheck((bool)ClubGroundScene::publicationErrors($bad),'Ohne Rechtebestätigung keine Veröffentlichung');
$bad=$scene;$bad['artwork_map']['reviewed']=false;artworkCheck((bool)ClubGroundScene::publicationErrors($bad),'Ungeprüfte Karte bleibt gesperrt');
$bad=$scene;$bad['artwork_map']['enabled']=false;$aid=$bad['artwork_map']['asset_id'];artworkCheck(!in_array($aid,ClubGroundScene::assetIds($bad,false),true)&&in_array($aid,ClubGroundScene::assetIds($bad),true),'Inaktiver Hintergrund bleibt kopierbar, wird aber nicht als öffentlich genutztes Asset freigegeben');
$db->connection->query("INSERT INTO verein VALUES(2,'Isolierter Kopiertest','','1','Test','DE','')");
$before=$db->connection->query('SELECT draft_json,edit_version,published_revision_id FROM club_ground_sites WHERE id=1')->fetch_assoc();$copy=$editor->duplicate(1,2,1);$after=$db->connection->query('SELECT draft_json,edit_version,published_revision_id FROM club_ground_sites WHERE id=1')->fetch_assoc();artworkCheck($before===$after,'Duplizieren verändert keine bestehende Freigabe oder Originaldaten');
artworkCheck($copy['scene']['artwork_map']['asset_id']!==$scene['artwork_map']['asset_id'],'Duplizierte Karte erhält korrekt zugeordnetes Asset');
artworkCheck(!$copy['scene']['artwork_map']['reviewed']&&!$copy['scene']['artwork_map']['rights_confirmed'],'Kopie benötigt eigene Prüfung und Freigabe');
artworkCheck($editor->asset($copy['scene']['artwork_map']['asset_id'])['sha256']===$editor->asset($scene['artwork_map']['asset_id'])['sha256'],'Originale Bildpixel bleiben beim Kopieren erhalten');
if($out=getenv('GROUND_ARTWORK_OUTPUT'))file_put_contents($out.'/validation.json',json_encode(['checks'=>$checks,'passed'=>true],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
