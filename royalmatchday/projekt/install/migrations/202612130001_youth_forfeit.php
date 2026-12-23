<?php

return static function (DbConnection $db): void {
    if (!RmdSpotlightService::query($db,"SHOW COLUMNS FROM youthmatch LIKE 'rmd_forfeit'")) {
        RmdSpotlightService::query($db,"ALTER TABLE youthmatch ADD COLUMN rmd_forfeit ENUM('home','away','both') NULL DEFAULT NULL");
    }
    if (!RmdSpotlightService::query($db,"SHOW COLUMNS FROM youth_league_standings LIKE 'double_forfeits'")) {
        RmdSpotlightService::query($db,'ALTER TABLE youth_league_standings ADD COLUMN double_forfeits INT UNSIGNED NOT NULL DEFAULT 0');
    }
};
