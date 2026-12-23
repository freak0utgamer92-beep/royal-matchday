<?php
/** Versioned derivative cache in the existing request cache, never a source of rights/ownership approval. */
class ClubGroundResearchDerivedCache {
 private $db;private array $memory=array();public int $hits=0,$misses=0;
 const FIELDS=array('review20','architecture_eligible','architecture_note','category','edition','features','identity','quality','person_image','subject_ambiguous','subject_warning','classification_method','image_analysis','historical','period','capture_year','current_state_confirmed','distance_m','unsuitable','exclusion_reasons','manual','visual_analysis','spatial');
 public function __construct($db){$this->db=$db;}
 public static function key(string $raw,array $site,array $manual): string {
  $fields=array('name','key','role','city','country','club_name','latitude','longitude','source_url','aliases');$context=array_intersect_key($site,array_flip($fields));$peers=array();foreach($site['_identity_context']??array()as$peer)$peers[]=array_intersect_key($peer,array_flip($fields));
  return hash('sha256','research-derived-2.0.1-fix|'.date('Y').'|'.$raw.'|'.json_encode(array($context,$peers,ClubGroundReferenceQuality::config($site),$manual),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
 }
 public function warm(array $keys): void {
  $keys=array_values(array_diff(array_unique($keys),array_keys($this->memory)));foreach(array_chunk($keys,100)as$chunk){if(!$chunk)continue;$q=$this->db->connection->prepare('SELECT cache_key,payload FROM club_ground_research_requests WHERE source_key=\'derived_v13\' AND expires_at>UNIX_TIMESTAMP() AND cache_key IN ('.implode(',',array_fill(0,count($chunk),'?')).')');$types=str_repeat('s',count($chunk));$q->bind_param($types,...$chunk);$q->execute();foreach($q->get_result()->fetch_all(MYSQLI_ASSOC)as$r){$value=json_decode($r['payload'],true);if(is_array($value))$this->memory[$r['cache_key']]=$value;}$q->close();}
 }
 public function evaluate(string $key,array $raw,array $site,array $manual): array {
  if(isset($this->memory[$key])){$this->hits++;return array_replace($raw,$this->memory[$key]);}
  $this->misses++;$value=ClubGroundReferenceQuality::evaluate($raw,$site,$manual);$derived=array_intersect_key($value,array_flip(self::FIELDS));$payload=json_encode($derived,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
  $q=$this->db->connection->prepare("INSERT INTO club_ground_research_requests(cache_key,source_key,request_url,payload,fetched_at,expires_at) VALUES(?,'derived_v13','internal-derivative',?,UNIX_TIMESTAMP(),UNIX_TIMESTAMP()+604800) ON DUPLICATE KEY UPDATE payload=VALUES(payload),expires_at=VALUES(expires_at)");$q->bind_param('ss',$key,$payload);$q->execute();$q->close();$this->memory[$key]=$derived;return $value;
 }
}
