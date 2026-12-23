<?php

return static function (DbConnection $db): void {
    $columns = [
        'club_relation' => [
            'cooperation_kind' => "VARCHAR(16) NOT NULL DEFAULT 'sport'",
            'rivalry_origin' => "VARCHAR(16) NOT NULL DEFAULT 'agreed'",
            'rivalry_name' => "VARCHAR(120) NOT NULL DEFAULT ''",
            'culture_strength' => 'TINYINT UNSIGNED NULL',
            'accepted_ts' => 'INT UNSIGNED NULL',
        ],
        'fanclub' => [
            'culture_country' => "VARCHAR(80) NOT NULL DEFAULT ''",
            'culture_kind' => "VARCHAR(16) NOT NULL DEFAULT 'local'",
            'culture_focus' => "VARCHAR(16) NOT NULL DEFAULT 'community'",
            'culture_origin' => "VARCHAR(16) NOT NULL DEFAULT 'legacy'",
            'culture_status' => "VARCHAR(16) NOT NULL DEFAULT 'active'",
            'recognized_at' => 'INT UNSIGNED NULL',
            'quiet_months' => 'SMALLINT UNSIGNED NOT NULL DEFAULT 0',
        ],
        'fan_center_actions' => [
            'target_fanclub_id' => 'INT NOT NULL DEFAULT 0',
        ],
    ];
    foreach ($columns as $table => $fields) {
        if ($table==='fan_center_actions' && !$db->executeQuery("SHOW TABLES LIKE 'fan_center_actions'")->num_rows) {
            throw new RuntimeException('Zuerst die Migration 202611260011 der Fan-Zentrale anwenden.');
        }
        $existing = array_column($db->executeQuery("SHOW COLUMNS FROM `$table`")->fetch_all(MYSQLI_ASSOC), 'Field');
        foreach ($fields as $field => $definition) {
            if (!in_array($field, $existing, true)) $db->executeQuery("ALTER TABLE `$table` ADD `$field` $definition");
        }
    }
    $db->executeQuery("CREATE TABLE IF NOT EXISTS club_culture_pair (
        club_a INT NOT NULL, club_b INT NOT NULL, club_score SMALLINT NOT NULL DEFAULT 0,
        rivalry TINYINT UNSIGNED NOT NULL DEFAULT 0, fan_score SMALLINT NOT NULL DEFAULT 0,
        last_match INT UNSIGNED NOT NULL, PRIMARY KEY (club_a,club_b), KEY club_b (club_b)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->executeQuery("CREATE TABLE IF NOT EXISTS club_culture_cycle (
        club_id INT NOT NULL PRIMARY KEY, week_key INT UNSIGNED NOT NULL DEFAULT 0,
        month_key INT UNSIGNED NOT NULL DEFAULT 0
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->executeQuery("CREATE TABLE IF NOT EXISTS club_culture_history (
        club_id INT NOT NULL, event_key VARCHAR(100) NOT NULL, kind VARCHAR(20) NOT NULL,
        item_id INT NOT NULL DEFAULT 0, event_at INT UNSIGNED NOT NULL, value_after INT NULL,
        summary VARCHAR(255) NOT NULL, PRIMARY KEY (club_id,event_key),
        KEY profile (club_id,kind,item_id,event_at), KEY timeline (club_id,event_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->executeQuery("CREATE TABLE IF NOT EXISTS club_culture_match (
        match_id INT NOT NULL PRIMARY KEY, processed_at INT UNSIGNED NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    ClubCultureService::seedHistorical($db);
};
