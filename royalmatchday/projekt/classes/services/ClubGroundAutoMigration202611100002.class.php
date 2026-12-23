<?php
class ClubGroundAutoMigration202611100002 {
 public static function up($db){foreach(array(
 "CREATE TABLE IF NOT EXISTS club_ground_auto_runs (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,team_id INT UNSIGNED NOT NULL,status VARCHAR(24) NOT NULL,progress TINYINT UNSIGNED NOT NULL DEFAULT 0,state_json MEDIUMTEXT NOT NULL,next_at INT UNSIGNED NOT NULL DEFAULT 0,last_error VARCHAR(500) NOT NULL DEFAULT '',lock_token CHAR(32) NOT NULL DEFAULT '',locked_until INT UNSIGNED NOT NULL DEFAULT 0,created_by INT UNSIGNED NOT NULL,created_at INT UNSIGNED NOT NULL,updated_at INT UNSIGNED NOT NULL,KEY(team_id,id),KEY(status,next_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
 "CREATE TABLE IF NOT EXISTS club_ground_geo_transport (import_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,state_json TEXT NOT NULL,next_at INT UNSIGNED NOT NULL DEFAULT 0,updated_at INT UNSIGNED NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
 "CREATE TABLE IF NOT EXISTS club_ground_auto_imports (run_id BIGINT UNSIGNED NOT NULL,source_key VARCHAR(32) NOT NULL,import_id BIGINT UNSIGNED NOT NULL,PRIMARY KEY(run_id,source_key),KEY(import_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
 )as$q)if(!$db->connection->query($q))throw new RuntimeException('Migration des Ein-Klick-Generators fehlgeschlagen.');JobConfigFileService::registerJob(BASE_FOLDER.'/admin/config/jobs.xml','groundauto',array('name'=>'Club grounds automatic preparation','name_de'=>'Vereinsgelände: Ein-Klick-Vorbereitung','class'=>'ClubGroundAutoJob','interval'=>'2','last_ping'=>'','stop'=>'0','error'=>'','inittime'=>'0'));}
}
