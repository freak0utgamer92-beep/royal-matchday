<?php
/** Bounded public Commons Action API requests. No original images are downloaded here. */
class ClubGroundResearchProvider {
 public function url(string $query): string {
  if(str_starts_with($query,'__category__:')||str_starts_with($query,'__geo__:')){
   parse_str((string)parse_url($this->url(''),PHP_URL_QUERY),$params);unset($params['gsrsearch'],$params['gsrnamespace'],$params['gsrlimit']);
   if(str_starts_with($query,'__category__:')){$params['generator']='categorymembers';$params['gcmtitle']='Category:'.substr($query,13);$params['gcmtype']='file';$params['gcmlimit']=15;}
   else{ $g=explode('|',substr($query,8));if(count($g)!==3||!is_numeric($g[0])||!is_numeric($g[1])||abs((float)$g[0])>90||abs((float)$g[1])>180)throw new InvalidArgumentException('Ungültige Geo-Abfrage.');$params['generator']='geosearch';$params['ggscoord']=$g[0].'|'.$g[1];$params['ggsradius']=min(10000,max(10,(int)$g[2]));$params['ggsnamespace']=6;$params['ggsprimary']='all';$params['ggslimit']=15;}
   return 'https://commons.wikimedia.org/w/api.php?'.http_build_query($params);
  }
  if(str_starts_with($query,'__mediainfo__:')){
   $ids=explode(',',substr($query,14));$ids=array_values(array_filter($ids,fn($id)=>preg_match('/^M[1-9][0-9]*$/D',$id)));
   if(!$ids||count($ids)>50)throw new InvalidArgumentException('Ungültiger MediaInfo-Batch.');
   return 'https://commons.wikimedia.org/w/api.php?'.http_build_query(array('action'=>'wbgetentities','format'=>'json','maxlag'=>5,'ids'=>implode('|',$ids),'props'=>'claims'));
  }
  return 'https://commons.wikimedia.org/w/api.php?'.http_build_query(array('action'=>'query','format'=>'json','maxlag'=>5,'generator'=>'search','gsrsearch'=>$query,
   'gsrnamespace'=>6,'gsrlimit'=>15,'prop'=>'imageinfo|coordinates|categories','cllimit'=>20,'colimit'=>1,'iiprop'=>'url|extmetadata|size|sha1','iiurlwidth'=>960,'iiextmetadatafilter'=>'ImageDescription|Categories|LicenseShortName|LicenseUrl|Artist|Credit|UsageTerms|DateTimeOriginal|Restrictions','iiextmetadatalanguage'=>'en'));
 }
 private static $handle;
 public array $lastMetrics=array();
 private static function connection(){if(!self::$handle)self::$handle=curl_init();return self::$handle;}
 public function fetch(string $url): array {
  if(!function_exists('curl_init'))throw new RuntimeException('PHP-cURL für Commons-Recherche fehlt.');
  if(parse_url($url,PHP_URL_HOST)!=='commons.wikimedia.org'||!str_starts_with($url,'https://commons.wikimedia.org/w/api.php?'))throw new RuntimeException('Unzulässiger Recherche-Endpunkt.');
  $body='';$retry=0;$large=false;$c=self::connection();curl_setopt($c,CURLOPT_URL,$url);
  curl_setopt_array($c,array(CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>3,CURLOPT_TIMEOUT=>12,CURLOPT_LOW_SPEED_LIMIT=>128,CURLOPT_LOW_SPEED_TIME=>5,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
   CURLOPT_USERAGENT=>'BlueprintFM-ArchitectureResearch/1.3 (reference metadata; https://football-to-glory.de)',
   CURLOPT_HEADERFUNCTION=>function($c,$line)use(&$retry){if(preg_match('/^Retry-After:\s*(.+)/i',$line,$m))$retry=ctype_digit(trim($m[1]))?time()+(int)trim($m[1]):(strtotime(trim($m[1]))?:0);return strlen($line);},
   CURLOPT_WRITEFUNCTION=>function($c,$data)use(&$body,&$large){if(strlen($body)+strlen($data)>2097152){$large=true;return 0;}$body.=$data;return strlen($data);}));
  $ok=curl_exec($c);$http=(int)curl_getinfo($c,CURLINFO_HTTP_CODE);$errno=curl_errno($c);
  $this->lastMetrics=array('http'=>$http,'curl_errno'=>$errno,'connect_ms'=>round(curl_getinfo($c,CURLINFO_CONNECT_TIME)*1000,2),'ttfb_ms'=>round(curl_getinfo($c,CURLINFO_STARTTRANSFER_TIME)*1000,2),'total_ms'=>round(curl_getinfo($c,CURLINFO_TOTAL_TIME)*1000,2),'bytes'=>strlen($body));/* Handle stays alive for connection reuse within this worker invocation. */
  if($large)throw new RuntimeException('Commons-Metadaten überschreiten 2 MiB.');
  if($ok===false||$http!==200)throw new ClubGroundResearchRetryException('Commons: HTTP '.$http.' / cURL '.$errno,$retry,$http);
  try{$json=json_decode($body,true,64,JSON_THROW_ON_ERROR);}catch(Throwable $e){throw new RuntimeException('Commons liefert kein gültiges JSON.');}
  if(isset($json['error']))throw new ClubGroundResearchRetryException('Commons-API: '.mb_substr((string)($json['error']['code']??'error'),0,100),max($retry,time()+60),$http);
  return $json;
 }
}
