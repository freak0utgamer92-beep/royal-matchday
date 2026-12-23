<?php

return static function (DbConnection $db): void {
    RmdSpotlightService::query($db,"CREATE TABLE IF NOT EXISTS rfi_manager_entry (
        user_id INT UNSIGNED NOT NULL, kind VARCHAR(18) NOT NULL, entry_key CHAR(64) NOT NULL,
        payload VARCHAR(800) NOT NULL, touched_at BIGINT UNSIGNED NOT NULL,
        PRIMARY KEY (user_id,kind,entry_key), KEY recent (user_id,kind,touched_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    RmdSpotlightService::query($db,'ALTER TABLE rfi_manager_entry ADD INDEX IF NOT EXISTS subscriptions (kind,entry_key,user_id)');
    RmdSpotlightService::query($db,"CREATE TABLE IF NOT EXISTS rfi_history_revision (
        event_id BIGINT UNSIGNED NOT NULL, revision INT UNSIGNED NOT NULL, admin_id INT UNSIGNED NOT NULL,
        reason VARCHAR(500) NOT NULL, before_json LONGTEXT NOT NULL, after_json LONGTEXT NOT NULL,
        created_at INT UNSIGNED NOT NULL, PRIMARY KEY (event_id,revision)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
};
