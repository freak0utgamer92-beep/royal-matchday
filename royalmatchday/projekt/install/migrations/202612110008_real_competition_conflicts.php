<?php

return static function (DbConnection $db): void {
    if (!DatabaseMigrationService::isMigrationApplied($db,'202612110002')) {
        throw new RuntimeException('Bitte zuerst die Migration für die realen Ligareferenzen (202612110002) anwenden.');
    }
    RmdSpotlightService::query($db,"CREATE TABLE IF NOT EXISTS rmd_real_club_competition_conflict (
        transfermarkt_club_id INT UNSIGNED NOT NULL,
        reference_season SMALLINT UNSIGNED NOT NULL,
        competition_key VARCHAR(24) NOT NULL,
        source_url VARCHAR(255) NOT NULL,
        reported_by INT UNSIGNED NOT NULL,
        recorded_at BIGINT UNSIGNED NOT NULL,
        PRIMARY KEY (transfermarkt_club_id,reference_season)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $sources=[
        'NL1'=>['https://eredivisie.nl/competitie/clubs/willem-ii/',[403]],
        'PL1'=>['https://ekstraklasa.org/tabela/2026-2027/',
            [88,168,238,255,324,422,428,759,2118,2300,3527,5689,6110,6112,6456,7154,9644,30974]],
    ];
    foreach ($sources as $key=>[$source,$clubs]) foreach ($clubs as $club) {
        RmdSpotlightService::query($db,"INSERT INTO rmd_real_club_competition
            (transfermarkt_club_id,reference_season,squad,competition_key,source_url,source_date)
            VALUES (?,2026,'first',?,?,'2026-12-11') ON DUPLICATE KEY UPDATE competition_key=rmd_real_club_competition.competition_key",
            [$club,$key,$source]);
        RmdSpotlightService::query($db,"INSERT INTO rmd_real_club_competition_conflict
            (transfermarkt_club_id,reference_season,competition_key,source_url,reported_by,recorded_at)
            SELECT transfermarkt_club_id,reference_season,?,?,0,? FROM rmd_real_club_competition
            WHERE transfermarkt_club_id=? AND reference_season=2026 AND squad='first' AND competition_key<>?
            ON DUPLICATE KEY UPDATE competition_key=rmd_real_club_competition_conflict.competition_key",
            [$key,$source,time(),$club,$key]);
    }
};
