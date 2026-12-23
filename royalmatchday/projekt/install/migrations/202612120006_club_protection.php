<?php

return static function (DbConnection $db): void {
    $q=[RmdSpotlightService::class,'query'];
    $q($db,"CREATE TABLE IF NOT EXISTS rmd_club_protection_period (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, club_id INT UNSIGNED NOT NULL,
        started_at BIGINT UNSIGNED NOT NULL, ended_at BIGINT UNSIGNED NULL,
        starting_balance BIGINT NULL, reason VARCHAR(16) NOT NULL,
        open_slot TINYINT GENERATED ALWAYS AS (IF(ended_at IS NULL,1,NULL)) STORED,
        UNIQUE KEY open_period (club_id,open_slot), KEY history (club_id,started_at,ended_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $q($db,"CREATE TABLE IF NOT EXISTS rmd_club_protection_suspended (
        period_id BIGINT UNSIGNED NOT NULL, club_id INT UNSIGNED NOT NULL, event_key CHAR(64) NOT NULL,
        category VARCHAR(20) NOT NULL, amount BIGINT UNSIGNED NOT NULL, observed_at BIGINT UNSIGNED NOT NULL,
        PRIMARY KEY(period_id,club_id,event_key), KEY club_date(club_id,observed_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $q($db,"CREATE TABLE IF NOT EXISTS rmd_club_protection_tax (
        season_id INT UNSIGNED NOT NULL, club_id INT UNSIGNED NOT NULL, federation_id INT UNSIGNED NOT NULL,
        period_id BIGINT UNSIGNED NULL, amount BIGINT UNSIGNED NOT NULL,
        payer VARCHAR(12) NOT NULL, paid_at BIGINT UNSIGNED NOT NULL,
        PRIMARY KEY(season_id,club_id), KEY payer_date(payer,paid_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    ClubProtectionService::reconcileAll($db,(int)getNowAsTimestamp());
};
