<?php
/** Phase 1 only. Called explicitly by DatabaseMigrationService, never by a page request. */
class ClubGroundWorldMigration202611130001 {
 public static function up($db): void {
  foreach(['club_ground_sites','club_ground_revisions','club_ground_assets'] as $table)
   $db->connection->query('SELECT id FROM '.$table.' LIMIT 0');
  $db->connection->query("CREATE TABLE IF NOT EXISTS club_ground_worlds (
   id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
   team_id INT UNSIGNED NOT NULL,
   draft_json MEDIUMTEXT NOT NULL,
   edit_version INT UNSIGNED NOT NULL DEFAULT 1,
   published_revision_id BIGINT UNSIGNED NULL,
   created_by INT UNSIGNED NOT NULL, updated_by INT UNSIGNED NOT NULL,
   created_at INT UNSIGNED NOT NULL, updated_at INT UNSIGNED NOT NULL,
   UNIQUE KEY one_world_per_team(team_id),
   CONSTRAINT ground_world_draft_json CHECK(JSON_VALID(draft_json))
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  $db->connection->query("CREATE TABLE IF NOT EXISTS club_ground_world_revisions (
   id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
   world_id BIGINT UNSIGNED NOT NULL,
   snapshot_json MEDIUMTEXT NOT NULL, snapshot_sha256 CHAR(64) CHARACTER SET ascii NOT NULL,
   kind VARCHAR(24) NOT NULL, label VARCHAR(160) NOT NULL,
   created_by INT UNSIGNED NOT NULL, created_at INT UNSIGNED NOT NULL,
   KEY(world_id,id),
   CONSTRAINT ground_world_revision_owner FOREIGN KEY(world_id) REFERENCES club_ground_worlds(id) ON DELETE RESTRICT,
   CONSTRAINT ground_world_snapshot_json CHECK(JSON_VALID(snapshot_json))
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  $index=$db->connection->query("SHOW INDEX FROM club_ground_worlds WHERE Key_name='one_world_per_team'")->fetch_all(MYSQLI_ASSOC);
  if(count($index)!==1||(int)$index[0]['Non_unique']!==0||$index[0]['Column_name']!=='team_id')
   throw new RuntimeException('Masterkarten-Schema unvollständig: eindeutiger Vereinsschlüssel fehlt.');
  foreach([
   'club_ground_worlds'=>['id','team_id','draft_json','edit_version','published_revision_id','created_by','updated_by','created_at','updated_at'],
   'club_ground_world_revisions'=>['id','world_id','snapshot_json','snapshot_sha256','kind','label','created_by','created_at']
  ] as $table=>$required){
   $columns=$db->connection->query('SHOW COLUMNS FROM '.$table)->fetch_all(MYSQLI_ASSOC);
   if(array_diff($required,array_column($columns,'Field')))throw new RuntimeException('Masterkarten-Schema unvollständig: Spalten in '.$table.' fehlen.');
   $status=$db->connection->query("SHOW TABLE STATUS WHERE Name='".$table."'")->fetch_assoc();
   if(strtoupper($status['Engine']??'')!=='INNODB')throw new RuntimeException('Masterkarten benötigen InnoDB-Transaktionen.');
  }
 }
}
