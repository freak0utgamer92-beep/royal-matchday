<?php
/** Offline integrity check only. Never opens a database or restores data. */
function verifyClubGroundInventory(string $path): array {
 $stream=fopen($path,'rb');if(!$stream)throw new RuntimeException('Sicherungsdatei nicht lesbar.');
 $hash=hash_init('sha256');$records=0;$complete=false;$sites=[];$revisions=[];$assets=[];$warnings=[];
 try{
  while(($line=fgets($stream))!==false){
   if($complete)throw new RuntimeException('Daten nach dem Sicherungsabschluss.');
   $r=json_decode($line,true,512,JSON_THROW_ON_ERROR);$type=$r['type']??'';
   if($records===0&&($type!=='header'||($r['format']??'')!=='blueprint-ground-inventory'||($r['version']??0)!==1))throw new RuntimeException('Unbekanntes Sicherungsformat.');
   if($type==='complete'){
    if($r['records']!==$records||!hash_equals($r['stream_sha256'],hash_final($hash)))throw new RuntimeException('Stream-Prüfsumme oder Anzahl fehlerhaft.');
    $complete=true;continue;
   }
   hash_update($hash,$line);$records++;
   if($type==='error')throw new RuntimeException('Server hat Sicherungsfehler gemeldet.');
   if($type==='site'){
    $id=(int)$r['row']['id'];if(isset($sites[$id]))throw new RuntimeException('Doppelter Standort.');
    if(!hash_equals($r['draft_sha256'],hash('sha256',$r['row']['draft_json'])))throw new RuntimeException('Entwurf-Prüfsumme fehlerhaft.');
    $sites[$id]=$r['row'];
   }elseif($type==='revision'){
    $id=(int)$r['row']['id'];if(isset($revisions[$id]))throw new RuntimeException('Doppelte Revision.');
    if(!hash_equals($r['snapshot_sha256'],hash('sha256',$r['row']['snapshot_json'])))throw new RuntimeException('Snapshot-Prüfsumme fehlerhaft.');
    $revisions[$id]=(int)$r['row']['site_id'];
   }elseif($type==='asset'){
    $id=(int)$r['row']['id'];if(isset($assets[$id]))throw new RuntimeException('Doppelte Grafik.');
    $assets[$id]=['row'=>$r['row'],'bytes'=>0,'hash'=>hash_init('sha256'),'ended'=>false];
   }elseif($type==='asset_chunk'){
    $id=(int)$r['id'];if(!isset($assets[$id])||$assets[$id]['ended']||$r['offset']!==$assets[$id]['bytes'])throw new RuntimeException('Grafikstücke fehlen oder sind falsch sortiert.');
    $bytes=base64_decode($r['base64'],true);if($bytes===false)throw new RuntimeException('Ungültige Bildkodierung.');
    hash_update($assets[$id]['hash'],$bytes);$assets[$id]['bytes']+=strlen($bytes);
   }elseif($type==='asset_end'){
    $id=(int)$r['id'];if(!isset($assets[$id])||$assets[$id]['ended'])throw new RuntimeException('Unbekannter/doppelter Grafikabschluss.');
    $asset=&$assets[$id];$actual=hash_final($asset['hash']);
    if($asset['bytes']!==(int)$asset['row']['content_bytes']||!hash_equals($actual,$r['actual_sha256']))throw new RuntimeException('Grafik-Prüfsumme oder Länge fehlerhaft.');
    if(!hash_equals($actual,strtolower($asset['row']['sha256'])))$warnings[]='Grafik #'.$id.': bestehender Datenbank-Hash weicht vom gesicherten Inhalt ab.';
    $asset['ended']=true;unset($asset);
   }elseif(!in_array($type,['header','context'],true))throw new RuntimeException('Unbekannter Sicherungseintrag.');
  }
  if(!$complete)throw new RuntimeException('Kein vollständiger complete-Abschluss.');
  foreach($assets as $id=>$asset)if(!$asset['ended'])throw new RuntimeException('Grafik #'.$id.' unvollständig.');
  foreach($sites as $site){$revision=(int)$site['published_revision_id'];if($revision&&($revisions[$revision]??0)!==(int)$site['id'])$warnings[]='site_'.$site['id'].': gespeicherter Veröffentlichungszeiger ist ungültig; Sicherung nicht als freigabefähigen Stand behandeln.';}
  foreach($revisions as $site)if(!isset($sites[$site]))throw new RuntimeException('Revision ohne gesicherten Standort.');
  return ['integrity'=>'passed','sites'=>count($sites),'revisions'=>count($revisions),'assets'=>count($assets),'records'=>$records,'warnings'=>$warnings];
 }finally{fclose($stream);}
}
if(PHP_SAPI==='cli'&&realpath($_SERVER['SCRIPT_FILENAME']??'')===__FILE__){
 try{if($argc!==2)throw new RuntimeException('Aufruf: php verify-club-ground-inventory.php DATEI.ndjson');echo json_encode(verifyClubGroundInventory($argv[1]),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;}
 catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
}elseif(PHP_SAPI!=='cli'){http_response_code(403);exit;}
