<?php
/** Server-only, bounded free geodata transport. No arbitrary URLs, redirects or disabled TLS verification. */
class ClubGroundGeoProvider {
 private $config;
 public function __construct(){ $file=defined('BASE_FOLDER')?BASE_FOLDER.'/config/club-ground-geo.php':'';$this->config=$file&&is_file($file)?require$file:array();if(!is_array($this->config))$this->config=array();}
 private static function curlReady(){foreach(array('curl_init','curl_version','curl_setopt_array','curl_exec','curl_getinfo','curl_errno','curl_error','curl_close')as$f)if(!function_exists($f))return false;return true;}
 private function timeout(){ $limit=(int)ini_get('max_execution_time');$wanted=max(5,min(30,(int)($this->config['timeout_seconds']??12)));return $limit>0?max(1,min($wanted,$limit-8)):$wanted;}
 public function endpoints(){
  // Fixed HTTPS allowlist: config cannot introduce arbitrary URLs (SSRF protection).
  $allowed=array('https://ovp.dresel.systems/api/interpreter','https://overpass-api.de/api/interpreter','https://overpass.private.coffee/api/interpreter','https://overpass.osm.ch/api/interpreter');
  $configured=$this->config['overpass_endpoints']??array_unique(array_merge(array($this->config['overpass_endpoint']??$allowed[0]),$allowed));
  if(!is_array($configured)||!$configured||count($configured)>count($allowed))throw new RuntimeException('Ein bis vier freigegebene Overpass-Endpunkte konfigurieren.');
  foreach($configured as$url)if(!is_string($url)||!in_array($url,$allowed,true))throw new RuntimeException('Nicht freigegebener Overpass-Endpunkt.');
  return array_values(array_unique($configured));
 }
 public function manualOverpassEnabled() {
  return ($this->config['manual_overpass']??false)===true;
 }
 public function overpassPolicy($endpoint) {
  $host=strtolower((string)parse_url($endpoint,PHP_URL_HOST));
  $policy=$this->config['overpass_policies'][$host]??array();
  return array('host'=>$host,'interval'=>max(20,min(86400,(int)($policy['min_interval_seconds']??30))),
   'retry_429'=>max(120,min(86400,(int)($policy['retry_429_seconds']??120))),
   'retry_503'=>max(60,min(86400,(int)($policy['retry_503_seconds']??60))));
 }
 public function requestAt($kind,$query,$endpoint){if(!in_array($endpoint,$this->endpoints(),true))throw new RuntimeException('Nicht konfigurierter Overpass-Endpunkt.');$clone=clone $this;$clone->config['overpass_endpoint']=$endpoint;return $clone->request($kind,$query);}
 public function status(){ $curl=self::curlReady();$version=$curl?curl_version():array();$https=$curl&&in_array('https',$version['protocols']??array(),true);return array('enabled'=>!empty($this->config['enabled']),'identity_configured'=>!empty($this->config['user_agent']),'transport'=>$curl,'https'=>$https,'php_version'=>PHP_VERSION,'max_execution_time'=>(int)ini_get('max_execution_time'),'memory_limit'=>(string)ini_get('memory_limit'),'curl_version'=>$version['version']??'nicht verfügbar','ssl_version'=>$version['ssl_version']??'nicht verfügbar','overpass_endpoints'=>$this->endpoints(),'overpass_endpoint'=>$this->endpoints()[0],'network_note'=>'HTTPS-Unterstützung ist eine lokale Voraussetzung. Ob der Dienst erreichbar ist, zeigt der tatsächliche Importversuch.','limits'=>array('max_bytes'=>6291456,'timeout_seconds'=>$this->timeout(),'max_extent_metres'=>1600));}
 /** Optional Google Geocoding lookup. Requires a server-side Google Maps Geocoding API key. */
 public function googleSearch($query){
  $key=trim((string)($this->config['google_geocoding_api_key']??''));
  if($key==='')return array();
  if(!preg_match('/^[A-Za-z0-9_-]{20,200}$/D',$key))throw new RuntimeException('Google-Geocoding-API-Schlüssel ungültig konfiguriert.');
  $url='https://maps.googleapis.com/maps/api/geocode/json?'.http_build_query(array('address'=>$query,'key'=>$key));
  $c=curl_init($url);if($c===false)throw new RuntimeException('Google-Geocoding-Anfrage konnte nicht gestartet werden.');
  try{
   curl_setopt_array($c,array(CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>4,CURLOPT_TIMEOUT=>min(12,$this->timeout()),CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_USERAGENT=>(string)$this->config['user_agent']));
   $raw=curl_exec($c);$http=(int)curl_getinfo($c,CURLINFO_HTTP_CODE);
  }finally{curl_close($c);}
  if($raw===false||$http!==200||strlen($raw)>200000)throw new RuntimeException('Google-Geocoding ist derzeit nicht erreichbar (HTTP '.$http.').');
  $data=json_decode($raw,true);if(!is_array($data)||($data['status']??'')==='ZERO_RESULTS')return array();
  if(($data['status']??'')!=='OK')throw new RuntimeException('Google-Geocoding: '.preg_replace('/[^A-Z_]/','',(string)($data['status']??'UNKNOWN')));
  $out=array();foreach(array_slice($data['results']??array(),0,5)as$r){
   $loc=$r['geometry']['location']??array();if(!isset($loc['lat'],$loc['lng'])||!is_numeric($loc['lat'])||!is_numeric($loc['lng']))continue;
   $out[]=array('name'=>(string)($r['formatted_address']??$query),'latitude'=>(float)$loc['lat'],'longitude'=>(float)$loc['lng'],'source_url'=>'https://www.google.com/maps/search/?api=1&query='.rawurlencode((string)($r['formatted_address']??$query)),'source_type'=>'google','confidence'=>'Google-Geocoding – Standort manuell prüfen','osm_class'=>'','osm_type'=>'');
  }return $out;
 }
 public function request($kind,$query){
  if(empty($this->config['enabled'])||empty($this->config['user_agent']))throw new RuntimeException('Online-Geodienste sind noch deaktiviert. config/club-ground-geo.php anhand der Beispielkonfiguration einrichten oder einen OSM-JSON-Auszug importieren.');
  $runtime=$this->status();if(!$runtime['transport'])throw new RuntimeException('PHP-cURL fehlt oder eine benötigte cURL-Funktion ist deaktiviert. PHP-/HTTPS-Voraussetzungen im Importbereich prüfen.');
  if(!$runtime['https'])throw new RuntimeException('Diese PHP-cURL-Installation unterstützt kein HTTPS. PHP-Konfiguration des Hostingpakets prüfen.');
  if($runtime['max_execution_time']>0&&$runtime['max_execution_time']<5)throw new RuntimeException('PHP-Ausführungszeit ist zu kurz. Für einen manuellen Importschritt mindestens 5 Sekunden bereitstellen.');
  $ua=$this->config['user_agent'];if(!is_string($ua)||strlen($ua)>250||preg_match('/[\r\n]/',$ua)||!preg_match('~https://|@~',$ua))throw new RuntimeException('User-Agent muss Anwendung und Kontakt-URL oder E-Mail enthalten.');
  $endpoint=$this->config['overpass_endpoint']??$this->endpoints()[0];if(!in_array($endpoint,$this->endpoints(),true))throw new RuntimeException('Nicht freigegebener Overpass-Endpunkt.');
  $search=$kind!=='overpass';if(!in_array($kind,array('search','overpass','wikidata_search','wikidata_entity','wikipedia_links'),true))throw new InvalidArgumentException('Unbekannter Geodatendienst.');$url=$kind==='search'?'https://nominatim.openstreetmap.org/search?'.http_build_query(array('q'=>$query,'format'=>'jsonv2','limit'=>6,'addressdetails'=>1,'extratags'=>1)):$endpoint;if($kind==='wikidata_search')$url='https://www.wikidata.org/w/api.php?'.http_build_query(array('action'=>'wbsearchentities','search'=>$query,'language'=>'en','format'=>'json','limit'=>5,'maxlag'=>5));if($kind==='wikidata_entity'){if(!preg_match('/^Q[1-9][0-9]{0,11}$/D',$query))throw new InvalidArgumentException('Ungültige Wikidata-ID.');$url='https://www.wikidata.org/wiki/Special:EntityData/'.$query.'.json';}if($kind==='wikipedia_links')$url='https://en.wikipedia.org/w/api.php?'.http_build_query(array('action'=>'query','prop'=>'links','titles'=>$query,'pllimit'=>500,'format'=>'json','maxlag'=>5));$body='';$tooLarge=false;$retryAfter=0;$timeout=$this->timeout();$c=curl_init($url);
  if($c===false)throw new RuntimeException('PHP-cURL konnte keine HTTPS-Anfrage initialisieren.');
  try{
   if(!$search&&!curl_setopt_array($c,array(CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query(array('data'=>$query)))))throw new RuntimeException('Overpass-POST konnte nicht vorbereitet werden.');
   if(!curl_setopt_array($c,array(CURLOPT_RETURNTRANSFER=>false,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>min(4,$timeout),CURLOPT_TIMEOUT=>$timeout,CURLOPT_USERAGENT=>$ua,CURLOPT_HTTPHEADER=>array('Accept: application/json'),CURLOPT_HEADERFUNCTION=>function($ch,$line)use(&$retryAfter){if(stripos($line,'Retry-After:')===0){$v=trim(substr($line,12));$retryAfter=ctype_digit($v)?time()+(int)min(3153600000,(float)$v):(strtotime($v)?:0);}return strlen($line);},CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_WRITEFUNCTION=>function($ch,$chunk)use(&$body,&$tooLarge){if(strlen($body)+strlen($chunk)>6291456){$tooLarge=true;return 0;}$body.=$chunk;return strlen($chunk);})))throw new RuntimeException('PHP-cURL-Konfiguration fehlgeschlagen. Hosting-Konfiguration prüfen.');
   $ok=curl_exec($c);$http=(int)curl_getinfo($c,CURLINFO_HTTP_CODE);$errno=curl_errno($c);$detail=mb_substr(preg_replace('/\s+/u',' ',curl_error($c)),0,220);
  }finally{curl_close($c);}
  if($tooLarge)throw new RuntimeException('Geodatenantwort über 6 MB. Kleineren Ausschnitt wählen.');
  if($ok===false){$hint=$errno===28?'HTTPS-Zeitüberschreitung nach maximal '.$timeout.' Sekunden':($errno===6?'DNS-Auflösung des Geodatendienstes fehlgeschlagen':(in_array($errno,array(35,51,58,60,77),true)?'TLS-/Zertifikatsprüfung fehlgeschlagen':'Ausgehende HTTPS-Anfrage fehlgeschlagen'));throw new ClubGroundGeoRetryException($hint.' (cURL '.$errno.', HTTP '.$http.'). '.$detail.' Dienst/Hosting prüfen und denselben Auftrag später wiederholen.');}
  if(in_array($http,array(429,502,503,504),true))throw new ClubGroundGeoRetryException('Geodatendienst antwortet mit HTTP '.$http.'. Alternativer Dienst wird nach der Wartezeit geprüft.',max($retryAfter,time()+($http===429?120:20)),false,$http);
  if($http!==200)throw new RuntimeException('Geodatendienst antwortet mit HTTP '.$http.'. '.($http===429?'Anfragelimit: später erneut versuchen.':($http>=500?'Externer Dienst derzeit nicht verfügbar; später erneut versuchen.':'Zugriff oder Endpunkt prüfen.')).' Keine automatische Wiederholung.');
  ClubGroundGeoGeometry::guardMemory(strlen($body));try{$json=json_decode($body,true,128,JSON_THROW_ON_ERROR);}catch(Throwable $e){throw new RuntimeException('Geodatendienst lieferte HTTP 200, aber kein gültiges JSON. Antwort/Endpunkt prüfen und später erneut versuchen.');}if(!is_array($json))throw new RuntimeException('Ungültige Geodatenantwort.');if(isset($json['error'])){if(($json['error']['code']??'')==='maxlag')throw new ClubGroundGeoRetryException('Wikimedia-Dienst ausgelastet (maxlag); später fortsetzen.',max($retryAfter,time()+60),false,429);throw new RuntimeException('Wikimedia meldet einen API-Fehler: '.mb_substr((string)($json['error']['code']??'unknown'),0,80));}return $json;
 }
 /** Two bounded queries retain the exact original extent; no silent shrinking. */
 public static function overpassParts(array $b){$bbox=implode(',',ClubGroundGeoGeometry::bounds($b));$groups=array(array('[building]'),array('[highway]','[waterway]','[natural~"^(water|wood|grassland|scrub|tree)$"]','[landuse]','[leisure~"^(park|pitch|stadium|sports_centre)$"]','[amenity=parking]','[railway]'));$out=array();foreach($groups as$filters){$q='[out:json][timeout:20][maxsize:33554432];(';foreach($filters as$f)$q.='nwr'.$f.'('.$bbox.');';$out[]=$q.');out geom;';}return $out;}
 public static function overpassTiles(array $b){$b=ClubGroundGeoGeometry::bounds($b);if(($b[2]-$b[0])*111320<65||($b[3]-$b[1])*111320*cos(deg2rad(($b[0]+$b[2])/2))<65)return self::overpassParts($b);$lat=($b[0]+$b[2])/2;$lon=($b[1]+$b[3])/2;$out=array();foreach(array(array($b[0],$b[1],$lat,$lon),array($b[0],$lon,$lat,$b[3]),array($lat,$b[1],$b[2],$lon),array($lat,$lon,$b[2],$b[3]))as$tile)foreach(self::overpassParts($tile)as$q)$out[]=$q;return $out;}
 public static function mergeOverpass(array $before,array $after){if(!isset($after['elements'])||!is_array($after['elements'])||!empty($after['remark']))throw new RuntimeException('Overpass lieferte unvollständige Daten oder einen Laufzeitfehler. Es wird kein Teilergebnis als vollständig übernommen.');$items=array();foreach(array_merge($before['elements']??array(),$after['elements'])as$e){if(!is_array($e)||!in_array($e['type']??'',array('node','way','relation'),true)||!ctype_digit((string)($e['id']??'')))throw new RuntimeException('Ungültiges OSM-Element.');$items[$e['type'].':'.$e['id']]=$e;}if(count($items)>12000)throw new RuntimeException('Zu viele OSM-Rohobjekte. Kleineren Ausschnitt ausdrücklich wählen.');$data=array('elements'=>array_values($items));if(strlen(json_encode($data,JSON_THROW_ON_ERROR))>6291456)throw new RuntimeException('Zusammengeführte OSM-Daten über 6 MB. Kleineren Ausschnitt ausdrücklich wählen.');return $data;}
 public static function overpass(array $b){$bbox=implode(',',ClubGroundGeoGeometry::bounds($b));$filters=array('[building]','[highway]','[waterway]','[natural~"^(water|wood|grassland|scrub|tree)$"]','[landuse]','[leisure~"^(park|pitch|stadium|sports_centre)$"]','[amenity=parking]','[railway]');$q='[out:json][timeout:20][maxsize:33554432];(';foreach($filters as$f)$q.='nwr'.$f.'('.$bbox.');';return $q.');out geom;';}
}
