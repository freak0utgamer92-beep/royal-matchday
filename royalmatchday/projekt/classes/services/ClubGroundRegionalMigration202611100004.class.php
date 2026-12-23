<?php
class ClubGroundRegionalMigration202611100004 {
 public static function up($db) {
  $db->connection->query("CREATE TABLE IF NOT EXISTS club_ground_region_tasks (
   task_key CHAR(64) PRIMARY KEY, kind VARCHAR(12) NOT NULL, input_json TEXT NOT NULL,
   status VARCHAR(12) NOT NULL DEFAULT 'queued', lease CHAR(32) NOT NULL DEFAULT '',
   lease_until BIGINT UNSIGNED NOT NULL DEFAULT 0, next_at BIGINT UNSIGNED NOT NULL DEFAULT 0,
   attempts INT UNSIGNED NOT NULL DEFAULT 0, error VARCHAR(500) NOT NULL DEFAULT '',
   result_json MEDIUMTEXT, KEY runnable(status,next_at,lease_until)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  $db->connection->query("CREATE TABLE IF NOT EXISTS club_ground_region_windows (
   window_key CHAR(64) PRIMARY KEY, south DOUBLE NOT NULL, west DOUBLE NOT NULL,
   north DOUBLE NOT NULL, east DOUBLE NOT NULL, source_url VARCHAR(255) NOT NULL,
   data_at VARCHAR(40) NOT NULL, received_at BIGINT UNSIGNED NOT NULL,
   element_keys MEDIUMTEXT NOT NULL, KEY extent(south,north,west,east)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  $db->connection->query("CREATE TABLE IF NOT EXISTS club_ground_region_elements (
   element_key CHAR(64) PRIMARY KEY, payload MEDIUMTEXT NOT NULL
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 }
}
