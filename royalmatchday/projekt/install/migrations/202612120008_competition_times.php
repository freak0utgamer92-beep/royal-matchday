<?php

return static function (DbConnection $db): void {
    $q=[RmdSpotlightService::class,'query'];
    if (!$q($db,"SHOW COLUMNS FROM liga WHERE Field='rmd_kickoff_time'")) {
        $q($db,'ALTER TABLE liga ADD COLUMN rmd_kickoff_time CHAR(5) NULL');
    }
    if (!$q($db,"SHOW COLUMNS FROM liga WHERE Field='rmd_schedule_from'")) {
        $q($db,'ALTER TABLE liga ADD COLUMN rmd_schedule_from SMALLINT UNSIGNED NULL');
    }
    foreach ($q($db,'SELECT * FROM liga WHERE is_reserve=0 AND rmd_kickoff_time IS NULL AND rmd_schedule_from IS NULL') as $league) {
        $profile=CompetitionCoreConfiguration::startLeague($league);
        if (!$profile) continue;
        $time=RmdCompetitionTimes::LEAGUE[$profile['country'].'/'.$profile['tier']]??null;
        if ($time) $q($db,'UPDATE liga SET rmd_kickoff_time=?,rmd_schedule_from=1 WHERE id=?',[$time,(int)$league['id']]);
    }
    $q($db,"CREATE TABLE IF NOT EXISTS rmd_competition_kickoff (
        kind VARCHAR(20) NOT NULL, competition_key VARCHAR(16) NOT NULL, kickoff CHAR(5) NOT NULL,
        final_kickoff CHAR(5) NULL, from_season SMALLINT UNSIGNED NULL,
        PRIMARY KEY(kind,competition_key)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $q($db,"CREATE TABLE IF NOT EXISTS rmd_scheduler_rhythm (
        cycle_id INT UNSIGNED NOT NULL PRIMARY KEY, cup_gap SMALLINT UNSIGNED NOT NULL,
        international_gap SMALLINT UNSIGNED NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $q($db,"CREATE TABLE IF NOT EXISTS rmd_scheduler_draft (
        admin_id INT UNSIGNED NOT NULL PRIMARY KEY, draft JSON NULL, previous_plan JSON NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    foreach (RmdCompetitionTimes::seeds() as $kind=>$rows) foreach ($rows as $key=>$settings) {
        $q($db,'INSERT IGNORE INTO rmd_competition_kickoff VALUES (?,?,?,?,?)',[$kind,$key,...$settings]);
    }
};
