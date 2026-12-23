<?php
return static function (DbConnection $db): void {
    $db->connection->query("CREATE TABLE IF NOT EXISTS media_text_override (
        item_id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
        payload MEDIUMTEXT NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
};
