<?php
/** Administrative world drafts and explicit, additive image imports. Never edits source assets or sites. */
class ClubGroundWorldService {
 private mysqli $connection;
 private int $adminId;
 private bool $locking=false;
 private array $visualMetadataCache=[];
 public function __construct($db,int $authenticatedAdminId){$this->connection=$db->connection;$this->adminId=$authenticatedAdminId;}
 private function rows(string $sql,array $args=[]): array {
  $s=$this->connection->prepare($sql);
  if($args){$values=array_values($args);$s->bind_param(str_repeat('s',count($values)),...$values);}
  $s->execute();$result=$s->get_result();$rows=$result?$result->fetch_all(MYSQLI_ASSOC):[];$s->close();return $rows;
 }
 private function authorize(): void {
  $row=$this->rows('SELECT id,r_admin,r_demo FROM admin WHERE id=?'.($this->locking?' FOR SHARE':''),[$this->adminId])[0]??null;
  if(!$row||empty($row['r_admin'])||!empty($row['r_demo']))throw new RuntimeException('Masterkarten erfordern aktuelle Administratorrechte; Demozugriff ist gesperrt.',403);
 }
 public function ready(): bool {
  $this->authorize();
  try{$this->rows('SELECT id FROM club_ground_worlds LIMIT 0');$this->rows('SELECT id FROM club_ground_world_revisions LIMIT 0');return true;}
  catch(mysqli_sql_exception $e){if($e->getCode()===1146)return false;throw $e;}
 }
 private function transaction(bool $write,callable $action){
  $this->visualMetadataCache=[];
  $this->authorize();
  if(!$this->ready())throw new RuntimeException('Migration 202611130001 zuerst ausdrücklich im AdminCenter ausführen.',503);
  if(!$write)$this->connection->query('SET TRANSACTION READ ONLY');
  $this->connection->begin_transaction(MYSQLI_TRANS_START_WITH_CONSISTENT_SNAPSHOT);$this->locking=$write;
  try{$this->authorize();$result=$action();$this->connection->commit();return $result;}
  catch(Throwable $e){$this->connection->rollback();if($e instanceof mysqli_sql_exception&&$e->getCode()===1062)throw new RuntimeException('Dieser Verein besitzt bereits eine Masterkarte. Bestehenden Entwurf laden.',409,$e);if($e instanceof mysqli_sql_exception&&in_array($e->getCode(),[1205,1213],true))throw new RuntimeException('Parallele Bearbeitung: Aktion wurde zurückgerollt. Aktuellen Stand neu laden.',409,$e);throw $e;}
  finally{$this->locking=false;$this->visualMetadataCache=[];}
 }
 private function share(): string{return $this->locking?' FOR SHARE':'';}
 private static function json(array $value): string{return json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);}
 private static function fields($value,array $allowed,array $required=[]): array {
  if(!is_array($value)||(array_is_list($value)&&$value!==[]))throw new InvalidArgumentException('JSON-Objekt erwartet.');
  if(array_diff(array_keys($value),$allowed)||array_diff($required,array_keys($value)))throw new InvalidArgumentException('Unbekannte oder fehlende Masterkartenfelder.');return $value;
 }
 private static function list($value,int $max=20000): array {
  if(!is_array($value)||!array_is_list($value)||count($value)>$max)throw new InvalidArgumentException('Ungültige oder zu große Elementliste.');return $value;
 }
 private static function id($value): int {
  if(!is_int($value)||$value<1)throw new InvalidArgumentException('Positive ganzzahlige ID erforderlich.');return $value;
 }
 private static function key($value): string {
  if(!is_string($value)||!preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$value))throw new InvalidArgumentException('Ungültige lokale Kennung.');return $value;
 }
 private static function text($value,int $length=160): string {
  if(!is_string($value)||mb_strlen($value)>$length||trim($value)==='')throw new InvalidArgumentException('Ungültige Bezeichnung.');return trim($value);
 }
 private static function number($value,float $min,float $max): float {
  if((!is_int($value)&&!is_float($value))||!is_finite((float)$value)||$value<$min||$value>$max)throw new InvalidArgumentException('Ungültige Kartenkoordinate oder Skalierung.');return (float)$value;
 }
 private static function flag($value): bool {if(!is_bool($value))throw new InvalidArgumentException('Boolescher Wert erforderlich.');return $value;}
 private static function sha($value): string {
  if(!is_string($value)||!preg_match('/^[a-f0-9]{64}$/D',$value))throw new InvalidArgumentException('SHA-256 in Kleinbuchstaben erforderlich.');return $value;
 }
 private function team(int $team): void {if($team<1||!$this->rows('SELECT id FROM verein WHERE id=?'.$this->share(),[$team]))throw new InvalidArgumentException('Verein nicht gefunden.');}
 private function site(int $team,int $id): array {
  $site=$this->rows('SELECT id,team_id,active FROM club_ground_sites WHERE id=?'.$this->share(),[$id])[0]??null;
  if(!$site||(int)$site['team_id']!==$team)throw new InvalidArgumentException('Standort site_'.$id.' gehört nicht zum gewählten Verein.');return $site;
 }
 private static function assetIds(array $input): array {
  $ids=[];$walk=function(array $data)use(&$walk,&$ids){foreach($data as $key=>$value){
   if(in_array($key,['asset_id','night_asset_id','reference_asset_id'],true)&&is_numeric($value)&&(int)$value>0)$ids[(int)$value]=true;
   if($key==='appearance'&&is_array($value))foreach($value as $id)if(is_numeric($id)&&(int)$id>0)$ids[(int)$id]=true;
   if(is_array($value))$walk($value);
  }};$walk($input);ksort($ids);return array_keys($ids);
 }
 private function document(int $team,array $input): array {
  if(strlen(self::json($input))>2097152)throw new InvalidArgumentException('Masterkarten-Entwurf maximal 2 MiB.');
  self::fields($input,['schema_version','name','kind','canvas','camera','regions','facility_bindings','connections','presentation','review','composition'],['schema_version','name','kind','canvas','camera','regions','facility_bindings','connections','presentation','review']);
  if($input['schema_version']!==1||$input['kind']!=='stylized_multi_site')throw new InvalidArgumentException('Nicht unterstütztes Masterkartenformat.');
  $this->team($team);$out=['schema_version'=>1,'name'=>self::text($input['name']),'kind'=>'stylized_multi_site'];
  $canvas=self::fields($input['canvas'],['width','height'],['width','height']);
  $out['canvas']=['width'=>self::number($canvas['width'],512,65536),'height'=>self::number($canvas['height'],256,65536)];
  $camera=self::fields($input['camera'],['center_x','center_y','zoom'],['center_x','center_y','zoom']);
  $out['camera']=['center_x'=>self::number($camera['center_x'],0,1),'center_y'=>self::number($camera['center_y'],0,1),'zoom'=>self::number($camera['zoom'],1,6)];
  $out['regions']=[];$canonical=[];$regionIds=[];$used=[];$selected=[];$scenes=[];$assets=[];$sourceReport=[];$warnings=[];$visualFrames=[];$visualPinned=['regions'=>[],'locked_hashes'=>[]];
  foreach(self::list($input['regions'],32) as $region){
   self::fields($region,['id','name','canonical_site_id','placement','sources'],['id','name','canonical_site_id','placement','sources']);
   $rid=self::key($region['id']);$sid=self::id($region['canonical_site_id']);
   if(isset($regionIds[$rid])||isset($canonical[$sid]))throw new InvalidArgumentException('Bereich oder kanonischer Standort mehrfach zugeordnet.');
   $regionIds[$rid]=true;$canonical[$sid]=true;$this->site($team,$sid);$identityMeta=null;$lineageChecks=[];
   $p=self::fields($region['placement'],['configured','x','y','scale','z','visible','rotation','layers'],['configured','x','y','scale','z','visible']);
   $r=['id'=>$rid,'name'=>self::text($region['name']),'canonical_site_id'=>$sid,'placement'=>['configured'=>self::flag($p['configured']),'x'=>self::number($p['x'],0,$out['canvas']['width']),'y'=>self::number($p['y'],0,$out['canvas']['height']),'scale'=>self::number($p['scale'],.05,16),'z'=>self::number($p['z'],-1000,1000),'visible'=>self::flag($p['visible'])],'sources'=>[]];
   if(array_key_exists('rotation',$p))$r['placement']['rotation']=self::number($p['rotation'],-180,180);
   if(array_key_exists('layers',$p)){
    $layers=self::fields($p['layers'],['background','geography','objects','slots','hotspots','boundaries']);
    foreach($layers as $k=>$v)$r['placement']['layers'][$k]=self::flag($v);
   }
   if(!$r['placement']['configured'])$warnings[]='Bereich '.$rid.': Platzierung noch nicht administrativ festgelegt.';
   $sourceIds=[];
   foreach(self::list($region['sources'],16) as $source){
    self::fields($source,['id','site_id','revision_id','snapshot_sha256','purpose','lineage_role','selection','assets'],['id','site_id','revision_id','snapshot_sha256','purpose','lineage_role','selection','assets']);
    $key=self::key($source['id']);if(isset($sourceIds[$key]))throw new InvalidArgumentException('Quellkennung im Bereich doppelt.');$sourceIds[$key]=true;
    $sourceSite=self::id($source['site_id']);$revision=self::id($source['revision_id']);$this->site($team,$sourceSite);
    $row=$this->rows('SELECT site_id,snapshot_json,kind FROM club_ground_revisions WHERE id=?'.$this->share(),[$revision])[0]??null;
    if(!$row||(int)$row['site_id']!==$sourceSite)throw new InvalidArgumentException('Quellrevision #'.$revision.' gehört nicht zu site_'.$sourceSite.'.');
    $hash=self::sha($source['snapshot_sha256']);if(!hash_equals($hash,hash('sha256',$row['snapshot_json'])))throw new InvalidArgumentException('Hash der Quellrevision #'.$revision.' stimmt nicht.');
    $scene=json_decode($row['snapshot_json'],true,512,JSON_THROW_ON_ERROR);$purpose=$source['purpose'];
    if($sourceSite===$sid){
     $meta=$scene['meta']??[];
     if($identityMeta!==null)foreach(['latitude','longitude'] as $coord)if(($identityMeta[$coord]??null)!==($meta[$coord]??null))throw new InvalidArgumentException('Widersprüchliche feste Identitätsquellen im Bereich.');
     $identityMeta=$meta;
    }
    if(!in_array($purpose,['identity','geography','artwork','objects'],true))throw new InvalidArgumentException('Ungültiger Quellenzweck.');
    if($purpose==='identity'&&$sourceSite!==$sid)throw new InvalidArgumentException('Identitätsquelle muss zum kanonischen Standort gehören.');
    $role=$source['lineage_role'];if($role!==null)$role=self::key($role);
    $sel=self::fields($source['selection'],['objects','slots','hotspots','routes','references','artwork_map','camera'],['objects','slots','hotspots','routes','references','artwork_map','camera']);
    $selection=[];$items=[];
    foreach(['objects','slots','hotspots','routes','references'] as $type){
     $available=$type==='hotspots'?($scene['artwork_map']['hotspots']??[]):($scene[$type]??[]);$lookup=[];
     foreach($available as $item)$lookup[(string)($type==='references'?$item['asset_id']:$item['id'])]=$item;
     $selection[$type]=[];$seen=[];
     foreach(self::list($sel[$type]) as $itemId){
      $itemId=$type==='references'?self::id($itemId):self::key($itemId);
      if(isset($seen[(string)$itemId])||!isset($lookup[(string)$itemId]))throw new InvalidArgumentException('Unbekanntes oder doppeltes '.$type.'-Element '.$itemId.' in Revision #'.$revision.'.');
      $seen[(string)$itemId]=true;$selection[$type][]=$itemId;$items[$type][(string)$itemId]=$lookup[(string)$itemId];
      if($type!=='references'){
       $identity=$sourceSite.'/'.$type.'/'.$itemId;
       if(isset($used[$identity]))throw new InvalidArgumentException('Element '.$identity.' ist mehreren Quellen oder Bereichen zugeordnet.');$used[$identity]=$rid.'/'.$key;
      }
     }
    }
    $selection['artwork_map']=self::flag($sel['artwork_map']);$selection['camera']=self::flag($sel['camera']);
    if($purpose==='identity'&&(array_filter($selection)))throw new InvalidArgumentException('Identitätsquelle darf keine Darstellungsobjekte auswählen.');
    if($selection['artwork_map']&&($purpose!=='artwork'||empty($scene['artwork_map']['asset_id'])))throw new InvalidArgumentException('Bildkartenquelle fehlt oder hat einen anderen Zweck.');
    $lineages=$scene['generator']['sources']??[];
    if(($scene['generator']['composition']??'')==='logical'&&!empty($selection['objects'])&&$role===null)throw new InvalidArgumentException('Logische Mehrstandortquelle benötigt eine eindeutige Herkunftsrolle.');
    if($role!==null){
     $lineage=array_values(array_filter($lineages,fn($s)=>($s['role']??'')===$role));
     if(count($lineage)!==1)throw new InvalidArgumentException('Herkunftsrolle ist in der Quellrevision nicht eindeutig belegt.');
     $lineageChecks[]=$lineage[0];
     foreach($selection['objects'] as $id)if(!str_starts_with($id,'auto_'.$role.'_'))throw new InvalidArgumentException('Objekt '.$id.' gehört nicht zur gewählten Herkunftsrolle.');
    }
    elseif(in_array($purpose,['geography','objects'],true)&&$sourceSite!==$sid&&!empty($selection['objects']))$lineageChecks[]=$scene['meta']??[];
    $assetData=$items;
    if($selection['artwork_map']){
     $map=$scene['artwork_map'];$assetData['map']=['asset_id'=>$map['asset_id'],'night_asset_id'=>$map['night_asset_id']??0];
     if(empty($map['reviewed'])||empty($map['rights_confirmed']))$warnings[]='Quelle '.$rid.'/'.$key.': Bildkarte oder Nutzungsrechte ungeprüft; nur Entwurf.';
     if(!empty($map['night_asset_id'])&&!ClubGroundArtworkMap::nightReady($map))$warnings[]='Quelle '.$rid.'/'.$key.': Nachtvorlage bleibt ungeprüft/gesperrt.';
    }
    if($selection['artwork_map']||(!isset($visualFrames[$rid])&&!empty($selection['objects']))){$view=$scene;$view['objects']=array_values($items['objects']??[]);if(!$selection['artwork_map'])unset($view['artwork_map']);$visualFrames[$rid]=ClubGroundWorldView::bounds($view);}
    if($selection['camera'])$assetData['camera']=$scene['camera']??[];
    $needed=self::assetIds($assetData);$manifest=[];$expected=[];
    foreach(self::list($source['assets'],512) as $asset){self::fields($asset,['asset_id','sha256'],['asset_id','sha256']);$aid=self::id($asset['asset_id']);if(isset($expected[$aid]))throw new InvalidArgumentException('Doppelte Bildbindung.');$expected[$aid]=self::sha($asset['sha256']);}
    $provided=array_keys($expected);sort($provided);if($provided!==$needed)throw new InvalidArgumentException('Assetmanifest entspricht nicht exakt den ausgewählten Quellbestandteilen.');
    foreach($needed as $aid){
     if(!isset($assets[$aid]))$assets[$aid]=$this->rows('SELECT id,team_id,kind,width,height,sha256,LOWER(SHA2(content,256)) actual_sha256 FROM club_ground_assets WHERE id=?'.$this->share(),[$aid])[0]??null;
     $a=$assets[$aid];if(!$a||!in_array((int)$a['team_id'],[0,$team],true))throw new InvalidArgumentException('Bild #'.$aid.' fehlt oder gehört einem anderen Verein.');
     if(!hash_equals($expected[$aid],strtolower($a['sha256']))||!hash_equals($expected[$aid],$a['actual_sha256']))throw new InvalidArgumentException('Inhalts- oder Metadatenhash von Bild #'.$aid.' stimmt nicht.');
     $manifest[]=['asset_id'=>$aid,'sha256'=>$expected[$aid]];
    }
    if($selection['artwork_map']){
     $visualPinned['regions'][$rid]=['asset_id'=>(int)$map['asset_id'],'sha256'=>$expected[$map['asset_id']],'rect'=>array_intersect_key($map,array_flip(['x','y','width','height']))];
     if((empty($map['reviewed'])||empty($map['rights_confirmed']))&&($row['kind']??'')!=='generated_world')$visualPinned['locked_hashes'][]=$expected[$map['asset_id']];
     if(!empty($map['night_asset_id'])&&!ClubGroundArtworkMap::nightReady($map))$visualPinned['locked_hashes'][]=$expected[$map['night_asset_id']];
    }
    $s=['id'=>$key,'site_id'=>$sourceSite,'revision_id'=>$revision,'snapshot_sha256'=>$hash,'purpose'=>$purpose,'lineage_role'=>$role,'selection'=>$selection,'assets'=>$manifest];
    $r['sources'][]=$s;$selected[$rid][$key]=$items;$scenes[$rid][$key]=['generator'=>['facilities'=>$scene['generator']['facilities']??[]]];
    $pendingSlots=count(array_filter($items['slots']??[],fn($slot)=>empty($slot['reviewed'])||empty($slot['released'])));
    if($pendingSlots)$warnings[]='Quelle '.$rid.'/'.$key.': '.$pendingSlots.' Bauplätze sind weiterhin ungeprüft oder nicht freigegeben.';
    $sourceReport[]=['region_id'=>$rid,'source_id'=>$key,'site_id'=>$sourceSite,'revision_id'=>$revision,'hash_verified'=>true,'asset_count'=>count($manifest),'available_objects'=>count($scene['objects']??[]),'selected_objects'=>count($selection['objects']),'selected_slots'=>count($selection['slots']),'pending_slots'=>$pendingSlots,'selected_hotspots'=>count($selection['hotspots']),'selected_references'=>count($selection['references'])];
    unset($scene,$items,$assetData,$row);
   }
   if(!$r['sources']||$identityMeta===null)throw new InvalidArgumentException('Jeder Bereich benötigt eine feste Quelle seines kanonischen Standorts.');
   foreach($lineageChecks as $lineage)foreach(['latitude','longitude'] as $coord)if(!isset($lineage[$coord],$identityMeta[$coord])||!is_numeric($lineage[$coord])||!is_numeric($identityMeta[$coord])||abs((float)$lineage[$coord]-(float)$identityMeta[$coord])>.000001)throw new InvalidArgumentException('Herkunftsrolle passt nicht zur festen Identitätsrevision des kanonischen Standorts.');
   $out['regions'][]=$r;
  }
  if(!$out['regions'])throw new InvalidArgumentException('Mindestens einen Bereich explizit zuordnen.');
  $out['facility_bindings']=[];$keys=[];$bound=[];
  foreach(self::list($input['facility_bindings'],128) as $binding){
   self::fields($binding,['key','region_id','primary','aliases'],['key','region_id','primary','aliases']);$key=self::key($binding['key']);$rid=self::key($binding['region_id']);
   if(!preg_match('/^[A-Z][A-Z0-9_]*$/D',$key)||isset($keys[$key])||!isset($regionIds[$rid]))throw new InvalidArgumentException('Doppelte oder ungültige Anlagenfunktion/Bereichsbindung.');$keys[$key]=true;
   $refs=[];foreach(array_merge([$binding['primary']],self::list($binding['aliases'],32)) as $i=>$ref){
    self::fields($ref,['source_id','type','id'],['source_id','type','id']);$src=self::key($ref['source_id']);$type=$ref['type'];$id=self::key($ref['id']);
    $plural=['object'=>'objects','slot'=>'slots','hotspot'=>'hotspots'][$type]??null;
    if(!$plural||!isset($selected[$rid][$src][$plural][$id]))throw new InvalidArgumentException('Anlagenbindung zeigt nicht auf ein ausgewähltes Quellelement.');
    $item=$selected[$rid][$src][$plural][$id];$scene=$scenes[$rid][$src];$actual=$item['slot_key']??'';
    if($type==='object')foreach($scene['generator']['facilities']??[] as $facility)if(($facility['object_id']??'')===$id)$actual=$facility['slot_key'];
    if($actual!==$key&&!($i>0&&$type==='hotspot'&&$actual===''))throw new InvalidArgumentException('Anlagenfunktion ist für das Quellelement nicht belegt.');
    $unique=$rid.'/'.$src.'/'.$type.'/'.$id;if(isset($bound[$unique]))throw new InvalidArgumentException('Anlagenanker mehrfach gebunden.');$bound[$unique]=true;
    $refs[]=['source_id'=>$src,'type'=>$type,'id'=>$id];
   }
   $out['facility_bindings'][]=['key'=>$key,'region_id'=>$rid,'primary'=>$refs[0],'aliases'=>array_slice($refs,1)];
  }
  $out['connections']=[];$connectionIds=[];
  foreach(self::list($input['connections'],128) as $c){
   self::fields($c,['id','name','type','width','from','to','points','reviewed'],['id','name','type','width','from','to','points','reviewed']);
   $id=self::key($c['id']);if(isset($connectionIds[$id]))throw new InvalidArgumentException('Doppelte Verbindungskennung.');$connectionIds[$id]=true;
   if(!in_array($c['type'],['road','footpath'],true)||$c['reviewed']!==false)throw new InvalidArgumentException('Verbindungen bleiben ungeprüfte Straßen-/Wegentwürfe.');
   $ends=[];foreach(['from','to'] as $end){$e=self::fields($c[$end],['region_id','x','y'],['region_id','x','y']);$rid=self::key($e['region_id']);if(!isset($regionIds[$rid]))throw new InvalidArgumentException('Verbindung zeigt auf unbekannten Bereich.');$ends[$end]=['region_id'=>$rid,'x'=>self::number($e['x'],0,65536),'y'=>self::number($e['y'],0,65536)];}
   if($ends['from']['region_id']===$ends['to']['region_id'])throw new InvalidArgumentException('Weltverbindungen benötigen zwei unterschiedliche Bereiche.');
   $points=[];foreach(self::list($c['points'],198) as $point){self::fields($point,['x','y'],['x','y']);$points[]=['x'=>self::number($point['x'],0,$out['canvas']['width']),'y'=>self::number($point['y'],0,$out['canvas']['height'])];}
   $out['connections'][]=['id'=>$id,'name'=>self::text($c['name']),'type'=>$c['type'],'width'=>self::number($c['width'],2,120),'from'=>$ends['from'],'to'=>$ends['to'],'points'=>$points,'reviewed'=>false];
  }
  $p=self::fields($input['presentation'],['light','weather','motion','matchday','intensity'],['light','weather','motion','matchday','intensity']);
  if(!in_array($p['light'],['day','night'],true)||!in_array($p['weather'],['none','rain','snow'],true))throw new InvalidArgumentException('Ungültiger Darstellungszustand.');
  $out['presentation']=['light'=>$p['light'],'weather'=>$p['weather'],'motion'=>self::flag($p['motion']),'matchday'=>self::flag($p['matchday']),'intensity'=>self::number($p['intensity'],0,2)];
  self::fields($input['review'],['status'],['status']);if($input['review']['status']!=='pending')throw new InvalidArgumentException('Phase 1 speichert ausschließlich ungeprüfte Gesamtentwürfe.');$out['review']=['status'=>'pending'];
  if($out['connections'])$warnings[]='Weltverbindungen sind fiktive, ungeprüfte Entwürfe; keine Animationsfreigabe.';
  if(isset($input['composition']))$out['composition']=ClubGroundWorldVisual::normalize($input['composition'],$out,$visualFrames,$visualPinned,fn($id,$hash,$reference=false)=>$this->visualMetadata($team,$id,$hash,$reference),$selected);
  return ['document'=>$out,'sources'=>$sourceReport,'warnings'=>array_values(array_unique($warnings)),'phase'=>2,'publish_available'=>self::releaseCheck($out)['publish_available']];
 }
 private function visualMetadata(int $team,int $id,string $hash,bool $reference=false):array{
  // Repeated texture pieces share one verified BLOB in this transaction only.
  $a=$this->visualMetadataCache[$id]??=$this->rows('SELECT id,team_id,name,kind,mime,width,height,sha256,LOWER(SHA2(content,256)) actual_sha256 FROM club_ground_assets WHERE id=?'.$this->share(),[$id])[0]??null;
  if(!$a||!in_array((int)$a['team_id'],[0,$team],true)||!in_array($a['kind'],$reference?['image','sprite','reference']:['image','sprite'],true)||$a['mime']!=='image/png'||!hash_equals($hash,strtolower($a['sha256']))||!hash_equals($hash,$a['actual_sha256']))throw new InvalidArgumentException('Composer-Bild fehlt, ist privat/fremd oder hat einen abweichenden Hash.');return $a;
 }
 public function visualAssets(int $team):array{return $this->transaction(false,function()use($team){$this->team($team);return $this->rows("SELECT id,name,width,height,sha256 FROM club_ground_assets WHERE team_id IN(0,?) AND kind IN('image','sprite') AND mime='image/png' ORDER BY id DESC LIMIT 2000",[$team]);});}
 public function bundleManifest(int $team):array{return $this->transaction(false,function()use($team){$this->team($team);$m=ClubGroundWorldBundle::manifest();return $team===$m['team_id']?$m:[];});}
 public function bundleImport(int $team,int $version):array{return $this->transaction(true,function()use($team,$version){
  $row=$this->locked($team,$version);$doc=$this->document($team,json_decode($row['draft_json'],true,512,JSON_THROW_ON_ERROR))['document'];$m=ClubGroundWorldBundle::manifest();ClubGroundWorldBundle::check($m,$team,$doc);
  $lock='club_ground_assets_'.$team;if(empty($this->rows('SELECT GET_LOCK(?,0) acquired',[$lock])[0]['acquired']))throw new RuntimeException('Bildimport ist bereits aktiv.',409);
  try{$created=0;$reused=0;$result=[];$total=(int)$this->rows('SELECT COALESCE(SUM(bytes),0) n FROM club_ground_assets WHERE team_id=?',[$team])[0]['n'];$packet=(int)$this->rows('SELECT @@max_allowed_packet n')[0]['n'];
   foreach($m['assets'] as $key=>$a){$bytes=ClubGroundWorldBundle::bytes($key,$a);$existing=$this->rows('SELECT id FROM club_ground_assets WHERE team_id=? AND kind=? AND sha256=? ORDER BY id LIMIT 1 FOR UPDATE',[$team,$a['kind'],$a['sha256']])[0]??null;
    if($existing){$asset=$this->visualMetadata($team,(int)$existing['id'],$a['sha256'],true);$reused++;}
    else{if($total+strlen($bytes)>536870912||strlen($bytes)>max(0,$packet-262144))throw new InvalidArgumentException('Assetbudget oder Datenbank-Paketlimit reicht nicht aus.');$this->rows('INSERT INTO club_ground_assets(team_id,name,kind,mime,width,height,bytes,sha256,content,created_by,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?)',[$team,$a['name'],$a['kind'],'image/png',$a['width'],$a['height'],strlen($bytes),$a['sha256'],$bytes,$this->adminId,time()]);$id=(int)$this->connection->insert_id;$asset=$this->visualMetadata($team,$id,$a['sha256'],true);$total+=strlen($bytes);$created++;}
    $result[$key]=array_intersect_key($asset,array_flip(['id','name','kind','width','height','sha256']));unset($bytes);
   }return ['created'=>$created,'reused'=>$reused,'assets'=>$result,'world_unchanged'=>true];
  }finally{$this->rows('SELECT RELEASE_LOCK(?) released',[$lock]);}
 });}
 public function bundlePrepare(int $team,int $version):array{return $this->transaction(false,function()use($team,$version){
  $row=$this->rows('SELECT * FROM club_ground_worlds WHERE team_id=?',[$team])[0]??null;if(!$row||(int)$row['edit_version']!==$version)throw new RuntimeException('Welt wurde geändert. Serverstand neu laden.',409);
  $v=$this->document($team,json_decode($row['draft_json'],true,512,JSON_THROW_ON_ERROR));$m=ClubGroundWorldBundle::manifest();ClubGroundWorldBundle::check($m,$team,$v['document']);$snapshots=[];foreach($v['document']['regions'] as $r)foreach($r['sources'] as $s)if(!isset($snapshots[$s['revision_id']]))$snapshots[$s['revision_id']]=json_decode($this->rows('SELECT snapshot_json FROM club_ground_revisions WHERE id=?',[$s['revision_id']])[0]['snapshot_json'],true,512,JSON_THROW_ON_ERROR);
  $view=$this->composeVisual($team,$v,$snapshots);$assets=[];foreach($m['assets'] as $key=>$a){$found=$this->rows('SELECT id FROM club_ground_assets WHERE team_id=? AND kind=? AND sha256=? ORDER BY id LIMIT 1',[$team,$a['kind'],$a['sha256']])[0]??null;if(!$found)throw new InvalidArgumentException('Bildpaket zuerst als Arbeitsmaterial importieren.');$assets[$key]=$this->visualMetadata($team,(int)$found['id'],$a['sha256'],true);}
  $arena=array_values(array_filter($view['visual']['images'],fn($i)=>($i['region_id']??null)==='stadium'));if(count($arena)!==1)throw new InvalidArgumentException('Bestehende Arena-Day-Zuordnung fehlt.');$assets['arena']=$this->visualMetadata($team,$arena[0]['asset_id'],$arena[0]['sha256']);
  $candidate=ClubGroundWorldBundle::prepare($v['document'],$view,$assets);$normalized=$this->document($team,$candidate);return $this->composeVisual($team,$normalized,$snapshots);
 });}

 public function masterImport(int $team,int $version):array{return $this->transaction(true,function()use($team,$version){$row=$this->locked($team,$version);$doc=$this->document($team,json_decode($row['draft_json'],true,512,JSON_THROW_ON_ERROR))['document'];ClubGroundWorldBundle::check(ClubGroundWorldBundle::manifest(),$team,$doc);$m=ClubGroundWorldBundle::masterManifest();if($m['team_id']!==$team)throw new InvalidArgumentException('Dieses Masterbild gehört zu einem anderen Verein.');$lock='club_ground_assets_'.$team;if(empty($this->rows('SELECT GET_LOCK(?,0) acquired',[$lock])[0]['acquired']))throw new RuntimeException('Bildimport läuft bereits.',409);try{$bytes=ClubGroundWorldBundle::masterBytes($m);$found=$this->rows("SELECT id FROM club_ground_assets WHERE team_id=? AND kind='image' AND sha256=? ORDER BY id LIMIT 1 FOR UPDATE",[$team,$m['sha256']])[0]??null;if($found){$asset=$this->visualMetadata($team,(int)$found['id'],$m['sha256']);return ['asset_id'=>(int)$asset['id'],'created'=>false,'world_unchanged'=>true];}$total=(int)$this->rows('SELECT COALESCE(SUM(bytes),0) n FROM club_ground_assets WHERE team_id=?',[$team])[0]['n'];$packet=(int)$this->rows('SELECT @@max_allowed_packet n')[0]['n'];if($total+strlen($bytes)>536870912||strlen($bytes)>max(0,$packet-262144))throw new InvalidArgumentException('Bildbudget oder MySQL-Paketlimit reicht für die Gesamtgrafik nicht aus.');$this->rows('INSERT INTO club_ground_assets(team_id,name,kind,mime,width,height,bytes,sha256,content,created_by,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?)',[$team,$m['name'],'image','image/png',$m['width'],$m['height'],strlen($bytes),$m['sha256'],$bytes,$this->adminId,time()]);return ['asset_id'=>(int)$this->connection->insert_id,'created'=>true,'world_unchanged'=>true];}finally{$this->rows('SELECT RELEASE_LOCK(?) released',[$lock]);}});}
 public function masterPrepare(int $team,int $version,int $assetId=0):array{return $this->transaction(false,function()use($team,$version,$assetId){$row=$this->rows('SELECT * FROM club_ground_worlds WHERE team_id=?',[$team])[0]??null;if(!$row||(int)$row['edit_version']!==$version)throw new RuntimeException('Welt wurde geändert. Serverstand laden.',409);$doc=json_decode($row['draft_json'],true,512,JSON_THROW_ON_ERROR);if(!$assetId){$m=ClubGroundWorldBundle::masterManifest();$assetId=(int)($this->rows("SELECT id FROM club_ground_assets WHERE team_id=? AND kind='image' AND sha256=? ORDER BY id LIMIT 1",[$team,$m['sha256']])[0]['id']??0);}if(!$assetId)throw new InvalidArgumentException('Gesamtgrafik zuerst importieren oder ein Bild auswählen.');$hash=$this->rows('SELECT sha256 FROM club_ground_assets WHERE id=?',[$assetId])[0]['sha256']??'';$a=$this->visualMetadata($team,$assetId,$hash);$profile=ClubGroundWorldBundle::masterManifest();if($a['sha256']===$profile['sha256']&&$team!==$profile['team_id'])throw new InvalidArgumentException('Die Bayern-Gesamtgrafik darf keinem anderen Verein automatisch zugeordnet werden.');$snapshots=[];$validation=$this->document($team,$doc);foreach($doc['regions'] as $r)foreach($r['sources'] as $source)if(!isset($snapshots[$source['revision_id']]))$snapshots[$source['revision_id']]=json_decode($this->rows('SELECT snapshot_json FROM club_ground_revisions WHERE id=?',[$source['revision_id']])[0]['snapshot_json'],true,512,JSON_THROW_ON_ERROR);$view=$this->composeVisual($team,$validation,$snapshots);if(($doc['composition']['master']['asset_id']??null)===$assetId)return $view;$candidate=ClubGroundWorldBundle::prepareMaster($doc,$view,$a);return $this->composeVisual($team,$this->document($team,$candidate),$snapshots);});}
 public function visualImage(int $team,int $id,string $hash,int $width):array{return $this->transaction(false,function()use($team,$id,$hash,$width){
  $this->team($team);$a=$this->visualMetadata($team,$id,$hash,true);if($width<0||$width>2048)throw new InvalidArgumentException('Ungültige Vorschaubreite.');$content=$this->rows('SELECT content FROM club_ground_assets WHERE id=?',[$id])[0]['content'];
  if($width>0&&$width<(int)$a['width']){
   if(!function_exists('imagecreatefromstring'))return ['content'=>$content,'width'=>(int)$a['width']];
   $height=(int)round($width*$a['height']/$a['width']);if($height>8192)throw new InvalidArgumentException('Vorschau ist zu hoch.');
   $limit=ini_parse_quantity(ini_get('memory_limit'));$need=(int)$a['width']*(int)$a['height']*6+$width*$height*5+16777216;
   if($limit>0&&memory_get_usage(true)+$need>$limit)throw new RuntimeException('PHP-Arbeitsspeicher reicht für diese Bildvorschau nicht aus.',503);
   $source=@imagecreatefromstring($content);if(!$source)throw new InvalidArgumentException('PNG kann nicht dekodiert werden.');$target=imagecreatetruecolor($width,$height);imagealphablending($target,false);imagesavealpha($target,true);imagefill($target,0,0,imagecolorallocatealpha($target,0,0,0,127));imagecopyresampled($target,$source,0,0,0,0,$width,$height,$a['width'],$a['height']);ob_start();imagepng($target);$content=ob_get_clean();imagedestroy($target);imagedestroy($source);return ['content'=>$content,'width'=>$width];
  }return ['content'=>$content,'width'=>(int)$a['width']];
 });}
 private function composeVisual(int $team,array $validation,array $snapshots):array{
  $result=ClubGroundWorldView::compose($validation,$snapshots);$pinned=['regions'=>[],'locked_hashes'=>[]];$meta=[];
  foreach($result['regions'] as $r)foreach($r['views'] as $view)if($view['mode']==='artwork'){$m=$view['scene']['artwork_map'];$a=$this->rows('SELECT id,width,height,sha256 FROM club_ground_assets WHERE id=?',[$m['asset_id']])[0];$meta[$m['asset_id']]=$a;$pinned['regions'][$r['id']]=['asset_id'=>(int)$m['asset_id'],'sha256'=>strtolower($a['sha256']),'rect'=>array_intersect_key($m,array_flip(['x','y','width','height']))];if(empty($m['reviewed'])||empty($m['rights_confirmed']))$pinned['locked_hashes'][]=strtolower($a['sha256']);}
  foreach($validation['document']['regions'] as $r)foreach($r['sources'] as $s){$m=$snapshots[$s['revision_id']]['artwork_map']??[];if($s['selection']['artwork_map']&&!empty($m['night_asset_id'])&&!ClubGroundArtworkMap::nightReady($m))foreach($s['assets'] as $a)if($a['asset_id']===$m['night_asset_id'])$pinned['locked_hashes'][]=$a['sha256'];}
  foreach(['regions','elements'] as $k)foreach($validation['document']['composition'][$k]??[] as $v)$meta[$v['asset_id']]=$this->visualMetadata($team,$v['asset_id'],$v['sha256']);
  if(isset($validation['document']['composition']['master'])){$m=$validation['document']['composition']['master'];$meta[$m['asset_id']]=$this->visualMetadata($team,$m['asset_id'],$m['sha256']);}
  foreach($validation['document']['composition']['references']??[] as $v)$meta[$v['asset_id']]=$this->visualMetadata($team,$v['asset_id'],$v['sha256'],true);
  $result['living_sources']=[];foreach($validation['document']['regions'] as $r)foreach($r['sources'] as $source){$scene=$snapshots[$source['revision_id']];if($source['selection']['artwork_map']&&isset($scene['artwork_map'])&&($scene['artwork_map']['asset_id']??0)===($validation['document']['composition']['master']['asset_id']??-1))$result['living_sources'][]=['map'=>$scene['artwork_map'],'routes'=>array_values(array_filter($scene['routes'],fn($route)=>in_array($route['id'],$source['selection']['routes'],true)))];}
  $result['visual']=ClubGroundWorldVisual::describe($validation['document'],$result['regions'],$meta,$pinned);return $result;
 }
 /** Explicit first draft, reusing published sources when the club already has locations. */
 public static function releaseCheck(array $doc):array{
  $errors=[];$warnings=[];$m=$doc['composition']['master']??null;if(!$m)return ['publish_available'=>false,'errors'=>['Keine Mastergrafik vorhanden.'],'warnings'=>[]];
  if(!$m['rights']['confirmed'])$errors[]='Nutzungsrechte der Mastergrafik nicht ausdrücklich bestätigt.';
  foreach($m['regions'] as $r)if(!$r['review']['confirmed'])$errors[]='Bereich nicht visuell/architektonisch geprüft: '.$r['region_id'];
  foreach($m['markers'] as $h)if(!$h['points']||!$h['review']['confirmed'])$errors[]='Bildposition oder Zuordnung ungeprüft: '.$h['name'];
  $stadiums=count(array_filter($doc['facility_bindings'],fn($b)=>$b['key']==='STADIUM'));if($stadiums!==1)$errors[]='Genau eine belegte STADIUM-Funktion erforderlich; vorhanden: '.$stadiums;
  foreach($doc['regions'] as $r)if(!$r['placement']['configured'])$errors[]='Bereichsanordnung noch nicht bestätigt: '.$r['name'];
  foreach($doc['facility_bindings'] as $binding){$positioned=false;foreach([$binding['primary'],...$binding['aliases']] as $target)foreach($m['markers'] as $h)if($h['region_id']===$binding['region_id']&&$h['source_id']===$target['source_id']&&$h['type']===$target['type']&&$h['target_id']===$target['id']&&$h['points']&&$h['review']['confirmed'])$positioned=true;if(!$positioned)$errors[]='Funktionsgebäude ohne geprüfte Bildposition: '.$binding['key'];}
  foreach($m['analysis']['regions']??[] as $r)if($r['status']==='unresolved')$errors[]='Automatisch nicht lokalisierter Bereich: '.$r['region_id'];
  if(isset($m['generation'])&&!isset($m['analysis']))$errors[]='Generierte Welt benötigt die vollständige Bildanalyse vor einer neuen Veröffentlichung.';
  if(isset($m['analysis'])&&!$m['analysis']['review']['confirmed'])$errors[]='Automatische Bereichs-, Objekt- und Routenanalyse noch nicht fachlich bestätigt.';
  foreach($m['recognition']['items']??[] as $i)if($i['status']==='proposed')$warnings[]='Offener Bildvorschlag: '.$i['label'];
  $warnings[]='Bauplatzsperren und bestehende Kosten-/Ausbauprüfungen bleiben wirksam. Nachtbildrechte werden hier nicht erteilt.';return ['publish_available'=>!$errors,'errors'=>$errors,'warnings'=>$warnings];
 }
 public function publicationReport(int $team):array{$view=$this->compose($team);return self::releaseCheck($view['document']);}
 public function unpublishWorld(int $team,int $version):array{$editor=new ClubGroundEditorService((object)['connection'=>$this->connection]);$editor->acquireClubLock($team);try{return $this->transaction(true,function()use($team,$version){$row=$this->locked($team,$version);if(!$row['published_revision_id'])throw new InvalidArgumentException('Keine Masterwelt veröffentlicht.');$doc=json_decode($row['draft_json'],true,512,JSON_THROW_ON_ERROR);$this->appendRevision((int)$row['id'],$doc,'unpublish','Masterwelt ausdrücklich zurückgezogen; Standort-Fallback');$this->rows('UPDATE club_ground_worlds SET published_revision_id=NULL,edit_version=edit_version+1,updated_by=?,updated_at=? WHERE id=?',[$this->adminId,time(),$row['id']]);return ['world_id'=>(int)$row['id'],'edit_version'=>$version+1,'published_revision_id'=>null];});}finally{$editor->releaseClubLock($team);}}
 public function publishWorld(int $team,int $version,string $approval):array{
  if(mb_strlen(trim($approval))<20||mb_strlen($approval)>140)throw new InvalidArgumentException('Ausdrückliche fachliche Gesamtfreigabe mit nachvollziehbarem Vermerk (20–140 Zeichen) erforderlich.');
  $editor=new ClubGroundEditorService((object)['connection'=>$this->connection]);$editor->acquireClubLock($team);try{return $this->transaction(true,function()use($team,$version,$approval){$row=$this->locked($team,$version);$v=$this->document($team,json_decode($row['draft_json'],true,512,JSON_THROW_ON_ERROR));$report=self::releaseCheck($v['document']);if(!$report['publish_available'])throw new InvalidArgumentException(implode(' ',$report['errors']));$revision=$this->appendRevision((int)$row['id'],$v['document'],'publish','Freigegeben: '.trim($approval));$this->rows('UPDATE club_ground_worlds SET published_revision_id=?,edit_version=edit_version+1,updated_by=?,updated_at=? WHERE id=?',[$revision,$this->adminId,time(),$row['id']]);return ['world_id'=>(int)$row['id'],'published_revision_id'=>$revision,'edit_version'=>$version+1];});}finally{$editor->releaseClubLock($team);}
 }
 public function generatedCreate(int $team,array $result):array{return $this->transaction(true,function()use($team,$result){
  $this->team($team);
  if($this->rows('SELECT id FROM club_ground_worlds WHERE team_id=? FOR UPDATE',[$team]))throw new RuntimeException('Für diesen Verein existiert bereits eine Masterwelt.',409);
  $sites=$this->rows('SELECT id,published_revision_id FROM club_ground_sites WHERE team_id=? FOR UPDATE',[$team]);
  $db=(object)['connection'=>$this->connection];$job=(new ClubGroundWorldGenerator($db))->prepare($team,null,null);ClubGroundWorldGenerator::validateResult($result,$job);
  if($sites)return $this->generatedFromExistingSites($team,$sites,$job,$result);
  $editor=new ClubGroundEditorService($db);$assetId=$editor->importPng($team,$job['club']['name'].' · private KI-Welt','image',base64_decode($result['png_base64'],true),$this->adminId);$asset=$editor->asset($assetId);
  $scene=ClubGroundScene::blank($job['club']['name'].' · generierter Gesamtbereich','other');$scene['meta']['timezone']='UTC';$scene['canvas']=['width'=>$job['image']['width'],'height'=>$job['image']['height']];$scene['meta']['architecture']='Unveröffentlichte KI-Interpretation. Keine bestätigte reale Architektur, lokale Zeitzone oder reale Gesamtgeografie; UTC als technischer Zeitfallback.';$scene['artwork_map']=['enabled'=>true,'asset_id'=>$assetId,'x'=>0,'y'=>0,'width'=>$asset['width'],'height'=>$asset['height'],'reviewed'=>false,'rights_confirmed'=>false,'hotspots'=>[]];
  $stadiumDetections=array_values(array_filter($result['detections'],fn($d)=>($d['category']??'')==='stadium'));
  foreach($result['detections'] as $i=>$d){if($i>=200)break;$scene['artwork_map']['hotspots'][]=['id'=>$d['id'],'name'=>$d['label'],'points'=>array_map(fn($p)=>['x'=>$p['x']*$asset['width'],'y'=>$p['y']*$asset['height']],$d['points']),'reviewed'=>false,'slot_key'=>count($stadiumDetections)===1&&$d['category']==='stadium'?'STADIUM':'','info'=>'KI-Erkennungsvorschlag; Identität und Architektur nicht bestätigt.'];}
  $scene=ClubGroundScene::validate($scene,[$assetId=>$asset]);$now=time();$this->rows('INSERT INTO club_ground_sites(team_id,name,kind,active,draft_json,edit_version,updated_at,created_at) VALUES(?,?,?,1,?,1,?,?)',[$team,$scene['meta']['name'],'other',self::json($scene),$now,$now]);$site=(int)$this->connection->insert_id;$this->rows('INSERT INTO club_ground_revisions(site_id,label,kind,snapshot_json,created_by,created_at) VALUES(?,?,?,?,?,?)',[$site,'Explizit angelegter KI-Gesamtbereich','generated_world',self::json($scene),$this->adminId,$now]);$revision=(int)$this->connection->insert_id;
  $source=['id'=>'generated','site_id'=>$site,'revision_id'=>$revision,'snapshot_sha256'=>hash('sha256',self::json($scene)),'purpose'=>'artwork','lineage_role'=>null,'selection'=>['objects'=>[],'slots'=>[],'routes'=>[],'references'=>[],'hotspots'=>array_column($scene['artwork_map']['hotspots'],'id'),'artwork_map'=>true,'camera'=>false],'assets'=>[['asset_id'=>$assetId,'sha256'=>$asset['sha256']]]];
  $proof=['confirmed'=>false,'signature'=>'','note'=>'Generierung und Identitäten nicht visuell freigegeben.'];$m=['name'=>$job['club']['name'].' · KI-Welt','asset_id'=>$assetId,'sha256'=>$asset['sha256'],'rect'=>['x'=>0,'y'=>0,'width'=>$asset['width'],'height'=>$asset['height']],'rights'=>$proof,'regions'=>[['region_id'=>'club','frame'=>['x'=>0,'y'=>0,'width'=>$asset['width'],'height'=>$asset['height']],'boundary'=>[['x'=>0,'y'=>0],['x'=>1,'y'=>0],['x'=>1,'y'=>1],['x'=>0,'y'=>1]],'review'=>$proof]],'markers'=>[]];
  foreach($scene['artwork_map']['hotspots'] as $h)$m['markers'][]=['id'=>$h['id'],'name'=>$h['name'],'region_id'=>'club','source_id'=>'generated','type'=>'hotspot','target_id'=>$h['id'],'points'=>array_map(fn($p)=>['x'=>$p['x']/$asset['width'],'y'=>$p['y']/$asset['height']],$h['points']),'review'=>$proof];
  $doc=['schema_version'=>1,'name'=>$job['club']['name'].' · Vereinswelt','kind'=>'stylized_multi_site','canvas'=>['width'=>$asset['width'],'height'=>$asset['height']],'camera'=>['center_x'=>.5,'center_y'=>.5,'zoom'=>1],'regions'=>[['id'=>'club','name'=>$job['club']['name'],'canonical_site_id'=>$site,'placement'=>['configured'=>true,'x'=>0,'y'=>0,'scale'=>1,'z'=>0,'visible'=>true],'sources'=>[$source]]],'facility_bindings'=>[],'connections'=>[],'presentation'=>['light'=>'day','weather'=>'none','motion'=>false,'matchday'=>false,'intensity'=>1],'review'=>['status'=>'pending'],'composition'=>['regions'=>[],'elements'=>[],'master'=>$m]];
  foreach($scene['artwork_map']['hotspots'] as $h)if($h['slot_key']==='STADIUM')$doc['facility_bindings'][]=['key'=>'STADIUM','region_id'=>'club','primary'=>['source_id'=>'generated','type'=>'hotspot','id'=>$h['id']],'aliases'=>[]];
  $analysis=$result['analysis'];$analysis['image_sha256']=$asset['sha256'];$analysis['review']=$proof;$doc['composition']['master']['analysis']=$analysis;$doc['composition']['master']['living']=['time'=>'auto','weather'=>'auto','quality'=>'medium','paused'=>false,'matchday'=>false,'intensity'=>1];
  $doc['composition']['master']['generation']=['provider'=>'local_comfyui','prompt_id'=>$result['receipt']['prompt_id'],'workflow_sha256'=>$result['receipt']['workflow_sha256'],'job_context_sha256'=>$job['context_sha256']];
  if(isset($result['receipt']['workflow_model']))$doc['composition']['master']['generation']['model_id']=$result['receipt']['workflow_model'];
  $doc=$this->document($team,$doc)['document'];$m=$doc['composition']['master'];
  $items=$result['detections'];foreach($items as &$d){$d['status']='proposed';$d['binding']=in_array($d['id'],array_column($m['markers'],'id'),true)?['region_id'=>'club','source_id'=>'generated','type'=>'hotspot','target_id'=>$d['id']]:null;}unset($d);$doc['composition']['master']['recognition']=['schema_version'=>1,'image_sha256'=>$asset['sha256'],'width'=>(int)$asset['width'],'height'=>(int)$asset['height'],'context_sha256'=>ClubGroundWorldRecognition::context($m,$doc,$asset),'model'=>$result['model'],'items'=>$items];
  $v=$this->document($team,$doc);$this->rows('INSERT INTO club_ground_worlds(team_id,draft_json,edit_version,created_by,updated_by,created_at,updated_at) VALUES(?,?,1,?,?,?,?)',[$team,self::json($v['document']),$this->adminId,$this->adminId,$now,$now]);$world=(int)$this->connection->insert_id;$rev=$this->appendRevision($world,$v['document'],'create','Erster KI-Weltentwurf ausdrücklich angelegt');return ['world_id'=>$world,'saved_revision_id'=>$rev,'edit_version'=>1,'published_revision_id'=>null];
 });}
 private function generatedFromExistingSites(int $team,array $sites,array $job,array $result): array {
  if(!$job['regions']||count($job['facility_bindings'])!==1)throw new RuntimeException('Die bestehenden Standorte enthalten keinen eindeutigen Stadionanker.',409);
  $published=array_column($sites,'published_revision_id','id');
  $doc=[
   'schema_version'=>1,'name'=>$job['club']['name'].' · Vereinswelt','kind'=>'stylized_multi_site',
   'canvas'=>$job['image'],'camera'=>['center_x'=>.5,'center_y'=>.5,'zoom'=>1],
   'regions'=>[],'facility_bindings'=>$job['facility_bindings'],'connections'=>[],
   'presentation'=>['light'=>'day','weather'=>'none','motion'=>false,'matchday'=>false,'intensity'=>1],
   'review'=>['status'=>'pending'],'composition'=>['regions'=>[],'elements'=>[]],
  ];
  $snapshots=[];
  foreach($job['regions'] as $region){
   $site=$region['canonical_site_id'];
   $revision=$region['revision_id'];
   if((int)($published[$site]??0)!==$revision)throw new RuntimeException('Standort wurde seit der Generierung geändert.',409);
   $source=$this->rows('SELECT snapshot_json FROM club_ground_revisions WHERE id=? AND site_id=?',[$revision,$site])[0]??null;
   if(!$source)throw new RuntimeException('Die veröffentlichte Quellrevision fehlt.',409);
   $scene=$snapshots[$revision]=json_decode($source['snapshot_json'],true,512,JSON_THROW_ON_ERROR);
   $objectIds=array_column($region['objects'],'id');
   $objects=array_filter($scene['objects'],static fn($o)=>in_array($o['id'],$objectIds,true));
   $slots=$scene['slots']??[];
   $slotIds=array_column($slots,'id');
   $assets=[];
   foreach(self::assetIds(['objects'=>$objects,'slots'=>$slots]) as $id){
    $row=$this->rows('SELECT sha256 FROM club_ground_assets WHERE id=?',[$id])[0]??null;
    if(!$row)throw new RuntimeException('Festes Quellbild fehlt.',409);
    $assets[]=['asset_id'=>$id,'sha256'=>$row['sha256']];
   }
   $doc['regions'][]=['id'=>$region['id'],'name'=>$region['name'],'canonical_site_id'=>$site,
    'placement'=>['configured'=>false,'x'=>0,'y'=>0,'scale'=>1,'visible'=>true,'z'=>0],
    'sources'=>[['id'=>$region['source_id'],'site_id'=>$site,'revision_id'=>$revision,
     'snapshot_sha256'=>hash('sha256',$source['snapshot_json']),'purpose'=>'geography','lineage_role'=>$region['lineage_role'],
     'selection'=>['objects'=>$objectIds,'slots'=>$slotIds,'hotspots'=>[],'references'=>[],'routes'=>[],'artwork_map'=>false,'camera'=>false],
     'assets'=>$assets]]];
  }
  $view=$this->composeVisual($team,$this->document($team,$doc),$snapshots);
  $editor=new ClubGroundEditorService((object)['connection'=>$this->connection]);
  $assetId=$editor->importPng($team,$job['club']['name'].' · private KI-Welt','image',base64_decode($result['png_base64'],true),$this->adminId);
  $candidate=ClubGroundWorldGenerator::candidate($result,$job,$view,$editor->asset($assetId));
  $validation=$this->document($team,$candidate);
  $now=time();
  $this->rows('INSERT INTO club_ground_worlds(team_id,draft_json,edit_version,created_by,updated_by,created_at,updated_at) VALUES(?,?,1,?,?,?,?)',
   [$team,self::json($validation['document']),$this->adminId,$this->adminId,$now,$now]);
  $world=(int)$this->connection->insert_id;
  $revision=$this->appendRevision($world,$validation['document'],'create','Privater KI-Weltentwurf mit bestehenden Standortrevisionen');
  return ['world_id'=>$world,'saved_revision_id'=>$revision,'edit_version'=>1,'published_revision_id'=>null];
 }
 /** Atomic private image staging; failed validation leaves no asset or world mutation. */
 public function generatedImport(int $team,int $version,array $input,array $result):array{return $this->transaction(true,function()use($team,$version,$input,$result){
  $row=$this->locked($team,$version);$validation=$this->document($team,$input);$snapshots=[];foreach($validation['document']['regions'] as $r)foreach($r['sources'] as $source)if(!isset($snapshots[$source['revision_id']]))$snapshots[$source['revision_id']]=json_decode($this->rows('SELECT snapshot_json FROM club_ground_revisions WHERE id=?',[$source['revision_id']])[0]['snapshot_json'],true,512,JSON_THROW_ON_ERROR);
  $view=$this->composeVisual($team,$validation,$snapshots);$world=$row;$world['document']=$validation['document'];$db=(object)['connection'=>$this->connection];$job=(new ClubGroundWorldGenerator($db))->prepare($team,$world,$view);ClubGroundWorldGenerator::validateResult($result,$job);$bytes=base64_decode($result['png_base64'],true);
  $im=imagecreatefromstring($bytes);imagealphablending($im,false);imagesavealpha($im,true);ob_start();imagepng($im);$clean=ob_get_clean();imagedestroy($im);$sha=hash('sha256',$clean);
  $found=$this->rows("SELECT id FROM club_ground_assets WHERE team_id=? AND kind='image' AND sha256=? LIMIT 1 FOR UPDATE",[$team,$sha])[0]??null;$editor=new ClubGroundEditorService($db);$id=$found?(int)$found['id']:$editor->importPng($team,$job['club']['name'].' · private KI-Welt','image',$bytes,$this->adminId);$asset=$editor->asset($id);
  $candidate=ClubGroundWorldGenerator::candidate($result,$job,$view,$asset);return $this->composeVisual($team,$this->document($team,$candidate),$snapshots);
 });}
 public function validate(int $team,array $input): array {return $this->transaction(false,fn()=>$this->document($team,$input));}
 /** Only derive a private view from verified immutable revisions; never read mutable site drafts. */
 public function compose(int $team,?array $input=null): array {
  return $this->transaction(false,function()use($team,$input){
   if($input===null){$row=$this->rows('SELECT * FROM club_ground_worlds WHERE team_id=?',[$team])[0]??null;if(!$row)throw new InvalidArgumentException('Noch keine Masterkarte vorhanden.');$input=json_decode($row['draft_json'],true,512,JSON_THROW_ON_ERROR);}
   $validation=$this->document($team,$input);$snapshots=[];
   foreach($validation['document']['regions'] as $r)foreach($r['sources'] as $s)if(!isset($snapshots[$s['revision_id']]))$snapshots[$s['revision_id']]=json_decode($this->rows('SELECT snapshot_json FROM club_ground_revisions WHERE id=?',[$s['revision_id']])[0]['snapshot_json'],true,512,JSON_THROW_ON_ERROR);
   return $this->composeVisual($team,$validation,$snapshots);
  });
 }
 /** Phase-2 editor can change world layout, never source bindings or permissions. */
 public function saveLayout(int $team,int $version,array $input): array {
  return $this->transaction(true,function()use($team,$version,$input){
   $row=$this->locked($team,$version);$old=json_decode($row['draft_json'],true,512,JSON_THROW_ON_ERROR);
   $sourcePart=static function(array $d):array{return ['regions'=>array_map(static fn($r)=>array_diff_key($r,['placement'=>true]),$d['regions']??[]),'bindings'=>$d['facility_bindings']??null,'presentation'=>$d['presentation']??null,'review'=>$d['review']??null];};
   if(self::json($sourcePart($old))!==self::json($sourcePart($input)))throw new InvalidArgumentException('Dieser Editor ändert ausschließlich Weltgeometrie; Quellen, Funktionen und Freigaben bleiben unverändert.');
   $v=$this->document($team,$input);$snapshots=[];foreach($v['document']['regions'] as $r)foreach($r['sources'] as $s)if(!isset($snapshots[$s['revision_id']]))$snapshots[$s['revision_id']]=json_decode($this->rows('SELECT snapshot_json FROM club_ground_revisions WHERE id=?',[$s['revision_id']])[0]['snapshot_json'],true,512,JSON_THROW_ON_ERROR);
   ClubGroundWorldView::compose($v,$snapshots); // Check local connection anchors before committing.
   $json=self::json($v['document']);$revision=null;
   if($json!==$row['draft_json']){$revision=$this->appendRevision((int)$row['id'],$v['document'],'save','Masterkarten-Anordnung gespeichert');$this->rows('UPDATE club_ground_worlds SET draft_json=?,edit_version=edit_version+1,updated_by=?,updated_at=? WHERE id=?',[$json,$this->adminId,time(),$row['id']]);$version++;}
   return ['world_id'=>(int)$row['id'],'team_id'=>$team,'edit_version'=>$version,'saved_revision_id'=>$revision,'validation'=>$v,'published_revision_id'=>$row['published_revision_id']?(int)$row['published_revision_id']:null];
  });
 }
 public function prepareProfile(int $team,string $profile): array {
  $this->authorize();if(!preg_match('/^[a-z0-9_-]{1,64}$/D',$profile))throw new InvalidArgumentException('Ungültiger Profilname.');
  $file=dirname(__DIR__,2).'/config/club-ground-world-profiles/'.$profile.'.php';
  if(!is_file($file)||filesize($file)>2097152)throw new InvalidArgumentException('Vorbereitungsprofil fehlt oder ist zu groß.');
  $data=require $file;
  if(!is_array($data))throw new InvalidArgumentException('Ungültiges Vorbereitungsprofil.');
  if(($data['team_id']??null)!==$team)throw new InvalidArgumentException('Vorbereitungsprofil gehört zu einem anderen Verein.');
  return $this->validate($team,$data['document']);
 }
 private function readWorld(array $row): array {
  $input=json_decode($row['draft_json'],true,512,JSON_THROW_ON_ERROR);$validation=$this->document((int)$row['team_id'],$input);
  unset($row['draft_json']);$row['document']=$validation['document'];$row['validation']=$validation;return $row;
 }
 public function getForTeam(int $team): ?array {
  return $this->transaction(false,function()use($team){$this->team($team);$row=$this->rows('SELECT * FROM club_ground_worlds WHERE team_id=?',[$team])[0]??null;return $row?$this->readWorld($row):null;});
 }
 private function appendRevision(int $world,array $document,string $kind,string $label): int {
  $json=self::json($document);$this->rows('INSERT INTO club_ground_world_revisions(world_id,snapshot_json,snapshot_sha256,kind,label,created_by,created_at) VALUES(?,?,?,?,?,?,?)',[$world,$json,hash('sha256',$json),$kind,self::text($label),$this->adminId,time()]);return (int)$this->connection->insert_id;
 }
 public function create(int $team,array $input): array {
  return $this->transaction(true,function()use($team,$input){$validation=$this->document($team,$input);$now=time();
   $this->rows('INSERT INTO club_ground_worlds(team_id,draft_json,edit_version,created_by,updated_by,created_at,updated_at) VALUES(?,?,1,?,?,?,?)',[$team,self::json($validation['document']),$this->adminId,$this->adminId,$now,$now]);$id=(int)$this->connection->insert_id;
   $revision=$this->appendRevision($id,$validation['document'],'create','Masterkarten-Entwurf angelegt');return ['world_id'=>$id,'team_id'=>$team,'edit_version'=>1,'saved_revision_id'=>$revision,'validation'=>$validation,'published_revision_id'=>null];
  });
 }
 private function locked(int $team,int $version): array {
  $row=$this->rows('SELECT * FROM club_ground_worlds WHERE team_id=? FOR UPDATE',[$team])[0]??null;
  if(!$row)throw new InvalidArgumentException('Masterkarten-Entwurf nicht gefunden.');
  if($version<1||(int)$row['edit_version']!==$version)throw new RuntimeException('Schreibkonflikt: Masterkarten-Entwurf inzwischen geändert. Neu laden und vergleichen.',409);
  return $row;
 }
 public function save(int $team,int $version,array $input,string $label='Masterkarten-Entwurf gespeichert'): array {
  return $this->transaction(true,function()use($team,$version,$input,$label){$row=$this->locked($team,$version);$validation=$this->document($team,$input);$json=self::json($validation['document']);$revision=null;
   if($json!==$row['draft_json']){$revision=$this->appendRevision((int)$row['id'],$validation['document'],'save',$label);$this->rows('UPDATE club_ground_worlds SET draft_json=?,edit_version=edit_version+1,updated_by=?,updated_at=? WHERE id=?',[$json,$this->adminId,time(),$row['id']]);$version++;}
   return ['world_id'=>(int)$row['id'],'team_id'=>$team,'edit_version'=>$version,'saved_revision_id'=>$revision,'validation'=>$validation,'published_revision_id'=>null];
  });
 }
 public function checkpoint(int $team,int $version,string $label): array {
  return $this->transaction(true,function()use($team,$version,$label){$row=$this->locked($team,$version);$validation=$this->document($team,json_decode($row['draft_json'],true,512,JSON_THROW_ON_ERROR));$revision=$this->appendRevision((int)$row['id'],$validation['document'],'checkpoint',$label);
   $this->rows('UPDATE club_ground_worlds SET edit_version=edit_version+1,updated_by=?,updated_at=? WHERE id=?',[$this->adminId,time(),$row['id']]);return ['world_id'=>(int)$row['id'],'edit_version'=>$version+1,'saved_revision_id'=>$revision,'published_revision_id'=>null];});
 }
 public function revisions(int $team,int $before=0): array {
  return $this->transaction(false,function()use($team,$before){$this->team($team);return $this->rows('SELECT R.id,R.world_id,R.snapshot_sha256,R.kind,R.label,R.created_by,R.created_at FROM club_ground_world_revisions R JOIN club_ground_worlds W ON W.id=R.world_id WHERE W.team_id=?'.($before>0?' AND R.id<?':'').' ORDER BY R.id DESC LIMIT 100',$before>0?[$team,$before]:[$team]);});
 }
 public function revision(int $team,int $revision): array {
  return $this->transaction(false,function()use($team,$revision){$this->team($team);$r=$this->rows('SELECT R.* FROM club_ground_world_revisions R JOIN club_ground_worlds W ON W.id=R.world_id WHERE W.team_id=? AND R.id=?',[$team,$revision])[0]??null;
   if(!$r)throw new InvalidArgumentException('Weltrevision gehört nicht zum gewählten Verein.');
   if(!hash_equals($r['snapshot_sha256'],hash('sha256',$r['snapshot_json'])))throw new RuntimeException('Weltrevision wurde verändert; Integrität prüfen.',409);
   $r['validation']=$this->document($team,json_decode($r['snapshot_json'],true,512,JSON_THROW_ON_ERROR));unset($r['snapshot_json']);return $r;});
 }
}
