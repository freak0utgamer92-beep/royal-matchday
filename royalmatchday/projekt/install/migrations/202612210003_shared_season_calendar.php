<?php

return static function (DbConnection $db): void {
    RmdSpotlightService::query($db,"CREATE TABLE IF NOT EXISTS rmd_season_calendar (
        cycle_id INT UNSIGNED NOT NULL PRIMARY KEY, slots JSON NOT NULL,
        CONSTRAINT rmd_season_calendar_cycle FOREIGN KEY (cycle_id) REFERENCES season_cycle(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    if (RmdYouthCompetitionPlan::ready($db)) {
        foreach (RmdYouthCompetitionPlan::profiles() as $profile) {
            if (!in_array($profile['code'],['U19-PL','U19-CH','U19-DH','U19-LN'],true)) continue;
            $size=$profile['capacity'];
            RmdSpotlightService::query($db,'UPDATE youth_league SET rmd_capacity=? WHERE rmd_code=?',[$size,$profile['code']]);
            if ($profile['down']) RmdSpotlightService::query($db,"UPDATE youth_tabelle_markierung M
                JOIN youth_league L ON L.id=M.youth_league_id SET M.platz_von=?,M.platz_bis=?
                WHERE L.rmd_code=? AND M.bezeichnung='Abstieg'",[$size-$profile['down']+1,$size,$profile['code']]);
        }
    }
};
