<?php
/** Universal, read-only job preparation. Existing worlds and immutable sources are authoritative. */
final class ClubGroundWorldGenerator {
 private mysqli $c;
 public function __construct($db){$this->c=$db->connection;}
 private function rows(string $sql,array $args=[]):array{$s=$this->c->prepare($sql);if($args){$v=array_values($args);$s->bind_param(str_repeat('s',count($v)),...$v);}$s->execute();return $s->get_result()->fetch_all(MYSQLI_ASSOC);}
 public function prepare(int $team,?array $world,?array $view):array{
  $club=$this->rows('SELECT * FROM verein WHERE id=?',[$team])[0]??null;if(!$club)throw new InvalidArgumentException('Verein nicht vorhanden.');
  $identity=array_intersect_key($club,array_flip(['id','name','stadt','land','color_primary','color_secondary','colors_raw']));$identity['id']=(int)$club['id'];$identity['stadium']=null;
  if(!empty($club['stadion_id']))$identity['stadium']=$this->rows('SELECT * FROM stadion WHERE id=?',[$club['stadion_id']])[0]??null;
  if(is_array($identity['stadium']))$identity['stadium']=array_intersect_key($identity['stadium'],array_flip(['id','name','ort','stadt','land','plaetze','capacity','kapazitaet','erbauung']));
  $editor=new ClubGroundEditorService((object)['connection'=>$this->c]);
  $sites=$editor->siteCatalog($team);$regions=[];$missing=[];
  if(!$view)$missing[]='Noch keine quellengebundene Masterkarte: Bildvorschau möglich, Übernahme/Veröffentlichung bleibt bis zur eindeutigen Standortbindung gesperrt.';
  foreach($view['regions']??[] as $r){$objects=[];$routes=[];foreach($r['views'] as $s){foreach($s['scene']['objects']??[] as $o){$objects[]=['id'=>$o['id'],'source_id'=>$s['source_id'],'type'=>'object','name'=>$o['name']??$o['id'],'kind'=>$o['kind'],'x'=>$o['x'],'y'=>$o['y'],'width'=>$o['width'],'height'=>$o['height'],'rotation'=>$o['rotation']??0,'points'=>$o['points']??[],'geo'=>$o['geo']??null];}foreach($s['scene']['routes']??[] as $route)$routes[]=$route;}
   $regions[]=['id'=>$r['id'],'name'=>$r['name'],'canonical_site_id'=>$r['canonical_site_id'],'meta'=>$r['meta'],'source_canvas'=>$r['views'][0]['scene']['canvas'],'objects'=>$objects,'routes'=>$routes];
  }
  $facilityBindings=$world['document']['facility_bindings']??[];
  if(!$view&&!$world){
   [$regions,$facilityBindings]=$this->existingSiteGeometry($editor,$team);
  }
  $investments=$this->rows('SELECT * FROM buildings_of_team WHERE team_id=?',[$team]);$catalog=array_map(static fn($b)=>array_intersect_key($b,array_flip(['id','name','infra_area','infra_level','costs','construction_time_days'])),$this->rows('SELECT * FROM stadiumbuilding ORDER BY id LIMIT 2000'));$research=['ready'=>false];
  try{$service=new ClubGroundResearchService((object)['connection'=>$this->c]);if($service->ready()){$raw=$service->view($team);$research=['ready'=>true,'status'=>$raw['job']['status']??'not_started','sites'=>$raw['job']['state']['sources']??[],'references'=>array_map(static fn($r)=>array_intersect_key($r,array_flip(['id','site_key','title','source_url','license','license_url','effective_approved','approval_scope'])),$raw['references']??[])];}}catch(mysqli_sql_exception $e){if($e->getCode()!==1146)throw $e;$missing[]='Recherchetabellen fehlen; bestehende Migrationsverwaltung prüfen.';}
  foreach(['color_primary','color_secondary'] as $k)if(!preg_match('/^#[a-fA-F0-9]{6}$/D',(string)($identity[$k]??''))){$identity[$k]=null;$missing[]='Vereinsfarbe '.$k.' nicht belegt.';}
  if(!$regions)$missing[]='Keine bestätigten Gebäudekonturen vorhanden; Erkennungsergebnisse erhalten vorerst keine sicheren Gebäude-IDs.';
  $targets=[];foreach($view['regions']??[] as $r)foreach($r['views'] as $source)foreach(['object'=>'objects','slot'=>'slots','hotspot'=>'hotspots'] as $type=>$list){$items=$type==='hotspot'?($source['scene']['artwork_map']['hotspots']??[]):($source['scene'][$list]??[]);foreach($items as $item){$category=['building'=>'building','training'=>'pitch','road'=>'road','vegetation'=>'green'][$item['kind']??'']??null;foreach($world['document']['facility_bindings']??[] as $facility)if($facility['region_id']===$r['id']&&$facility['primary']['source_id']===$source['source_id']&&$facility['primary']['type']===$type&&$facility['primary']['id']===$item['id']&&$facility['key']==='STADIUM')$category='stadium';$targets[]=['region_id'=>$r['id'],'source_id'=>$source['source_id'],'type'=>$type,'target_id'=>$item['id'],'name'=>$item['name']??$item['id'],'category'=>$category,'locked'=>$type==='slot'&&(empty($item['reviewed'])||empty($item['released'])),'building_ids'=>$item['building_ids']??[]];}}
  if(!$world&&!$view)foreach($facilityBindings as $binding){
   $target=$binding['primary'];
   $targets[]=['region_id'=>$binding['region_id'],'source_id'=>$target['source_id'],'type'=>'object',
    'target_id'=>$target['id'],'name'=>$identity['stadium']['name']??'Stadion','category'=>'stadium',
    'locked'=>false,'building_ids'=>[],'facility_key'=>'STADIUM'];
  }
  if(!$world&&!$view)foreach($regions as $region)foreach($region['slots'] as $slot){
   $targets[]=['region_id'=>$region['id'],'source_id'=>$region['source_id'],'type'=>'slot',
    'target_id'=>$slot['id'],'name'=>$slot['name'],'category'=>null,
    'locked'=>!$slot['reviewed']||!$slot['released'],'building_ids'=>$slot['building_ids']];
  }
  $job=['schema_version'=>1,'analysis_version'=>1,'targets'=>$targets,'team_id'=>$team,'world_id'=>(int)($world['id']??0),'edit_version'=>(int)($world['edit_version']??0),'club'=>$identity,'sites'=>$sites,'regions'=>$regions,'facility_bindings'=>$facilityBindings,'investments'=>$investments,'catalog'=>$catalog,'research'=>$research,'missing'=>$missing,'layout_notice'=>'Fiktive geografische Zusammenführung; keine maßstabsgetreue reale Gesamtgeografie.','publication'=>'private_pending_review','image'=>['width'=>1024,'height'=>576]];
  if(isset($world['document']['composition']['master'])){$m=$world['document']['composition']['master'];$job['reference_asset']=['asset_id'=>$m['asset_id'],'sha256'=>$m['sha256']];}
  if(isset($world['document']['composition']['master'])){$m=$world['document']['composition']['master'];$image=$view['visual']['master']['image'];$job['reference_layout']=['width'=>(int)$image['width'],'height'=>(int)$image['height'],'regions'=>array_map(fn($r)=>array_intersect_key($r,array_flip(['region_id','frame','boundary'])),$m['regions'])];foreach($job['targets'] as &$target){$target['anchor']=null;$target['facility_key']=null;foreach($world['document']['facility_bindings'] as $facility)if($facility['region_id']===$target['region_id'])foreach([$facility['primary'],...$facility['aliases']] as $alias)if($alias['source_id']===$target['source_id']&&$alias['type']===$target['type']&&$alias['id']===$target['target_id'])$target['facility_key']=$facility['key'];foreach($m['markers'] as $marker)if($marker['region_id']===$target['region_id']&&$marker['source_id']===$target['source_id']&&$marker['type']===$target['type']&&$marker['target_id']===$target['target_id']&&$marker['points']){$frame=array_values(array_filter($m['regions'],fn($r)=>$r['region_id']===$target['region_id']))[0]['frame'];$target['anchor']=array_map(fn($p)=>['x'=>($frame['x']+$p['x']*$frame['width'])/$image['width'],'y'=>($frame['y']+$p['y']*$frame['height'])/$image['height']],$marker['points']);}foreach($m['recognition']['items']??[] as $d)if(($d['binding']??null)!==null&&$d['binding']['region_id']===$target['region_id']&&$d['binding']['source_id']===$target['source_id']&&$d['binding']['type']===$target['type']&&$d['binding']['target_id']===$target['target_id'])$target['category']??=$d['category'];}unset($target);}
  $this->addVerifiedSourceEvidence($job,$view);
  $job['context_sha256']=ClubGroundWorldVisual::signature(array_diff_key($job,['research'=>true,'missing'=>true]));return $job;
 }
 private function existingSiteGeometry(ClubGroundEditorService $editor,int $team): array {
  $regions=[];$stadiums=[];
  foreach($editor->published($team) as $site){
   $scene=$site['scene'];
   if(empty($scene['objects'])||empty($scene['canvas']))continue;
   $siteId=(int)$site['id'];
   $regionId='site_'.$siteId;
   $sourceId='published_'.(int)$site['published_revision_id'];
   $roles=array_column($scene['generator']['sources']??[],'role');
   $logical=($scene['generator']['composition']??'')==='logical';
   if($logical&&count($roles)!==1)continue;
   $role=$logical?$roles[0]:null;
   $objects=[];
   $facilities=array_column($scene['generator']['facilities']??[],'slot_key','object_id');
   foreach($scene['objects'] as $object){
    if(empty($object['geo'])||($role!==null&&!str_starts_with($object['id'],'auto_'.$role.'_')))continue;
    $objects[]=array_intersect_key($object,array_flip(['id','name','kind','x','y','width','height','rotation','points','geo']))
     +['source_id'=>$sourceId,'type'=>'object'];
    if(($object['geo']['tags']['leisure']??null)==='stadium'&&($facilities[$object['id']]??null)==='STADIUM'){
     $stadiums[]=['key'=>'STADIUM','region_id'=>$regionId,
      'primary'=>['source_id'=>$sourceId,'type'=>'object','id'=>$object['id']],'aliases'=>[]];
    }
   }
   if($objects)$regions[]=['id'=>$regionId,'name'=>$scene['meta']['name'],'canonical_site_id'=>$siteId,
    'revision_id'=>(int)$site['published_revision_id'],'source_id'=>$sourceId,'lineage_role'=>$role,
    'meta'=>$scene['meta'],'source_canvas'=>$scene['canvas'],'objects'=>$objects,'slots'=>$scene['slots']??[],'routes'=>[]];
  }
  return [$regions,count($stadiums)===1?$stadiums:[]];
 }
 private function addVerifiedSourceEvidence(array &$job,?array $view): void {
  $master=$view['document']['composition']['master']??[];
  $reviewedMarkers=[];
  foreach($master['markers']??[] as $marker){
   if($marker['type']==='hotspot'&&$marker['review']['confirmed']&&!empty($marker['points'])){
    $reviewedMarkers[$marker['region_id'].'/'.$marker['source_id'].'/'.$marker['target_id']]=true;
   }
  }
  $sourceReferences=[];
  foreach($view['document']['regions']??[] as $region)foreach($region['sources'] as $source){
   $sourceReferences[$region['id'].'/'.$source['id'].'/']=$source['selection']['references'];
  }
  $hotspots=[];$slots=[];$reviewedPlots=[];$architecture=[];
  foreach($view['regions']??[] as $region)foreach($region['views'] as $source){
   $scene=$source['scene'];$sourceKey=$region['id'].'/'.$source['source_id'].'/';
   $profile=$scene['architecture_profile']??[];
   if(!empty($profile['enabled'])&&!empty($profile['admin_confirmed'])&&($profile['certainty']??null)==='documented'){
    $selectedReferences=$sourceReferences[$sourceKey]??[];
    $references=array_values(array_intersect($profile['reference_ids']??[],$selectedReferences));
    $features=array_filter(array_intersect_key($profile['features']??[],array_flip(['shape','proportions','roof','facade','openings','entrances','placement'])));
    if($references&&$features)$architecture[]=['region_id'=>$region['id'],'source_id'=>$source['source_id'],'name'=>$region['name'],'reference_ids'=>$references,'features'=>$features];
   }
   foreach($scene['slots']??[] as $slot){
    if(empty($slot['slot_key']))continue;
    $targetKey=$sourceKey.$slot['id'];
    $slots[$targetKey]=$slot['slot_key'];
    $plot=$this->reviewedPlotOnMaster($slot,$scene,$master);
    if($plot)$reviewedPlots[$targetKey]=$plot;
   }
   foreach($scene['artwork_map']['hotspots']??[] as $spot){
    if(!empty($spot['reviewed'])&&!empty($spot['slot_key'])&&isset($reviewedMarkers[$sourceKey.$spot['id']])){
     $hotspots[$region['id'].'/'.$spot['slot_key']][]=[$source['source_id'],$spot['id']];
    }
   }
  }
  if($architecture)$job['documented_architecture']=$architecture;
  foreach($view['living_sources']??[] as $source){
   $map=$source['map'];
   if(empty($map['reviewed'])||empty($map['rights_confirmed']))continue;
   foreach($source['routes'] as $route){
    if(count($job['verified_walkways']??[])>=24)break 2;
    if($route['type']!=='visitor'||empty($route['reviewed'])||empty($route['enabled']))continue;
    $points=array_map(static fn($p)=>[
      'x'=>($p['x']-$map['x'])/$map['width'],'y'=>($p['y']-$map['y'])/$map['height'],
    ],$route['points']);
    if(array_filter($points,static fn($p)=>$p['x']<0||$p['x']>1||$p['y']<0||$p['y']>1))continue;
    $job['verified_walkways'][]=[
      'points'=>$points,'duration'=>$route['duration'],'count'=>$route['count'],'matchday_count'=>$route['matchday_count'],
      'direction'=>$route['direction']==='alternate'?'both':$route['direction'],'matchday_only'=>$route['matchday_only'],
    ];
   }
  }
  foreach($job['targets'] as &$target){
   if($target['type']!=='slot'||!empty($target['anchor']))continue;
   $targetKey=$target['region_id'].'/'.$target['source_id'].'/'.$target['target_id'];
   $slotKey=$slots[$targetKey]??null;
   if(isset($reviewedPlots[$targetKey]))$target['reviewed_plot']=$reviewedPlots[$targetKey];
   if($slotKey==='HOTEL'){
    $target['requires_free_plot']=true;
    continue;
   }
   $options=$hotspots[$target['region_id'].'/'.$slotKey]??[];
   if(count($options)===1){
    [$sourceId,$hotspotId]=$options[0];
    $target['verified_hotspot']=['region_id'=>$target['region_id'],'source_id'=>$sourceId,'type'=>'hotspot','target_id'=>$hotspotId];
   }
  }
  unset($target);
 }
 private function reviewedPlotOnMaster(array $slot,array $scene,array $master): ?array {
  $map=$scene['artwork_map']??[];
  if(empty($slot['reviewed'])||($slot['decision']??'')!=='approved'||empty($map['reviewed'])
      ||empty($map['rights_confirmed'])||!isset($master['asset_id'])||$map['asset_id']!==$master['asset_id'])return null;
  // Slot and artwork share the same pinned image. A different drawing has no pixel correspondence.
  $x=$slot['x']+$slot['width']/2;
  $y=$slot['y']+$slot['height']/2;
  $angle=deg2rad($slot['rotation']??0);
  $points=[];
  foreach([[-1,-1],[1,-1],[1,1],[-1,1]] as [$u,$v]){
   $dx=$u*$slot['width']/2;
   $dy=$v*$slot['height']/2;
   $px=($x+$dx*cos($angle)-$dy*sin($angle)-$map['x'])/$map['width'];
   $py=($y+$dx*sin($angle)+$dy*cos($angle)-$map['y'])/$map['height'];
   if($px<0||$px>1||$py<0||$py>1)return null;
   $points[]=['x'=>$px,'y'=>$py];
  }
  return $points;
 }
 public static function validateResult(array $result,array $job):void{
  foreach(['schema_version','team_id','world_id','edit_version','context_sha256'] as $k)if(($result[$k]??null)!==$job[$k])throw new InvalidArgumentException('Generatorergebnis gehört nicht zum aktuellen Vereins-/Quellenstand.');
  if(($result['publication']??'')!=='private_pending_review'||!is_array($result['receipt']??null)||!preg_match('/^[a-f0-9-]{36}$/D',(string)($result['receipt']['prompt_id']??''))||($result['receipt']['provider']??'')!=='local_comfyui')throw new InvalidArgumentException('Tatsächlicher lokaler Generierungsnachweis fehlt.');
  if(array_key_exists('workflow_model',$result['receipt'])&&!in_array($result['receipt']['workflow_model'],['qwen_image_2.1','z_image_turbo'],true))throw new InvalidArgumentException('Unbekanntes lokales Bildmodell.');
  $quality=$result['quality']??null;if(!is_array($quality)||!in_array($quality['status']??'', ['manual_review_required','rejected'],true))throw new InvalidArgumentException('Qualitätsprüfung fehlt.');if($quality['status']==='rejected')throw new InvalidArgumentException('Generierung durch Qualitätsprüfung gesperrt: '.implode(' ',array_slice($quality['reasons']??[],0,5)));
  if(($quality['stadium_candidates']??null)!==1)throw new InvalidArgumentException('Genau ein plausibles Stadion muss nachgewiesen sein.');
  $bytes=base64_decode($result['png_base64']??'',true);$info=$bytes===false?false:@getimagesizefromstring($bytes);if(!$info||$info['mime']!=='image/png'||$info[0]!==$job['image']['width']||$info[1]!==$job['image']['height']||strlen($bytes)>8388608||!hash_equals(hash('sha256',$bytes),(string)($result['image_sha256']??'')))throw new InvalidArgumentException('Generierte Bildbytes, Hash oder Maße stimmen nicht.');
  if(!is_array($result['analysis']??null))throw new InvalidArgumentException('Tatsächliche Bildsegmentierung und Routenanalyse fehlen.');
  if(!is_array($result['detections']??null)||count($result['detections'])>300)throw new InvalidArgumentException('Ungültige Generatormarkierungen.');
 }
 /** Recalibrate new image from actual detections, never transfer old pixel geometry. */
 public static function candidate(array $result,array $job,array $view,array $asset):array{
  self::validateResult($result,$job);$doc=$view['document'];$proof=['confirmed'=>false,'signature'=>'','note'=>'KI-Generierung; Architektur und Bildzuordnung ungeprüft.'];$m=['name'=>$job['club']['name'].' · generierte Vereinswelt','asset_id'=>(int)$asset['id'],'sha256'=>$asset['sha256'],'rect'=>['x'=>0.,'y'=>0.,'width'=>(float)$doc['canvas']['width'],'height'=>$doc['canvas']['width']*$asset['height']/$asset['width']],'rights'=>$proof,'regions'=>[],'markers'=>[]];
  if($m['rect']['height']>$doc['canvas']['height']){$m['rect']['height']=(float)$doc['canvas']['height'];$m['rect']['width']=$doc['canvas']['height']*$asset['width']/$asset['height'];}
  $analysis=$result['analysis'];$analysis['image_sha256']=$asset['sha256'];$analysis['review']=$proof;
  $selected=[];foreach($view['regions'] as $r)foreach($r['views'] as $source){$scene=$source['scene'];$selected[$r['id']][$source['source_id']]=['objects'=>array_column($scene['objects'],null,'id'),'slots'=>array_column($scene['slots'],null,'id'),'hotspots'=>array_column($scene['artwork_map']['hotspots']??[],null,'id')];}$analysis=ClubGroundWorldAnalysis::normalize($analysis,$doc,$selected,$asset);
  foreach($doc['regions'] as $r){$proposal=null;foreach($analysis['regions'] as $p)if($p['region_id']===$r['id'])$proposal=$p;if(!$proposal||$proposal['frame']===null)throw new InvalidArgumentException('Bereich im generierten Bild nicht lokalisiert: '.$r['name'].'. Keine Scheinkalibrierung; bestehende Welt bleibt unverändert.');$m['regions'][]=['region_id'=>$r['id'],'frame'=>$proposal['frame'],'boundary'=>$proposal['boundary'],'review'=>$proof];}
  $matches=[];foreach($analysis['bindings'] as $proposal)$matches[implode('/',$proposal['binding'])]=$proposal;
  $existing=[];foreach($doc['composition']['master']['markers']??[] as $h)$existing[implode('/',array_intersect_key($h,array_flip(['region_id','source_id','type','target_id']))) ]=$h;
  foreach($job['targets'] as $target){$b=array_intersect_key($target,array_flip(['region_id','source_id','type','target_id']));$key=implode('/',$b);$proposal=$matches[$key]??null;if(!$proposal&&$target['type']!=='slot'&&!isset($existing[$key]))continue;$h=$existing[$key]??(['id'=>'gen_'.substr(hash('sha256',$key),0,24),'name'=>$target['name']]+$b);$h['points']=[];$h['review']=$proof;if($proposal){$frame=array_values(array_filter($m['regions'],fn($r)=>$r['region_id']===$b['region_id']))[0]['frame'];$h['points']=array_map(fn($p)=>['x'=>($p['x']*$asset['width']-$frame['x'])/$frame['width'],'y'=>($p['y']*$asset['height']-$frame['y'])/$frame['height']],$proposal['points']);}$m['markers'][]=$h;}
  $m['analysis']=$analysis;$m['living']=['time'=>'auto','weather'=>'auto','quality'=>'medium','paused'=>false,'matchday'=>false,'intensity'=>1];
  $rec=['schema_version'=>1,'image_sha256'=>$m['sha256'],'width'=>(int)$asset['width'],'height'=>(int)$asset['height'],'context_sha256'=>ClubGroundWorldRecognition::context($m,$doc,$asset),'model'=>$result['model'],'items'=>$result['detections']];
  foreach($rec['items'] as &$d){$d['status']='proposed';$d['binding']=null;}unset($d);
  foreach($rec['items'] as &$d)foreach($analysis['bindings'] as $p)if($p['detection_id']===$d['id'])$d['binding']=$p['binding'];unset($d);
  $m['recognition']=$rec;$m['generation']=['provider'=>'local_comfyui','prompt_id'=>$result['receipt']['prompt_id'],'workflow_sha256'=>$result['receipt']['workflow_sha256'],'job_context_sha256'=>$job['context_sha256']];if(isset($result['receipt']['workflow_model']))$m['generation']['model_id']=$result['receipt']['workflow_model'];$doc['composition']??=['regions'=>[],'elements'=>[]];$doc['composition']['master']=$m;return $doc;
 }
}
