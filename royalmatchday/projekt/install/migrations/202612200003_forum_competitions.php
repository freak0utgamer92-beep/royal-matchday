<?php

return static function (DbConnection $db): void {
    RmdSpotlightService::query($db,"CREATE TABLE IF NOT EXISTS rmd_forum_draw (
        draw_key CHAR(64) CHARACTER SET ascii PRIMARY KEY,
        season_id INT UNSIGNED NOT NULL,
        competition VARCHAR(160) NOT NULL,
        round_name VARCHAR(120) NOT NULL,
        published_at INT UNSIGNED NOT NULL,
        show_id INT UNSIGNED DEFAULT NULL,
        match_ids MEDIUMTEXT NOT NULL,
        thread_id INT UNSIGNED NOT NULL DEFAULT 0,
        UNIQUE KEY uq_show (show_id),
        KEY pending (thread_id,published_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    RmdForumStructure::synchronize($db);
};
