<?php

return static function (DbConnection $db): void {
    RmdSpotlightService::query($db,"CREATE TABLE IF NOT EXISTS rmd_test_season_release (
        installation CHAR(64) CHARACTER SET ascii NOT NULL PRIMARY KEY,
        database_name VARCHAR(64) NOT NULL,
        server_identity CHAR(64) CHARACTER SET ascii NOT NULL,
        approved_by INT UNSIGNED NOT NULL,
        approved_at BIGINT UNSIGNED NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
};
