<?php
return static function (DbConnection $db): void {
    $db->executeQuery("CREATE TABLE IF NOT EXISTS rmd_simulation_lab_inventory (
        fingerprint CHAR(64) CHARACTER SET ascii PRIMARY KEY,
        payload JSON NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->executeQuery("CREATE TABLE IF NOT EXISTS rmd_simulation_lab_run (
        id CHAR(16) CHARACTER SET ascii PRIMARY KEY,
        admin_id INT UNSIGNED NOT NULL,
        status VARCHAR(16) NOT NULL,
        created_at INT UNSIGNED NOT NULL,
        updated_at INT UNSIGNED NOT NULL,
        payload JSON NOT NULL,
        KEY lab_owner (admin_id,created_at,id),
        KEY lab_queue (status,updated_at,id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
};

