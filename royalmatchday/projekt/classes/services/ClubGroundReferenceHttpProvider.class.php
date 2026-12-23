<?php
/** Reference-test bridge. This is a transport adapter, not an image model. */
class ClubGroundReferenceHttpProvider implements ClubGroundGeneratorProvider {
 public static function configuration(): array {
  $url=(string)getenv('FTG_GROUND_ARCHITECTURE_URL');
  $p=parse_url($url);
  $local=$p&&in_array($p['host']??'',array('127.0.0.1','localhost','::1'),true);
  $valid=$p&&!isset($p['user'])&&!isset($p['pass'])&&!isset($p['query'])&&!isset($p['fragment'])&&
   (($p['scheme']??'')==='https'||($local&&($p['scheme']??'')==='http'));
  return array('configured'=>(bool)$valid&&function_exists('curl_init'),'timeout'=>max(5,min(120,(int)(getenv('FTG_GROUND_ARCHITECTURE_TIMEOUT')?:60))));
 }
 public static function packet(array $job,array $references): array {
  if(($job['kind']??'')!=='object')throw new InvalidArgumentException('Architektur-Referenztest benötigt einen einzelnen Gebäudeauftrag.');
  $object=null;foreach($job['scene']['objects']??array()as$o)if($o['id']===$job['target_id'])$object=$o;
  if(!$object||($object['geo']['category']??'')!=='building')throw new InvalidArgumentException('Georeferenziertes Zielgebäude fehlt.');
  if(!$references)throw new InvalidArgumentException('Keine eigenen Originalreferenzen übergeben.');
  $allowed=array_map('intval',$object['architecture']['reference_ids']??array());
  $categories=array_column($job['scene']['references']??array(),'category','asset_id');
  foreach($references as&$ref){
   if(!in_array((int)$ref['id'],$allowed,true))throw new InvalidArgumentException('Referenz ist nicht dem einzelnen Zielgebäude zugeordnet.');
   $bytes=base64_decode($ref['png_base64']??'',true);
   if($bytes===false||!@getimagesizefromstring($bytes))throw new InvalidArgumentException('Referenz enthält keine lesbaren Bilddaten.');
   $ref['sha256']=hash('sha256',$bytes);$ref['category']=$categories[$ref['id']]??'other';
  }unset($ref);
  $context=array();foreach($job['scene']['objects']as$o)if($o['id']!==$object['id']&&isset($o['geo']))$context[]=array('id'=>$o['id'],'name'=>$o['name'],'geo'=>$o['geo']);
  return array('schema'=>'blueprint-fm.architecture-request.v1','request_id'=>'ground-object-'.$job['id'],
   'target'=>$object,'geometry_sha256'=>hash('sha256',json_encode($object['geo'],JSON_THROW_ON_ERROR)),
   'sprite_camera'=>array('id'=>'ftg-fixed-oblique-v1','yaw_radians'=>-.25,'tilt_radians'=>.68,'projection'=>'orthographic','anchor'=>'footprint_bottom'),'camera'=>$job['scene']['camera']??ClubGroundScene::defaultCamera(),'references'=>$references,'context'=>$context,
   'requirements'=>array('individual_visual_analysis'=>true,'transparent_2d_png'=>true,'fixed_oblique_view'=>true,
    'preserve_geometry'=>true,'unreviewed_current_seating_design'=>false,'unreviewed_historical_signage'=>false,'construction_as_primary'=>false,'tunnel_as_primary'=>false,'no_photo_backdrop'=>true,'no_automatic_approval'=>true,
    'context_checks'=>array('platform','ramps','traffic'),'unknown_features_must_be_reported'=>true),
   'architecture_rules'=>$job['architecture_rules']??ClubGroundArchitecture::rules($job['scene']));
 }
 public function generate(array $job,array $references,callable $progress){
  if(!self::configuration()['configured'])throw new RuntimeException('Architekturdienst fehlt: FTG_GROUND_ARCHITECTURE_URL (HTTPS) und PHP-cURL erforderlich.');
  $packet=self::packet($job,$references);$progress(10);$raw='';$tooLarge=false;
  $headers=array('Content-Type: application/json','Accept: application/json','Idempotency-Key: '.$packet['request_id']);
  $secret=(string)getenv('FTG_GROUND_ARCHITECTURE_TOKEN');if($secret!=='')$headers[]='Authorization: Bearer '.$secret;
  $c=curl_init((string)getenv('FTG_GROUND_ARCHITECTURE_URL'));
  curl_setopt_array($c,array(CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($packet,JSON_THROW_ON_ERROR),CURLOPT_HTTPHEADER=>$headers,
   CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_TIMEOUT=>self::configuration()['timeout'],CURLOPT_FOLLOWLOCATION=>false,
   CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_WRITEFUNCTION=>function($c,$chunk)use(&$raw,&$tooLarge){
    if(strlen($raw)+strlen($chunk)>12582912){$tooLarge=true;return 0;}$raw.=$chunk;return strlen($chunk);
   }));
  $ok=curl_exec($c);$code=(int)curl_getinfo($c,CURLINFO_HTTP_CODE);$errno=curl_errno($c);curl_close($c);
  if($tooLarge)throw new RuntimeException('Architekturdienst: Antwort überschreitet 12 MiB.');
  if($ok===false)throw new RuntimeException('Architekturdienst: cURL '.$errno.' (Timeout oder Transportfehler); derselbe Idempotenzschlüssel muss wiederverwendet werden.');
  if($code!==200)throw new RuntimeException('Architekturdienst: HTTP '.$code.'. Keine Grafik übernommen.');
  try{$result=json_decode($raw,true,64,JSON_THROW_ON_ERROR);}catch(Throwable $e){throw new RuntimeException('Architekturdienst: ungültiges JSON.');}
  return self::result($packet,$result);
 }
 public static function result(array $packet,array $result): array {
  if(($result['schema']??'')!=='blueprint-fm.architecture-result.v1'||($result['request_id']??'')!==$packet['request_id']||
   ($result['geometry_sha256']??'')!==$packet['geometry_sha256'])throw new RuntimeException('Architekturergebnis gehört nicht zum angeforderten Objektstand.');
  $analysis=$result['analysis']??array();$receipt=ClubGroundVisualAnalysis::validate($analysis,$packet['references']);$features=$analysis['features']??array();$a=ClubGroundArchitecture::building();
  $a['tracked']=true;$a['origin']='existing';$a['report_source']='provider';$a['reference_ids']=array_column($packet['references'],'id');
  foreach(array_keys($a['features'])as$key){$item=$features[$key]??null;
   if(!is_array($item)||!in_array($item['certainty']??'',array('unknown','low','medium','high'),true)||!is_string($item['description']??null)||mb_strlen($item['description'])>1000)
    throw new RuntimeException('Einzelanalyse fehlt oder ist ungültig: '.$key);
   $ids=$item['reference_ids']??array();if(!is_array($ids)||array_diff($ids,$a['reference_ids'])||($item['certainty']!=='unknown'&&!$ids))throw new RuntimeException('Ungültiger Referenzbeleg: '.$key);
   $a['features'][$key]=$item['description'];$a['findings'][]=array('aspect'=>$key,'description'=>$item['description'],'certainty'=>$item['certainty']);
  }
  foreach(array('platform','ramps','traffic')as$key){$check=$analysis['context'][$key]??null;
   if(!is_array($check)||!in_array($check['status']??'',array('evidenced','missing','uncertain'),true)||!is_string($check['note']??null))throw new RuntimeException('Umgebungsprüfung fehlt: '.$key);
   $a['findings'][]=array('aspect'=>'placement','description'=>mb_substr($key.': '.$check['status'].' – '.$check['note'],0,1000),'certainty'=>'unknown');
  }
  $bytes=base64_decode($result['png_base64']??'',true);$info=$bytes===false?false:@getimagesizefromstring($bytes);
  if(!$info||$info['mime']!=='image/png'||strlen($bytes)>8388608||$info[0]>8192||$info[1]>8192||$info[0]*$info[1]>20000000)throw new RuntimeException('Ergebnis benötigt ein gültiges PNG bis 8 MiB / 20 Megapixel.');
  if(!function_exists('imagecreatefromstring'))throw new RuntimeException('PHP-GD fehlt für die Grafikprüfung.');
  ClubGroundGeneratorService::validateSprite($bytes);
  $a['production']=array('status'=>'generated_pending_review','analysis'=>$receipt,'generated_at'=>time(),'asset_sha256'=>'');
  $a['uncertainty_note']='Generierte Einzelgrafik. Originaltreue, Maßstab, Plattform, Rampen und Verkehrsflächen müssen anhand der Referenzen geprüft werden.';
  $object=$packet['target'];$object['asset_key']='architecture';$object['appearance']=array();$object['variants']=array();$object['architecture']=$a;$object['reviewed']=false;
  return array('object'=>$object,'assets'=>array(array('key'=>'architecture','name'=>$object['name'].' – generiert, ungeprüft','png_base64'=>$result['png_base64'])));
 }
}
