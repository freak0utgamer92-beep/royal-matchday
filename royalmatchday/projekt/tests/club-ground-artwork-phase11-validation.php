<?php
require __DIR__.'/club-ground30/bootstrap.php';
$editor=new ClubGroundEditorService($db);$site=$editor->site(1);$scene=$site['scene'];$assets=$editor->assetMap(1);$checks=[];
function phase11Check($ok,$name){global $checks;if(!$ok)throw new RuntimeException($name);$checks[]=$name;echo 'PASS '.$name.PHP_EOL;}
function phase11Reject($scene,$assets,$name){$bad=false;try{ClubGroundScene::validate($scene,$assets);}catch(InvalidArgumentException $e){$bad=true;}phase11Check($bad,$name);}
$night=$scene['artwork_map']['night_asset_id'];phase11Check($night>0,'Separates Nachtasset vorhanden');
$bad=$scene;$bad['artwork_map']['night_asset_id']=999999;phase11Reject($bad,$assets,'Fremdes/unbekanntes Nachtasset wird abgelehnt');
$badAssets=$assets;$badAssets[$night]['width']++;phase11Check(!ClubGroundArtworkMap::nightReady(ClubGroundScene::validate($scene,$badAssets)['artwork_map']),'Abweichende Nacht-Pixelgröße bleibt als private Referenz gesperrt');
$bad=$scene;$bad['routes'][0]['count']=1.5;phase11Reject($bad,$assets,'Nicht ganzzahlige Akteuranzahl wird abgelehnt');
$bad=$scene;$bad['routes'][0]['matchday_count']=61;phase11Reject($bad,$assets,'Mehr als 60 Objekte je Route werden abgelehnt');
$bad=$scene;$bad['routes'][0]['direction']='anywhere';phase11Reject($bad,$assets,'Unbekannte Fahrtrichtung wird abgelehnt');
$bad=$scene;$bad['artwork_map']['lights'][0]['reviewed']=false;phase11Check((bool)ClubGroundScene::publicationErrors($bad),'Ungeprüfte Lichtpunkte verhindern Veröffentlichung');
$bad=$scene;$bad['artwork_map']['lights'][0]['x']=-1;phase11Reject($bad,$assets,'Lichtpunkt außerhalb der Karte wird abgelehnt');
$bad=$scene;$bad['artwork_map']['enabled']=false;phase11Check(!in_array($night,ClubGroundScene::assetIds($bad,false),true)&&in_array($night,ClubGroundScene::assetIds($bad),true),'Inaktives Nachtasset bleibt privat und kopierbar');
phase11Check($editor->publicAssetAllowed(1,$night),'Veröffentlichtes Nachtasset im Manager freigegeben');
$before=$db->connection->query('SELECT draft_json,edit_version,published_revision_id FROM club_ground_sites WHERE id=1')->fetch_assoc();$copy=$editor->copySceneAssets($scene,2,1);$after=$db->connection->query('SELECT draft_json,edit_version,published_revision_id FROM club_ground_sites WHERE id=1')->fetch_assoc();
phase11Check($before===$after,'Nacht-/Animationskopie verändert ursprünglichen Entwurf und Veröffentlichung nicht');
phase11Check($copy['artwork_map']['night_asset_id']!==$night&&$editor->asset($copy['artwork_map']['night_asset_id'])['sha256']===$editor->asset($night)['sha256'],'Nachtgrafik bei anderem Verein korrekt kopiert, Pixel unverändert');
phase11Check(!$copy['artwork_map']['reviewed']&&!$copy['artwork_map']['rights_confirmed'],'Kopierter Standort verlangt eigene administrative Prüfung');
if($out=getenv('GROUND_ARTWORK_OUTPUT'))file_put_contents($out.'/phase11-validation.json',json_encode(['checks'=>$checks,'passed'=>count($checks)],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
