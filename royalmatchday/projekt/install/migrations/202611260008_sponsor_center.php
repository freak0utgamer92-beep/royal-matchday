<?php

return static function (DbConnection $db): void {
    $columns = [
        'profile_industry' => "VARCHAR(100) NOT NULL DEFAULT ''",
        'profile_disabled' => 'TINYINT UNSIGNED NOT NULL DEFAULT 0',
        'profile_finance' => 'TINYINT UNSIGNED NULL',
        'profile_flexibility' => 'TINYINT UNSIGNED NULL',
        'profile_risk' => 'TINYINT UNSIGNED NULL',
        'profile_ambition' => 'TINYINT UNSIGNED NULL',
        'profile_longevity' => 'TINYINT UNSIGNED NULL',
        'profile_min_score' => 'TINYINT UNSIGNED NOT NULL DEFAULT 0',
        'profile_exclusivity' => "VARCHAR(10) NOT NULL DEFAULT 'none'",
    ];
    foreach ($columns as $name => $definition) {
        if (!$db->connection->query("SHOW COLUMNS FROM sponsor LIKE '$name'")->fetch_assoc()) {
            $db->connection->query("ALTER TABLE sponsor ADD COLUMN `$name` $definition");
        }
    }
    $contractColumns = [
        'industry_exclusive' => "VARCHAR(10) NOT NULL DEFAULT 'none'",
        'industry_snapshot' => "VARCHAR(100) NOT NULL DEFAULT ''",
        'renewed_contract_id' => 'INT UNSIGNED NOT NULL DEFAULT 0',
        'last_elapsed_season_id' => 'INT UNSIGNED NOT NULL DEFAULT 0',
    ];
    foreach ($contractColumns as $name => $definition) {
        if (!$db->connection->query("SHOW COLUMNS FROM club_sponsor_contract LIKE '$name'")->fetch_assoc()) {
            $db->connection->query("ALTER TABLE club_sponsor_contract ADD COLUMN `$name` $definition");
        }
    }
    if ($db->connection->query("SHOW TABLES LIKE 'public\\_site\\_settings'")->fetch_row()) {
        $db->connection->query("UPDATE public_site_settings
            SET content=JSON_SET(content,'$.entries.mitarbeiterzentrale.fields.status','integrated')
            WHERE section='roadmap' AND JSON_VALID(content)
            AND JSON_UNQUOTE(JSON_EXTRACT(content,'$.format'))='1'
            AND JSON_UNQUOTE(JSON_EXTRACT(content,'$.entries.mitarbeiterzentrale.fields.status'))='revision'");
    }
};

