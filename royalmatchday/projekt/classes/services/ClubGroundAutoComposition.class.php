<?php
/** Combines existing drafts and imported sources without changing their original WGS84 evidence. */
class ClubGroundAutoComposition {
 /** Exclude editor experiments while retaining reviewed objects and released slots. */
 public static function automaticBase(array $draft, array $published = array()): array {
  $photo=in_array('photo_site_background',array_column($draft['objects'],'id'),true);
  $objectsBefore=array_column($draft['objects'],'id');
  $protectedSlots=array_column(array_filter($draft['slots'],fn($slot)=>!empty($slot['released'])),null,'id');
  $draft['objects']=array_values(array_filter($draft['objects'],static function($object)use($protectedSlots){
   if($object['id']==='photo_site_background')return false;
   return !empty($object['reviewed'])||!empty($object['geo'])||isset($protectedSlots[$object['slot_id']??'']);
  }));
  $anchor=$draft['camera']['anchor']??'';
  if(str_starts_with($anchor,'object:')&&in_array(substr($anchor,7),$objectsBefore,true)&&
     !in_array(substr($anchor,7),array_column($draft['objects'],'id'),true))$draft['camera']['anchor']='';
  if($photo){
   $layers=in_array('photo_site_background',array_column($published['objects']??array(),'id'),true)
    ?array():array_column($published['layers']??array(),'visible','id');
   foreach($draft['layers'] as &$layer){
    if(in_array($layer['id'],array('terrain','environment','buildings'),true))$layer['visible']=$layers[$layer['id']]??true;
   }
   unset($layer);
  }
  return $draft;
 }
 public static function make(array $base,$role,array $sources,$run,$automatic=false,array $published=array()){$s=$automatic?self::automaticBase($base,$published):$base;$s['canvas']['height']=max(1000,$s['canvas']['height']);$w=$s['canvas']['width'];$h=$s['canvas']['height'];$known=array();foreach($s['objects']as$o)if(isset($o['geo']))$known[self::key($o)]=true;$missing=array('Originalgetreue Gebäude-Assets und Referenzbilder fehlen teilweise.','Animationen/Beleuchtungsmasken benötigen eigene Assets.');$sourceMeta=array();$incomplete=false;$locationReview=false;$i=0;$logical=$role==='club';$sourceCount=count(array_filter($sources,fn($v)=>$v['target']===$role&&!empty($v['scene'])));$logical=$logical&&$sourceCount>1;foreach($sources as$key=>$src){if($src['target']!==$role)continue;if($automatic&&($src['role']??$key)==='office'&&(!empty($src['needs_review'])||!empty($src['partial'])||!empty($src['skipped'])||empty($src['scene']))){$missing[]='Optionale Standortquelle offen: '.$src['name'];continue;}if(!empty($src['needs_review'])||(!empty($src['resolved'])&&!in_array($src['confidence']??'',$automatic?array('admin_confirmed','auto_verified_location'):array('admin_confirmed'),true)))$locationReview=true;if(!empty($src['partial'])||!empty($src['skipped'])||empty($src['scene']))$incomplete=true;$sourceMeta[]=array('name'=>$src['name'],'role'=>$key,'latitude'=>$src['latitude']??null,'longitude'=>$src['longitude']??null,'url'=>$src['source_url']??$src['canonical_url']??'','reference_url'=>$src['canonical_url']??'','quality'=>$src['confidence']??'unbekannt','functions'=>$src['functions']??array());if(empty($src['scene'])){$incomplete=true;$missing[]='Quelle unvollständig: '.$src['name'];continue;}$import=$src['scene'];foreach($import['layers']as$l)if(!in_array($l['id'],array_column($s['layers'],'id'),true))$s['layers'][]=$l;if(!isset($s['geo']))$s['geo']=$import['geo'];$zone=!$logical?array(0,0,1,1):($role==='club'&&$key==='youth'?array(.72,.05,.26,.65):($role==='club'?array(.02,.05,.68,.78):array(0,0,1,1)));if($logical&&($sourceCount>2||($automatic&&$sourceCount>1))){$columns=2;$rows=(int)ceil($sourceCount/$columns);$zone=array(.02+($i%$columns)*.49,.04+(int)floor($i/$columns)*(.9/$rows),.46,.85/$rows);}foreach($import['objects']as$o){if($o['id']==='geo_ground'||(isset($o['geo'])&&isset($known[self::key($o)])))continue;$o['id']='auto_'.$key.'_'.$o['id'];if(in_array($o['id'],array_column($s['objects'],'id'),true))continue;$sx=$w*$zone[2]/$import['canvas']['width'];$sy=$h*$zone[3]/$import['canvas']['height'];$sx=$sy=min($sx,$sy);$dx=$w*$zone[0];$dy=$h*$zone[1];if($automatic){$dx+=($w*$zone[2]-$import['canvas']['width']*$sx)/2;$dy+=($h*$zone[3]-$import['canvas']['height']*$sy)/2;}$o['x']=$dx+$o['x']*$sx;$o['y']=$dy+$o['y']*$sy;$o['width']=max(1,$o['width']*$sx);$o['height']=max(1,$o['height']*$sy);foreach(array('shapes','screen_holes')as$k)if(isset($o['geo'][$k]))foreach($o['geo'][$k]as&$ring)foreach($ring as&$p){$p['x']=$dx+$p['x']*$sx;$p['y']=$dy+$p['y']*$sy;}unset($ring,$p);$o['reviewed']=$automatic&&!empty($o['geo'])&&empty($o['asset_id']);$s['objects'][]=$o;if(isset($o['geo']))$known[self::key($o)]=true;}$i++;}
 // No fabricated buildings: proposals require confirmed geometry and an actual free-space analysis.
 foreach(array('animations'=>'Animationen (Assets ausstehend)','build_slots'=>'Bauplatzvorschläge (nicht freigegeben)')as$id=>$name)if(!in_array($id,array_column($s['layers'],'id'),true))$s['layers'][]=array('id'=>$id,'name'=>$name,'z'=>70+count($s['layers']),'visible'=>true,'locked'=>false);
 if(isset($s['geo']))$s['geo']['placeholder_acknowledged']=false;$s['generator']=array('version'=>2,'engine_version'=>'3.0','location_review_required'=>$locationReview,'incomplete'=>$incomplete,'run_id'=>(int)$run,'target'=>$role,'composition'=>$logical?'logical':'geographic','note'=>$logical?'Spielerisch zusammengeführtes Vereinsgelände. Die Bereiche stammen aus getrennten realen Quellen und bilden kein geografisch exaktes Luftbild.':($sourceCount>0?'Geografischer Standortentwurf aus OSM; neutrale Grundrisse sind keine originalgetreuen Gebäude-Assets.':'Unvollständiger Standortentwurf: geografische Quelldaten fehlen. Der neutrale Untergrund stellt keine reale Umgebung dar.'),'sources'=>$sourceMeta,'missing_assets'=>array_values(array_unique($missing)));if($incomplete)$s['generator']['note']='UNVOLLSTÄNDIG: Geodaten fehlen teilweise; nur belegte Elemente und neutrale Platzhalter. '.$s['generator']['note'];return ClubGroundSmartPlacement::apply($s,$role);}
 private static function key($o){return $o['geo']['osm_type'].':'.$o['geo']['osm_id'].':'.hash('sha256',json_encode($o['geo']['geometry']));}
 public static function normalize($g){if(!is_array($g)||($g['version']??0)!==2||!in_array($g['target']??'',array('stadium','club'),true)||!in_array($g['composition']??'',array('logical','geographic'),true))throw new InvalidArgumentException('Ungültige Generatorzuordnung.');$out=array('version'=>2,'engine_version'=>'3.0','location_review_required'=>!empty($g['location_review_required']),'placement_suggestions'=>ClubGroundSmartPlacement::normalize($g['placement_suggestions']??array()),'incomplete'=>!empty($g['incomplete']),'run_id'=>(int)($g['run_id']??0),'target'=>$g['target'],'composition'=>$g['composition'],'note'=>self::text($g['note']??'',1000),'sources'=>array(),'missing_assets'=>array());if(count($g['sources']??array())>10||count($g['missing_assets']??array())>20)throw new InvalidArgumentException('Zu viele Generatorquellen.');foreach($g['sources']??array()as$src){$url=self::text($src['url']??'',500);if($url!==''&&!preg_match('~^https://[^\s<>]+$~D',$url))throw new InvalidArgumentException('Ungültige Quellenadresse.');$out['sources'][]=array('name'=>self::text($src['name']??'',160),'role'=>self::text($src['role']??'',32),'latitude'=>isset($src['latitude'])?ClubGroundGeoGeometry::number($src['latitude'],-85,85):null,'longitude'=>isset($src['longitude'])?ClubGroundGeoGeometry::number($src['longitude'],-180,180):null,'url'=>$url,'reference_url'=>self::text($src['reference_url']??'',500),'quality'=>self::text($src['quality']??'',100),'functions'=>array_slice(array_map(function($f){return self::text($f,40);},$src['functions']??array()),0,10));}foreach($g['missing_assets']??array()as$t)$out['missing_assets'][]=self::text($t,300);if(isset($g['representation'])&&$g['representation']==='schematic_2_5d'){
  $out['representation']='schematic_2_5d';
  $out['issues']=array_slice(array_map(fn($v)=>self::text($v,300),$g['issues']??array()),0,20);
  $out['reference_count']=max(0,min(100,(int)($g['reference_count']??0)));
  $out['facilities']=array();
  foreach(ClubGroundAutomaticScene::FACILITIES as $role=>$slot){
   if(!isset($g['facilities'][$role]))continue;
   $facility=$g['facilities'][$role];
   $id=self::text($facility['object_id']??'',64);
   if(!preg_match('/^[A-Za-z0-9_-]+$/D',$id))throw new InvalidArgumentException('Ungültiges Anlagenobjekt.');
   $level=$facility['level']??null;
   if($level!==null&&(!is_int($level)||$level<0||$level>6))throw new InvalidArgumentException('Ungültige Startstufe.');
   $out['facilities'][$role]=array('object_id'=>$id,'slot_key'=>$slot,'level'=>$level);
  }
 }return $out;}
 private static function text($t,$max){if(!is_scalar($t)||mb_strlen((string)$t)>$max)throw new InvalidArgumentException('Ungültige Generatorangabe.');return (string)$t;}
}
