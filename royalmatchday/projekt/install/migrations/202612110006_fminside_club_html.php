<?php

return static function (DbConnection $db): void {
    RmdSpotlightService::query($db,"CREATE TABLE IF NOT EXISTS rmd_fm_club_html (
        club_id INT UNSIGNED NOT NULL,
        squad VARCHAR(12) NOT NULL,
        source_url VARCHAR(255) NOT NULL,
        edition VARCHAR(40) NOT NULL,
        players SMALLINT UNSIGNED NOT NULL,
        status VARCHAR(16) NOT NULL,
        digest CHAR(64) CHARACTER SET ascii NOT NULL,
        html_gzip MEDIUMBLOB NOT NULL,
        stored_at BIGINT UNSIGNED NOT NULL,
        processed_at BIGINT UNSIGNED NOT NULL,
        PRIMARY KEY(club_id,squad)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
};
