<?php
/** Read-only architecture matching and a bounded, evidence-based asset work queue. */
final class ClubGroundAssetMatcher {
 private static function norm($v){$v=trim((string)$v);$v=function_exists('mb_strtolower')?mb_strtolower($v,'UTF-8'):strtolower($v);return trim(preg_replace('/\s+/u',' ',preg_replace('/[^\p{L}\p{N}]+/u',' ',$v)));}
 private static function priority(array $o){
  $tags=$o['geo']['tags']??array();$name=trim((string)($tags['name']??$o['name']??''));
  $hay=self::norm($name.' '.($tags['operator']??'').' '.($tags['club']??'').' '.($tags['sport']??'').' '.($tags['building']??''));
  $generic=preg_match('/^(gebäude|building|haus|auto (club|stadium|youth)|gebäudegrundriss)/u',self::norm($name));
  $club=preg_match('/(trainingszentrum|leistungszentrum|nachwuchs|stadion|stadium|clubhouse|vereinsheim|geschäftsstelle|geschaeftsstelle)/u',$hay);
  if($club)return array('tier'=>'club_candidate','reason'=>'Vereins-/Sportstättenhinweis in OSM-Name oder Tags','name'=>$name);
  if(!$generic&&$name!==''&&(($tags['sport']??'')==='soccer'||($tags['leisure']??'')==='sports_centre'))return array('tier'=>'sports_candidate','reason'=>'Benanntes Sportobjekt','name'=>$name);
  return array('tier'=>'context','reason'=>'Keine ausreichenden Belege für Vereinszugehörigkeit','name'=>$name);
 }
 public static function propose(array $scene,array $assets){
  $names=array();foreach($assets as $asset){if(!in_array($asset['kind']??'',array('sprite','image'),true)||empty($asset['id']))continue;$name=self::norm($asset['name']??'');if($name!=='')$names[$name][]=(int)$asset['id'];}
  $out=array('matches'=>array(),'ambiguous'=>array(),'missing'=>array(),'unnamed_count'=>0,'already_assigned'=>0,'building_count'=>0,'priority_queue'=>array(),'context_count'=>0,'club_candidate_count'=>0,'sports_candidate_count'=>0);
  foreach($scene['objects']??array() as $o){if(($o['geo']['category']??'')!=='building'&&($o['kind']??'')!=='building')continue;$out['building_count']++;$p=self::priority($o);$tier=$p['tier'];if($tier==='context')$out['context_count']++;else $out[$tier.'_count']++;
   if(!empty($o['asset_id'])){$out['already_assigned']++;continue;}
   $name=$p['name'];$key=self::norm($name);$id=(string)($o['id']??'');$generic=$key===''||in_array($key,array('building','gebäude','yes','haus'),true)||preg_match('/^(auto (club|stadium|youth)|gebäudegrundriss)/u',$key);
   if($tier!=='context')$out['priority_queue'][]=array('object_id'=>$id,'name'=>$name?:'Unbenanntes Vereinsobjekt','tier'=>$tier,'reason'=>$p['reason'],'asset_required'=>true,'admin_review_required'=>true,'osm_tags'=>array_intersect_key((array)($o['geo']['tags']??array()),array_flip(array('name','operator','club','sport','building','height','building:levels','website','wikidata','wikipedia'))),'geometry'=>array('x'=>$o['x']??null,'y'=>$o['y']??null,'width'=>$o['width']??null,'height'=>$o['height']??null),'source_id'=>(string)($o['geo']['id']??''));
   if($generic){$out['unnamed_count']++;continue;}
   $ids=array_values(array_unique($names[$key]??array()));if(count($ids)===1)$out['matches'][]=array('object_id'=>$id,'asset_id'=>$ids[0],'name'=>$name,'confidence'=>'exact_name','requires_admin_approval'=>true);
   elseif(count($ids)>1)$out['ambiguous'][]=array('object_id'=>$id,'name'=>$name,'asset_ids'=>$ids);
   else $out['missing'][]=array('object_id'=>$id,'name'=>$name);
  }
  usort($out['priority_queue'],function($a,$b){return ($a['tier']==='club_candidate'?0:1)<=>($b['tier']==='club_candidate'?0:1);});return $out;
 }
 public static function productionPlan(array $scene, array $assets, int $offset=0): array {
  $requests = [];
  $references = array_column($scene['references'] ?? [], null, 'asset_id');
  foreach ($scene['objects'] ?? [] as $object) {
   if (($object['kind'] ?? '') !== 'building' && ($object['geo']['category'] ?? '') !== 'building') continue;
   $geo = $object['geo'] ?? [];
   $architecture = $object['architecture'] ?? [];
   $priority = self::priority($object);
   $source = null;
   foreach ($scene['generator']['sources'] ?? [] as $candidate) {
    if (str_starts_with($object['id'], 'auto_'.$candidate['role'].'_')) { $source=$candidate; break; }
   }
   $ownReferences = [];
   foreach ($architecture['reference_ids'] ?? [] as $id) {
    if (isset($references[$id], $assets[$id]) && $assets[$id]['kind'] === 'reference') {
     $ownReferences[] = ['asset_id'=>(int)$id, 'category'=>$references[$id]['category'],
      'name'=>$assets[$id]['name'] ?? '', 'scope'=>'individual_building'];
    }
   }
   $status = !empty($object['asset_id']) ? 'awaiting_review' : ($ownReferences ? 'awaiting_generation' : 'reference_missing');
   if (!empty($object['asset_id']) && ClubGroundArchitecture::status($object, $scene) === 'manual_verified'
       && ($architecture['comparison']['asset_id'] ?? 0) === $object['asset_id']) $status='approved';
   $sourceId = isset($geo['osm_type'],$geo['osm_id']) ? $geo['osm_type'].'/'.$geo['osm_id'] : '';
   $features = array_merge(array_fill_keys(ClubGroundArchitecture::FEATURES, ''), $architecture['features'] ?? []);
   $tags = array_intersect_key($geo['tags'] ?? [], array_flip([
    'name','operator','club','sport','building','height','building:levels','building:material',
    'building:colour','roof:shape','roof:material','roof:colour','ele','bridge','layer','website','wikidata','wikipedia'
   ]));
   $fingerprint = hash('sha256', json_encode([$sourceId,$object['id'],$features,$ownReferences,$tags,$geo['geometry'] ?? [],$source,$object['asset_id'] ?? 0]));
   $requests[] = [
    'job_key'=>$fingerprint, 'object_id'=>$object['id'], 'name'=>$object['name'], 'tier'=>$priority['tier'],
    'source_id'=>$sourceId, 'source_url'=>$geo['source_url'] ?? '', 'site_source'=>$source,
    'osm_tags'=>$tags, 'geography'=>['geometry'=>$geo['geometry'] ?? [],'holes'=>$geo['holes'] ?? []],
    'geometry'=>array_intersect_key($object,array_flip(['x','y','width','height','rotation','anchor_x','anchor_y'])),
    'features'=>$features, 'individual_references'=>$ownReferences,
    'reference_candidates'=>$source ? [['url'=>$source['reference_url'] ?? '', 'scope'=>'site_information', 'verified'=>false]] : [],
    'asset_id'=>(int)($object['asset_id'] ?? 0), 'asset_status'=>$status,
    'reference_required'=>true, 'requires_admin_approval'=>true,'analysis_ready'=>!empty($architecture['findings'])&&!empty($ownReferences)&&in_array($architecture['report_source']??'',array('manual','provider'),true),'analysis_source'=>$architecture['report_source']??'none','analysis_findings'=>$architecture['findings']??array(),'reference_assignment_verified'=>!empty($ownReferences)&&($architecture['checks']['identity']??'unchecked')==='match',
    'rendering'=>['mode'=>'2d_sprite','camera'=>'fixed_oblique','camera_parameters'=>array('id'=>'ftg-fixed-oblique-v1','yaw_radians'=>-.25,'tilt_radians'=>.68,'projection'=>'orthographic','anchor'=>'footprint_bottom'),'transparent_background'=>true,'appearance_independent_of_level'=>true],
    'unknown_features'=>array_keys(array_filter($features,fn($value)=>trim((string)$value)==='')),
   ];
  }
  usort($requests,fn($a,$b)=>($a['tier']==='context'?1:0)<=>($b['tier']==='context'?1:0));
  return ['schema'=>'blueprint-fm.asset-requests.v1','target'=>$scene['meta']['name'],
   'status'=>'production_required','automatic_analysis'=>ClubGroundVisualAnalysis::pending(),'requests'=>array_slice($requests,max(0,$offset),100),
   'counts'=>array_count_values(array_column($requests,'asset_status')),
   'total'=>count($requests),'offset'=>max(0,$offset),
   'next_offset'=>count($requests)>max(0,$offset)+100?max(0,$offset)+100:null,
   'requires_admin_approval'=>true];
 }
 public static function summary(array $scene,array $assets){$p=self::propose($scene,$assets);$production=self::productionPlan($scene,$assets);return array('production_counts'=>$production['counts'],'production_total'=>$production['total'],'building_count'=>$p['building_count'],'already_assigned'=>$p['already_assigned'],'exact_matches'=>count($p['matches']),'ambiguous_count'=>count($p['ambiguous']),'named_missing_count'=>count($p['missing']),'unnamed_count'=>$p['unnamed_count'],'club_candidate_count'=>$p['club_candidate_count'],'sports_candidate_count'=>$p['sports_candidate_count'],'context_count'=>$p['context_count'],'priority_queue'=>array_slice($p['priority_queue'],0,100),'priority_total'=>count($p['priority_queue']),'matches'=>array_slice($p['matches'],0,30),'ambiguous'=>array_slice($p['ambiguous'],0,15),'missing_examples'=>array_slice($p['missing'],0,15),'read_only'=>true);}
}
