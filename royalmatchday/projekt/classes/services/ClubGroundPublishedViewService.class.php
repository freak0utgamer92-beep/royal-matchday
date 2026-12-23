<?php
/** Manager projection of active published snapshots only. Draft/revision data never enters this payload. */
class ClubGroundPublishedViewService {
 private static function geographicScene(array $scene): array {
  if(ClubGroundArtworkMap::active($scene))return $scene;
  if(empty($scene['geo'])&&!array_filter($scene['objects'],fn($o)=>!empty($o['geo'])||$o['id']==='photo_site_background'))return $scene;
  $isBackdrop=fn($o)=>$o['id']==='photo_site_background'||($o['kind']==='image'&&empty($o['geo'])&&$o['layer']==='background');
  if(!array_filter($scene['objects'],$isBackdrop))return $scene;
  $scene['objects']=array_values(array_filter($scene['objects'],fn($o)=>!$isBackdrop($o)));
  foreach($scene['layers'] as &$layer)if(in_array($layer['id'],array('terrain','environment','buildings'),true))$layer['visible']=true;
  unset($layer);
  return $scene;
 }
 private static function panorama(array $sites, array $campus, array $buildings): array {
  $root = dirname(__DIR__, 2);
  $file = $root.'/config/club-ground-artwork.json';
  if (!is_file($file)) return [];
  $catalog = json_decode(file_get_contents($file), true);
  if (!is_array($catalog)) return [];
  $slots = array_column($campus['slots'] ?? [], null, 'slot');
  foreach ($catalog['compositions'] ?? [] as $composition) {
   // Illustrative collages combine separate sites; they are not geographic production output.
   // Keep the files/configuration, but use the actual published site renderer instead.
   if (($composition['status'] ?? '') !== 'geographically_verified') continue;
   $asset = $composition['asset'] ?? '';
   if (!preg_match('~^img/club-grounds/[a-z0-9_-]+\.webp$~D', $asset) || !is_file($root.'/'.$asset)) continue;
   $sprites = $composition['sprites'] ?? [];
   $valid = count($sprites) === count($composition['areas'] ?? []);
   foreach ($sprites as $sprite) {
    if (!isset($composition['areas'][$sprite['role'] ?? '']) || !preg_match('~^img/club-grounds/[a-z0-9_-]+\.webp$~D', $sprite['asset'] ?? '')
        || !is_file($root.'/'.$sprite['asset'])) $valid=false;
   }
   if (!$valid) continue;
   $areas = [];
   foreach ($composition['areas'] ?? [] as $role => $anchor) {
    foreach ($sites as $key => $row) {
     $generator = $row['scene']['generator'] ?? [];
     if (empty($row['scene']['geo']) || !empty($generator['incomplete']) || !empty($generator['location_review_required'])
         || ($generator['target'] ?? '') !== $anchor['target']) continue;
     foreach ($generator['sources'] ?? [] as $source) {
      if (($source['role'] ?? '') !== $role || ($source['url'] ?? '') !== $anchor['source']
          || !in_array($source['quality'] ?? '', ['admin_confirmed', 'auto_verified_location'], true)) continue;
      $building = $slots[$anchor['slot']]['building'] ?? [];
      $areas[$role] = array_merge($anchor, ['site'=>$key, 'level'=>$anchor['slot']==='STADIUM' ? ($generator['facilities'][$role]['level'] ?? null) : ($building['campus_level'] ?? null)]);
     }
    }
   }
   if (!$areas || count($areas) !== count($composition['areas'])) continue;
   return [
    'asset'=>$asset, 'sprites'=>$sprites, 'routes'=>$composition['routes'] ?? [], 'areas'=>array_replace(array_fill_keys(array_keys($composition['areas']), null), $areas),
    'capacity'=>$slots['STADIUM']['building']['capacity'] ?? null,
    'buildings'=>count(array_filter($buildings, fn($building) => empty($building['under_construction']))),
    'status'=>$composition['status'], 'notice'=>$composition['notice'],
   ];
  }
  return [];
 }
 public static function apply(array $ground,array $campus,array $published,$requestedSite,$now,array $existing=array(),array $available=array()){$published=array_values(array_filter($published,function($r){return !empty($r['active']);}));if(!$published)return $ground;$generated=array();foreach($published as$row)if(isset($row['scene']['generator'])){$role=$row['scene']['generator']['target'];if(!isset($generated[$role])||(int)$row['published_revision_id']>(int)$generated[$role]['published_revision_id'])$generated[$role]=$row;}if($generated&&!array_filter($published,fn($row)=>ClubGroundArtworkMap::active($row['scene']))){foreach(array('stadium'=>'stadium','club'=>'training')as$role=>$kind)if(!isset($generated[$role]))foreach($published as$row)if($row['scene']['meta']['kind']===$kind){$generated[$role]=$row;break;}$published=array_values($generated);} $sites=$ground['sites'];$byKey=array();$types=array();foreach($published as$row){$scene=$row['scene'];$key='site_'.(int)$row['id'];$kind=$scene['meta']['kind'];$types[$kind]=true;$sites[$key]=array('label'=>ClubGroundArtworkMap::active($scene)?$scene['meta']['name']:(isset($scene['generator'])?($scene['generator']['target']==='club'?'Vereinsgelände':'Stadiongelände'):$scene['meta']['name']),'asset'=>'','illustration'=>'Freigegebener Standort');$byKey[$key]=$row;}foreach(array('stadium','training')as$kind)if(isset($types[$kind]))unset($sites[$kind]);$key=(string)$requestedSite;if(!isset($sites[$key])){$candidates=$byKey;if(in_array($requestedSite,['stadium','training','other'],true))$candidates=array_filter($candidates,fn($r)=>$r['scene']['meta']['kind']===$requestedSite);uasort($candidates,function($a,$b){$score=fn($r)=>(ClubGroundArtworkMap::active($r['scene'])?2:0)+($r['scene']['meta']['kind']==='stadium'?1:0);return ($score($b)<=>$score($a))?:((int)$b['published_revision_id']<=>(int)$a['published_revision_id']);});$key=array_key_first($candidates)??array_key_first($sites);} $ground['sites']=$sites;$ground['site']=$key;$ground['panorama']=self::panorama($byKey,$campus,$existing);if(!isset($byKey[$key]))return $ground;
  $scene=$byKey[$key]['scene'];$ground['profile']['city']=$scene['meta']['city']?:$ground['profile']['city'];$ground['profile']['timezone']=$scene['meta']['timezone'];$publicMeta=array_intersect_key($scene['meta'],array_flip(array('name','kind','city','timezone')));$publicScene=self::geographicScene($scene);if(ClubGroundArtworkMap::active($scene)&&!ClubGroundArtworkMap::nightReady($scene['artwork_map'])){$publicScene['artwork_map']['night_asset_id']=0;$publicScene['artwork_map']['night_status']=empty($scene['artwork_map']['night_asset_id'])?'missing':'pending';}if(isset($publicScene['geo']))unset($publicScene['geo']['import_id']);$publicScene['meta']=$publicMeta;unset($publicScene['references'],$publicScene['architecture_profile']);if(isset($publicScene['generator']))unset($publicScene['generator']['run_id'],$publicScene['generator']['issues']);foreach($publicScene['objects']as&$publicObject){$publicObject['original_architecture']=!empty($publicObject['asset_id'])&&($publicObject['architecture']['comparison']['asset_id']??0)===$publicObject['asset_id']&&ClubGroundArchitecture::status($publicObject,$scene)==='manual_verified';$publicObject['fixed_architecture']=in_array($publicObject['architecture']['origin']??'',array('existing','upgrade'),true);unset($publicObject['architecture']);foreach($publicObject['variants']as&$publicVariant)unset($publicVariant['architecture_notes'],$publicVariant['reference_ids']);unset($publicVariant);}unset($publicObject);if(isset($publicScene['camera']))$publicScene['camera']=array_intersect_key($publicScene['camera'],array_flip(array('enabled','center_x','center_y','zoom','aspect')));$ground['published_scene']=$publicScene;if(ClubGroundArtworkMap::active($scene))$ground['panorama']=array();$ground['published_revision_id']=(int)$byKey[$key]['published_revision_id'];
  $legacy=array();foreach($ground['slots']as$s)$legacy[$s['slot']]=$s;$pins=array();$buildings=array();foreach($scene['slots']as$s){$old=$legacy[$s['slot_key']]??array();$building=$old['building']??null;$ids=$s['building_ids']??array();if($ids){unset($old['preview']);$matches=array_values(array_filter($existing,function($b)use($ids){return in_array((int)$b['id'],$ids,true);}));usort($matches,function($a,$b){return ((int)!empty($b['under_construction'])<=>(int)!empty($a['under_construction']))?:((int)$b['campus_level']<=>(int)$a['campus_level']);});$building=$matches[0]??null;$previews=array_values(array_filter($available,function($b)use($ids){return in_array((int)$b['id'],$ids,true);}));if($previews)$old['preview']=$previews[0];}$pin=$old;unset($pin['building']);$pin['slot']=$s['slot_key']?:'custom_'.$s['id'];$pin['building_ids']=$ids;$pin['site']=$key;$pin['map_name']=$building['display_name']??$s['name'];$pin['label']=$s['name'];$pin['map_x']=($s['x']+$s['width']/2)/$scene['canvas']['width']*100;$pin['map_y']=($s['y']+$s['height']/2)/$scene['canvas']['height']*100;$pin['map_level']=$building['campus_level']??null;$pin['state']=$building?(!empty($building['under_construction'])?'construction':'built'):($s['released']?'empty':'locked');$pin['icon']=$old['icon']??'fa fa-building';if($building){$pin['building']=$building;$buildings[$s['id']]=array('level'=>(int)$building['campus_level'],'under_construction'=>!empty($building['under_construction']),'progress'=>(int)($building['construction_progress']??100));}if(!$building&&!empty($old['preview'])&&$s['released']&&$old['preview']['can_build'])$pin['state']='available';$pins[]=$pin;}
  $objects=array_column($scene['objects'],null,'id');
  $mapped=array_column($pins,null,'slot');
  foreach($scene['generator']['facilities']??array() as $facility){
   $keyForPin=$facility['slot_key'];
   if(isset($mapped[$keyForPin])||!isset($objects[$facility['object_id']]))continue;
   $object=$objects[$facility['object_id']];
   $pin=$legacy[$keyForPin]??array();
   $pin['slot']=$keyForPin;$pin['site']=$key;$pin['map_name']=$pin['label']=$object['name'];
   $pin['map_x']=max(0,min(100,($object['x']+(.5-$object['anchor_x'])*$object['width'])/$scene['canvas']['width']*100));
   $pin['map_y']=max(0,min(100,($object['y']+(.5-$object['anchor_y'])*$object['height'])/$scene['canvas']['height']*100));
   $pin['map_level']=$pin['building']['campus_level']??($keyForPin==='STADIUM'?$facility['level']:null);
   $pin['state']=empty($pin['building']['under_construction'])?'built':'construction';
   $pin['icon']=$pin['icon']??'fa fa-building';
   $pin['released']=false;
   unset($pin['preview']);
   $pins[]=$pin;
  }
  // Keep non-selected-site entries for facility lists; their coordinates remain server-owned.
  foreach($ground['slots']as$old){$duplicate=false;foreach($pins as$p)if(!empty($old['building']['id'])&&!empty($p['building']['id'])&&(int)$old['building']['id']===(int)$p['building']['id'])$duplicate=true;if(!$duplicate&&!in_array($old['slot'],array_column($pins,'slot'),true))$pins[]=$old;}$ground['slots']=$pins;$ground['scene_buildings']=$buildings;
  $zone=new DateTimeZone($scene['meta']['timezone']);$date=(new DateTimeImmutable('@'.(int)$now))->setTimezone($zone);$hour=(int)$date->format('G');$light=$hour>=7&&$hour<20?'day':'night';$lat=$scene['meta']['latitude'];$lon=$scene['meta']['longitude'];if($lat!==null&&$lon!==null){$sun=date_sun_info((int)$now,$lat,$lon);if(is_int($sun['sunrise'])&&is_int($sun['sunset']))$light=$now>=$sun['sunrise']&&$now<=$sun['sunset']?'day':'night';elseif($sun['sunrise']===true)$light='day';elseif($sun['sunrise']===false)$light='night';}
  $season='neutral';if($lat!==null){$month=(int)$date->format('n');$season=$month>=3&&$month<=5?'spring':($month>=6&&$month<=8?'summer':($month>=9&&$month<=11?'autumn':'winter'));if($lat<0)$season=array('spring'=>'autumn','summer'=>'winter','autumn'=>'spring','winter'=>'summer')[$season];}
  $ground['scene_runtime']=array('light'=>$light,'season'=>$season,'weather'=>'clear','matchday'=>false);return $ground;
 }
}
