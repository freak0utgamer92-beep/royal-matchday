<?php

return static function (DbConnection $db): void {
    require_once BASE_FOLDER.'/classes/services/RmdSpotlightService.class.php';
    require_once BASE_FOLDER.'/classes/services/CompetitionCenterData.class.php';
    $schema=new CompetitionCenterData($db);
    if ($schema->has('competition_youth_grant') && !$schema->has('competition_youth_grant','cash_booked')) {
        RmdSpotlightService::query($db,'ALTER TABLE competition_youth_grant
            ADD cash_booked TINYINT UNSIGNED NOT NULL DEFAULT 0,
            ADD INDEX idx_youth_grant_cash (cash_booked,season_id,team_id)');
    }
    if ($schema->has('fmtv_show')) {
        RmdSpotlightService::query($db,"UPDATE fmtv_show SET status='cancelled',replay=0
            WHERE competition='UEFA Youth League' AND (status<>'cancelled' OR replay<>0)");
    }
};
