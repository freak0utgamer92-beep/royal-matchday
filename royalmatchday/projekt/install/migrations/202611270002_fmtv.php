<?php

return static function (DbConnection $db): void {
    $definitions=[
        "fmtv_settings (id TINYINT PRIMARY KEY, official TINYINT NOT NULL DEFAULT 0,
            test_studio TINYINT NOT NULL DEFAULT 1, test_public TINYINT NOT NULL DEFAULT 0, test_replay TINYINT NOT NULL DEFAULT 1,
            sound TINYINT NOT NULL DEFAULT 1, spacing SMALLINT NOT NULL DEFAULT 28, lead_hours SMALLINT NOT NULL DEFAULT 24)",
        "fmtv_show (id BIGINT AUTO_INCREMENT PRIMARY KEY, round_key CHAR(64) NULL UNIQUE, season_id INT NULL,
            competition VARCHAR(120) NOT NULL, round_name VARCHAR(100) NOT NULL, format VARCHAR(12) NOT NULL,
            mode VARCHAR(12) NOT NULL, owner_id INT NULL, scheduled_at INT NOT NULL, kickoff INT NOT NULL DEFAULT 0,
            airing_at INT NULL, ends_at INT NULL, status VARCHAR(12) NOT NULL DEFAULT 'scheduled', expected SMALLINT NOT NULL,
            spacing SMALLINT NOT NULL, replay TINYINT NOT NULL DEFAULT 1, pots JSON NULL, last_error VARCHAR(500) NULL,
            INDEX program(mode,status,scheduled_at))",
        "fmtv_fixture (id BIGINT AUTO_INCREMENT PRIMARY KEY, show_id BIGINT NOT NULL, fixture_key CHAR(64) NOT NULL,
            reveal TINYINT NOT NULL, payload JSON NOT NULL, UNIQUE KEY fixture(show_id,fixture_key), KEY in_order(show_id,id))",
        "fmtv_event (show_id BIGINT NOT NULL, seq INT NOT NULL, offset_s INT NOT NULL, kind VARCHAR(18) NOT NULL,
            payload JSON NOT NULL, PRIMARY KEY(show_id,seq), KEY by_time(show_id,offset_s))",
        "fmtv_participant (show_id BIGINT NOT NULL, team_id INT NOT NULL, pot SMALLINT NULL, PRIMARY KEY(show_id,team_id),
            KEY by_club(team_id,show_id))",
        "fmtv_viewer (show_id BIGINT NOT NULL,user_id INT NOT NULL,seen_at INT NOT NULL,PRIMARY KEY(show_id,user_id),KEY cleanup(seen_at))",
        "fmtv_reminder (show_id BIGINT NOT NULL,user_id INT NOT NULL,minutes TINYINT NOT NULL, sent TINYINT NOT NULL DEFAULT 0,
            PRIMARY KEY(show_id,user_id))",
    ];
    foreach ($definitions as $definition) $db->connection->query('CREATE TABLE IF NOT EXISTS '.$definition.' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $db->connection->query("INSERT IGNORE INTO fmtv_settings (id) VALUES (1)");
    $db->connection->query("INSERT IGNORE INTO fmpad_app (app_id,name,icon,color,sort_order,page,enabled,maintenance,admin_only)
        VALUES ('fmtv','fmTV','tv','#b3193c',25,0,1,0,0)");
};
