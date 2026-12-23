<?php
return static function (DbConnection $db): void {
    $result = $db->connection->query("CREATE TABLE IF NOT EXISTS rmd_admin_note (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, target_type VARCHAR(24) NOT NULL,
        target_id INT UNSIGNED NOT NULL, target_label VARCHAR(200) NOT NULL,
        title VARCHAR(120) NOT NULL, body TEXT NOT NULL, created_by INT NOT NULL,
        updated_by INT NOT NULL, created_at INT UNSIGNED NOT NULL, updated_at INT UNSIGNED NOT NULL,
        follow_up_at INT UNSIGNED NOT NULL DEFAULT 0, pinned TINYINT NOT NULL DEFAULT 0,
        archived TINYINT NOT NULL DEFAULT 0,
        KEY note_target (target_type,target_id,archived,pinned,updated_at),
        KEY note_reminders (archived,follow_up_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    if (!$result) throw new RuntimeException($db->connection->error);
};
