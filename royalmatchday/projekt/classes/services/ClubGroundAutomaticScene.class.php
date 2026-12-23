<?php
/** Prepares an evidence-based scene for the existing publication rules. */
final class ClubGroundAutomaticScene {
 const FACILITIES=['stadium'=>'STADIUM','club'=>'TRAINING_CENTER','youth'=>'YOUTH_CENTER'];

 private static function evidenceKey(array $object): string {
  $geo=$object['geo']??[];
  return isset($geo['osm_id']) ? $geo['osm_type'].'_'.$geo['osm_id'] : '';
 }

 public static function prepare(array $scene,array $sources,array $assets,array $levels): array {
  $references=[];
  foreach($scene['references'] as $reference)$references[$reference['asset_id']]=$reference;
  $verified=[];
  foreach($scene['objects'] as $object) {
   $key=self::evidenceKey($object);
   if($key&&$object['asset_id']&&ClubGroundArchitecture::status($object,$scene)==='manual_verified')$verified[$key]=$object;
  }
  foreach($scene['objects'] as &$object) {
   $key=self::evidenceKey($object);
   if(!$key)continue;
   if(!$object['asset_id']&&isset($verified[$key])&&($verified[$key]['geo']['geometry']??null)===($object['geo']['geometry']??null)) {
    $original=$verified[$key];
    $object['asset_id']=$original['asset_id'];
    $object['architecture']=$original['architecture'];
   }
   // Matching OSM IDs in filenames are suggestions, never individual reference approval.
  }
  unset($object);
  $scene['references']=array_values($references);
  foreach($scene['slots'] as &$slot) {
   if(!$slot['released']&&$slot['slot_key']===''&&str_starts_with($slot['id'],'auto_suggest_')&&$slot['decision']==='pending') {
    $slot['reviewed']=true;
    $slot['decision']='reserved';
    $slot['name']=str_replace('ungeprüfter Flächenvorschlag','reservierter Flächenvorschlag',$slot['name']);
   }
  }
  unset($slot);
  $facilityRoles=[];
  $issues=[];
  foreach(self::FACILITIES as $sourceRole=>$slotKey) {
   $source=$sources[$sourceRole]??null;
   if(!$source||$source['target']!==$scene['generator']['target'])continue;
   $objectId=self::facility($scene,$source,$sourceRole);
   if(!$objectId){
    $issues[]='Keine belastbare Objektzuordnung für '.$source['name'].'.';
    continue;
   }
   $facilityRoles[$sourceRole]=['object_id'=>$objectId,'slot_key'=>$slotKey,'level'=>$levels['effective']];
  }
  $scene['generator']['facilities']=$facilityRoles;
  $scene['generator']['issues']=$issues;
  $scene['generator']['reference_count']=count($references);
  $scene['generator']['representation']='schematic_2_5d';
  $scene['generator']['note']=($scene['generator']['composition']??'geographic')==='logical'
   ?'Schematisches 2,5D-Vereinsgelände aus getrennten OSM-Standorten.'
   :'Geografische 2,5D-Arbeitsgrundlage aus OSM-Daten; Originalgrafiken und Einzelprüfung separat erforderlich.';
  if($scene['generator']['incomplete'])$scene['generator']['note']='Unvollständige Geodaten. '.$scene['generator']['note'];
  if(isset($scene['geo'])&&!$scene['generator']['incomplete']&&!$scene['generator']['location_review_required']){
   $scene['geo']['placeholder_acknowledged']=true;
  }
  return $scene;
 }

 private static function facility(array $scene,array $source,string $role): ?string {
  $named=null;
  $pitch=null;
  $area=0;
  $name=ClubGroundLocationResolver::text($source['name']);
  preg_match('~openstreetmap\.org/(node|way|relation)/(\d+)(?:[/?#]|$)~', $source['source_url']??'', $sourceOsm);
  foreach($scene['objects'] as $object){
   $geo=$object['geo']??[];
   if(!$geo||!str_starts_with($object['id'],'auto_'.$role.'_'))continue;
   $tags=$geo['tags'];
   $label=ClubGroundLocationResolver::text($tags['name']??'');
   $sport=$tags['leisure']??'';
   $matchesSource=$sourceOsm && self::evidenceKey($object)===$sourceOsm[1].'_'.$sourceOsm[2];
   if($role==='stadium'){
    if(($sport==='stadium'||($tags['building']??'')==='stadium')&&($matchesSource||
       ($name!==''&&$label!==''&&(str_contains($label,$name)||str_contains($name,$label)))))return $object['id'];
    continue;
   }
   if($sport==='sports_centre'&&$matchesSource)return $object['id'];
   if($sport==='sports_centre'&&$label!==''&&$name!==''&&(str_contains($label,$name)||str_contains($name,$label)))$named=$object['id'];
   if($sport==='pitch'&&$object['width']*$object['height']>$area){
    $pitch=$object['id'];$area=$object['width']*$object['height'];
   }
  }
  return $named??(($source['confidence']??'')==='admin_confirmed'?$pitch:null);
 }

 public static function issues(array $scene): array {
  $issues=$scene['generator']['issues']??[];
  $layers=array_column($scene['layers'],'visible','id');
  $visible=array_filter($scene['objects'],fn($object)=>!empty($object['visible'])&&!empty($layers[$object['layer']]));
  foreach($scene['generator']['facilities']??[] as $facility)if(!in_array($facility['object_id'],array_column($visible,'id'),true))$issues[]='Kartiertes Anlagenobjekt fehlt oder ist ausgeblendet.';
  if(empty($scene['geo'])||empty($scene['generator']['facilities']))$issues[]='Geografische Anlagen fehlen.';
  if(!array_filter($visible,fn($o)=>($o['geo']['category']??'')==='building'))$issues[]='Keine sichtbaren Gebäudegrundrisse vorhanden.';
  if(!array_filter($visible,fn($o)=>($o['geo']['category']??'')==='road'))$issues[]='Kein sichtbares kartiertes Wegenetz vorhanden.';
  return array_merge($issues,ClubGroundScene::publicationErrors($scene));
 }
}
