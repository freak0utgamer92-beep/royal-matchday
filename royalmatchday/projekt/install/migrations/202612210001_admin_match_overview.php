<?php

return static function (DbConnection $db): void {
    foreach (['spiel'=>'datum','youthmatch'=>'matchdate'] as $table=>$date) {
        if (!RmdSpotlightService::query($db,"SHOW COLUMNS FROM $table LIKE 'rmd_simulation_error'")) {
            $db->connection->query("ALTER TABLE $table ADD COLUMN rmd_simulation_error VARCHAR(450) NOT NULL DEFAULT ''");
        }
        $indexes=array_filter(RmdSpotlightService::query($db,"SHOW INDEX FROM $table"),
            static fn($index)=>(int)$index['Seq_in_index']===1 && $index['Column_name']===$date);
        if (!$indexes) $db->connection->query("ALTER TABLE $table ADD INDEX rmd_admin_match_kickoff ($date,id)");
    }
    if (RmdSpotlightService::query($db,"SHOW COLUMNS FROM liga LIKE 'target_clubs'")) {
        foreach (RmdSpotlightService::query($db,'SELECT * FROM liga WHERE COALESCE(is_reserve,0)=0 AND target_clubs IN (22,24)') as $league) {
            $profile=CompetitionCoreConfiguration::startLeague($league);
            if ($profile && $profile['tier']===2 && in_array($profile['country'],['EN','ES'],true)) {
                RmdSpotlightService::query($db,'UPDATE liga SET target_clubs=20 WHERE id=? AND target_clubs=?',
                    [(int)$league['id'],(int)$league['target_clubs']]);
            }
        }
    }
};
