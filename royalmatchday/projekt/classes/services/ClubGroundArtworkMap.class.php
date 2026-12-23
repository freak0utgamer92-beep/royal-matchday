<?php
/** Illustrated maps share the existing scene, asset, route, revision and publication paths. */
class ClubGroundArtworkMap {
 public static function active(array $s): bool {return !empty($s['artwork_map']['enabled']);}
 public static function normalize(array $m,array $s,array $assets): array {
  $w=$s['canvas']['width'];$h=$s['canvas']['height'];
  $num=function($v,$min,$max){if(!is_numeric($v)||!is_finite((float)$v)||$v<$min||$v>$max)throw new InvalidArgumentException('Ungültige Kartenkoordinate.');return (float)$v;};
  $text=function($v,$n=160){if(!is_string($v)||mb_strlen($v)>$n)throw new InvalidArgumentException('Ungültiger Kartentext.');return trim($v);};
  $flag=function($v){if(!is_bool($v))throw new InvalidArgumentException('Ungültiger Kartenschalter.');return $v;};
  $points=function($p)use($num,$w,$h){if(!is_array($p)||count($p)<3||count($p)>200)throw new InvalidArgumentException('Kartenfläche benötigt 3 bis 200 Punkte.');$out=[];foreach($p as $v)$out[]=['x'=>$num($v['x']??null,0,$w),'y'=>$num($v['y']??null,0,$h)];$area=0;foreach($out as $i=>$v){$n=$out[($i+1)%count($out)];$area+=$v['x']*$n['y']-$n['x']*$v['y'];}if(abs($area)<1)throw new InvalidArgumentException('Kartenfläche hat keine nutzbare Fläche.');return $out;};
  $id=(int)($m['asset_id']??0);if(!$id||!isset($assets[$id])||!in_array($assets[$id]['kind'],['image','sprite'],true)||($assets[$id]['mime']??'')!=='image/png')throw new InvalidArgumentException('Berechtigte PNG-Kartengrafik fehlt.');
  $a=['enabled'=>$flag($m['enabled']??true),'asset_id'=>$id,'x'=>$num($m['x']??0,0,$w),'y'=>$num($m['y']??0,0,$h),'width'=>$num($m['width']??$w,1,$w),'height'=>$num($m['height']??$h,1,$h),'reviewed'=>$flag($m['reviewed']??false),'rights_confirmed'=>$flag($m['rights_confirmed']??false),'kind'=>'illustrated_site','hotspots'=>[],'roads'=>[],'layers'=>[]];
  if($a['x']+$a['width']>$w+.01||$a['y']+$a['height']>$h+.01)throw new InvalidArgumentException('Hintergrund liegt außerhalb der Kartengrenzen.');
  if(abs($a['width']/$a['height']-$assets[$id]['width']/$assets[$id]['height'])>.002)throw new InvalidArgumentException('Bildproportionen dürfen nicht verzerrt werden.');
  $night=(int)($m['night_asset_id']??0);$a['night_asset_id']=$night;
  if($night){if(!isset($assets[$night])||!in_array($assets[$night]['kind'],['image','sprite'],true)||($assets[$night]['mime']??'')!=='image/png')throw new InvalidArgumentException('Berechtigte Nacht-PNG fehlt.');}
  foreach(['night_x','night_y','night_width','night_height','night_geometry','night_camera','night_canvas'] as $key)if(array_key_exists($key,$m))throw new InvalidArgumentException('Alternative Zustände dürfen keine eigene Kartengeometrie besitzen.');
  // A manual attestation is tied to immutable image contents and the shared master rectangle.
  // This is deliberately not a claim of automated visual image registration.
  $a['alignment_expected']=hash('sha256',json_encode([$id,$assets[$id]['sha256']??'', $night,$assets[$night]['sha256']??'', $w,$h,$a['x'],$a['y'],$a['width'],$a['height']],JSON_THROW_ON_ERROR));
  $proof=$m['night_alignment']??[];if(!is_array($proof))throw new InvalidArgumentException('Ungültige Deckungsprüfung.');
  $confirmed=$flag($proof['confirmed']??false);$signature=$proof['signature']??'';
  $a['night_dimensions_match']=!$night||((int)$assets[$night]['width']===(int)$assets[$id]['width']&&(int)$assets[$night]['height']===(int)$assets[$id]['height']);
  $a['night_alignment']=['confirmed'=>$night&&$a['night_dimensions_match']&&$confirmed&&is_string($signature)&&hash_equals($a['alignment_expected'],$signature),'signature'=>is_string($signature)?substr($signature,0,64):''];
  $a['night_rights_confirmed']=$flag($m['night_rights_confirmed']??($a['night_alignment']['confirmed']&&$a['rights_confirmed']));
  $a['transition_ms']=$num($m['transition_ms']??350,0,2000);$a['matchday_intensity']=$num($m['matchday_intensity']??1,0,1);$a['lights']=[];
  if(!is_array($m['lights']??[])||count($m['lights']??[])>200)throw new InvalidArgumentException('Maximal 200 Lichtpunkte.');$lightIds=[];
  foreach($m['lights']??[] as $light){$key=$text($light['id']??'',64);if(!preg_match('/^[a-zA-Z0-9_-]+$/D',$key)||isset($lightIds[$key]))throw new InvalidArgumentException('Ungültige Lichtkennung.');$lightIds[$key]=true;$color=$light['color']??'#ffe2a0';if(!preg_match('/^#[0-9a-fA-F]{6}$/D',$color))throw new InvalidArgumentException('Ungültige Lichtfarbe.');$type=$light['type']??'street';if(!in_array($type,['street','building'],true))throw new InvalidArgumentException('Ungültiger Lichttyp.');$a['lights'][]=['id'=>$key,'name'=>$text($light['name']??''),'x'=>$num($light['x']??null,0,$w),'y'=>$num($light['y']??null,0,$h),'radius'=>$num($light['radius']??20,2,100),'color'=>$color,'type'=>$type,'reviewed'=>$flag($light['reviewed']??false)];}
  foreach(['background','buildings','roads','animations','effects','lights'] as $k)$a['layers'][$k]=$flag($m['layers'][$k]??true);
  foreach(['hotspots','roads'] as $type){if(!is_array($m[$type]??[])||count($m[$type]??[])>200)throw new InvalidArgumentException('Zu viele Kartenflächen.');$seen=[];foreach($m[$type]??[] as $row){$key=$text($row['id']??'',64);if(!preg_match('/^[a-zA-Z0-9_-]+$/D',$key)||isset($seen[$key]))throw new InvalidArgumentException('Doppelte/ungültige Kartenflächenkennung.');$seen[$key]=true;$r=['id'=>$key,'name'=>$text($row['name']??''),'points'=>$points($row['points']??[]),'reviewed'=>$flag($row['reviewed']??false)];if($type==='hotspots'){$r['slot_key']=$text($row['slot_key']??'',40);if($r['slot_key']!==''&&!in_array($r['slot_key'],ClubGroundScene::SLOT_KEYS,true))throw new InvalidArgumentException('Unbekannte Gebäudefunktion.');$r['info']=$text($row['info']??'',1000);}else{$r['type']=$row['type']??'vehicle';if(!in_array($r['type'],['vehicle','foot'],true))throw new InvalidArgumentException('Unbekannter Wegtyp.');}$a[$type][]=$r;}}
  return $a;
 }
 public static function nightReady(array $m): bool {return !empty($m['night_asset_id'])&&($m['night_dimensions_match']??true)&&!empty($m['night_alignment']['confirmed'])&&!empty($m['alignment_expected'])&&hash_equals((string)$m['alignment_expected'],(string)($m['night_alignment']['signature']??''))&&($m['night_rights_confirmed']??!empty($m['rights_confirmed']));}
 public static function warnings(array $s): array {if(!self::active($s)||empty($s['artwork_map']['night_asset_id'])||self::nightReady($s['artwork_map']))return [];return ['Nur die geprüfte Tageskarte wird im Manager verwendet. Nachtvorlage bleibt gespeichert und gesperrt, bis Pixelmaße, Deckung und Nacht-Nutzungsrechte bestätigt sind.'];}
 public static function issues(array $s): array {
  $m=$s['artwork_map'];$e=[];if(!$m['reviewed']||!$m['rights_confirmed'])$e[]='Karte und Nutzungsrechte müssen vom Administrator bestätigt werden.';
  $complexity=array_sum(array_map(fn($p)=>count($p['points']),$m['roads']))*array_sum(array_map(fn($r)=>!empty($r['map_route'])&&$r['enabled']?count($r['points']):0,$s['routes']))*9;
  if($complexity>2000000)return ['Wege-/Routenprüfung zu komplex für einen Web-Aufruf. Flächen/Punktzahl vereinfachen.'];
  foreach($s['routes'] as $r)if(!empty($r['map_route'])&&$r['enabled']&&count(array_unique(array_map(fn($p)=>$p['x'].':'.$p['y'],$r['points'])))<2)$e[]='Animationsroute benötigt unterschiedliche Wegpunkte: '.$r['name'];
  if(!$m['layers']['background'])$e[]='Hintergrundebene ist ausgeblendet.';
  foreach(array_merge($m['hotspots'],$m['roads']) as $r)if(!$r['reviewed'])$e[]='Kartenfläche ungeprüft: '.$r['name'];
  foreach($m['lights']??[] as $light)if(!$light['reviewed'])$e[]='Lichtpunkt ungeprüft: '.$light['name'];
  $actorCount=0;foreach($s['routes'] as $r)if(!empty($r['map_route'])&&$r['enabled'])$actorCount+=max($r['count']??1,$r['matchday_count']??1);if($actorCount>400)$e[]='Maximal 400 Animationsobjekte je Standort. Routenanzahl reduzieren.';
  foreach($s['routes'] as $r)if(!empty($r['map_route'])&&$r['enabled']){if(!$r['reviewed'])$e[]='Route ungeprüft: '.$r['name'];if(($r['type']==='vehicle')!==in_array($r['agent'],['car','bus'],true))$e[]='Animationstyp passt nicht zur Route: '.$r['name'];$roads=array_column(array_filter($m['roads'],fn($v)=>$v['reviewed']&&$v['type']===($r['type']==='vehicle'?'vehicle':'foot')),'points');$radius=$r['asset_id']?20:($r['type']==='vehicle'?($r['agent']==='bus'?15:10):4);foreach($r['points'] as $i=>$p)if($i)foreach([-$radius,0,$radius] as $dx)foreach([-$radius,0,$radius] as $dy){$a=['x'=>$r['points'][$i-1]['x']+$dx,'y'=>$r['points'][$i-1]['y']+$dy];$b=['x'=>$p['x']+$dx,'y'=>$p['y']+$dy];if(!ClubGroundScene::onRoad($a,$b,$roads))$e[]='Route / Fahrzeugbreite außerhalb administrativ freigegebener Wege: '.$r['name'];}}
  // Existing slots remain governed by their existing review/release/max-level decisions.
  foreach($s['slots'] as $slot)if($slot['released']&&(!$slot['reviewed']||in_array($slot['decision'],['reserved','rejected'],true)))$e[]='Bauplatzfreigabe ungeprüft: '.$slot['name'];
  return array_values(array_unique($e));
 }
}
