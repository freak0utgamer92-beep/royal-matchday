<?php
return static function (DbConnection $db): void {
    StockMarketService::ensureSchema($db);
    $columns=$db->connection->query("SHOW COLUMNS FROM stockmarket_price_history LIKE 'effect_data'");
    $hasEffects=(bool)$columns->num_rows;
    $columns->free();
    if (!$hasEffects) $db->connection->query("ALTER TABLE stockmarket_price_history ADD effect_data JSON NULL, MODIFY change_pct DECIMAL(16,3) NOT NULL DEFAULT 0");
    $db->connection->query("CREATE TABLE IF NOT EXISTS stockmarket_failed_match (
        match_id INT UNSIGNED NOT NULL PRIMARY KEY,
        attempts INT UNSIGNED NOT NULL,
        last_attempt INT UNSIGNED NOT NULL,
        next_attempt INT UNSIGNED NOT NULL,
        KEY stockmarket_retry_due (next_attempt,match_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->connection->query("CREATE TABLE IF NOT EXISTS stockmarket_operation (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        team_id INT UNSIGNED NOT NULL,
        season_id INT UNSIGNED NOT NULL,
        kind VARCHAR(24) NOT NULL,
        operation_key VARCHAR(96) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        payload JSON NOT NULL,
        created_ts INT UNSIGNED NOT NULL,
        UNIQUE KEY stockmarket_operation_key (operation_key),
        KEY stockmarket_operation_club (team_id,created_ts,id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->connection->query("CREATE TABLE IF NOT EXISTS stockmarket_processed_match (
        match_id INT UNSIGNED NOT NULL PRIMARY KEY,
        season_id INT UNSIGNED NOT NULL,
        processed_ts INT UNSIGNED NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->connection->query("CREATE TABLE IF NOT EXISTS stockmarket_holding (
        team_id INT UNSIGNED NOT NULL,
        investor_key VARCHAR(180) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        shares INT UNSIGNED NOT NULL,
        profile JSON NOT NULL,
        acquired_ts INT UNSIGNED NOT NULL,
        PRIMARY KEY (team_id,investor_key)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Previously processed matches with an identifiable league fixture are registered without replaying prices.
    $db->connection->query("INSERT IGNORE INTO stockmarket_processed_match (match_id,season_id,processed_ts)
        SELECT M.id,M.saison_id,MIN(H.created_ts) FROM stockmarket_price_history H
        JOIN spiel M ON M.saison_id=CAST(SUBSTRING(REGEXP_SUBSTR(H.reason_meta,'^S[0-9]+'),2) AS UNSIGNED)
            AND M.spieltag=CAST(SUBSTRING(REGEXP_SUBSTR(H.reason_meta,'-MD[0-9]+'),4) AS UNSIGNED)
            AND M.spieltyp='Ligaspiel' AND M.berechnet=1
            AND (M.home_verein=H.team_id OR M.gast_verein=H.team_id)
        WHERE H.reason_key='auto_match' AND H.reason_meta REGEXP '^S[0-9]+-MD[0-9]+ '
        GROUP BY M.id,M.saison_id");
};
