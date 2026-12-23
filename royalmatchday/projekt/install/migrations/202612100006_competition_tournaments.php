<?php

return static function (DbConnection $db): void {
    require_once BASE_FOLDER.'/classes/services/RmdSpotlightService.class.php';
    require_once BASE_FOLDER.'/classes/services/NationalCupService.class.php';
    $query = static fn($sql,$args=[]) => RmdSpotlightService::query($db,$sql,$args);
    $query("CREATE TABLE IF NOT EXISTS youth_international_roster (
        season_id INT UNSIGNED NOT NULL, team_id INT UNSIGNED NOT NULL, player_id INT UNSIGNED NOT NULL,
        birthday DATE NOT NULL, checked_on DATE NOT NULL, age_at_start TINYINT UNSIGNED NOT NULL,
        PRIMARY KEY (season_id,team_id,player_id), UNIQUE KEY uq_youth_int_player (season_id,player_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $query("CREATE TABLE IF NOT EXISTS competition_youth_budget (
        season_id INT UNSIGNED PRIMARY KEY, contract_id INT UNSIGNED NOT NULL, available BIGINT UNSIGNED NOT NULL,
        spent BIGINT UNSIGNED NOT NULL DEFAULT 0, rules JSON NOT NULL, settled_at INT UNSIGNED NOT NULL DEFAULT 0
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $query("CREATE TABLE IF NOT EXISTS competition_youth_grant (
        season_id INT UNSIGNED NOT NULL, team_id INT UNSIGNED NOT NULL, claim_code VARCHAR(40) NOT NULL,
        cash_amount BIGINT UNSIGNED NOT NULL, restricted_amount BIGINT UNSIGNED NOT NULL,
        remaining_amount BIGINT UNSIGNED NOT NULL, created_at INT UNSIGNED NOT NULL,
        PRIMARY KEY(season_id,team_id,claim_code), KEY by_team (team_id,created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $query("CREATE TABLE IF NOT EXISTS competition_youth_grant_use (
        team_id INT UNSIGNED NOT NULL, cost_period INT UNSIGNED NOT NULL, grant_amount BIGINT UNSIGNED NOT NULL,
        club_amount BIGINT UNSIGNED NOT NULL, created_at INT UNSIGNED NOT NULL,
        PRIMARY KEY(team_id,cost_period)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $schema = new CompetitionCenterData($db);
    foreach ([
        'international_phase'=>'TINYINT UNSIGNED DEFAULT NULL',
        'international_winner'=>'INT UNSIGNED DEFAULT NULL',
        'international_decision'=>'VARCHAR(16) DEFAULT NULL',
        'international_home_penalties'=>'TINYINT UNSIGNED DEFAULT NULL',
        'international_away_penalties'=>'TINYINT UNSIGNED DEFAULT NULL',
        'international_last_error'=>'VARCHAR(500) DEFAULT NULL',
    ] as $column=>$definition) {
        if (!$schema->has('youthmatch',$column)) $query("ALTER TABLE youthmatch ADD COLUMN $column $definition");
    }
    if (!$query("SHOW INDEX FROM youthmatch WHERE Key_name='idx_youth_international'")) {
        $query('ALTER TABLE youthmatch ADD INDEX idx_youth_international (youth_saison_id,international_phase,simulated)');
    }

    if (!$schema->has('competition_youth_budget','settled_at')) {
        $query('ALTER TABLE competition_youth_budget ADD COLUMN settled_at INT UNSIGNED NOT NULL DEFAULT 0');
    }
    if ($schema->has('fmpad_app')) {
        $query("INSERT IGNORE INTO fmpad_app (app_id,name,icon,color,sort_order,page,enabled,maintenance,admin_only)
            VALUES ('youth-international','UEFA Youth League','trophy','#182646',40,0,1,0,0)");
    }
    if (!$schema->has('competition_season','core_prize_rules')) {
        $query('ALTER TABLE competition_season ADD COLUMN core_prize_rules JSON DEFAULT NULL');
    }
    if (!$schema->has('spiel','national_cup_prizes_settled')) {
        $query('ALTER TABLE spiel ADD COLUMN national_cup_prizes_settled TINYINT UNSIGNED NOT NULL DEFAULT 0');
    }

    $scotland = $query("SELECT id,competitioncore_rules FROM competition_config
        WHERE competition_type='national_cup' AND country_key IN ('GB-SCT','SCO')
        AND competitioncore_rules IS NOT NULL");
    if (count($scotland) !== 1) throw new RuntimeException('Die Vorlage für den Scottish Cup muss eindeutig sein.');
    $config = $scotland[0];
    $rules = json_decode($config['competitioncore_rules'], true, 512, JSON_THROW_ON_ERROR);
    $federation = (int)($rules['federation_id'] ?? 0);
    $league = (int)($rules['leagues'][1] ?? 0);
    if (!$query("SELECT id FROM federation WHERE id=? AND code='SFA' AND federation_type='national'",[$federation])
        || !$query("SELECT id FROM liga WHERE id=? AND is_reserve=0 AND country_code IN ('GB-SCT','SCO')",[$league])) {
        throw new RuntimeException('Scottish Cup benötigt den schottischen Verband und die zugeordnete erste Liga.');
    }
    NationalCupService::ensureCompetitionRecord($db,'Scottish Cup');
    $query("UPDATE competition_config SET display_name='Scottish Cup',active=1 WHERE id=?",[(int)$config['id']]);
    $query('UPDATE liga SET federation_id=?,national_cup_eligible=1 WHERE id=?',[$federation,$league]);
};

