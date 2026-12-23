<?php
/** Read-only, consistent-snapshot inventory. No restore, migration or publication operations. */
class ClubGroundInventory {
 private mysqli $connection;
 public function __construct($db){$this->connection=$db->connection;}
 private function rows(string $sql,array $args=[]): array {
  $stmt=$this->connection->prepare($sql);
  if($args){$values=array_values($args);$stmt->bind_param(str_repeat('s',count($values)),...$values);}
  $stmt->execute();$rows=$stmt->get_result()->fetch_all(MYSQLI_ASSOC);$stmt->close();return $rows;
 }
 private function consistent(callable $read){
  $this->connection->query('SET TRANSACTION READ ONLY');
  $this->connection->begin_transaction(MYSQLI_TRANS_START_WITH_CONSISTENT_SNAPSHOT);
  try{$result=$read();$this->connection->commit();return $result;}
  catch(Throwable $e){$this->connection->rollback();throw $e;}
 }
 private function sites(int $team): array {
  if($team<1||!$this->rows('SELECT id FROM verein WHERE id=?',[$team]))throw new InvalidArgumentException('Gültigen Verein auswählen.');
  return $this->rows('SELECT id FROM club_ground_sites WHERE team_id=? ORDER BY id',[$team]);
 }
 public static function compare(array $draft,array $published): array {
  $changed=[];
  foreach(array_unique(array_merge(array_keys($draft),array_keys($published))) as $key)
   if(!array_key_exists($key,$draft)||!array_key_exists($key,$published)||self::canonical($draft[$key])!==self::canonical($published[$key]))$changed[]=$key;
  return ['equal'=>!$changed,'changed_sections'=>$changed];
 }
 private static function canonical($value): string {
  $sort=function($v)use(&$sort){if(!is_array($v))return $v;if(!array_is_list($v))ksort($v);foreach($v as &$item)$item=$sort($item);unset($item);return $v;};
  return json_encode($sort($value),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
 }
 public static function summary(array $scene): array {
  $m=$scene['artwork_map']??[];$objects=$scene['objects']??[];
  return ['meta'=>$scene['meta']??[],'canvas'=>$scene['canvas']??[],
   'objects'=>count($objects),'buildings'=>count(array_filter($objects,fn($o)=>($o['kind']??'')==='building'||($o['geo']['category']??'')==='building')),
   'slots'=>count($scene['slots']??[]),'references'=>count($scene['references']??[]),'routes'=>count($scene['routes']??[]),
   'hotspots'=>count($m['hotspots']??[]),'day_asset_id'=>(int)($m['asset_id']??0),'night_asset_id'=>(int)($m['night_asset_id']??0),
   'map_reviewed'=>!empty($m['reviewed']),'rights_confirmed'=>!empty($m['rights_confirmed']),
   'night_alignment_confirmed'=>!empty($m['night_alignment']['confirmed']),
   'generator_sources'=>$scene['generator']['sources']??[],
   'object_prefix_counts'=>array_count_values(array_map(fn($o)=>str_starts_with($o['id']??'','auto_youth_')?'auto_youth':(str_starts_with($o['id']??'','auto_club_')?'auto_club':'other'),$objects))];
 }
 private function optionalRows(string $sql,array $args): array {
  try{return $this->rows($sql,$args);}catch(mysqli_sql_exception $e){if($e->getCode()!==1146)throw $e;return [];}
 }
 private function reportRows(array $ids): array {
  $report=[];
  foreach($ids as $id){
   $site=$this->rows('SELECT * FROM club_ground_sites WHERE id=?',[$id['id']])[0];
   $draft=json_decode($site['draft_json'],true,512,JSON_THROW_ON_ERROR);
   $revisions=$this->rows('SELECT id,label,kind,created_by,created_at FROM club_ground_revisions WHERE site_id=? ORDER BY id',[$site['id']]);
   $published=null;
   if($site['published_revision_id'])$published=$this->rows('SELECT * FROM club_ground_revisions WHERE id=? AND site_id=?',[$site['published_revision_id'],$site['id']])[0]??null;
   $pubScene=$published?json_decode($published['snapshot_json'],true,512,JSON_THROW_ON_ERROR):null;
   $report[]=['site_id'=>(int)$site['id'],'team_id'=>(int)$site['team_id'],'stored_name'=>$site['name'],'active'=>(bool)$site['active'],
    'kind'=>$site['kind'],'edit_version'=>(int)$site['edit_version'],'published_revision_id'=>$site['published_revision_id']?(int)$site['published_revision_id']:null,
    'publication_state'=>$published?'published':($site['published_revision_id']?'broken_revision_link':'unpublished'),
    'draft_sha256'=>hash('sha256',$site['draft_json']),'published_sha256'=>$published?hash('sha256',$published['snapshot_json']):null,
    'comparison'=>$pubScene?self::compare($draft,$pubScene):null,'draft'=>self::summary($draft),'published'=>$pubScene?self::summary($pubScene):null,'revisions'=>$revisions];
  }
  return $report;
 }
 public function report(int $team): array {
  return $this->consistent(fn()=>['schema'=>1,'team_id'=>$team,'read_only'=>true,'sites'=>$this->reportRows($this->sites($team)),
   'latest_generator_run'=>$this->optionalRows('SELECT id,status,state_json FROM club_ground_auto_runs WHERE team_id=? ORDER BY id DESC LIMIT 1',[$team])[0]??null,
   'directory'=>$this->optionalRows('SELECT * FROM club_ground_geo_directory WHERE team_id=? ORDER BY id',[$team])]);
 }
 /** Streaming NDJSON: original JSON strings retained, images encoded in bounded chunks. */
 public function export(int $team,callable $write): void {
  $this->consistent(function()use($team,$write){
   $ids=$this->sites($team);$hash=hash_init('sha256');$records=0;$assetIds=[];
   $emit=function(array $row)use($write,$hash,&$records){$line=json_encode($row,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)."\n";hash_update($hash,$line);$records++;$write($line);};
   $collect=function(array $scene)use(&$assetIds){
    $walk=function(array $values)use(&$walk,&$assetIds){foreach($values as $key=>$value){
     if(in_array($key,['asset_id','night_asset_id','reference_asset_id'],true)&&is_numeric($value)&&(int)$value>0)$assetIds[(int)$value]=true;
     if($key==='appearance'&&is_array($value))foreach($value as $id)if(is_numeric($id)&&(int)$id>0)$assetIds[(int)$id]=true;
     if(is_array($value))$walk($value);
    }};$walk($scene);
   };
   $emit(['type'=>'header','format'=>'blueprint-ground-inventory','version'=>1,'team_id'=>$team,'exported_at_utc'=>gmdate('c'),
    'scope'=>'sites, all site revisions, all owned assets and referenced shared assets, generator runs and geographic directory; not a full application backup']);
   foreach($ids as $id){
    $site=$this->rows('SELECT * FROM club_ground_sites WHERE id=?',[$id['id']])[0];
    $collect(json_decode($site['draft_json'],true,512,JSON_THROW_ON_ERROR));
    $emit(['type'=>'site','row'=>$site,'draft_sha256'=>hash('sha256',$site['draft_json'])]);
    foreach($this->rows('SELECT id FROM club_ground_revisions WHERE site_id=? ORDER BY id',[$id['id']]) as $revision){
     $row=$this->rows('SELECT * FROM club_ground_revisions WHERE id=? AND site_id=?',[$revision['id'],$id['id']])[0];
     $collect(json_decode($row['snapshot_json'],true,512,JSON_THROW_ON_ERROR));
     $emit(['type'=>'revision','row'=>$row,'snapshot_sha256'=>hash('sha256',$row['snapshot_json'])]);
    }
   }
   foreach($this->rows('SELECT id FROM club_ground_assets WHERE team_id=? ORDER BY id',[$team]) as $a)$assetIds[(int)$a['id']]=true;
   ksort($assetIds);
   foreach(array_keys($assetIds) as $id){
    $asset=$this->rows('SELECT id,team_id,name,kind,mime,width,height,bytes,sha256,created_by,created_at,OCTET_LENGTH(content) content_bytes FROM club_ground_assets WHERE id=? AND team_id IN (0,?)',[$id,$team])[0]??null;
    if(!$asset)throw new RuntimeException('Referenzierte Grafik #'.$id.' fehlt oder gehört einem anderen Verein. Sicherung unvollständig.');
    $emit(['type'=>'asset','row'=>$asset]);$assetHash=hash_init('sha256');
    for($offset=0;$offset<(int)$asset['content_bytes'];$offset+=196608){
     $bytes=$this->rows('SELECT SUBSTRING(content,?,196608) bytes FROM club_ground_assets WHERE id=?',[$offset+1,$id])[0]['bytes'];
     hash_update($assetHash,$bytes);$emit(['type'=>'asset_chunk','id'=>$id,'offset'=>$offset,'base64'=>base64_encode($bytes)]);
    }
    $actual=hash_final($assetHash);
    $emit(['type'=>'asset_end','id'=>$id,'actual_sha256'=>$actual,'stored_hash_matches'=>hash_equals(strtolower($asset['sha256']),$actual)]);
   }
   foreach(['club_ground_auto_runs','club_ground_geo_directory'] as $table){
    foreach($this->optionalRows('SELECT id FROM '.$table.' WHERE team_id=? ORDER BY id',[$team]) as $id){
     $row=$this->rows('SELECT * FROM '.$table.' WHERE id=? AND team_id=?',[$id['id'],$team])[0];$emit(['type'=>'context','table'=>$table,'row'=>$row]);
    }
   }
   $write(json_encode(['type'=>'complete','records'=>$records,'stream_sha256'=>hash_final($hash)],JSON_THROW_ON_ERROR)."\n");
  });
 }
}
