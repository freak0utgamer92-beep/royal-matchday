<?php
return static function (DbConnection $db): void {
    if (!RmdSpotlightService::query($db,"SHOW TABLES LIKE 'rmd_testworld_run'")) {
        throw new RuntimeException('Bitte zuerst die Migration 202612110010 anwenden.');
    }
    if (!RmdSpotlightService::query($db,"SHOW COLUMNS FROM liga LIKE 'target_clubs'")) {
        RmdSpotlightService::query($db,"ALTER TABLE liga ADD COLUMN target_clubs SMALLINT UNSIGNED NULL");
    }
    if (!RmdSpotlightService::query($db,"SHOW COLUMNS FROM spieler LIKE 'rmd_contract_until'")) {
        RmdSpotlightService::query($db,"ALTER TABLE spieler ADD COLUMN rmd_contract_until DATE NULL");
    }
    if (!RmdSpotlightService::query($db,"SHOW COLUMNS FROM rmd_testworld_run LIKE 'draft_token'")) {
        RmdSpotlightService::query($db,"ALTER TABLE rmd_testworld_run ADD COLUMN draft_token CHAR(32) NULL,
            ADD UNIQUE KEY testworld_draft_token (draft_token)");
    }
};
