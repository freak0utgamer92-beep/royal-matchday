<?php

return static function (DbConnection $db): void {
    RmdSpotlightService::query($db,"CREATE TABLE IF NOT EXISTS rmd_club_import_draft (
        admin_id INT UNSIGNED NOT NULL,
        session_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        kind VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        token CHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        expires BIGINT UNSIGNED NOT NULL,
        payload MEDIUMBLOB NOT NULL,
        PRIMARY KEY(admin_id,session_key,kind),
        KEY expiry(expires)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
};
