<?php

return static function (DbConnection $db): void {
    $db->connection->query("CREATE TABLE IF NOT EXISTS rmd_community_cup (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(120) NOT NULL,
        rules TEXT NOT NULL,
        starts_at INT UNSIGNED NOT NULL,
        registration_opens INT UNSIGNED NOT NULL,
        registration_closes INT UNSIGNED NOT NULL,
        capacity SMALLINT UNSIGNED NOT NULL,
        state VARCHAR(12) NOT NULL DEFAULT 'draft',
        results TEXT NULL,
        results_published_at INT UNSIGNED NULL,
        created_by INT UNSIGNED NOT NULL,
        updated_at INT UNSIGNED NOT NULL,
        KEY schedule (state,starts_at,id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->connection->query("CREATE TABLE IF NOT EXISTS rmd_community_cup_entry (
        cup_id INT UNSIGNED NOT NULL,
        user_id INT UNSIGNED NOT NULL,
        club_id INT UNSIGNED NOT NULL,
        registered_at INT UNSIGNED NOT NULL,
        PRIMARY KEY (cup_id,user_id),
        UNIQUE KEY club_entry (cup_id,club_id),
        CONSTRAINT rmd_cup_entry_event FOREIGN KEY (cup_id) REFERENCES rmd_community_cup (id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
};

