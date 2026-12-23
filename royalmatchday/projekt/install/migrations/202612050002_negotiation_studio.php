<?php
return static function (DbConnection $db): void {
    if (!$db->connection->query("CREATE TABLE IF NOT EXISTS rmd_character_profile (
        subject_kind VARCHAR(12) NOT NULL,
        subject_id INT UNSIGNED NOT NULL,
        appearance JSON NOT NULL,
        updated_at INT UNSIGNED NOT NULL,
        PRIMARY KEY (subject_kind, subject_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4")) {
        throw new RuntimeException($db->connection->error);
    }
};
