<?php
/** Ephemeral composition of verified revision selections. No persistence or source normalization. */
class ClubGroundWorldView {
 public static function bounds(array $scene): array {
  if(!empty($scene['artwork_map']['enabled']))return ['x'=>0,'y'=>0,'width'=>$scene['canvas']['width'],'height'=>$scene['canvas']['height']];
  $xs=[];$ys=[];
  foreach($scene['objects'] as $o){
   $a=deg2rad((float)($o['rotation']??0));$c=cos($a);$s=sin($a);
   foreach([[0,0],[1,0],[1,1],[0,1]] as [$u,$v]){$x=($u-($o['anchor_x']??0))*$o['width'];$y=($v-($o['anchor_y']??0))*$o['height'];$xs[]=$o['x']+$x*$c-$y*$s;$ys[]=$o['y']+$x*$s+$y*$c;}
  }
  if(!$xs)return ['x'=>0,'y'=>0,'width'=>$scene['canvas']['width'],'height'=>$scene['canvas']['height']];
  $x=max(0,min($xs)-12);$y=max(0,min($ys)-12);
  return ['x'=>$x,'y'=>$y,'width'=>max(1,min($scene['canvas']['width'],max($xs)+12)-$x),'height'=>max(1,min($scene['canvas']['height'],max($ys)+12)-$y)];
 }
 public static function compose(array $validation,array $snapshots): array {
  $regions=[];$bounds=[];
  foreach($validation['document']['regions'] as $r){
   $views=[];$meta=[];
   foreach($r['sources'] as $s){
    $raw=$snapshots[$s['revision_id']];$sel=$s['selection'];
    if($s['site_id']===$r['canonical_site_id'])$meta=$raw['meta']??[];
    if(!$sel['objects']&&!$sel['artwork_map']&&!$sel['slots'])continue;
    $scene=$raw;
    foreach(['objects','slots','routes','references'] as $type){$key=$type==='references'?'asset_id':'id';$scene[$type]=array_values(array_filter($raw[$type]??[],fn($item)=>in_array($item[$key],$sel[$type],true)));}
    // No movement in phase 2, including previously configured source routes.
    $scene['routes']=[];$scene['references']=[];$scene['camera']=ClubGroundScene::defaultCamera();
    $scene['layers']=array_map(fn($l)=>array_merge($l,['visible'=>true]),$scene['layers']);
    if($sel['artwork_map']){
     $scene['artwork_map']['hotspots']=array_values(array_filter($raw['artwork_map']['hotspots']??[],fn($h)=>in_array($h['id'],$sel['hotspots'],true)));
     if(!ClubGroundArtworkMap::nightReady($scene['artwork_map'])){$scene['artwork_map']['night_asset_id']=0;$scene['artwork_map']['night_alignment']=['confirmed'=>false,'signature'=>''];}
     $mode='artwork';
    }else{unset($scene['artwork_map']);$mode=$scene['objects']?'geography':'bindings';}
    $views[]=['source_id'=>$s['id'],'site_id'=>$s['site_id'],'revision_id'=>$s['revision_id'],'mode'=>$mode,'viewport'=>self::bounds($scene),'scene'=>$scene];
   }
   $displayOrder=static fn($view)=>['artwork'=>0,'geography'=>1,'bindings'=>2][$view['mode']];
   usort($views,fn($a,$b)=>$displayOrder($a)<=>$displayOrder($b));
   if(!$views||$displayOrder($views[0])===2)throw new InvalidArgumentException('Bereich '.$r['id'].' hat keine ausgewählte Darstellungsquelle.');
   $bounds[$r['id']]=$views[0]['viewport'];
   if($r['placement']['configured']){
    $b=$bounds[$r['id']];$p=$r['placement'];$a=deg2rad($p['rotation']??0);
    foreach([[0,0],[$b['width'],0],[$b['width'],$b['height']],[0,$b['height']]] as [$u,$v]){
     $x=$p['x']+$p['scale']*($u*cos($a)-$v*sin($a));$y=$p['y']+$p['scale']*($u*sin($a)+$v*cos($a));
     if($x<-.01||$y<-.01||$x>$validation['document']['canvas']['width']+.01||$y>$validation['document']['canvas']['height']+.01)throw new InvalidArgumentException('Bereich '.$r['name'].' liegt nach Skalierung/Drehung außerhalb der Weltgrenzen. Position oder Weltgrenzen korrigieren.');
    }
   }
   $regions[]=['id'=>$r['id'],'name'=>$r['name'],'canonical_site_id'=>$r['canonical_site_id'],'meta'=>$meta,'views'=>$views,'default_source_id'=>$views[0]['source_id']];
  }
  foreach($validation['document']['connections'] as $c)foreach(['from','to'] as $end){$e=$c[$end];$b=$bounds[$e['region_id']];if($e['x']<$b['x']||$e['x']>$b['x']+$b['width']||$e['y']<$b['y']||$e['y']>$b['y']+$b['height'])throw new InvalidArgumentException('Verbindungsanschluss außerhalb des lokalen Bereichs: '.$c['name']);}
  return ['document'=>$validation['document'],'validation'=>$validation,'regions'=>$regions,'private_preview'=>true,'phase'=>2,'publish_available'=>false];
 }
}
