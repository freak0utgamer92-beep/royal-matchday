<?php
/** Read-only projected OSM working map. Does not create scenes, slots or inferred buildings. */
class ClubGroundTerrainFoundation {
 public static function build(array $site,array $elements,array $profiles,bool $complete): array {
  $objects=array();$counts=array();$lat0=(float)$site['latitude'];$lon0=(float)$site['longitude'];
  foreach($elements as$e){
   $t=$e['tags']??array();$key=$e['type'].'_'.$e['id'];$p=$profiles[$key]??array();
   $residential=in_array($t['building']??'',array('house','residential','apartments','detached','terrace'),true)||($p['club_use']??'')==='surrounding_residential';
   $review=$p['use_review']??array();$reviewed=!empty($review['source_url'])&&($review['state']??'')==='admin_confirmed';
   if($reviewed&&($review['value']??'')==='surrounding_residential')$residential=true;
   $confirmed=$reviewed&&($review['value']??'')==='club_building'&&!$residential;
   $club=$confirmed||(($p['club_use']??'')==='osm_club_name_evidence'&&!$reviewed);
   $layer=null;
   if(!empty($t['building'])&&$t['building']!=='no')$layer=$residential?'residential':($club?'club_buildings':'unverified_buildings');
   elseif(($t['leisure']??'')==='pitch')$layer='pitches';
   elseif(($t['amenity']??'')==='parking')$layer='parking';
   elseif(isset($t['highway']))$layer='roads';
   elseif(isset($t['barrier']))$layer='fences';
   elseif(isset($t['boundary'])||in_array($t['leisure']??'',array('sports_centre','stadium'),true))$layer='boundaries';
   elseif(isset($t['railway'])||isset($t['waterway'])||in_array($t['natural']??'',array('water','bay'),true))$layer='water_rail';
   elseif(isset($t['natural'])||in_array($t['landuse']??'',array('grass','meadow','forest','orchard','farmland','recreation_ground'),true)||in_array($t['leisure']??'',array('park','garden'),true))$layer='green';
   elseif(isset($t['landuse']))$layer='other_areas';
   if(!$layer)continue;
   $rings=array();if(($e['type']??'')==='relation'){foreach($e['members']??array()as$member)if(!empty($member['geometry']))$rings[]=$member['geometry'];}else{$g=ClubGroundResearchEvidence::geometry($e);if($g)$rings[]=$g;}
   $xy=array();foreach($rings as$ring){$points=array();foreach($ring as$v){if(!isset($v['lat'],$v['lon']))continue;$x=((float)$v['lon']-$lon0)*111320*cos(deg2rad($lat0));$y=($lat0-(float)$v['lat'])*111320;if(!is_finite($x)||!is_finite($y))continue;$points[]=array(round($x,2),round($y,2));}if($points)$xy[]=$points;}
   if(!$xy)continue;$flat=array_merge(...$xy);$xs=array_column($flat,0);$ys=array_column($flat,1);if(max($xs)<-600||min($xs)>600||max($ys)<-600||min($ys)>600)continue;
   $counts[$layer]=($counts[$layer]??0)+1;
   $objects[]=array('id'=>$key,'layer'=>$layer,'name'=>ClubGroundResearchEvidence::plain($t['name']??$key,200),'source_url'=>'https://www.openstreetmap.org/'.$e['type'].'/'.$e['id'],'rings'=>$xy,'tags'=>$t,'footprint'=>$p['footprint']??null,'review_id'=>$p['review_id']??null,'use_review'=>$review,'club_use'=>$residential?'surrounding_residential':($confirmed?'admin_confirmed_club_use':($club?'osm_name_evidence_unverified':'unverified')),'ownership_confirmed'=>false,'expansion_slot'=>false,'geometry_method'=>'existing_osm_coordinates_projected_to_local_metres','relation_note'=>($e['type']??'')==='relation'?'OSM-Mitglieder getrennt dargestellt; keine erfundenen Verbindungssegmente.':'');
  }
  return array('site_key'=>$site['key'],'site_name'=>$site['name'],'origin'=>array('latitude'=>$lat0,'longitude'=>$lon0),'view_box'=>array(-620,-620,1240,1240),'units'=>'metres','north_up'=>true,'complete'=>$complete,'objects'=>$objects,'counts'=>$counts,'read_only'=>true,'network_requests'=>0,'note'=>'Vorhandene OSM-Geometrien, keine Vermessung oder bestätigte Grundstücksgrenze. Vereinsnutzung und Architektur sind separat zu prüfen. Unbekannte Gebäude bleiben ungeklärt; Wohnhäuser sind Umgebung und keine Ausbauslots. Ohne Höhenbeleg wird keine Geländehöhe erfunden.');
 }
}
