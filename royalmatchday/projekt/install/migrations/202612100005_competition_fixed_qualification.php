<?php

return static function (DbConnection $db): void {
    require_once BASE_FOLDER.'/classes/services/RmdSpotlightService.class.php';
    require_once BASE_FOLDER.'/classes/services/CompetitionCoreQualification.class.php';
    $rows = RmdSpotlightService::query($db,"SELECT id,country_key FROM competition_config
        WHERE competition_type='national_cup' AND competitioncore_rules IS NOT NULL");
    $templates = array_intersect_key(array_count_values(array_column($rows,'country_key')), CompetitionCoreQualification::NATIONS);
    if (count($templates) !== count(CompetitionCoreQualification::NATIONS) || max($templates) !== 1) {
        throw new RuntimeException('Die Qualifikationsmigration benötigt genau eine Vorlage je Zielnation.');
    }
    $ids = array_column(array_filter($rows,static fn($row) => isset($templates[$row['country_key']])), 'id');
    $marks = implode(',',array_fill(0,count($ids),'?'));
    RmdSpotlightService::query($db,"UPDATE competition_config
        SET competitioncore_rules=JSON_SET(competitioncore_rules,'$.initial_slots',JSON_EXTRACT(?,'$'))
        WHERE id IN ($marks)", [json_encode(CompetitionCoreQualification::SLOTS, JSON_THROW_ON_ERROR), ...$ids]);
};

