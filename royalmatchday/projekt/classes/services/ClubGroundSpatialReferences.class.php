<?php
/** Spatial reference purposes from metadata/admin declarations, not from pixels or ownership inference. */
class ClubGroundSpatialReferences {
 const TYPES=array('site_aerial'=>'Gesamtgelände – Luftaufnahme (Neigung ungeprüft)','site_vertical'=>'Gesamtgelände – senkrechte Luftaufnahme','training_overview'=>'Trainingsplätze – Gesamtübersicht','site_oblique'=>'Gesamtgelände – Schrägluftaufnahme','pitches_topdown'=>'Trainingsplätze – Gesamtübersicht / Draufsicht','stadium_exterior'=>'Stadion – Außenarchitektur','stadium_interior'=>'Stadion – Innenraum und Tribünen','club_exterior'=>'Vereinsgebäude – Außenansicht','roof_view'=>'Stadion / Gebäude – Dach und Fassade','residential_environment'=>'Umgebung – Wohngebäude','roads_environment'=>'Umgebung – Straßen und Wege','natural_environment'=>'Vegetation, Gelände und Höhenunterschiede','construction_phase'=>'Bauphase – manuelle Prüfung','architectural_detail'=>'Detailreferenzen – Fenster, Fassaden, Eingänge');
 public static function describe(array $m,string $category,array $manual=array()): array {
  $primary=mb_strtolower(($m['title']??'').' '.($m['description']??''));$categories=mb_strtolower($m['categories']??'');
  $residential=(bool)preg_match('~wohnhaus|wohnhäuser|wohngebäude|residential|apartment|tenement|mietshaus|\b(?:haus|house)\b.{0,100}(?:westlich|östlich|gegenüber|neben|outside|beside|opposite)~iu',$primary);
  $detail=(bool)preg_match('~nahaufnahme|close.up|street sign|straßenschild|strassenschild|signpost|spielertunnel|players?.? tunnel|window detail|fensterdetail~iu',$primary);
  $aerial=(bool)preg_match('~aerial|luftbild|luftaufnahme|bird.?s?.?eye|orthophoto|draufsicht|top.down|senkrecht~iu',$primary);
  $oblique=(bool)preg_match('~oblique|schrägluft|schrägaufnahme|aerial perspective~iu',$primary);
  $caption=mb_strtolower($m['title']??'');$wide=($aerial||$oblique)&&!$detail&&(bool)preg_match('~trainingsgelände|trainingsplätze|training (?:ground|centre|center|pitches)|campus|gesamtanlage|site overview~iu',$primary);
  if($wide&&!preg_match('~wohnhaus|wohngebäude|residential house|apartment building~iu',$caption))$residential=false;
  $topdown=(bool)preg_match('~orthophoto|draufsicht|top.down|senkrecht|satellite~iu',$primary);
  $roofFocused=(bool)preg_match('~roof|dach~iu',$primary)&&!preg_match('~overview|gesamt|training pitch|trainingspl|roads|parkplätze~iu',$primary);
  $declared=$manual['spatial_types']??array();$declared=array_values(array_intersect(is_array($declared)?$declared:array(),array_keys(self::TYPES)));
  $types=array();
  if(!$detail&&!$residential&&!$roofFocused){
   if($oblique||$category==='oblique_aerial')$types[]='site_oblique';
   elseif($aerial||$category==='aerial_overview'){if($topdown)$types[]='site_vertical';$types[]='site_aerial';}
   elseif($category==='training_ground_overview')$types[]='training_overview';
   if($topdown&&preg_match('~training pitch|trainingspl|practice pitch|spielfelder|football pitches~iu',$primary))$types[]='pitches_topdown';
  }
  if($residential)$types=array('residential_environment');
  elseif($detail)$types=array('architectural_detail');elseif($roofFocused)$types=array('roof_view');
  else foreach(array('stadium_exterior'=>'stadium_exterior','stadium_interior'=>'stadium_interior','seating_design'=>'stadium_interior','playing_field'=>'stadium_interior','club_building'=>'club_exterior','building_roof'=>'roof_view','stadium_roof'=>'roof_view','roads_infrastructure'=>'roads_environment','surrounding_environment'=>'natural_environment','building_facade'=>'roof_view','entrance'=>'architectural_detail','architectural_detail'=>'architectural_detail')as$cat=>$type)if($category===$cat)$types[]=$type;
  // A narrow residential/detail main subject cannot silently become an overview via a broad category.
  if(!$detail&&!$residential)$types=array_merge($types,$declared);
  $types=array_values(array_unique($types));
  $structures=array();foreach(array('pitches'=>'training pitch|trainingspl|spielfeld|football pitch','buildings'=>'vereinsgebäude|headquarter|geschäftsstelle|club building|hauptgebäude|buildings','roads'=>'roads?|straßen|strassen|zufahrt','parking'=>'parking|parkpl','vegetation'=>'trees|bäume|grünflächen|forest|wald','residential'=>'residential|wohnhäuser|wohngebäude|housing','paths'=>'paths|wege|footpath','water_rail'=>'water|wasser|river|railway|gleise|bahn')as$key=>$pattern)if(preg_match('~'.$pattern.'~iu',$primary))$structures[]=$key;
  $overview=(bool)array_intersect($types,array('site_aerial','site_oblique','training_overview'));
  if($overview){if(array_intersect($structures,array('roads','parking','paths')))$types[]='roads_environment';if(array_intersect($structures,array('vegetation','water_rail')))$types[]='natural_environment';if(in_array('residential',$structures,true))$types[]='residential_environment';$types=array_values(array_unique($types));}
  $relation=$residential?'surrounding_residential':(in_array('club_exterior',$types,true)?'club_use_unverified':'not_established');
  return array('types'=>$types,'primary_type'=>$types[0]??null,'overview'=>$overview,'detail_only'=>$detail,'residential'=>$residential,'building_relation'=>$relation,'club_ownership_confirmed'=>false,'structure_hints'=>$structures,'structure_hint_method'=>'text_metadata_only','scope_note'=>$residential?'Umgebungswohnhaus; kein Beleg für Vereinsnutzung oder Lage innerhalb des Vereinsgeländes.':'Standort, Einzelgebäude und Nutzung sind getrennte Prüfungen.','image_analysis'=>'not_performed');
 }
 public static function ids(array $rows,callable $predicate): array {return array_values(array_map(fn($r)=>(int)$r['id'],array_filter($rows,$predicate)));}
 public static function suitable(array $r,bool $historical=false): bool {
  $m=$r['metadata'];return ($m['architecture_eligible']??!$m['unsuitable'])&&empty($m['manual']['hidden'])&&$r['decision']!=='rejected'&&in_array($m['identity']['state'],array('probable','confirmed'),true)&&($historical||$m['period']!=='historical');
 }
 /** Overlapping management filters; visibility never grants permission to use a reference. */
 public static function managementStatus(array $r): array {
  $m=$r['metadata'];$excluded=!empty($m['review20']['primary_blocked'])||$m['identity']['state']==='wrong'||!empty($m['person_image'])||$m['category']==='irrelevant'||$r['decision']==='rejected'||!empty($m['manual']['hidden']);
  $unclear=!$excluded&&($m['identity']['state']==='unclear'||$m['category']==='unknown'||!empty($m['subject_ambiguous']));
  return array('all'=>true,'suitable'=>self::suitable($r,true),'historical'=>$m['period']==='historical','unclear'=>$unclear,'downgraded'=>!$excluded&&!$unclear&&!self::suitable($r,true),'excluded'=>$excluded,'approved'=>$r['decision']==='approved');
 }
 public static function report(array $site,array $rows): array {
  $rows=array_values(array_filter($rows,fn($r)=>$r['site_key']===$site['key']));$all=self::ids($rows,fn($r)=>true);$groups=array('all'=>$all);
  foreach(array('aerial'=>array('site_aerial','site_oblique','pitches_topdown'),'buildings'=>array('club_exterior','roof_view','stadium_exterior','stadium_interior'),'environment'=>array('residential_environment','roads_environment','natural_environment'))as$key=>$types)$groups[$key]=self::ids($rows,fn($r)=>self::suitable($r)&&(bool)array_intersect($r['metadata']['spatial']['types'],$types));
  $groups['unsuitable']=self::ids($rows,fn($r)=>!self::suitable($r,true));$groups['historical']=self::ids($rows,fn($r)=>$r['metadata']['period']==='historical');
  $groups['approved']=self::ids($rows,fn($r)=>!empty($r['effective_approved']));$groups['stored_approved']=self::ids($rows,fn($r)=>$r['decision']==='approved');
  $keys=($site['role']??$site['key'])==='stadium'?array('site_aerial','site_oblique','stadium_exterior','stadium_interior','roof_view','roads_environment','natural_environment'):array('site_aerial','site_vertical','site_oblique','training_overview','pitches_topdown','club_exterior','roof_view','residential_environment','roads_environment','natural_environment','architectural_detail');
  $items=array();$missing=array();foreach($keys as$key){
   $matching=array_values(array_filter($rows,fn($r)=>in_array($key,$r['metadata']['spatial']['types'],true)));
   $candidate=self::ids($matching,fn($r)=>self::suitable($r));$historical=self::ids($matching,fn($r)=>self::suitable($r,true)&&$r['metadata']['period']==='historical');
   $approved=self::ids($matching,fn($r)=>in_array((int)$r['id'],$candidate,true)&&!empty($r['effective_approved']));
   $current=self::ids($matching,fn($r)=>in_array((int)$r['id'],$approved,true)&&$r['metadata']['period']==='current_confirmed');
   $state=$current?'reviewed':($candidate?'available':($historical?'historical_only':($matching?'review_needed':'missing')));
   $items[$key]=array('label'=>self::TYPES[$key],'state'=>$state,'classified_ids'=>self::ids($matching,fn($r)=>true),'candidate_ids'=>$candidate,'historical_ids'=>$historical,'approved_ids'=>$approved,'current_reviewed_ids'=>$current,'unclear_ids'=>self::ids($matching,fn($r)=>$r['metadata']['identity']['state']==='unclear'),'wrong_ids'=>self::ids($matching,fn($r)=>$r['metadata']['identity']['state']==='wrong'),'undated_ids'=>self::ids($matching,fn($r)=>$r['metadata']['period']==='unknown'));
   if(!$candidate&&in_array($key,array('site_aerial','site_oblique','pitches_topdown','club_exterior','stadium_exterior','stadium_interior'),true))$missing[]=$key;
  }
  $objects=array();foreach($rows as$r)if(!empty($r['effective_approved'])&&($r['approval_scope']??'building')==='building'&&!empty($r['assigned_object']))$objects[$r['assigned_object']]=true;
  return array('groups'=>$groups,'counts'=>array_map('count',$groups),'items'=>$items,'missing'=>$missing,'assigned_buildings'=>count($objects),'current_state_note'=>'Kandidaten vorhanden bedeutet keine Freigabe, Eigentumsbestätigung oder Bestätigung des heutigen Zustands.','image_analysis'=>'not_performed');
 }
}
