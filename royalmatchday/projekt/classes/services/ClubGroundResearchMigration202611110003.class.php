<?php
/** Additive storage for manual curation, deliberately separate from remotely refreshed evidence. */
class ClubGroundResearchMigration202611110003 {
 public static function up($db){
  $db->connection->query("CREATE TABLE IF NOT EXISTS club_ground_research_curation (reference_id BIGINT UNSIGNED PRIMARY KEY,team_id INT UNSIGNED NOT NULL,curation_json TEXT NOT NULL,updated_at BIGINT UNSIGNED NOT NULL,KEY(team_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 }
}
