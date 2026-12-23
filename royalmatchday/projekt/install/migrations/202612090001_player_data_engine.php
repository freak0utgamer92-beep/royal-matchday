<?php

return static function (DbConnection $db): void {
    $tables=[
        "rmd_fm_identity (fm_id VARCHAR(12) PRIMARY KEY, tm_id INT UNSIGNED NULL UNIQUE)",
        "rmd_fm_snapshot (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, fm_id VARCHAR(12) NOT NULL,
            edition VARCHAR(16) NOT NULL, birthday DATE NULL, source_json JSON NOT NULL,
            digest CHAR(64) NOT NULL UNIQUE, created_at INT UNSIGNED NOT NULL, admin_id INT UNSIGNED NOT NULL,
            INDEX by_identity(fm_id,edition,id), INDEX by_birth(birthday,id))",
        "rmd_fm_club (club_id INT NOT NULL, squad VARCHAR(10) NOT NULL, source_url VARCHAR(255) NOT NULL,
            PRIMARY KEY(club_id,squad))",
        "rmd_fm_club_snapshot (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, source_url VARCHAR(255) NOT NULL,
            values_json JSON NOT NULL, digest CHAR(64) NOT NULL UNIQUE, created_at INT UNSIGNED NOT NULL)",
        "rmd_fm_batch (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, admin_id INT UNSIGNED NOT NULL,
            created_at INT UNSIGNED NOT NULL, changes_json JSON NOT NULL,
            status VARCHAR(16) NOT NULL DEFAULT 'preview', approved_by INT UNSIGNED NULL, updated_at INT UNSIGNED NULL)"
    ];
    foreach ($tables as $table) {
        RmdSpotlightService::query($db,"CREATE TABLE IF NOT EXISTS ".$table." ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
};
