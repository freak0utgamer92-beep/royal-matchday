<?php

return static function (DbConnection $db): void {
    if (!RmdCompetitionTimes::ready($db)) {
        throw new RuntimeException('Bitte zuerst die Migration für die Standard-Spielzeiten anwenden.');
    }
    if (!RmdSpotlightService::query($db,"SHOW COLUMNS FROM rmd_scheduler_draft LIKE 'test_draft'")) {
        RmdSpotlightService::query($db,'ALTER TABLE rmd_scheduler_draft ADD COLUMN test_draft JSON NULL');
    }
};