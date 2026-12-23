<?php

return static function (DbConnection $db): void {
    foreach (['202612100002','202612110003'] as $required) {
        if (!DatabaseMigrationService::isMigrationApplied($db,$required)) {
            throw new RuntimeException('Bitte zuerst die Migration '.$required.' anwenden.');
        }
    }
    RmdSpotlightService::query($db,'ALTER TABLE rmd_evolution_item MODIFY delta DECIMAL(7,4) NOT NULL DEFAULT 0');
    RmdSpotlightService::query($db,"CREATE TABLE IF NOT EXISTS rmd_evolution_activation (
        id TINYINT UNSIGNED NOT NULL PRIMARY KEY, activated_at BIGINT UNSIGNED NOT NULL,
        match_cutoff BIGINT UNSIGNED NOT NULL, activated_by INT UNSIGNED NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    RmdSpotlightService::query($db,"CREATE TABLE IF NOT EXISTS rmd_evolution_settings_revision (
        revision INT UNSIGNED NOT NULL PRIMARY KEY, saved_at BIGINT UNSIGNED NOT NULL,
        saved_by INT UNSIGNED NOT NULL, settings JSON NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
};
