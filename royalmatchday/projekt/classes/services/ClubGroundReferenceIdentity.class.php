<?php
/** Identity evidence is independent of image quality and of previous automatic building proposals. */
class ClubGroundReferenceIdentity {
 public static function contains(string $text,string $value): bool {
  $value=ClubGroundLocationResolver::text($value);return mb_strlen($value)>=3&&str_contains(' '.$text.' ',' '.$value.' ');
 }
 public static function inspect(array $m,array $site,array $manual=array()): array {
  $p=ClubGroundReferenceQuality::config($site);$primary=ClubGroundLocationResolver::text(($m['title']??'').' '.($m['description']??''));$cats=ClubGroundLocationResolver::text($m['categories']??'');
  $aliases=array_values(array_unique(array_merge(array($site['name']),$p['aliases']??array())));$cities=array_filter(array_merge(array($site['city']??''),$p['city_aliases']??array()));
  $name=false;$categoryName=false;foreach($aliases as$a){$name=$name||self::contains($primary,$a);$categoryName=$categoryName||self::contains($cats,$a);}
  $city=false;foreach($cities as$c)$city=$city||self::contains($primary.' '.$cats,$c);
  $distance=null;$near=false;$reasons=array();$conflicts=array();
  if(isset($m['latitude'],$m['longitude'],$site['latitude'],$site['longitude'])&&is_numeric($m['latitude'])&&is_numeric($m['longitude'])&&abs((float)$m['latitude'])<=90&&abs((float)$m['longitude'])<=180){$distance=ClubGroundResearchEvidence::distance((float)$site['latitude'],(float)$site['longitude'],(float)$m['latitude'],(float)$m['longitude']);$near=$distance<=(float)$p['radius_m'];if(!$near)$conflicts[]='Kamerakoordinate '.round($distance).' m vom Zielstandort entfernt.';else $reasons[]='Kamerakoordinate im Standortumfeld; kein Gebäudenachweis.';}
  if($name)$reasons[]='Standort-/Aliasname in Titel oder Beschreibung.';if($city)$reasons[]='Erwartete Stadt in Metadaten.';if($categoryName)$reasons[]='Commons-Kategorie mit Standortbezug (nur ergänzend).';
  foreach($p['foreign_names']??array()as$foreign)if(self::contains($primary,$foreign))$conflicts[]='Abweichender Standort/Verein: '.$foreign;
  foreach($p['foreign_cities']??array()as$foreign)if(self::contains($primary,$foreign))$conflicts[]='Abweichende Stadt: '.$foreign;
  foreach($site['_identity_context']??array()as$other){if(($other['key']??'')===($site['key']??'')||($other['name']??'')===$site['name'])continue;if(self::contains($primary,$other['name']))$conflicts[]='Anderer recherchierter Standort genannt: '.$other['name'];}
  foreach(array('location_city'=>$cities,'location_country'=>array_merge(array($site['country']??''),$p['country_aliases']??array()))as$field=>$expected){$value=ClubGroundLocationResolver::text($m[$field]??'');$expected=array_values(array_filter(array_map(fn($v)=>ClubGroundLocationResolver::text($v),$expected)));if($value&&$expected&&!in_array($value,$expected,true))$conflicts[]='Quellenangabe '.$field.' widerspricht dem Ziel: '.$m[$field];}
  // A distinctive foreign stadium in the main caption cannot be rescued by broad Commons categories.
  $title=ClubGroundResearchEvidence::plain($m['title']??'',500);$title=preg_replace('~^File:|\.(?:jpe?g|png|webp|tiff?)$~iu','',$title);
  preg_match_all('~\b[\pL-]+(?:stadion|stadium)\b|\b(?:[\p{Lu}][\pL\d-]+\s+){1,2}(?:Arena|Stadium|Stadion)\b~u',$title,$venues);
  foreach($venues[0]as$v){$v=ClubGroundLocationResolver::text($v);$expected=false;foreach($aliases as$a){$a=ClubGroundLocationResolver::text($a);if(self::contains($v,$a)||self::contains($a,$v)||self::contains($a,str_replace(array(' stadium',' stadion',' arena'),'',$v)))$expected=true;}if(self::contains(ClubGroundLocationResolver::text($site['club_name']??''),str_replace(array(' stadium',' stadion',' arena'),'',$v)))$expected=true;if(!$expected)$conflicts[]='Titel benennt ein anderes Stadion: '.$v;}
  if($cities&&preg_match('~(?:Straße|Strasse|street)(?:,\s*|\s+(?:in|aus|at)\s+)([\p{Lu}][\pL-]+)~u',$title,$place)){ $placeNorm=ClubGroundLocationResolver::text($place[1]);$expected=false;foreach($cities as$c)if(self::contains(ClubGroundLocationResolver::text($c),$placeNorm))$expected=true;if(!$expected&&!in_array($placeNorm,array('jpg','png','file'),true))$conflicts[]='Straßenmotiv nennt einen anderen Ort: '.$place[1];}
  $osmExact=!empty($m['source_osm_url'])&&($m['source_osm_url']===($site['source_url']??''));if($osmExact)$reasons[]='Unabhängig überlieferte OSM-Objektidentität stimmt überein.';
  $state=$conflicts?'wrong':(($name&&($city||$near||$osmExact))?'probable':'unclear');if(!$conflicts&&$name&&$near&&$osmExact)$state='confirmed';
  $review=$manual['identity']??array();if(!$conflicts&&($review['state']??'')==='confirmed'&&!empty($review['reason'])&&!empty($review['source_url'])){$state='confirmed';$reasons[]='Administrativ geprüft: '.$review['reason'];}elseif(($review['state']??'')==='wrong'){$state='wrong';$conflicts[]='Administrativ ausgeschlossen: '.($review['reason']??'');}elseif(($review['state']??'')==='unclear'&&!$conflicts)$state='unclear';
  if(!$reasons)$reasons[]='Keine belastbare Standortidentität; Suchtreffer und Gebäudevermutung sind kein Nachweis.';
  return array('state'=>$state,'reasons'=>array_values(array_unique($reasons)),'conflicts'=>array_values(array_unique($conflicts)),'distance_m'=>$distance,'name_evidence'=>$name,'city_evidence'=>$city,'category_evidence'=>$categoryName,'manual_review_required'=>$state!=='confirmed','hard_conflict'=>(bool)$conflicts,'method'=>'identity_metadata_v1.2','visual_verification'=>false);
 }
}
