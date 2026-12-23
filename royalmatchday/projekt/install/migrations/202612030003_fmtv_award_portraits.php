<?php
return static function (DbConnection $db): void {
    if (!$db->connection->query("CREATE TABLE IF NOT EXISTS fmtv_award_portrait (
        player_id INT UNSIGNED PRIMARY KEY, token CHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        image MEDIUMBLOB NOT NULL, saved_at INT UNSIGNED NOT NULL, saved_by INT UNSIGNED NOT NULL,
        UNIQUE KEY award_portrait_token (token)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4")) throw new RuntimeException($db->connection->error);
};
