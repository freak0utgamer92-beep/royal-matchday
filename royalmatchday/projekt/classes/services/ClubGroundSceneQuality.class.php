<?php
/** Work completion, geographic evidence and visual asset readiness are independent dimensions. */
class ClubGroundSceneQuality {
 public static function inspect(array $scene,array $sources=array(),?array $assets=null): array {
  if(ClubGroundArtworkMap::active($scene)){$issues=ClubGroundArtworkMap::issues($scene);return ['mode'=>'illustrated_site','geometry_count'=>count(array_filter($scene['objects']??[],fn($o)=>isset($o['geo']))),'categories'=>[],'geodata_complete'=>false,'location_confirmed'=>false,'missing_architecture_assets'=>0,'graphics_ready'=>!$issues,'visual_production_ready'=>!$issues,'usable_preview'=>true,'unreviewed_objects'=>count($issues),'state'=>$issues?'artwork_review':'artwork_ready','stages'=>['graphics_assigned'=>['state'=>'complete','count'=>1,'total'=>1],'scene_visually_reviewed'=>['state'=>$scene['artwork_map']['reviewed']?'complete':'pending'],'publication_approved'=>['state'=>'pending']],'notice'=>'Illustrierte 2.5D-Spielkarte mit administrativen Bildkoordinaten; kein OSM-Originalarchitektur-Nachweis.'];}
  $produced=0;$analysisProven=0;$counts=[];$buildings=0;$assigned=0;$verified=0;$documented=0;$referenced=0;$pending=0;$missing=[];
  foreach($scene['objects']??[] as $o){
   if(isset($o['geo'])){$k=$o['geo']['category']??'unknown';$counts[$k]=($counts[$k]??0)+1;}
   if(empty($o['reviewed']))$pending++;
   if(($o['kind']??'')!=='building'&&($o['geo']['category']??'')!=='building')continue;
   $buildings++;$a=$o['architecture']??[];$id=(int)($o['asset_id']??0);
   $valid=$id>0&&($assets===null||isset($assets[$id])&&in_array($assets[$id]['kind']??'',['image','sprite'],true));
   if($valid)$assigned++;if($valid&&$assets!==null&&isset($assets[$id])&&hash_equals((string)($assets[$id]['sha256']??''),(string)($a['production']['asset_sha256']??''))&&($a['production']['status']??'')==='generated_pending_review'){$produced++;if(($a['production']['analysis']['status']??'')==='performed')$analysisProven++;}if(!$valid)$missing[]=(string)($o['id']??'');
   if(!empty($a['reference_ids']))$referenced++;
   if(!empty($a['reference_ids'])&&!empty($a['findings'])&&in_array($a['report_source']??'',['manual','provider'],true))$documented++;
   if($valid&&ClubGroundArchitecture::status($o,$scene)==='manual_verified'&&($a['comparison']['asset_id']??0)===$id)$verified++;
  }
  $geometry=array_sum($counts);$incomplete=!empty($scene['generator']['incomplete']);
  $location=array_key_exists('location_review_required',$scene['generator']??[])?!empty($scene['generator']['location_review_required']):!($buildings>0&&$verified===$buildings&&!empty($scene['geo']['placeholder_acknowledged']));
  $coverage=!empty($scene['generator']['sources'])&&array_key_exists('incomplete',$scene['generator']??[]);
  $usable=$geometry>0||$assigned>0;$geoComplete=$geometry>0&&!$incomplete&&$coverage;
  $geographic=($scene['generator']['composition']??'geographic')==='geographic';
  $graphics=$geographic&&$buildings>0&&$assigned===$buildings&&!$incomplete&&!$location;
  $reviewed=$graphics&&$verified===$buildings&&$pending===0;
  $stages=[
   'geodata'=>['state'=>$geoComplete?'complete':($geometry?'partial':'missing'),'count'=>$geometry],
   'references_researched'=>['state'=>'not_proven','note'=>'Galerie-Recherche separat; Szenenreferenzen sind kein vollständiger Recherchenachweis.'],
   'references_reviewed'=>['state'=>$buildings&&$verified===$buildings?'complete':($referenced?'assigned_review_required':'missing'),'count'=>$verified,'assigned_buildings'=>$referenced,'total'=>$buildings],
   'architecture_analyzed'=>['state'=>$buildings&&$documented===$buildings?'documented_review_required':'missing','count'=>$documented,'total'=>$buildings,'automatic_visual_analysis_proven'=>$buildings>0&&$analysisProven===$buildings],
   'graphics_generated'=>['state'=>$buildings&&$produced===$buildings?'complete':($produced?'partial':'not_proven'),'count'=>$produced,'total'=>$buildings,'note'=>'Nur dateigebundene Produktionsnachweise zählen; manuelle Grafiken bleiben separat nutzbar.'],
   'graphics_assigned'=>['state'=>$graphics?'complete':($assigned?'partial':'missing'),'count'=>$assigned,'total'=>$buildings],
   'scene_visually_reviewed'=>['state'=>$reviewed?'complete':'pending','count'=>$verified,'total'=>$buildings],
   'publication_approved'=>['state'=>'not_proven','note'=>'Nur eine veröffentlichte Revision belegt die Freigabe.']
  ];
  return ['placement_suggestions'=>$scene['generator']['placement_suggestions']??[], 'usable_preview'=>$usable,
   'geometry_count'=>$geometry,'categories'=>$counts,'geodata_complete'=>$geoComplete,'location_confirmed'=>!$location,
   'missing_architecture_assets'=>count($missing),'missing_asset_objects'=>$missing,'building_count'=>$buildings,
   'graphics_ready'=>$graphics,'visual_production_ready'=>$reviewed,'unreviewed_objects'=>$pending,'stages'=>$stages,
   'state'=>!$usable?'no_geodata':($incomplete?'partial_geodata':($location?'location_review':(!$graphics?'geodata_ready_assets_missing':'scene_review'))),
   'notice'=>$reviewed?'Gebäudegrafiken einzeln geprüft; Veröffentlichung separat.':(!$geographic?'Logische Mehrstandort-Collage – keine geografisch korrekte Produktionsszene. Standorte getrennt ausarbeiten.':'Geometrischer Arbeitsstand – kein fertig produziertes Vereinsgelände.')];
 }
 public static function productionIssues(array $scene): array {
  if(empty($scene['geo'])&&empty($scene['generator']))return [];
  $q=self::inspect($scene);$errors=[];
  if(($scene['generator']['composition']??'geographic')!=='geographic')$errors[]='Geländeproduktion: Getrennte reale Standorte sind als logische Collage angeordnet. Keine geografisch korrekte Veröffentlichung; einzelne Standortansichten ausarbeiten.';
  if(!$q['building_count'])$errors[]='Geländeproduktion: Keine individuell dargestellten Gebäude vorhanden.';
  foreach($scene['objects']??[] as $o){
   if(($o['kind']??'')!=='building'&&($o['geo']['category']??'')!=='building')continue;
   if(empty($o['asset_id']))$errors[]='Geländeproduktion: Individuelle 2D-Grafik fehlt: '.($o['name']??$o['id']);
   elseif(ClubGroundArchitecture::status($o,$scene)!=='manual_verified')$errors[]='Geländeproduktion: Gebäudegrafik noch nicht originalgetreu geprüft: '.($o['name']??$o['id']);
  }
  return $errors;
 }
}
