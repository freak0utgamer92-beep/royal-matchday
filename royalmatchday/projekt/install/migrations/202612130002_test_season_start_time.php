<?php

return static function (DbConnection $db): void {
    if (!RmdSpotlightService::query($db,"SHOW TABLES LIKE 'rmd_test_season_run'")) {
        throw new RuntimeException('Bitte zuerst die Migration 202612120003 für den Saisonprobelauf anwenden.');
    }
    if (!RmdSpotlightService::query($db,"SHOW COLUMNS FROM rmd_test_season_run LIKE 'started_at'")) {
        RmdSpotlightService::query($db,'ALTER TABLE rmd_test_season_run ADD COLUMN started_at BIGINT UNSIGNED NOT NULL DEFAULT 0');
    }
};
