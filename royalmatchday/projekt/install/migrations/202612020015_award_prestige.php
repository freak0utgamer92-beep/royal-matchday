<?php
return static function (DbConnection $db): void {
    $sql = "CREATE TABLE IF NOT EXISTS rmd_award_prestige (
        ceremony_id INT UNSIGNED NOT NULL, award_code VARCHAR(48) NOT NULL,
        player_id INT NOT NULL, club_id INT NOT NULL, user_id INT NOT NULL,
        market_pct TINYINT UNSIGNED NOT NULL, demand_pct TINYINT UNSIGNED NOT NULL,
        reputation_points TINYINT UNSIGNED NOT NULL, starts_at BIGINT UNSIGNED NOT NULL, ends_at BIGINT UNSIGNED NOT NULL,
        PRIMARY KEY (ceremony_id,award_code), KEY prestige_player (player_id,ends_at),
        KEY prestige_club (club_id,ends_at), KEY prestige_manager (user_id,ends_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    if (!$db->connection->query($sql)) throw new RuntimeException($db->connection->error);
};
