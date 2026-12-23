<?php
/** Explicit metadata evidence. Nothing in this class performs pixel-level image recognition. */
class ClubGroundResearchEvidence {
 public static function plain($s,int $length=1800): string {return mb_substr(trim(html_entity_decode(strip_tags((string)$s),ENT_QUOTES|ENT_HTML5,'UTF-8')),0,$length);}
 public static function distance(float $a,float $b,float $c,float $d): float {return hypot(($a-$c)*111320,($b-$d)*111320*cos(deg2rad(($a+$c)/2)));}
 public static function geometry(array $e): array {
  if(($e['type']??'')==='node')return isset($e['lat'],$e['lon'])?array(array('lat'=>$e['lat'],'lon'=>$e['lon'])):array();
  if(isset($e['geometry']))return $e['geometry'];
  $out=array();foreach($e['members']??array()as$m)if(($m['role']??'outer')!=='inner')foreach($m['geometry']??array()as$p)$out[]=$p;
  return $out;
 }
 public static function profile(array $e,array $site,array $context): array {
  $points=self::geometry($e);$lat=array_column($points,'lat');$lon=array_column($points,'lon');
  if(!$lat||!$lon)throw new InvalidArgumentException('Gebäude ohne geografische Kontur.');
  $clat=(min($lat)+max($lat))/2;$clon=(min($lon)+max($lon))/2;$url='https://www.openstreetmap.org/'.$e['type'].'/'.$e['id'];$tags=$e['tags']??array();
  $features=array();foreach(array('building'=>'building_type','roof:shape'=>'roof_shape','roof:material'=>'roof_material','roof:colour'=>'roof_colour','building:material'=>'facade_material','building:colour'=>'facade_colour','building:levels'=>'levels','height'=>'height_m','ele'=>'ground_elevation_m','entrance'=>'entrance')as$tag=>$name)
   $features[$name]=array('value'=>$tags[$tag]??null,'source_url'=>isset($tags[$tag])?$url:'','state'=>isset($tags[$tag])?'source_reported':'unknown','method'=>'osm_tag');
  $angle=null;$longest=0;$area=0;$xy=array();foreach($points as$p)$xy[]=array(($p['lon']-$clon)*111320*cos(deg2rad($clat)),($p['lat']-$clat)*111320);
  for($i=1;$i<count($xy);$i++){$dx=$xy[$i][0]-$xy[$i-1][0];$dy=$xy[$i][1]-$xy[$i-1][1];$length=hypot($dx,$dy);if($length>$longest){$longest=$length;$angle=fmod(rad2deg(atan2($dy,$dx))+360,180);}$area+=$xy[$i-1][0]*$xy[$i][1]-$xy[$i][0]*$xy[$i-1][1];}
  $near=array();foreach($context as$item){$t=$item['tags']??array();if(!isset($t['highway'])&&!isset($t['bridge'])&&!isset($t['incline'])&&!isset($t['ele']))continue;$g=self::geometry($item);if(!$g)continue;$dist=INF;foreach($g as$p)$dist=min($dist,self::distance($clat,$clon,(float)$p['lat'],(float)$p['lon']));if($dist>150)continue;$near[]=array('osm'=>$item['type'].'/'.$item['id'],'source_url'=>'https://www.openstreetmap.org/'.$item['type'].'/'.$item['id'],'distance_m'=>round($dist),'tags'=>$t);}
  usort($near,fn($a,$b)=>$a['distance_m']<=>$b['distance_m']);
  return array('object_key'=>$e['type'].'_'.$e['id'],'name'=>self::plain($tags['name']??'Gebäude '.$e['type'].'/'.$e['id'],200),'site_name'=>$site['name'],
   'source_url'=>$url,'latitude'=>$clat,'longitude'=>$clon,'geometry'=>$points,'tags'=>$tags,'features'=>$features,
   'footprint'=>array('method'=>'derived_from_osm_outline','area_m2_approx'=>round(abs($area/2)),'longest_edge_bearing_deg'=>$angle,'width_m'=>round((max($lon)-min($lon))*111320*cos(deg2rad($clat))),'depth_m'=>round((max($lat)-min($lat))*111320)),
   'nearby_infrastructure'=>array_slice($near,0,12),'available_perspectives'=>array(),'image_analysis'=>'not_performed','confirmed_architecture'=>false,
   'missing'=>array('Individueller visueller Referenzvergleich','Gesicherte Fenster-/Türanordnung','Vollständige Dach-/Fassadendetails','Geprüfte Höhenwirkung / Plattform und Rampen'));
 }
 public static function allowedUrl(string $url,array $hosts): bool {$p=parse_url($url);return $p&&($p['scheme']??'')==='https'&&!isset($p['user'])&&!isset($p['pass'])&&!isset($p['port'])&&in_array($p['host']??'',$hosts,true)&&!preg_match('/[\x00-\x20<>]/u',$url);}
 public static function normalize(array $json,array $pageHosts=array('commons.wikimedia.org'),array $imageHosts=array('upload.wikimedia.org')): array {
  $out=array();foreach($json['query']['pages']??array()as$page){$i=$page['imageinfo'][0]??array();$ext=$i['extmetadata']??array();$plain=fn($k)=>self::plain($ext[$k]['value']??'');
   $url=(string)($i['descriptionurl']??'');$image=(string)($i['url']??'');$thumb=(string)($i['thumburl']??'');
   if(!self::allowedUrl($url,$pageHosts)||!self::allowedUrl($image,$imageHosts))continue;
   if(!preg_match('/\.(jpe?g|png|webp|tiff?)$/i',parse_url($image,PHP_URL_PATH)??'')||min((int)($i['width']??0),(int)($i['height']??0))<300)continue;
   $license=$plain('LicenseShortName');$free=(bool)preg_match('/^(CC BY(?:-SA)? [0-9.]+|CC0|Public domain|PD)$/i',$license);
   $title=self::plain($page['title']??'',500);$desc=$plain('ImageDescription');$categories=trim($plain('Categories').' '.implode(' ',array_column($page['categories']??array(),'title')));$text=mb_strtolower($title.' '.$desc.' '.$categories);
   $types=array();foreach(array('aerial'=>'/aerial|luftbild|luftaufnahme|bird.?s.eye|von oben/iu','entrance'=>'/entrance|eingang|hauptportal/iu','roof'=>'/roof|dach/iu','facade'=>'/facade|façade|fassade|front view/iu','training'=>'/training|trainings|pitch|spielfeld/iu','stadium'=>'/stadium|stadion|arena/iu','administration'=>'/headquarter|office|geschaft|geschäft|main buil|hauptgebäude/iu')as$key=>$pattern)if(preg_match($pattern,$text))$types[]=$key;
   $person=ClubGroundReferenceQuality::classify(array('title'=>$title,'description'=>$desc,'categories'=>$categories))['person_image'];
   $coord=$page['coordinates'][0]??null;
   $out[]=array('commons_page_id'=>(int)($page['pageid']??0),'structured_data'=>$page['entityterms']??array(),'title'=>$title,'description'=>$desc,'categories'=>$categories,'source_url'=>$url,'image_url'=>$image,'thumbnail_url'=>self::allowedUrl($thumb,in_array('upload.wikimedia.org',$imageHosts,true)?array_merge($imageHosts,array('thumb.wikimedia.org')):$imageHosts)?$thumb:'',
    'license'=>$license,'license_url'=>$plain('LicenseUrl'),'artist'=>$plain('Artist'),'credit'=>$plain('Credit'),'usage_terms'=>$plain('UsageTerms'),
    'captured_at'=>$plain('DateTimeOriginal'),'restrictions'=>$plain('Restrictions'),'rights_status'=>$free?'declared_free_review_required':'unclear','width'=>(int)$i['width'],'height'=>(int)$i['height'],'sha1'=>(string)($i['sha1']??''),
    'latitude'=>is_numeric($coord['lat']??null)?(float)$coord['lat']:null,'longitude'=>is_numeric($coord['lon']??null)?(float)$coord['lon']:null,
    'coordinate_note'=>'Bild-/Kamerakoordinate ist kein Gebäudegrundriss.','image_types'=>$types?:array('unknown'),'classification_method'=>'text_metadata_not_image_analysis','person_image'=>$person);
  }return $out;
 }
 public static function match(array $ref,array $site,array $profiles): array {
  $identity=$ref['identity']??ClubGroundReferenceIdentity::inspect($ref,$site);if(!in_array($identity['state'],array('confirmed','probable'),true))return array('object'=>'','state'=>$identity['state']==='wrong'?'irrelevant':'needs_review','reason'=>implode(' ',array_merge($identity['reasons'],$identity['conflicts'])),'distance_m'=>$identity['distance_m']);
  if(!empty($ref['spatial']['residential']))return array('object'=>'','state'=>'site_candidate','reason'=>'Wohngebäude der Umgebung; keine Vereinsgebäude-Zuordnung.','distance_m'=>$identity['distance_m']);
  $text=ClubGroundLocationResolver::text($ref['title'].' '.$ref['description'].' '.$ref['categories']);$siteText=ClubGroundLocationResolver::text($site['name']);
  $nameMatch=$siteText!==''&&str_contains($text,$siteText);foreach(ClubGroundReferenceQuality::config($site)['aliases']as$alias){$alias=ClubGroundLocationResolver::text($alias);if(mb_strlen($alias)>=4&&str_contains($text,$alias))$nameMatch=true;}
  $distance=$ref['latitude']!==null?self::distance($site['latitude'],$site['longitude'],$ref['latitude'],$ref['longitude']):null;
  if($ref['person_image']||($distance!==null&&$distance>1800))return array('object'=>'','state'=>'irrelevant','reason'=>'Personenmotiv oder außerhalb des Standortumfelds.','distance_m'=>$distance);
  $scores=array();foreach($profiles as$p){$tags=$p['tags'];$name=ClubGroundLocationResolver::text($p['name']);$score=0;$why=array();
   $tokens=array_values(array_filter(explode(' ',$name),fn($t)=>mb_strlen($t)>3&&!in_array($t,array('gebaude','building','stadium','stadion'),true)));
   $hits=0;foreach($tokens as$t)if(str_contains($text,$t))$hits++;
   $clubTokens=explode(' ',ClubGroundLocationResolver::text($site['club_name']??''));$distinctive=array_diff($tokens,$clubTokens,array_merge(explode(' ',ClubGroundLocationResolver::text($site['city']??'')),array('football','club')));if(count($tokens)>=2&&$hits===count($tokens)&&$distinctive){$score+=65;$why[]='Individueller Gebäudename in Fotometadaten';}
   if(($tags['building']??'')==='stadium'&&in_array('stadium',$ref['image_types'],true)&&preg_match('/stadium|stadion|arena/iu',$ref['title'].' '.$ref['description'])&&$nameMatch){$score+=65;$why[]='Stadionmotiv und Standortname';}
   $club=ClubGroundLocationResolver::text($tags['name']??'');
   if(in_array('administration',$ref['image_types'],true)&&(count(array_intersect($tokens,$clubTokens))>=2||preg_match('/headquarter|geschaftsstelle|office/',$club))&&($nameMatch||($distance!==null&&$distance<300))){$score+=65;$why[]='Verwaltungs-/Eingangsmotiv, Vereinsgebäude und Ortsbezug';}
   if($distance!==null){$near=self::distance($p['latitude'],$p['longitude'],$ref['latitude'],$ref['longitude']);if($near<350){$score+=20;$why[]='Kamerakoordinate im Gebäudeumfeld';}elseif($near>900)$score-=80;}
   if($score>=65&&$p['source_url']===($site['source_url']??'')){$score+=30;$why[]='OSM-Identität des zugeordneten Standorts';}if($score>=65)$scores[]=array('object'=>$p['object_key'],'score'=>$score,'reason'=>implode('; ',$why));
  }
  usort($scores,fn($a,$b)=>$b['score']<=>$a['score']);
  if($scores&&(!isset($scores[1])||$scores[0]['score']-$scores[1]['score']>=15))return $scores[0]+array('state'=>'building_proposal','distance_m'=>$distance,'note'=>'Metadatenzuordnung; Motiv und Originalarchitektur nicht automatisch bestätigt.');
  return array('object'=>'','state'=>$scores?'ambiguous':(($nameMatch||($distance!==null&&$distance<1000))?'site_candidate':'needs_review'),'reason'=>$scores?'Mehrere plausible Gebäude.':'Nur Standortbezug oder unzureichende Einzelgebäudeevidenz.','distance_m'=>$distance);
 }
}
