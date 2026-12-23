<?php

return static function (DbConnection $db): void {
    RmdSpotlightService::query($db,'ALTER TABLE rmd_test_season_run
        ADD COLUMN IF NOT EXISTS realtime_at BIGINT UNSIGNED NOT NULL DEFAULT 0');
};
