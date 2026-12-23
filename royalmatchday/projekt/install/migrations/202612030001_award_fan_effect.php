<?php
return static function (DbConnection $db): void {
    $db->connection->query("CREATE TABLE IF NOT EXISTS rmd_award_fan_effect (
        cycle_id INT UNSIGNED NOT NULL,
        club_id INT NOT NULL,
        ceremony_id INT UNSIGNED NOT NULL,
        award_code VARCHAR(48) NOT NULL,
        country VARCHAR(80) NOT NULL,
        interest_points TINYINT UNSIGNED NOT NULL,
        created_at BIGINT UNSIGNED NOT NULL,
        PRIMARY KEY (cycle_id,club_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
};
