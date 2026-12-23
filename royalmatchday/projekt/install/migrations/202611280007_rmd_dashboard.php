<?php
return static function (DbConnection $db): void {
    foreach ([
        "CREATE TABLE IF NOT EXISTS rmd_dashboard_preference (
            user_id INT UNSIGNED PRIMARY KEY, hidden_widgets JSON NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS rmd_spotlight (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            kind VARCHAR(30) NOT NULL, title VARCHAR(180) NOT NULL, description VARCHAR(360) NOT NULL,
            article_id INT UNSIGNED NOT NULL DEFAULT 0, article_source VARCHAR(12) NOT NULL DEFAULT 'media',
            icon VARCHAR(20) NOT NULL DEFAULT '',
            destination VARCHAR(500) NOT NULL, image VARCHAR(250) NOT NULL,
            button_label VARCHAR(60) NOT NULL, theme VARCHAR(20) NOT NULL,
            starts_at INT UNSIGNED NOT NULL, ends_at INT UNSIGNED NOT NULL DEFAULT 0,
            priority TINYINT UNSIGNED NOT NULL DEFAULT 0, pinned TINYINT NOT NULL DEFAULT 0, sort_order INT NOT NULL DEFAULT 0,
            state VARCHAR(16) NOT NULL, audience VARCHAR(20) NOT NULL, audience_value VARCHAR(120) NOT NULL,
            countdown_at INT UNSIGNED NOT NULL DEFAULT 0, dismissible TINYINT NOT NULL DEFAULT 0,
            created_by INT UNSIGNED NOT NULL, updated_at INT UNSIGNED NOT NULL,
            revision INT UNSIGNED NOT NULL DEFAULT 1,
            KEY visibility (state, starts_at, ends_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS rmd_spotlight_dismissal (
            user_id INT UNSIGNED NOT NULL, spotlight_id INT UNSIGNED NOT NULL, revision INT UNSIGNED NOT NULL,
            PRIMARY KEY (user_id, spotlight_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    ] as $sql) {
        if (!$db->connection->query($sql)) throw new RuntimeException($db->connection->error);
    }
    foreach (['article_source'=>"VARCHAR(12) NOT NULL DEFAULT 'media'",'icon'=>"VARCHAR(20) NOT NULL DEFAULT ''"] as $column=>$type) {
        $result = $db->connection->query("SHOW COLUMNS FROM rmd_spotlight LIKE '$column'");
        $exists = $result->num_rows > 0;
        $result->free();
        if (!$exists && !$db->connection->query("ALTER TABLE rmd_spotlight ADD COLUMN $column $type")) throw new RuntimeException($db->connection->error);
    }
};
