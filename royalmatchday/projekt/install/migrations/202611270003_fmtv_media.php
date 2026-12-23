<?php

return static function (DbConnection $db): void {
    $db->connection->query("CREATE TABLE IF NOT EXISTS fmtv_media_profile (
        competition VARCHAR(120) NOT NULL PRIMARY KEY,
        profile JSON NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->connection->query("CREATE TABLE IF NOT EXISTS fmtv_media_show (
        show_id BIGINT NOT NULL PRIMARY KEY,
        profile JSON NOT NULL,
        FOREIGN KEY (show_id) REFERENCES fmtv_show(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
};