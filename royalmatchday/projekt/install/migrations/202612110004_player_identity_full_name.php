<?php

return static function (DbConnection $db): void {
    require_once BASE_FOLDER.'/classes/services/RmdSpotlightService.class.php';
    foreach (['spieler','youthplayer'] as $table) {
        $exists=RmdSpotlightService::query($db,"SELECT 1 FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME='identity_full_name'",[$table]);
        if (!$exists) RmdSpotlightService::query($db,"ALTER TABLE $table ADD COLUMN identity_full_name VARCHAR(180) NULL");
    }
};
