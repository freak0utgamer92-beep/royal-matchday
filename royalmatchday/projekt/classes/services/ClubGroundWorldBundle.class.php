<?php
/** Prepared materials for the existing world editor; never creates a world or source revision. */
final class ClubGroundWorldBundle {
 private const HEADER="<?php http_response_code(404); exit; __halt_compiler();\n";
 public static function manifest():array{$raw=@file_get_contents(__DIR__.'/profiles/bayern-master20/manifest.json');if(!is_string($raw))throw new RuntimeException('Bildpaket-Manifest fehlt. STRATO-Uploadliste prüfen.',503);return json_decode($raw,true,512,JSON_THROW_ON_ERROR);}
 public static function check(array $m,int $team,array $doc):void {
  if($team!==$m['team_id'])throw new InvalidArgumentException('Dieses Bildpaket gehört zu einem anderen Verein.');
  foreach($m['regions'] as $id=>$required){$matches=array_values(array_filter($doc['regions'],fn($r)=>$r['id']===$id));if(count($matches)!==1||$matches[0]['canonical_site_id']!==$required['canonical_site_id'])throw new InvalidArgumentException('Kanonische Bereichsbindung des Bildpakets stimmt nicht.');$revisions=array_column($matches[0]['sources'],'revision_id');foreach($required['revisions'] as $revision)if(!in_array($revision,$revisions,true))throw new InvalidArgumentException('Benötigte unveränderte Quellrevision fehlt.');}
 }
 public static function bytes(string $key,array $a):string {
  if(!in_array($key,['training','youth','overview','stadium_context'],true)||$a['file']!==$key.'.php')throw new InvalidArgumentException('Unbekanntes Paketbild.');
  $raw=@file_get_contents(__DIR__.'/profiles/bayern-master20/'.$a['file']);if(!is_string($raw)||!str_starts_with($raw,self::HEADER))throw new RuntimeException('Geschützte Bildpaketdatei '.$a['file'].' fehlt oder ist unvollständig. Binären Upload prüfen.',503);$bytes=substr($raw,strlen(self::HEADER));$info=@getimagesizefromstring($bytes);
  if(strlen($bytes)!==$a['bytes']||!hash_equals($a['sha256'],hash('sha256',$bytes))||!$info||$info['mime']!=='image/png'||$info[0]!==$a['width']||$info[1]!==$a['height']||strlen($bytes)>8388608||$info[0]*$info[1]>20000000)throw new RuntimeException('Bildpaket: Inhalt, PNG-Maße oder Hash stimmen nicht. Binären Upload prüfen.',503);return $bytes;
 }
 private static function image(array $asset,array $rect):array{return ['asset_id'=>(int)$asset['id'],'sha256'=>$asset['sha256'],'rect'=>$rect,'mask'=>['top'=>0,'right'=>0,'bottom'=>0,'left'=>0,'polygon'=>[]],'tone'=>['brightness'=>1,'contrast'=>1,'saturation'=>1],'rights'=>['confirmed'=>false,'signature'=>'','note'=>'Arbeitsmaterial; keine automatische Nutzungsrechtefreigabe.'],'alignment'=>['confirmed'=>false,'signature'=>'','note'=>'Manuelle visuelle Abnahme und Kalibrierung stehen aus.']];}
 public static function prepare(array $doc,array $view,array $assets):array {
  $doc['composition']??=['regions'=>[],'elements'=>[]];$before=$doc['composition'];$views=[];foreach($view['regions'] as $r)$views[$r['id']]=$r['views'][0];
  if(($views['stadium']['mode']??'')!=='artwork')throw new InvalidArgumentException('Bestehende ComfyUI-Arena-Bildquelle ist nicht gebunden.');
  // A local, explicitly confirmed composition proposal; saved revisions remain untouched.
  foreach($before['elements'] as $e)if(!str_starts_with($e['id'],'bayern20_wood_')&&$e['id']!=='bayern20_road_join'&&$e['id']!=='bayern30_wood_footer')throw new InvalidArgumentException('Eigene Übergangselemente vorhanden. Bestehende Komposition manuell bearbeiten; kein automatischer Ersatz.');
  $planned=['youth'=>['x'=>0,'y'=>0,'width'=>1800,'z'=>10],'stadium'=>['x'=>1730,'y'=>0,'width'=>1870,'z'=>30],'training'=>['x'=>0,'y'=>880,'width'=>3600,'z'=>5]];$width=3600;$height=0;
  foreach($doc['regions'] as &$r){if(!isset($planned[$r['id']]))throw new InvalidArgumentException('Zusätzlichen Weltbereich zuerst manuell zuordnen.');$p=$planned[$r['id']];$v=$views[$r['id']];$b=$v['viewport'];
   if($r['id']==='stadium'){$map=$v['scene']['artwork_map'];$a=['id'=>$map['asset_id'],'sha256'=>$assets['arena']['sha256']];$rect=array_intersect_key($map,array_flip(['x','y','width','height']));}
   else{$a=$assets[$r['id']];$s=min($b['width']/$a['width'],$b['height']/$a['height']);$rect=['x'=>(float)$b['x'],'y'=>(float)$b['y'],'width'=>$a['width']*$s,'height'=>$a['height']*$s];}
   $assigned=null;foreach($before['regions'] as $candidate)if($candidate['region_id']===$r['id'])$assigned=$candidate;
   if($assigned&&($assigned['asset_id']!==(int)$a['id']||$assigned['sha256']!==$a['sha256']))throw new InvalidArgumentException('Abweichende vorhandene Bildzuordnung in '.$r['name'].'. Keine automatische Ersetzung; Bilder sind nur importiert.');
   $image=$assigned??self::image($a,$rect);$image['region_id']=$r['id'];
   // Only rendering parameters change; original PNGs, rectangles and source coordinates do not.
   $image['mask']=['top'=>0,'right'=>0,'bottom'=>0,'left'=>0,'polygon'=>[]];
   if($r['id']==='stadium'){$image['mask']['left']=.038;$image['mask']['bottom']=.012;$image['tone']=['brightness'=>1,'contrast'=>1,'saturation'=>1];}
   elseif($r['id']==='youth'){$image['mask']['bottom']=.055;$image['tone']=['brightness'=>1.015,'contrast'=>.96,'saturation'=>.80];}
   else{$image['mask']['bottom']=.02;$image['tone']=['brightness'=>1.025,'contrast'=>.94,'saturation'=>.84];}
   $image['alignment']['confirmed']=false;$image['alignment']['signature']='';$image['alignment']['note']='3.0: Überlappung und Farbangleichung als Arbeitsstand; Straßenanschlüsse und Perspektive nicht abschließend geprüft.';
   $doc['composition']['regions']=array_values(array_filter($doc['composition']['regions'],fn($x)=>$x['region_id']!==$r['id']));$doc['composition']['regions'][]=$image;
   $r['placement']=array_replace($r['placement'],['configured'=>true,'x'=>$p['x'],'y'=>$p['y'],'scale'=>$p['width']/$image['rect']['width'],'rotation'=>0,'z'=>$p['z'],'visible'=>true]);$r['placement']['layers']['background']=true;$r['placement']['layers']['geography']=false;
   $width=max($width,$p['x']+$b['width']*$r['placement']['scale']);$height=max($height,$p['y']+$b['height']*$r['placement']['scale']);
  }unset($r);foreach($doc['connections'] as $connection)foreach($connection['points'] as $point)if($point['x']>$width||$point['y']>$height)throw new InvalidArgumentException('Vorhandene Verbindung liegt außerhalb des kompakten Bildrahmens. Komposition manuell anpassen; Verbindungsdaten bleiben erhalten.');$doc['canvas']=['width'=>(float)ceil($width),'height'=>(float)ceil($height)];$doc['camera']=['center_x'=>.5,'center_y'=>.5,'zoom'=>1];
  foreach(['overview','stadium_context'] as $key){$doc['composition']['references']??=[];$old=array_values(array_filter($doc['composition']['references'],fn($r)=>$r['id']==='bayern20_'.$key));if($old&&$old[0]['sha256']!==$assets[$key]['sha256'])throw new InvalidArgumentException('Vorhandene Vergleichsvorlage weicht ab.');if(!$old)$doc['composition']['references'][]=['id'=>'bayern20_'.$key,'name'=>$key==='overview'?'Gesamtwelt · reine Kompositionsreferenz':'Arena-Luftbild · ergänzende Kontextreferenz','asset_id'=>(int)$assets[$key]['id'],'sha256'=>$assets[$key]['sha256']];}
  // Keep the previous automatic pieces in the document, but stop rendering the
  // repeated wood tiles and disconnected road strip. No asset or saved revision is deleted.
  foreach($doc['composition']['elements'] as &$e)if(str_starts_with($e['id'],'bayern20_wood_')||$e['id']==='bayern20_road_join'){$e['visible']=false;$e['alignment']['confirmed']=false;$e['alignment']['signature']='';}unset($e);
  // One continuous, source-backed tree margin, not a tiled or generated landscape.
  // It covers only the legacy viewport padding below the lower photo.
  if(!array_filter($doc['composition']['elements'],fn($e)=>$e['id']==='bayern30_wood_footer')){$h=$width*60/550;$footer=self::image($assets['youth'],['x'=>0.,'y'=>$doc['canvas']['height']-$h,'width'=>$width,'height'=>$h])+['id'=>'bayern30_wood_footer','name'=>'Unterer Waldrand · einzelner Campus-Ausschnitt, Anschluss ungeprüft','role'=>'landscape','rotation'=>0.,'z'=>-20.,'visible'=>true,'opacity'=>1.];$footer['crop']=['x'=>730.,'y'=>0.,'width'=>550.,'height'=>60.];$footer['mask']['top']=.15;$footer['tone']=['brightness'=>1.015,'contrast'=>.96,'saturation'=>.80];$doc['composition']['elements'][]=$footer;}
  return $doc;
 }
 public static function masterManifest():array{$raw=@file_get_contents(__DIR__.'/profiles/bayern-master50/manifest.json');if(!is_string($raw))throw new RuntimeException('Masterbild-Manifest fehlt. Uploadliste prüfen.',503);return json_decode($raw,true,512,JSON_THROW_ON_ERROR);}
 public static function masterBytes(array $a):string{$raw=@file_get_contents(__DIR__.'/profiles/bayern-master50/master.php');if(!is_string($raw)||!str_starts_with($raw,self::HEADER))throw new RuntimeException('Masterbild-Binärdatei fehlt oder ist unvollständig.',503);$bytes=substr($raw,strlen(self::HEADER));$info=@getimagesizefromstring($bytes);if(strlen($bytes)!==$a['bytes']||!hash_equals($a['sha256'],hash('sha256',$bytes))||!$info||$info[0]!==$a['width']||$info[1]!==$a['height']||$info['mime']!=='image/png'||strlen($bytes)>8388608||$info[0]*$info[1]>20000000)throw new RuntimeException('Masterbild-Originalbytes oder Maße stimmen nicht. Binären Upload prüfen.',503);return $bytes;}
 public static function prepareMaster(array $doc,array $view,array $asset):array{
  $scale=min($doc['canvas']['width']/$asset['width'],$doc['canvas']['height']/$asset['height']);$rect=['x'=>0.,'y'=>0.,'width'=>$asset['width']*$scale,'height'=>$asset['height']*$scale];$proof=['confirmed'=>false,'signature'=>'','note'=>''];$m=['name'=>$asset['name'],'asset_id'=>(int)$asset['id'],'sha256'=>$asset['sha256'],'rect'=>$rect,'rights'=>['confirmed'=>false,'signature'=>'','note'=>''],'regions'=>[],'markers'=>[]];
  $known=$asset['sha256']===self::masterManifest()['sha256'];$frames=['stadium'=>[1040,235,990,455],'youth'=>[15,260,780,350],'training'=>[390,715,1185,350]];
  $polygon=static fn(array $pixels,array $f)=>array_map(fn($p)=>['x'=>($p[0]-$f[0])/$f[2],'y'=>($p[1]-$f[1])/$f[3]],$pixels);
  foreach($doc['regions'] as $r){$rid=$r['id'];$f=$known&&isset($frames[$rid])?$frames[$rid]:[0,0,min(200,$asset['width']),min(150,$asset['height'])];$m['regions'][]=['region_id'=>$rid,'frame'=>array_combine(['x','y','width','height'],array_map('floatval',$f)),'boundary'=>[['x'=>0.,'y'=>0.],['x'=>1.,'y'=>0.],['x'=>1.,'y'=>1.],['x'=>0.,'y'=>1.]],'review'=>$proof];
   $binding=array_values(array_filter($doc['facility_bindings'],fn($b)=>$b['region_id']===$rid))[0]??null;$target=$binding['primary']??null;if($rid==='stadium'&&$binding)foreach($binding['aliases'] as $alias)if($alias['type']==='hotspot')$target=$alias;
   $shape=$known?match($rid){'stadium'=>[[1315,285],[1510,250],[1770,265],[1880,325],[1865,405],[1710,449],[1450,437],[1320,382]],'youth'=>[[300,385],[465,365],[625,421],[600,480],[390,476],[300,427]],'training'=>[[480,914],[970,865],[1110,910],[1110,975],[595,1035],[480,986]],default=>[]}:[];
   if($target)$m['markers'][]=['id'=>'master_primary_'.$rid,'name'=>$r['name'],'region_id'=>$rid,'source_id'=>$target['source_id'],'type'=>$target['type'],'target_id'=>$target['id'],'points'=>$shape?$polygon($shape,$f):[],'review'=>$proof];
   $regionView=array_values(array_filter($view['regions'],fn($v)=>$v['id']===$rid))[0];foreach($regionView['views'] as $v)foreach($v['scene']['slots'] as $slot){$points=[];if($known&&$rid==='stadium'&&$slot['id']==='slot_stadium')$points=$polygon($shape,$f);if($known&&$rid==='stadium'&&$slot['id']==='slot_parking')$points=$polygon([[1575,495],[1890,490],[1945,555],[1635,581]],$f);$m['markers'][]=['id'=>'master_slot_'.substr(hash('sha256',$rid.'/'.$v['source_id'].'/'.$slot['id']),0,20),'name'=>$slot['name'],'region_id'=>$rid,'source_id'=>$v['source_id'],'type'=>'slot','target_id'=>$slot['id'],'points'=>$points,'review'=>$proof];}
  }
  $doc['composition']??=['regions'=>[],'elements'=>[]];$doc['composition']['master']=$m;$doc['camera']=['center_x'=>($rect['x']+$rect['width']/2)/$doc['canvas']['width'],'center_y'=>($rect['y']+$rect['height']/2)/$doc['canvas']['height'],'zoom'=>1.];return $doc;
 }

}
