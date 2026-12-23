<?php
/** Review 2.0: independent evidence and production-utility assessments. No pixel analysis. */
class ClubGroundReferenceReview {
 const PROPERTIES=array('building_form'=>'Gebäudeform','roof'=>'Dach','facade'=>'Fassade','layout'=>'Gebäude-/Platzanordnung','seating'=>'Sitzfarben / Tribünendesign','signage'=>'Logos / Beschilderung','infrastructure'=>'Wege / Infrastruktur');
 public static function apply(array $m): array {
  $text=str_replace('_',' ',implode(' ',array($m['title']??'',$m['description']??'',$m['categories']??'',json_encode($m['structured_data']??array(),JSON_UNESCAPED_UNICODE))));
  $constructionText=preg_replace('~roof construction|dachkonstruktion|construction of (?:the )?roof~iu','roof structure',$text);
  $construction=$m['category']==='construction_phase'||(bool)preg_match('~under construction|\bconstruction\b|baustell|bauphase|rohbau|unfertig|im bau|building works~iu',$constructionText);
  $fanTitle=preg_replace('~fan.?shop~iu','shop',str_replace('_',' ',$m['title']??''));
  $fanScene=(bool)preg_match('~fanszene|fan scene|fan celebration|fans celebrating|portrait of fans|group of fans~iu',$text);
  // Incidental fans in an architectural caption do not turn the main subject into a fan portrait.
  if(preg_match('~\bfans\b|supporters|crowd~iu',$fanTitle)&&!preg_match('~aerial|luft|orthophoto|exterior|außenansicht|facade|fassade|architecture|architektur~iu',$fanTitle))$fanScene=true;
  $interiorDetail=$fanScene||(bool)preg_match('~\btunnel\b|players?.? tunnel|spieler[ -]?tunnel|spielerzugang|spielergang|umkleide|kabine|dressing room|locker room|innenflur|corridor|stairwell|stadium model|stadionmodell|scale model|model of|\bmodell\b|\blego\b|miniatur|fanszene|fan scene~iu',$text);
  $primaryText=trim(($m['title']??'').' '.($m['description']??''));
  // A specific caption may be corrected by an administrator; broad categories cannot bypass blockers.
  if($interiorDetail){$m['category']='architectural_detail';$m['spatial']['types']=array('architectural_detail');$m['spatial']['primary_type']='architectural_detail';$m['spatial']['overview']=false;$m['spatial']['detail_only']=true;}
  if($construction){$m['spatial']['overview']=false;$m['spatial']['types']=array('construction_phase');$m['spatial']['primary_type']='construction_phase';$m['category']='construction_phase';}
  $s=$m['identity']['state'];$identityPoints=($s==='confirmed'?80:($s==='probable'?55:($s==='unclear'?10:0)));
  $motifPoints=($primaryText!==''&&$m['category']!=='unknown'?10:0)+(!empty($m['manual']['property_review'])?10:0);
  $motifPoints=$s==='wrong'?0:$motifPoints;$certainty=min(100,$identityPoints+$motifPoints);
  $overview=$m['spatial']['overview'];$pixels=(int)($m['width']??0)*(int)($m['height']??0);$details=$pixels>=2000000?10:($pixels>=500000?5:0);
  $context=$overview?min(20,3*count($m['spatial']['structure_hints'])):0;
  $base=$overview?70:(in_array($m['category'],array('club_building','stadium_exterior','building_roof','stadium_roof','building_facade'),true)?55:($m['category']==='stadium_interior'||$m['category']==='seating_design'?20:35));
  if($m['category']==='architectural_detail')$base=10;
  $utility=min(100,$base+$context+$details);
  $unusable=$construction||$interiorDetail||!empty($m['person_image'])||in_array($m['category'],array('irrelevant','unknown'),true);
  if($unusable)$utility=$interiorDetail&&!$construction?5:0;
  if($construction||$interiorDetail){$m['edition']=$m['category'];$m['features']=array_values(array_diff($m['features'],array('stadium_exterior','stadium_interior','aerial_overview','oblique_aerial','club_building','training_ground_overview')));}
  $m['architecture_eligible']=!$construction&&!$interiorDetail&&!$m['person_image']&&!in_array($s,array('wrong','unclear'),true)&&!in_array($m['category'],array('irrelevant','unknown'),true)&&($m['architecture_eligible']??false);
  $terrain=$m['architecture_eligible']&&$utility>=50;
  $m['review20']=array('certainty'=>array('score'=>$certainty,'criteria'=>array('identity'=>$identityPoints,'motif_evidence'=>$motifPoints),'note'=>'Standortprüfung und Motivhinweise; Metadaten/administrative Belege, keine visuelle Bestätigung.'),'terrain'=>array('score'=>$utility,'criteria'=>array('perspective'=>$unusable?($interiorDetail&&!$construction?5:0):$base,'context'=>$unusable?0:$context,'resolution'=>$unusable?0:$details),'note'=>'Rekonstruktionsnutzen des Motivs; unabhängig von Standortpunkten und Lizenz.'),'construction_phase'=>$construction,'primary_blocked'=>$unusable,'terrain_eligible'=>$terrain,'motif_status'=>'metadata_hypothesis','visual_motif_confirmed'=>false,'classification'=>'metadata_unverified','visual_analysis'=>'not_performed','property_review'=>$m['manual']['property_review']??array(),'historical_note'=>$m['historical']?'Nur ergänzende historische Grundlage. Jede Eigenschaft separat prüfen; kein heutiges Sitzdesign oder heutige Infrastruktur ableiten.':'Heutiger Zustand bleibt separat zu prüfen.');
  $m['review20']['group']=$s==='wrong'||$unusable?'unsuitable':($s==='unclear'?'location_unclear':($m['historical']?'historical_extra':($terrain?'terrain':'details')));
  if($construction||$interiorDetail){$m['unsuitable']=true;$m['exclusion_reasons'][]=$construction?'Bauphase / unfertiges Bauwerk: keine primäre Vorlage.':'Tunnel, Innenraumdetail, Modell oder Fanszene: keine primäre Gelände-/Gebäudevorlage.';$m['architecture_note']='Nur dokumentarisch erhalten; keine primäre Gelände-/Gebäudevorlage.';}
  return $m;
 }
 public static function allowedProperties(array $r): array {
  $m=$r['metadata'];if(empty($r['effective_approved'])||!empty($m['private_reference'])||empty($m['architecture_eligible'])||!empty($m['review20']['primary_blocked']))return array();
  $allowed=array();foreach($m['review20']['property_review']??array()as$key=>$proof){
   if(($proof['state']??'')!=='approved'||empty($proof['reason'])||empty($proof['source_url']))continue;
   if(($m['historical']||!$m['current_state_confirmed'])&&in_array($key,array('seating','signage','facade','layout','infrastructure'),true)&&empty($proof['current_equivalence_confirmed']))continue;
   $allowed[]=$key;
  }return $allowed;
 }
}
