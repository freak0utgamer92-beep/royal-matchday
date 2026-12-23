<?php
class ClubGroundMigration202611100003 {
 public static function up($db){if(!$db->connection->query("CREATE TABLE IF NOT EXISTS club_ground_import_parts (import_id BIGINT UNSIGNED NOT NULL,part_key CHAR(64) NOT NULL,payload_json MEDIUMTEXT NOT NULL,endpoint VARCHAR(200) NOT NULL DEFAULT '',element_count INT UNSIGNED NOT NULL DEFAULT 0,created_at INT UNSIGNED NOT NULL,PRIMARY KEY(import_id,part_key)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"))throw new RuntimeException('Permanente Importteile konnten nicht angelegt werden.');}
}
