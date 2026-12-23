<?php

final class SofascoreImportMigration202611200007 {
    public static function up(DbConnection $db): void {
        $definitions=[
            'sofascore_player'=>"(id INT UNSIGNED PRIMARY KEY, name VARCHAR(180) NOT NULL, birthday DATE NULL,
                transfermarkt_id INT UNSIGNED NULL, profile JSON NOT NULL, result JSON NULL, updated_at INT UNSIGNED NOT NULL,
                UNIQUE KEY tm_identity (transfermarkt_id), KEY player_birthday (birthday))",
            'sofascore_event'=>"(player_id INT UNSIGNED NOT NULL, event_id INT UNSIGNED NOT NULL, performance JSON NOT NULL,
                PRIMARY KEY (player_id,event_id))",
            'sofascore_season'=>"(player_id INT UNSIGNED NOT NULL, tournament_id INT UNSIGNED NOT NULL,
                season_id INT UNSIGNED NOT NULL, team_id INT UNSIGNED NOT NULL, performance JSON NOT NULL,
                PRIMARY KEY (player_id,tournament_id,season_id,team_id))",
        ];
        foreach ($definitions as $table=>$definition) {
            if (!$db->connection->query("CREATE TABLE IF NOT EXISTS $table $definition ENGINE=InnoDB DEFAULT CHARSET=utf8mb4")) {
                throw new RuntimeException($db->connection->error);
            }
        }
        $birthday=$db->connection->query("SHOW COLUMNS FROM youthplayer LIKE 'geburtstag'");
        if (!$birthday->num_rows && !$db->connection->query("ALTER TABLE youthplayer ADD COLUMN geburtstag DATE NULL")) {
            throw new RuntimeException($db->connection->error);
        }
        $birthday->free();
    }
}
