<?php
/** Deterministic metadata evidence only. No pixel recognition, visual similarity or rights approval. */
class ClubGroundReferenceQuality {
 const CATEGORIES = array('aerial_overview','oblique_aerial','stadium_exterior','stadium_interior','training_ground_overview','training_pitch','club_building','building_facade','building_roof','entrance','roads_infrastructure','surrounding_environment','architectural_detail','stadium_roof','playing_field','seating_design','construction_phase','irrelevant','unknown');
 public static function config(array $site): array {
  $file=dirname(__DIR__,2).'/config/club-ground-research-profiles.json';static $bundled=null;if($bundled===null)$bundled=is_file($file)?(json_decode(file_get_contents($file),true)?:array()):array();$all=array_replace_recursive($bundled,json_decode((string)getenv('FTG_GROUND_ARCHITECTURE_PROFILES'),true)?:array());
  return array_replace(array('aliases'=>$site['aliases']??array($site['name']),'radius_m'=>1800,'current_since'=>date('Y')-5,'required'=>($site['role']??$site['key']??'')==='stadium'?array('aerial_overview','stadium_exterior','stadium_interior','roads_infrastructure'):array('training_ground_overview','training_pitch','club_building','surrounding_environment')),is_array($all[$site['name']]??null)?$all[$site['name']]:array());
 }
 public static function queries(array $site): array {
  $p=self::config($site);$quote=fn($v)=>'"'.str_replace(array('"','|'),'',(string)$v).'"';$identity=$quote($site['name']);$city=!empty($site['city'])?' '.$quote($site['city']):'';
  $q=array();if(!empty($site['club_name']))$q[]=$quote($site['club_name']).' Trainingsgelände Luftaufnahme'.$city;
  foreach(array('aerial view',"bird's-eye view",'training ground','aerial photography','orthophoto','drone view')as$terms)$q[]=$identity.' '.$terms.$city;
  $q[]=$identity.' (aerial OR Luftbild OR Luftaufnahme OR overview)';$q[]=$identity.' (interior OR exterior OR building OR headquarters OR roof)';
  foreach(array_slice($p['commons_categories']??array($site['name']),0,2)as$category)$q[]='__category__:'.preg_replace('/^Category:/','',$category);
  if(isset($site['latitude'],$site['longitude']))$q[]='__geo__:'.implode('|',array($site['latitude'],$site['longitude'],min(10000,max(10,(int)$p['radius_m']))));
  return array_values(array_unique(array_merge($q,array_slice($p['queries']??array(),0,3))));
 }
 public static function classify(array $m): array {
  $text=mb_strtolower(implode(' ',array($m['title']??'', $m['description']??'', $m['categories']??'',json_encode($m['structured_data']??array(),JSON_UNESCAPED_UNICODE))));
  $patterns=array(
   'aerial_overview'=>'aerial|luftbild|luftaufnahme|bird.?s?.?eye|orthophoto|satellite|senkrecht|top.down|von oben',
   'oblique_aerial'=>'oblique|schräg(?:luft|aufnahme)|aerial perspective',
   'stadium_interior'=>'interior|innenraum|innenansicht|tribünen|grandstand|seating|sitzmuster|stadium bowl|stands inside',
   'training_ground_overview'=>'training (?:ground|centre|center|complex).*overview|trainingsgelände.*(?:übersicht|gesamt)|gesamtanlage|campus.*(?:aerial|overview|luft)|training complex',
   'training_pitch'=>'training pitch|trainingsplatz|trainingsplätze|practice pitch|football pitch',
   'club_building'=>'headquarter|geschäftsstelle|club.?house|vereinsheim|vereinsgebäude|academy building|training hall|trainingshalle',
   'building_facade'=>'facade|façade|fassade|front view', 'building_roof'=>'roof|dach', 'entrance'=>'entrance|eingang|portal',
   'roads_infrastructure'=>'road|straße|strasse|parking|parkplatz|parkplätze|ramp|rampe|treppe|esplanade|railway|bahn|bridge|brücke|footpath|gehweg',
   'surrounding_environment'=>'landscape|landschaft|hillside|hügel|huegel|trees|bäume|forest|wald|river|fluss|lake|seeufer|parkland|grünfläche|embankment|böschung|residential|wohnhaus|wohngebäude',
   'stadium_exterior'=>'stadium|stadion|arena|exterior|außenansicht');
  $features=array();$direct=array();$primary=mb_strtolower(($m['title']??'').' '.($m['description']??''));foreach($patterns as$k=>$pattern){if(preg_match('~'.$pattern.'~iu',$text))$features[]=$k;if(preg_match('~'.$pattern.'~iu',$primary))$direct[]=$k;}
  // Subject evidence overrides stadium background evidence, including gendered and plural words.
  $subject=mb_strtolower(($m['title']??'').' '.($m['description']??''));$subject=preg_replace('~players?.? tunnel|spielertunnel~iu','stadium passage',$subject);
  // An explicit car-park caption such as "parking lot for soccer players" describes infrastructure.
  if(preg_match('~parking|parkpl[aä]tz|car park~iu',$m['title']??''))$subject=preg_replace('~(?:parking lot|car park|parkpl[aä]tze).{0,80}?(?:soccer players|football players|bundesligaspieler)~iu','parking lot',$subject);
  $depictsHuman=false;foreach(($m['structured_data']['P180']??array())as$statement)if(($statement['rank']??'')!=='deprecated'&&($statement['mainsnak']['datavalue']['value']['id']??'')==='Q5')$depictsHuman=true;
  $person=(!empty($m['person_image'])&&($m['classification_method']??'')!=='text_metadata_not_image_analysis')||$depictsHuman||(bool)preg_match('~\b(?:portraits?|selfies?|self.portrait|people at|tourists?|players?|footballers?|spieler(?:in(?:nen)?|innen)?|schiedsrichter(?:assistent)?(?:in(?:nen)?)?|referee(?:s| assistant)?|assistant referee|goalkeeper|torwart|match action|in action|spielszene[n]?|penalty shootout|goal celebration|women footballers|men footballers)\b~iu',$subject.' '.($m['categories']??''));
  $ambiguousSubject=false;
  if(preg_match('~^(?:File:)?([\pL\pN_ -]{2,60}) (?:at|vor|bei|im) .*(?:stadium|stadion|arena)~iu',$m['title']??'',$named))$ambiguousSubject=!preg_match('~stadium|stadion|arena|view|aerial|overview|interior|exterior|roof|entrance|park|panorama|luft|fassade|dach|bridge|road|river|tree|building|gebäude|stand|seat|pitch|training~iu',$named[1]);
  $category=$person?'irrelevant':($ambiguousSubject?'unknown':($direct[0]??$features[0]??'unknown'));
  if(!$person&&(in_array('oblique_aerial',$direct,true)||(!$direct&&in_array('oblique_aerial',$features,true))))$category='oblique_aerial';
  // Venue names alone identify a place, not an exterior motif. Specific interior categories
  // must not lose to the generic word Arena/Stadium in a caption.
  if($category==='stadium_exterior'&&!preg_match('~exterior|außenansicht|aussenansicht|facade|façade|fassade|external view|outside view~iu',$primary)){
   if(in_array('stadium_interior',$features,true))$category='stadium_interior';
   elseif(!preg_match('~exterior|außenansicht|aussenansicht|facade|fassade~iu',$m['categories']??''))$category='unknown';
  }
  return array('category'=>$category,'features'=>$features,'person_image'=>$person,'subject_ambiguous'=>$ambiguousSubject,'subject_warning'=>$ambiguousSubject?'Titel nennt ein Vordergrundmotiv am Stadion; Architekturbezug manuell prüfen.':'','classification_method'=>'text_metadata_not_image_analysis','image_analysis'=>'not_performed');
 }
 public static function evaluate(array $m,array $site,array $manual=array()): array {
  // Source/license fields already exist on m. Identity is resolved before any quality points.
  $identity=ClubGroundReferenceIdentity::inspect($m,$site,$manual);$c=self::classify($m);$category=$manual['category']??$c['category'];if(!in_array($category,self::CATEGORIES,true))$category=$c['category'];
  $declared=$manual['spatial_types'][0]??null;$category=(!empty($manual['spatial_types'])?((array('site_vertical'=>'aerial_overview','training_overview'=>'training_ground_overview','site_aerial'=>'aerial_overview','site_oblique'=>'oblique_aerial','pitches_topdown'=>'training_pitch','stadium_exterior'=>'stadium_exterior','stadium_interior'=>'stadium_interior','club_exterior'=>'club_building','roof_view'=>'building_roof','residential_environment'=>'surrounding_environment','roads_environment'=>'roads_infrastructure','natural_environment'=>'surrounding_environment','architectural_detail'=>'architectural_detail'))[$declared]??$category):$category);
  $p=self::config($site);$primary=mb_strtolower(($m['title']??'').' '.($m['description']??''));
  $isStadium=($site['role']??$site['key']??'')==='stadium';
  if(empty($manual['category'])){
   if(preg_match('~spielertunnel|players?.? tunnel|staircase|treppenaufgang|street sign|straßenschild|strassenschild|signpost~iu',$primary))$category='architectural_detail';
   elseif(in_array($category,array('stadium_exterior','stadium_interior'),true)&&(!$isStadium||$category==='stadium_exterior')&&!preg_match('~stadium|stadion|arena~iu',$primary))$category=preg_match('~headquarter|office|building|gebäude|geschäftsstelle~iu',$primary)?'club_building':'unknown';
   if($isStadium&&!in_array($category,array('aerial_overview','oblique_aerial','irrelevant','unknown','architectural_detail'),true)){
    if(preg_match('~seating|seat design|sitzmuster|sitzdesign|tribünendesign|seat colours?~iu',$primary))$category='seating_design';
    elseif(preg_match('~roof construction|roof structure|dachkonstruktion|dachtragwerk~iu',$primary))$category='stadium_roof';
    elseif(preg_match('~playing field|spielfeld~iu',$primary)&&!preg_match('~training|trainings~iu',$primary))$category='playing_field';
   }
  }
  $spatial=ClubGroundSpatialReferences::describe($m,$category,$manual);
  if($spatial['residential']){$category='surrounding_environment';$c['features']=array_values(array_diff($c['features'],array('club_building','stadium_exterior','stadium_interior')));}
  elseif($spatial['detail_only'])$category='architectural_detail';
  $year=null;if(preg_match('/\b(18\d{2}|19\d{2}|20\d{2})\b/',(string)($m['captured_at']??''),$v))$year=(int)$v[1];
  $valid=$year!==null&&$year<=(int)date('Y');$historical=$valid&&$year<(int)$p['current_since'];
  $period=$historical?'historical':($valid?'recent_unverified':'unknown');$temporal=$manual['temporal']??array();
  if(($temporal['state']??'')==='historical'){$historical=true;$period='historical';}
  elseif(($temporal['state']??'')==='current'&&!$historical&&!empty($temporal['reason'])&&!empty($temporal['source_url']))$period='current_confirmed';
  $overview=$spatial['overview'];$detail=$category==='architectural_detail';
  $relevance=in_array($category,array('unknown','irrelevant'),true)?0:($overview?30:($detail?6:($spatial['residential']?20:22)));$perspective=$overview?25:($detail?3:($category==='unknown'||$category==='irrelevant'?0:12));
  $pixels=(int)($m['width']??0)*(int)($m['height']??0);$resolution=$pixels>=6000000?10:($pixels>=2000000?8:($pixels>=500000?5:($pixels>0?2:0)));
  $currency=$period==='current_confirmed'?10:($period==='recent_unverified'?7:($period==='historical'?1:0));
  $info=$overview?min(25,10+3*count($spatial['structure_hints'])):min(10,2*max(1,count($spatial['structure_hints'])));if($detail)$info=min(2,$info);
  $parts=array('relevance'=>array($relevance,30,$category),'perspective'=>array($perspective,25,'Metadatenperspektive; keine Bildanalyse'),'resolution'=>array($resolution,10,($m['width']??0).' × '.($m['height']??0)),'currency_source'=>array($currency,10,$period.'; Aufnahmejahr '.($valid?$year:'unbekannt')),'information'=>array($info,25,'Räumlicher Zusammenhang aus Metadaten: '.implode(', ',$spatial['structure_hints'])));
  $intrinsic=array_sum(array_column($parts,0));if($historical)$intrinsic=min(55,$intrinsic);if($detail)$intrinsic=min(30,$intrinsic);
  $reasons=array();if(in_array($identity['state'],array('wrong','unclear'),true))$reasons[]=$identity['state']==='wrong'?'Falscher Standort: '.implode(' ',$identity['conflicts']):'Standortidentität unklar; manuelle Prüfung erforderlich.';
  if($c['person_image'])$reasons[]='Personen-/Spielmotiv laut Metadaten.';if($c['subject_ambiguous']&&empty($manual['category'])&&empty($manual['spatial_types']))$reasons[]=$c['subject_warning'];if($category==='irrelevant')$reasons[]='Ungeeignetes Motiv.';
  $blocked=(bool)$reasons;$score=$blocked?0:$intrinsic;$detailEligible=$detail&&$score>=15;$unsuitable=$blocked||$category==='unknown'||($score<40&&!$detailEligible);
  if($category==='unknown')$reasons[]='Bildkategorie ungeklärt; manuelle Motivprüfung erforderlich.';elseif($score<40&&!$blocked&&!$detailEligible)$reasons[]='Zu geringer Perspektiv-/Informationswert für die Hauptauswahl.';
  // Architecture evidence is independent of capture age and legal/current-state approval.
  $architectureEligible=!$blocked&&$category!=='unknown'&&($relevance+$perspective+$resolution+$info>=($detail?15:35));
  $edition=in_array($category,array('stadium_exterior','stadium_interior'),true)?$category.'_'.($period==='historical'?'historical':($period==='current_confirmed'?'current':($period==='recent_unverified'?'recent_unverified':'unknown'))):$category;
  return ClubGroundReferenceReview::apply(array_replace($m,$c,array('category'=>$category,'edition'=>$edition,'identity'=>$identity,'quality'=>array('score'=>$score,'intrinsic_score'=>$intrinsic,'criteria'=>$parts,'method'=>'metadata_v1.3','gate'=>$unsuitable?'excluded':'candidate','caps'=>array('historical'=>$historical?55:null,'detail'=>$detail?30:null),'legal_clearance'=>false),'historical'=>$historical,'period'=>$period,'capture_year'=>$valid?$year:null,'current_state_confirmed'=>$period==='current_confirmed','distance_m'=>$identity['distance_m'],'architecture_eligible'=>$architectureEligible,'architecture_note'=>$architectureEligible?($historical?'Historische Architekturgrundlage; spätere Änderungen und heutiger Zustand separat prüfen.':'Architektur-/Raumbezug laut Metadaten; heutiger Zustand separat prüfen.'):'Keine geeignete Architekturgrundlage; Identität und Motiv prüfen.','unsuitable'=>$unsuitable,'exclusion_reasons'=>$reasons,'manual'=>$manual,'spatial'=>$spatial,'visual_analysis'=>ClubGroundVisualAnalysis::pending())));
 }
 /** Union exact identities across different metadata rows. Perspective clusters are separately labelled. */
 public static function groups(array $rows): array {
  $seen=array();$parents=array();$find=function($x)use(&$parents,&$find){return $parents[$x]===$x?$x:($parents[$x]=$find($parents[$x]));};
  foreach($rows as$i=>$r){$parents[$i]=$i;$m=$r['metadata'];$tokens=array();
   if(!empty($m['commons_page_id']))$tokens[]='commons:'.$m['commons_page_id'];
   if(!empty($m['image_url']))$tokens[]='url:'.$m['image_url'];
   foreach(array('sha1','content_sha256')as$k)if(!empty($m[$k]))$tokens[]=$k.':'.$m[$k];
   foreach($tokens as$t){if(isset($seen[$t]))$parents[$find($i)]=$find($seen[$t]);else $seen[$t]=$i;}
  }
  $sets=array();foreach($rows as$i=>$r)$sets[$find($i)][]=$i;
  foreach($sets as$members)if(count($members)>1){$ids=array_map(fn($i)=>(string)$rows[$i]['id'],$members);sort($ids);$key='exact-'.substr(hash('sha256',implode('|',$ids)),0,12);foreach($members as$i)$rows[$i]['metadata']['duplicate_group']=$key;}
  foreach($rows as&$r){$m=&$r['metadata'];$m['similarity_method']='metadata_perspective_only';$m['perspective_group']=!empty($m['features'])?$r['site_key'].':'.$m['category'].':'.($r['assigned_object']?:$r['proposed_object']?:'site'):null;}
  return $rows;
 }
 public static function coverage(array $site,array $rows): array {return ClubGroundSpatialReferences::report($site,$rows);}
}
