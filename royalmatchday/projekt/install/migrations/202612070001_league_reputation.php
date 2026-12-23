<?php

return static function (DbConnection $db): void {
    $db->connection->query("CREATE TABLE IF NOT EXISTS rmd_league_reputation_config (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        weights JSON NOT NULL,
        season_cap DECIMAL(5,2) NOT NULL,
        seed_overrides JSON NOT NULL,
        changed_by INT UNSIGNED NOT NULL,
        created_at INT UNSIGNED NOT NULL,
        PRIMARY KEY (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->connection->query("INSERT IGNORE INTO rmd_league_reputation_config
        (id,weights,season_cap,seed_overrides,changed_by,created_at)
        VALUES (1,'[35,25,15,10,10,5]',3,'{}',0,UNIX_TIMESTAMP())");
    $db->connection->query("CREATE TABLE IF NOT EXISTS rmd_league_reputation_snapshot (
        cycle_id INT UNSIGNED NOT NULL,
        league_id INT UNSIGNED NOT NULL,
        league_name VARCHAR(80) NOT NULL,
        country_code VARCHAR(8) NOT NULL,
        score DECIMAL(5,2) NOT NULL,
        factors JSON NOT NULL,
        observations JSON NOT NULL,
        config_id INT UNSIGNED NOT NULL,
        created_at INT UNSIGNED NOT NULL,
        PRIMARY KEY (cycle_id,league_id),
        KEY league_history (league_id,cycle_id),
        KEY league_ranking (cycle_id,score)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
};
