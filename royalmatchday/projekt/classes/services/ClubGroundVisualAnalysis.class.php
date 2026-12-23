<?php
class ClubGroundVisualAnalysis {
 /** Validate actual provider receipts. Calling this does not execute image analysis. */
 public static function validate(array $analysis,array $references): array {
  if(($analysis['status']??'')!=='performed'||!is_string($analysis['provider']??null)||trim($analysis['provider'])===''||!is_string($analysis['model']??null)||trim($analysis['model'])==='')throw new RuntimeException('Echte Bildanalyse fehlt: Status, Anbieter und Modell müssen belegt sein.');
  $at=$analysis['analyzed_at']??0;
  if(!is_int($at)||$at<1||$at>time()+300)throw new RuntimeException('Bildanalyse-Zeitpunkt fehlt oder ist ungültig.');
  $expected=[];foreach($references as $reference){$bytes=base64_decode($reference['png_base64']??'',true);if($bytes===false)throw new RuntimeException('Referenzdaten fehlen.');$expected[(int)$reference['id']]=hash('sha256',$bytes);}
  if(!$expected)throw new RuntimeException('Bildanalyse ohne Bildreferenzen ist nicht belegt.');
  $seen=[];$primary=false;
  foreach($analysis['images']??[] as $image){
   $id=(int)($image['reference_id']??0);
   if(isset($seen[$id])||!isset($expected[$id])||!hash_equals($expected[$id],(string)($image['sha256']??'')))throw new RuntimeException('Bildanalyse gehört nicht zu den übergebenen Referenzpixeln.');
   $seen[$id]=true;
   if(!in_array($image['location']??'', ['confirmed','unclear','wrong'],true))throw new RuntimeException('Visuelle Standortprüfung fehlt.');
   if(!in_array($image['motif']??'', ['aerial_overview','oblique_aerial','stadium_exterior','building_exterior','roof_facade','stadium_interior','training_overview','environment','tunnel','construction','person','gameplay','model','unknown'],true))throw new RuntimeException('Visueller Motivbefund fehlt.');
   if(($image['primary_eligible']??false)===true){
    if($image['location']!=='confirmed'||in_array($image['motif'],['tunnel','construction','person','gameplay','model','unknown'],true))throw new RuntimeException('Ungeeignetes oder standortunklares Hauptmotiv darf keine primäre Architekturvorlage sein.');
    $primary=true;
   }
  }
  if(count($seen)!==count($expected)||!$primary)throw new RuntimeException('Vollständige Bildanalyse mit mindestens einer geeigneten primären Vorlage fehlt.');
  return ['status'=>'performed','provider'=>mb_substr($analysis['provider'],0,120),'model'=>mb_substr($analysis['model'],0,120),'analyzed_at'=>$at,'images'=>$analysis['images']];
 }
 public static function pending(): array {return array('status'=>'not_performed','provider'=>null,'findings'=>array(),'reason'=>'Kein visueller Bildanalysedienst aktiviert.','supported_future_findings'=>array('building_type','perspective','person_main_subject','pitches','facade','roof','surroundings','stadium_interior','location_conflict'));}
}
