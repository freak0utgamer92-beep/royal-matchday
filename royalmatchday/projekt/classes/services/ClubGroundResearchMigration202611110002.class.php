<?php
/** Additive migration; no ground templates, game values or assets are modified. */
class ClubGroundResearchMigration202611110002 {
 public static function up($db){
  $queries=array(
   "CREATE TABLE IF NOT EXISTS club_ground_research_jobs (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,team_id INT UNSIGNED NOT NULL,created_by INT UNSIGNED NOT NULL,status VARCHAR(24) NOT NULL DEFAULT 'queued',state_json MEDIUMTEXT NOT NULL,locked_until BIGINT UNSIGNED NOT NULL DEFAULT 0,next_at BIGINT UNSIGNED NOT NULL DEFAULT 0,attempts INT UNSIGNED NOT NULL DEFAULT 0,last_error VARCHAR(1000) NOT NULL DEFAULT '',created_at BIGINT UNSIGNED NOT NULL,updated_at BIGINT UNSIGNED NOT NULL,UNIQUE KEY(team_id),KEY(status,next_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
   "CREATE TABLE IF NOT EXISTS club_ground_research_buildings (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,team_id INT UNSIGNED NOT NULL,site_key VARCHAR(80) NOT NULL,object_key VARCHAR(80) NOT NULL,name VARCHAR(200) NOT NULL,profile_json MEDIUMTEXT NOT NULL,admin_json TEXT NULL,updated_at BIGINT UNSIGNED NOT NULL,UNIQUE KEY(team_id,site_key,object_key)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
   "CREATE TABLE IF NOT EXISTS club_ground_research_references (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,team_id INT UNSIGNED NOT NULL,site_key VARCHAR(80) NOT NULL,source_key VARCHAR(50) NOT NULL,reference_key CHAR(64) NOT NULL,metadata_json MEDIUMTEXT NOT NULL,proposed_object VARCHAR(80) NOT NULL DEFAULT '',assigned_object VARCHAR(80) NOT NULL DEFAULT '',decision VARCHAR(20) NOT NULL DEFAULT 'pending',rights_confirmed TINYINT NOT NULL DEFAULT 0,reviewed_by INT UNSIGNED NOT NULL DEFAULT 0,reviewed_at BIGINT UNSIGNED NOT NULL DEFAULT 0,updated_at BIGINT UNSIGNED NOT NULL,UNIQUE KEY(team_id,site_key,reference_key),KEY(team_id,site_key)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
   "CREATE TABLE IF NOT EXISTS club_ground_research_requests (cache_key CHAR(64) PRIMARY KEY,source_key VARCHAR(50) NOT NULL,request_url TEXT NOT NULL,payload MEDIUMTEXT NOT NULL,fetched_at BIGINT UNSIGNED NOT NULL,expires_at BIGINT UNSIGNED NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
   "CREATE TABLE IF NOT EXISTS club_ground_research_sources (source_key VARCHAR(50) PRIMARY KEY,enabled TINYINT NOT NULL DEFAULT 0,policy_json TEXT NOT NULL,next_at BIGINT UNSIGNED NOT NULL DEFAULT 0,last_http INT NOT NULL DEFAULT 0,last_error VARCHAR(500) NOT NULL DEFAULT '',updated_at BIGINT UNSIGNED NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
  );foreach($queries as$q)if(!$db->connection->query($q))throw new RuntimeException('Architektur-Recherche konnte nicht installiert werden.');
  foreach(array('commons'=>array(true,array('interval_seconds'=>2,'license'=>'per-file','policy_url'=>'https://commons.wikimedia.org/wiki/Commons:API/MediaWiki')),
   'osm_local'=>array(true,array('license'=>'ODbL','policy_url'=>'https://www.openstreetmap.org/copyright')),
   'mapillary'=>array(false,array('reason'=>'Kein freigegebener API-Zugang konfiguriert.')),
   'official'=>array(false,array('reason'=>'Automatisierung erst nach dokumentierter Erlaubnis je Quelle.')),
   'other_archives'=>array(false,array('reason'=>'Freigegebenen serverseitigen Quellenadapter konfigurieren.')))as$key=>$settings){
    $s=$db->connection->prepare('INSERT IGNORE INTO club_ground_research_sources(source_key,enabled,policy_json,updated_at) VALUES(?,?,?,?)');$enabled=(int)$settings[0];$json=json_encode($settings[1],JSON_THROW_ON_ERROR);$now=time();$s->bind_param('sisi',$key,$enabled,$json,$now);$s->execute();$s->close();
  }
  JobConfigFileService::registerJob(BASE_FOLDER.'/admin/config/jobs.xml','groundresearch',array('name'=>'Ground architecture research','name_de'=>'Vereinsgelände: Architektur & Referenzen','class'=>'ClubGroundResearchJob','interval'=>'1','last_ping'=>'','stop'=>'0','error'=>'','inittime'=>'0'));
 }
}
